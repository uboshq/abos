<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Module\ModuleRegistry;
use App\Core\Navigation\MenuLook;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SignsInPastTheSecondStep;
use Tests\TestCase;

/**
 * ⭐ তিনটা এক করা মডিউল — মালিক, ২০ নভেম্বর ২০২৬ (SAP S/4 Finance · D365 · Oracle · NetSuite: এক মডিউলে কয়েক ভাগ):
 *   হিসাব ও অর্থ = হিসাব + অর্থ + স্থায়ী সম্পদ · বিক্রয় = বিক্রয় + গ্রাহক + বাকি নিয়ন্ত্রণ + অফার · ক্রয় = ক্রয় + সরবরাহকারী।
 *
 * দাবি:
 *   ১. প্রতিটা সদস্যের প্রতিটা মেনু সারি মালিকের এক করা মডিউলে, একই ঠিকানায় — একটাও হারায়নি
 *   ২. রুট আর চাবি বদলায়নি — সারির রুট সদস্যের নিজের, চাবিও module.php-র; ঠিকানা আগের মতোই খোলে
 *   ৩. অতিথিরা আর আলাদা মডিউল নয় — মেনু, রেল আর মডিউল-বাছাইয়ে নেই
 *   ৪. এক করা ড্যাশবোর্ডে সদস্যদের ট্যাব, ঠিক যে পাতায় আছি সেটা চিহ্নিত
 *   ৫. কোনো সদস্য বন্ধ হলে তার সারি আর ট্যাব নেই; আশ্রয়দাতা বন্ধ হলে অতিথি নিজের টাইলে ফেরে
 *   ৬. ফোনের মেনুও একই — অতিথির সারি আশ্রয়দাতার ভিতরে, ফোনে বন্ধ সদস্যের সারি নেই
 *   ৭. হিসাব ও অর্থের নয়টা ভাগ মালিকের ক্রমে
 *
 * ⭐ ২৩ নভেম্বর ২০২৬ (মালিক: "কোনো মেনু যাতে না হারায়, কোনো মেনু যাতে এক না হয়") — চতুর্থ এক করা মডিউল:
 *   সিস্টেম ও প্রশাসন = সিস্টেম প্রশাসন + নিয়ন্ত্রণ ও নিরীক্ষা + ব্যাকআপ (D365 System administration, SAP Basis)। উপরের সব দাবি
 *   এটারও; আর ৮. অতিথিদের সারি নিজের নিজের ভাগে, আশ্রয়দাতার ভাগগুলোর পরে — নিরীক্ষা আগে, ব্যাকআপ পরে।
 *   ৯. যোগাযোগ = বিজ্ঞপ্তি + বার্তা ও কল (মালিক, ২৩ নভেম্বর ২০২৬): বার্তার একটাই সারি, সবার আগে নিজের দলে, তারপর বিজ্ঞপ্তির
 *   তিন ভাগ (আমার নোটিশ → গ্রাহককে বার্তা → সেটআপ ও নজরদারি); SAP/Dynamic-এ সারিটা নেই, নামও আগের "বিজ্ঞপ্তি"।
 */
final class MergedModulesTest extends TestCase
{
    use RefreshDatabase;
    use SignsInPastTheSecondStep;

    /** আশ্রয়দাতা → অতিথি, আর ড্যাশবোর্ডের ট্যাবের নাম (bn) মালিকের ক্রমে */
    private const FAMILIES = [
        'accounts' => ['guests' => ['finance', 'fixed_assets'], 'tabs' => ['হিসাব', 'অর্থ / ট্রেজারি', 'স্থায়ী সম্পদ'], 'label' => 'হিসাব ও অর্থ'],
        // ⓘ গ্রাহক আর সরবরাহকারী নিজের মেনুতে ফিরেছে (মালিক, ১৬ ডিসেম্বর ২০২৬) — দাবি [[test_customers_and_suppliers_stand_on_their_own()]]
        // ⓘ অফার (৩৭) বাকি নিয়ন্ত্রণের (৩৮) আগে — commit ffa61fb45-এর দাবি "the owner's order (20 Dec list)": "… Commerce, Promotion, Credit control …"
        //   (ঐ commit-ই ৫২/৪৭ থেকে ৩৭/৩৮ করেছে; মালিকের-ফাইলে লেখা নেই)
        'sales' => ['guests' => ['promotion', 'credit_control'], 'tabs' => ['বিক্রয়', 'অফার', 'বাকি নিয়ন্ত্রণ'], 'label' => 'বিক্রয়'],
        // ⭐ মালিক, ২৩ নভেম্বর ২০২৬
        'system_admin' => ['guests' => ['governance', 'backup'], 'tabs' => ['সিস্টেম প্রশাসন', 'নিয়ন্ত্রণ ও নিরীক্ষা', 'ব্যাকআপ ও পুনরুদ্ধার'], 'label' => 'সিস্টেম ও প্রশাসন'],
    ];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        app()->setLocale('bn');
        $this->actingAs($this->owner);
    }

    public function test_every_member_row_is_in_the_merged_module_at_the_same_address(): void
    {
        $this->owner->forceFill(['ui' => 'rose'])->save();
        $menu = $this->menu();

        /*
         * ⓘ মাপকাঠি = এক না করা মেনু (SAP/Dynamic-এর মতো, [[MenuBuilder::forUser()]] `merged: false`) — প্রতিটা সদস্য একা থাকলে
         *   ঠিক যে সারিগুলো দেখাত। ⛔ module.php-র সব সারি নয়: সুইচে বন্ধ পর্দা (যেমন কাউন্টার, `sales.screen_pos` ডিফল্ট বন্ধ)
         *   একা থাকলেও দেখায় না, তাই এক করার পরেও না থাকাটাই ঠিক (Mac run, ২১ নভেম্বর ২০২৬: sales › sales::menu.pos)।
         */
        $apart = app(MenuBuilder::class)->forUser($this->owner->fresh(), merged: false);
        $checked = 0;

        foreach (self::FAMILIES as $host => $family) {
            $entry = $this->entry($menu, $host);
            $this->assertSame($family['label'], $entry['label'], "⛔ {$host}: এক করা মডিউলের নাম");
            // ⓘ `_via` = কোন টাইল থেকে এলেন (মালিক, ১৬ ডিসেম্বর ২০২৬, 22ac6d0bb6) — ঠিকানা একই পাতা, তাই তুলনা তা বাদে
            $urls = array_map(fn (string $u): string => $this->withoutVia($u), collect($entry['groups'])->flatten(1)->pluck('url')->filter()->all());
            $center = array_map(fn (string $u): string => $this->withoutVia($u), collect($entry['center'] ?? [])->flatten(1)->pluck('url')->filter()->all());

            foreach ([$host, ...$family['guests']] as $member) {
                $this->assertContains($member, $entry['codes'], "⛔ {$member} {$host}-এর ভিতরে নেই");

                foreach (collect($this->entry($apart, $member)['groups'])->flatten(1) as $row) {
                    if (($row['url'] ?? null) === null) {
                        continue;
                    }

                    /*
                     * ⓘ মডিউলের "রিপোর্ট" সারি (মেনু ছাঁটাই নিয়ম ক) রিপোর্ট সেন্টারে যায়, আর এক করা টাইলে সেন্টার একটাই — অতিথিরটা
                     *   ইচ্ছা করেই বসে না, আশ্রয়দাতার সারিটাই সেই পাতা খোলে ([[MenuBuilder::hasReportCenterRow()]], 7e006ded0)।
                     *   সারিতে নিজের মডিউল থাকে (`?module=`, যাতে সুইচ নিজের), তাই এখানে কেবল পাতাটা মেলানো: সেন্টারের সারি আছে কি না।
                     */
                    if (strtok((string) $row['url'], '?') === route('reports.center')) {
                        $this->assertNotEmpty(array_filter($urls, fn (string $u): bool => strtok($u, '?') === route('reports.center')),
                            "⛔ {$member} › {$row['key']} — {$host}-এর মেনুতে রিপোর্ট সেন্টারের কোনো সারিই নেই");
                        $checked++;

                        continue;
                    }

                    $this->assertContains($this->withoutVia((string) $row['url']), $urls, "⛔ {$member} › {$row['key']} ({$row['url']}) — {$host}-এর মেনুতে নেই, সারিটা হারিয়েছে");
                    $checked++;
                }

                /*
                 * ⭐ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): অনেক রিপোর্ট মেনুর সারি থেকে রিপোর্ট সেন্টারে (`center_only`) গেছে — সেগুলোও
                 *   এক করার পরে হারায় না: সদস্যের সেন্টারের প্রতিটা সারি আশ্রয়দাতার সেন্টারে, একই ঠিকানায় (Tab 3, ২৪ ডিসেম্বর ২০২৬)।
                 *   ⓘ ছাঁটাইয়ের পরে কেবল মেনুর সারি গুনলে দাবিটা ১৬৫টায় নেমেছিল — সীমা নামানো নয়, সরানো সারিগুলোও দাবির ভিতরে আনা।
                 */
                foreach (collect($this->entry($apart, $member)['center'] ?? [])->flatten(1) as $row) {
                    if (($row['url'] ?? null) === null) {
                        continue;
                    }

                    $this->assertContains($this->withoutVia((string) $row['url']), $center, "⛔ {$member} › {$row['key']} ({$row['url']}) — {$host}-এর রিপোর্ট সেন্টারে নেই, সারিটা হারিয়েছে");
                    $checked++;
                }
            }
        }

        $this->assertGreaterThan(200, $checked, '⛔ দাবিটা প্রায় কিছুই দেখল না');
    }

    public function test_routes_and_keys_did_not_change(): void
    {
        $menu = $this->menu();
        $registry = app(ModuleRegistry::class);

        foreach (self::FAMILIES as $host => $family) {
            foreach (collect($this->entry($menu, $host)['groups'])->flatten(1) as $row) {
                $own = $registry->get((string) $row['module']);
                $this->assertNotNull($own, "⛔ সারি \"{$row['label']}\" কোন মডিউলের তা জানা নেই");

                $declared = collect($own->menu)->flatten(1)->first(fn (array $i): bool => $i['label'] === $row['key'] && $i['route'] === $row['route']);
                $this->assertNotNull($declared, "⛔ {$row['module']} › {$row['key']}: সারিটা নিজের module.php-তে এই রুটে ঘোষিত নয় — রুট বদলেছে");
            }
        }

        // ⓘ পুরনো ঠিকানাগুলো আগের মতোই খোলে — বুকমার্ক ভাঙেনি
        foreach (['finance', 'customer', 'credit_control', 'promotion', 'supplier', 'governance', 'backup'] as $code) {
            $this->assertStringEndsWith('/dashboard/'.$code, route('module.dashboard', ['module' => $code]));
            $this->get(route('module.dashboard', ['module' => $code]))->assertOk();
        }
        $this->get(route('accounts.asset.dashboard'))->assertOk();
        $this->get(route('finance.budget.index'))->assertOk();
        $this->get(route('customer.index'))->assertOk();
        $this->get(route('supplier.index'))->assertOk();
        $this->get(route('governance.audit.index'))->assertOk();
        $this->get(route('backup.index'))->assertOk();
    }

    public function test_the_guests_are_no_longer_modules_of_their_own(): void
    {
        $this->owner->forceFill(['ui' => 'rose'])->save();
        $codes = array_column($this->menu(), 'code');

        foreach (self::FAMILIES as $host => $family) {
            $this->assertContains($host, $codes);
            foreach ($family['guests'] as $guest) {
                $this->assertNotContains($guest, $codes, "⛔ {$guest} এখনো আলাদা মডিউল — {$host}-এর ভিতরে বসার কথা");
            }
        }

        // ⓘ রেল (ABOS Navy / Blue) আর ABOS-এর মডিউল-বাছাই — দুইটাই মেনু থেকে আঁকা
        // ⛔ কেবল এক করা রূপগুলো — SAP (tiles) আর Dynamic আগের মতো আলাদা (মালিক, ২০ নভেম্বর ২০২৬: "100% অরিজিনাল"),
        //   ওদের দাবি [[test_sap_and_dynamic_keep_the_modules_apart_as_before()]]-এ
        foreach (['navy', 'blue', 'rose'] as $look) {
            $this->owner->forceFill(['ui' => $look])->save();
            $html = (string) $this->actingAs($this->owner->fresh())->get(route('module.dashboard', ['module' => 'accounts']))->assertOk()->getContent();

            foreach (['finance', 'fixed_assets', 'credit_control', 'promotion', 'governance', 'backup'] as $guest) {
                $this->assertStringNotContainsString('data-rail-module="'.$guest.'"', $html, "⛔ {$look}: {$guest}-এর আলাদা টাইল রেলে");
            }

            $this->assertStringContainsString('হিসাব ও অর্থ', $html, "⛔ {$look}: এক করা মডিউলের নাম পাতায় নেই");
            $this->assertStringContainsString('সিস্টেম ও প্রশাসন', $html, "⛔ {$look}: সিস্টেম ও প্রশাসনের নাম পাতায় নেই");
        }
    }

    public function test_a_guest_page_belongs_to_its_host(): void
    {
        $this->owner->forceFill(['ui' => 'rose'])->save();

        // ⓘ সরবরাহকারীর তালিকা নিজের মেনুতে ধরন ধরে (১৬ ডিসেম্বর ২০২৬) — ধরনহীন /suppliers কেবল মাস্টার ডাটার পথ
        foreach (['finance.budget.index' => 'accounts', 'customer.index' => 'customer', 'supplier.index' => 'supplier',
            'governance.audit.index' => 'system_admin', 'backup.index' => 'system_admin'] as $route => $host) {
            $at = $route === 'supplier.index' ? route($route, ['kind' => 'VENDOR']) : route($route);
            $xpath = $this->xpath((string) $this->actingAs($this->owner->fresh())->get($at)->assertOk()->getContent());
            $panel = $xpath->query('//*[@data-site-map]')->item(0);
            $this->assertNotNull($panel);
            $this->assertSame($host, $panel->getAttribute('data-active-module'), "⛔ {$route}: পাশের মেনু {$host}-এর নয়");
            $this->assertSame(1, $xpath->query('//*[@data-site-map]//a[@aria-current="page"]')->length, "⛔ {$route}: মেনুতে এই পাতার সারি জ্বলেনি");
        }
    }

    public function test_the_merged_dashboard_opens_on_tabs_with_every_member_dashboard_intact(): void
    {
        $this->owner->forceFill(['ui' => 'rose'])->save();

        $pages = [
            'accounts' => [route('module.dashboard', ['module' => 'accounts']), route('module.dashboard', ['module' => 'finance']), route('accounts.asset.dashboard')],
            'sales' => [route('module.dashboard', ['module' => 'sales']),
                route('module.dashboard', ['module' => 'promotion']), route('module.dashboard', ['module' => 'credit_control'])],
            'system_admin' => [route('module.dashboard', ['module' => 'system_admin']), route('module.dashboard', ['module' => 'governance']),
                route('module.dashboard', ['module' => 'backup'])],
        ];

        foreach ($pages as $host => $urls) {
            foreach ($urls as $at => $url) {
                $xpath = $this->xpath((string) $this->actingAs($this->owner->fresh())->get($url)->assertOk()->getContent());
                $tabs = $xpath->query('//nav[@data-merged-tabs]//a');

                $this->assertSame(count($urls), $tabs->length, "⛔ {$url}: ট্যাবের সংখ্যা");
                foreach ($tabs as $i => $tab) {
                    $this->assertSame(self::FAMILIES[$host]['tabs'][$i], trim($tab->textContent), "⛔ {$url}: ট্যাব {$i}-এর নাম");
                    $this->assertSame($urls[$i], $tab->getAttribute('href'), "⛔ {$url}: ট্যাব {$i} সদস্যের নিজের ড্যাশবোর্ডে যায় না");
                    $this->assertSame($i === $at, $tab->getAttribute('aria-current') === 'page', "⛔ {$url}: চিহ্নিত ট্যাব ভুল");
                }
            }
        }

        // ⓘ ড্যাশবোর্ড নয় এমন পাতায় ট্যাব নেই
        $this->assertStringNotContainsString('data-merged-tabs', (string) $this->get(route('customer.index'))->getContent());
    }

    public function test_customers_and_suppliers_stand_on_their_own(): void
    {
        $this->owner->forceFill(['ui' => 'rose'])->save();
        $menu = $this->menu();
        $codes = array_column($menu, 'code');

        /*
         * ⓘ সরবরাহকারীর মেনু ধরন ধরে (মালিক, ১৬ ডিসেম্বর ২০২৬ — পরিবেশক/প্রিন্সিপাল, সরাসরি সরবরাহকারী): তালিকার প্রথম সারি
         *   `?kind=VENDOR`; ধরনহীন তালিকা কেবল মাস্টার ডাটার পথে। গ্রাহকের ডিলারের তালিকা ধরনহীন।
         */
        foreach (['customer' => route('customer.index'), 'supplier' => route('supplier.index', ['kind' => 'VENDOR'])] as $code => $listUrl) {
            $this->assertContains($code, $codes, "⛔ {$code} নিজের মেনু নয়");
            $this->assertContains($listUrl, array_map(fn (string $u): string => $this->withoutVia($u), collect($this->entry($menu, $code)['groups'])->flatten(1)->pluck('url')->filter()->all()), "⛔ {$code}: তালিকার সারি নিজের মেনুতে নেই");
        }
        $this->assertNotContains('customer', $this->entry($menu, 'sales')['codes'], '⛔ গ্রাহক এখনো বিক্রয়ের ভিতরে');
        $this->assertNotContains('supplier', $this->entry($menu, 'purchase')['codes'] ?? [], '⛔ সরবরাহকারী এখনো ক্রয়ের ভিতরে');
    }

    public function test_a_switched_off_member_hides_its_rows_and_its_tab(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('finance.enabled', false);
        $settings->flush();

        $entry = $this->entry($this->menu(), 'accounts');
        $this->assertNotContains('finance', $entry['codes']);
        $this->assertSame([], collect($entry['groups'])->flatten(1)->where('module', 'finance')->all(), '⛔ বন্ধ অর্থের সারি এখনো দেখা যায়');
        $this->assertNotContains('finance', array_column($entry['members'], 'code'), '⛔ বন্ধ অর্থের ট্যাব এখনো আছে');
        $this->assertContains('fixed_assets', array_column($entry['members'], 'code'));
    }

    public function test_a_switched_off_host_lets_its_guests_stand_alone(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('sales.enabled', false);
        $settings->flush();

        $codes = array_column($this->menu(), 'code');
        $this->assertNotContains('sales', $codes);

        foreach (['credit_control', 'promotion'] as $guest) {
            $this->assertContains($guest, $codes, "⛔ বিক্রয় বন্ধ, তবু {$guest}-এর পাতাগুলো আর কোথাও নেই");
        }
    }

    public function test_the_phone_menu_follows_the_merge_and_each_rows_own_switch(): void
    {
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'owner@abos.test',
            'password' => 'password',
            'code' => $this->secondStepCode('owner@abos.test'),
            'deviceId' => 'handset-merged',
            'appVersion' => '0.4.58',
            'platform' => 'android',
        ])->assertOk()->json('accessToken');

        $menu = $this->phoneMenu($token);
        $codes = array_column($menu, 'code');

        foreach (self::FAMILIES as $host => $family) {
            foreach ($family['guests'] as $guest) {
                $this->assertNotContains($guest, $codes, "⛔ ফোনে {$guest} আলাদা মডিউল");
            }
        }

        $accounts = collect($menu)->firstWhere('code', 'accounts');
        $this->assertSame('হিসাব ও অর্থ', $accounts['label']);
        $this->assertNotEmpty(collect($accounts['groups'])->flatten(1)->where('module', 'finance')->all(), '⛔ ফোনে হিসাব ও অর্থের ভিতরে অর্থের সারি নেই');

        // ⓘ ফোনে অর্থ বন্ধ — হিসাব ও অর্থ থাকে, কেবল অর্থের সারি যায়
        // ⓘ কন্ট্রোল প্যানেলের পথেই, ফোনের দাবির মতো ([[ThePhoneShowedEveryModuleTest]]) — মালিকের নিজের কোম্পানিতে বসে
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner)->put(route('system_admin.control-panel.update'), [
            'scope' => ['mobile.modules.finance'],
            'settings' => ['mobile.modules.finance' => '0'],
        ])->assertRedirect();
        app(SettingsService::class)->flush();

        $accounts = collect($this->phoneMenu($token))->firstWhere('code', 'accounts');
        $this->assertNotNull($accounts);
        $this->assertSame([], collect($accounts['groups'])->flatten(1)->where('module', 'finance')->all(), '⛔ ফোনে বন্ধ অর্থের সারি এখনো আসে');
        $this->assertNotEmpty(collect($accounts['groups'])->flatten(1)->where('module', 'accounts')->all());
    }

    public function test_accounts_and_finance_stand_in_the_owners_nine_parts(): void
    {
        $this->assertSame(
            ['start', 'daily', 'receivable', 'payable', 'bank_cash', 'loans_invest', 'fixed_assets', 'budget', 'reports_close'],
            MenuLook::data()['order']['accounts'],
        );

        $entry = $this->entry($this->menu(), 'accounts');
        $rows = MenuLook::arrange('accounts', collect($entry['groups'])->flatten(1)->values()->all());
        $looks = MenuLook::forRows('accounts', $rows);

        $kinds = [];
        foreach ($looks as $i => $look) {
            /*
             * ⭐ এক সারির ভাগ মাথা ছাড়া (মালিক, ২০ ডিসেম্বর ২০২৬) — মেনু ছাঁটাইয়ের পরে (নিয়ম ক, c25145b92) হিসাবের একটা ভাগে একটাই সারি
             *   থাকতে পারে; ভাগটা তবু নিজের জায়গায় গোনা, যোগাযোগের ভাগের মতোই ([[soleRowGroup()]]; Tab 3, ২৪ ডিসেম্বর ২০২৬)।
             */
            $kind = $look['kind'] ?? $this->soleRowGroup('accounts', $rows, $i);
            $this->assertNotNull($kind, '⛔ হিসাব ও অর্থের একটা সারি কোনো ভাগে নেই: '.($rows[$i]['key'] ?? '?'));
            if ($look['starts'] || $look['kind'] === null) {
                $kinds[] = $kind;
            }
        }

        $this->assertSame(MenuLook::data()['order']['accounts'], $kinds, '⛔ নয়টা ভাগ মালিকের ক্রমে নয়, বা একটা ভাগ দুইবার');

        /*
         * ⭐ বিক্রয়, ক্রয় আর মজুদ আন্তর্জাতিক ধারায় (মালিক, ২৭ নভেম্বর ২০২৬; মালিকের-ফাইল/মেনুর-ক্রম-পরিকল্পনা-২৭-নভেম্বর.html) — মূল তালিকা
         *   (গ্রাহক, সরবরাহকারী) শুরুর ঠিক পরে, রিপোর্ট সবার শেষে; আগের "অতিথিরা শেষে" দাবিটা এখানেই বদলেছে। প্রতিটা দল একবার, এই ক্রমে।
         */
        $owners = [
            'sales' => ['start', 'price', 'promo', 'crm', 'quote', 'orders', 'direct', 'deliver', 'bill', 'returns', 'credit', 'target', 'control', 'reports'],
            // ⭐ ১৮ ডিসেম্বর ২০২৬ (মালিক): ক্রয়ে সারাদিনের ৫টা সারি দল-ছাড়া সবার উপরে ('*'), তারপর দলগুলো
            'purchase' => ['*', 'source', 'papers', 'payable', 'settle', 'control', 'reports'],
            'inventory' => ['start', 'master', 'stock', 'inspect', 'control', 'reports'],
        ];
        foreach ($owners as $host => $order) {
            $this->assertSame($order, MenuLook::data()['order'][$host], "⛔ {$host}: মালিকের ক্রম বদলেছে");

            $rows = MenuLook::arrange($host, collect($this->entry($this->menu(), $host)['groups'])->flatten(1)->values()->all(), true);
            $kinds = [];
            foreach (MenuLook::forRows($host, $rows) as $i => $look) {
                if ($look['kind'] === null && ($sole = $this->soleRowGroup($host, $rows, $i)) !== null) {
                    // ⭐ এক সারির দল মাথা ছাড়া বসে (মালিক, ২০ ডিসেম্বর ২০২৬) — দলটা তবু নিজের জায়গায় ক্রমে গোনা হয়
                    $kinds[] = $sole;

                    continue;
                }
                if ($look['kind'] === null) {
                    // ⓘ দল-ছাড়া সারি কেবল মালিকের বলা খোলা সারি ('direct', ক্রমে '*') — অন্য কোনো সারি দল হারায় না
                    $this->assertContains('*', $order, "⛔ {$host}: একটা সারি কোনো দলে নেই");
                    $this->assertSame([], $kinds, "⛔ {$host}: খোলা সারি দলগুলোর আগে নয়");

                    continue;
                }
                if ($look['starts']) {
                    $kinds[] = $look['kind'];
                }
            }
            // ⓘ সুইচ বন্ধ থাকলে কোনো দল না-ও থাকতে পারে — যা আছে তা এই ক্রমে, একবার করে; শুরু প্রথমে, রিপোর্ট শেষে
            // ⓘ মূল তালিকা (গ্রাহক, সরবরাহকারী) ১৬ ডিসেম্বর ২০২৬ থেকে নিজের মেনুতে; মজুদের মূল তালিকা (master) শুরুর ঠিক পরে থাকে
            $this->assertSame(array_values(array_intersect($order, $kinds)), $kinds, "⛔ {$host}: দলগুলো মালিকের ক্রমে নয়, বা একটা দল দুইবার");
            $groups = array_values(array_diff($order, ['*']));
            $this->assertSame($groups[0], $kinds[0], "⛔ {$host}: শুরু প্রথমে নয়");
            if ($host === 'inventory') {
                $this->assertSame([$order[0], $order[1]], array_slice($kinds, 0, 2), '⛔ মজুদ: মূল তালিকা শুরুর ঠিক পরে নয়');
            }
            $this->assertSame('reports', end($kinds), "⛔ {$host}: রিপোর্ট সবার শেষে নয়");
        }

        // ⓘ যে সারিগুলো জায়গা বদলেছে, সেগুলো নিজের নতুন দলে
        $kindOf = fn (string $host, string $key): ?string => MenuLook::data()['modules'][$host][$key][0] ?? null;
        $this->assertSame('direct', $kindOf('sales', 'sales::menu.pos'), '⛔ কাউন্টার সরাসরি বিক্রয়ের পাশে নয়');
        $this->assertSame('credit', $kindOf('sales', 'sales::menu.deposit_match'), '⛔ জমা মেলানো এখনো লক্ষ্যের দলে');
        $this->assertSame('reports', $kindOf('customer', 'customer::menu.due_list'), '⛔ গ্রাহকের নিজের মেনুতে বকেয়া তালিকা রিপোর্টে নয়');
        $this->assertSame('reports', $kindOf('supplier', 'supplier::menu.payable_list'), '⛔ সরবরাহকারীর নিজের মেনুতে প্রদেয় তালিকা রিপোর্টে নয়');
        $this->assertSame('payable', $kindOf('purchase', 'purchase::due.title'), '⛔ পরিশোধের সূচি দেনার দলে নয়');
        $this->assertSame('reports', $kindOf('inventory', 'inventory::menu.stock_age'), '⛔ মজুদের দুইটা রিপোর্টের দল');
        $this->assertSame('inspect', $kindOf('inventory', 'inventory::menu.adjust'), '⛔ গণনা ও সমন্বয় গণনার দলে নয়');

        // ⓘ বাকি মডিউলও একই নিয়মে (মালিক, ২৭ নভেম্বর ২০২৬: "অন্যান্য মডিউলগুলোও দেখো")
        $this->assertSame(['start', 'staff', 'people', 'payroll', 'reports'], MenuLook::data()['order']['hr'], '⛔ HR: হাজিরা আর ছুটির পরে বেতন নয়');
        $this->assertSame('people', $kindOf('hr', 'hr::menu.holidays'), '⛔ ছুটির দিন এখনো বেতনের দলে');
        $this->assertSame('payroll', $kindOf('hr', 'hr::menu.payroll'), '⛔ বেতনের রান নিজের দলে নয়');
        $this->assertSame(['start', 'docs', 'approve', 'keep', 'reports', 'setup'], MenuLook::data()['order']['documents'], '⛔ ডকুমেন্টে অনুমোদন আর্কাইভের আগে নয়');
        $this->assertSame('docs', $kindOf('documents', 'documents::menu.search'), '⛔ উন্নত খোঁজ এখনো আর্কাইভের দলে');
        $this->assertSame(['start', 'inbox', 'reports', 'setup'], MenuLook::data()['order']['approval'], '⛔ অনুমোদনে সেটিংস শেষে নয়');
        foreach (['governance', 'system_admin'] as $host) {
            $this->assertSame('audit', $kindOf($host, 'governance::menu.export_log'), "⛔ {$host}: রপ্তানির খাতা লগের দলে নয়");
            $this->assertSame('audit', $kindOf($host, 'governance::menu.login_history'), "⛔ {$host}: ঢোকার খাতা লগের দলে নয়");
        }
        $this->assertSame('org', MenuLook::data()['order']['master_data'][1], '⛔ মাস্টার ডেটায় প্রতিষ্ঠানের কাঠামো প্রথমে নয়');
        $this->assertSame('money', $kindOf('master_data', 'master_data::menu.payment_terms'), '⛔ পরিশোধের শর্ত টাকার দলে নয়');
        $this->assertSame('start', $kindOf('executive', 'executive::menu.alerts'), '⛔ মালিকের ঘরে সতর্কতা শুরুতে নয়');
        $this->assertSame('reports', $kindOf('notification', 'notification::report.menu.user-wise'), '⛔ নোটিশের রিপোর্ট এখনো সেটআপের দলে');
    }

    /**
     * ⭐ সিস্টেম ও প্রশাসন (মালিক, ২৩ নভেম্বর ২০২৬) — আশ্রয়দাতার বাঁয়ের মেনু ভাগে ভাগে (`panel_sections`), তাই অতিথিরা নিজের নিজের
     *   ভাগে, আশ্রয়দাতার সাতটা ভাগের পরে: নিয়ন্ত্রণ ও নিরীক্ষা, তারপর ব্যাকআপ। প্রতিটা ভাগের মাথায় নাম, কাঁচা চাবি নয়; দুইটা
     *   "ড্যাশবোর্ড" সারি একই নামে নয়।
     */
    public function test_system_and_administration_keeps_each_guest_in_its_own_part_after_the_hosts(): void
    {
        $this->owner->forceFill(['ui' => 'rose'])->save();
        $entry = $this->entry($this->menu(), 'system_admin');

        $this->assertSame(['home', 'people', 'org', 'modules', 'control', 'comms', 'data', 'governance', 'backup'], $entry['panel_sections'],
            '⛔ সিস্টেম ও প্রশাসনের ভাগ: আশ্রয়দাতার সাতটা, তারপর নিরীক্ষা, তারপর ব্যাকআপ');

        foreach (collect($entry['groups'])->flatten(1) as $row) {
            if ($row['module'] !== 'system_admin') {
                $this->assertSame($row['module'], $row['section'], "⛔ {$row['key']}: অতিথির সারি নিজের ভাগে নেই");
            }
        }

        foreach (['governance', 'backup'] as $guest) {
            $this->assertNotSame('system_admin::menu.section_'.$guest, __('system_admin::menu.section_'.$guest), "⛔ {$guest}-এর ভাগের নাম অনুবাদে নেই");
        }

        $dashboards = collect($entry['groups'])->flatten(1)->where('route', 'module.dashboard')->pluck('label')->all();
        $this->assertSame(count($dashboards), count(array_unique($dashboards)), '⛔ দুইটা ড্যাশবোর্ড সারি একই নামে');

        $html = (string) $this->actingAs($this->owner->fresh())->get(route('governance.audit.index'))->assertOk()->getContent();
        foreach (['governance', 'backup'] as $guest) {
            $this->assertStringContainsString('data-panel-section="'.$guest.'"', $html, "⛔ বাঁয়ের মেনুতে {$guest}-এর ভাগের মাথা নেই");
        }
    }

    /**
     * ⭐ যোগাযোগ = বিজ্ঞপ্তি + বার্তা ও কল (মালিক, ২৩ নভেম্বর ২০২৬; Odoo Discuss) — বার্তার একটাই সারি, মেসেঞ্জারের পুরনো পাতা আর
     *   উপরের বারের চ্যাট চিহ্নের একই চাবি; সবার আগে নিজের দলে, তারপর বিজ্ঞপ্তির তিন ভাগ। SAP আর Dynamic-এ সারিটা নেই।
     */
    public function test_communication_is_notifications_with_messages_and_calls_first(): void
    {
        $this->owner->forceFill(['ui' => 'rose'])->save();
        // ⓘ ২৭ নভেম্বর ২০২৬ (মালিক): নোটিশের রিপোর্টগুলো সেটআপ থেকে আলাদা হয়ে শেষে — মেনুর ক্রম আন্তর্জাতিক নিয়মে
        $order = ['chat', 'start', 'my_notices', 'party_msg', 'setup_watch', 'reports'];
        $this->assertSame($order, MenuLook::data()['order']['notification']);

        $entry = $this->entry($this->menu(), 'notification');
        $this->assertSame('যোগাযোগ', $entry['label'], '⛔ বার্তা ভিতরে বসেছে, তবু নাম "যোগাযোগ" নয়');
        $this->assertContains('messaging', $entry['codes']);
        $this->assertNotContains('messaging', array_column($this->menu(), 'code'), '⛔ বার্তা এখনো আলাদা মডিউল');

        $chat = collect($entry['groups'])->flatten(1)->where('module', 'messaging')->values();
        $this->assertCount(1, $chat, '⛔ বার্তার সারি একটাই হওয়ার কথা');
        $this->assertSame(route('messaging.index'), $chat[0]['url'], '⛔ সারিটা মেসেঞ্জারের পাতা খোলে না');
        $declared = collect(app(ModuleRegistry::class)->get('messaging')->menu)->flatten(1)->first();
        $this->assertSame('messaging.use', $declared['permission'], '⛔ উপরের বারের চ্যাট চিহ্নের চাবি নয়');

        $rows = MenuLook::arrange('notification', collect($entry['groups'])->flatten(1)->values()->all());
        $this->assertSame('messaging::menu.chat', $rows[0]['key'], '⛔ বার্তা ও কল যোগাযোগের প্রথম সারি নয়');
        $kinds = [];
        foreach (MenuLook::forRows('notification', $rows) as $i => $look) {
            // ⭐ এক সারির ভাগ মাথা ছাড়া (মালিক, ২০ ডিসেম্বর ২০২৬; যেমন একটাই "বার্তা ও কল") — ভাগটা তবু নিজের জায়গায় গোনা
            $kind = $look['kind'] ?? $this->soleRowGroup('notification', $rows, $i);
            $this->assertNotNull($kind, '⛔ যোগাযোগের একটা সারি কোনো ভাগে নেই');
            if ($look['starts'] || $look['kind'] === null) {
                $kinds[] = $kind;
            }
        }
        $this->assertSame($order, $kinds, '⛔ ভাগগুলো মালিকের ক্রমে নয়, বা একটা ভাগ দুইবার');

        // ⓘ মেসেঞ্জারের সুইচ বন্ধ — সারি নেই, নাম আগের "বিজ্ঞপ্তি"
        $settings = app(SettingsService::class);
        $settings->set('messaging.enabled', false);
        $settings->flush();
        $off = $this->entry($this->menu(), 'notification');
        $this->assertSame([], collect($off['groups'])->flatten(1)->where('module', 'messaging')->all(), '⛔ বন্ধ মেসেঞ্জারের সারি এখনো দেখা যায়');
        $this->assertNotSame('যোগাযোগ', $off['label']);
        $settings->set('messaging.enabled', true);
        $settings->flush();

        // ⛔ SAP আর Dynamic — সারি নেই, নাম আগের
        foreach (['tiles', 'dynamic'] as $look) {
            $this->owner->forceFill(['ui' => $look])->save();
            $menu = $this->menu();
            $this->assertNotContains('messaging', array_merge(...array_map(fn (array $m) => $m['codes'], $menu)), "⛔ {$look}: বার্তার সারি এসেছে");
            $this->assertNotSame('যোগাযোগ', $this->entry($menu, 'notification')['label'], "⛔ {$look}: বিজ্ঞপ্তির নাম বদলেছে");
        }
    }

    /**
     * ⛔ মালিক, ২০ নভেম্বর ২০২৬: "সাপ এবং ডাইনামিকের রূপ 100% মানে 100% অরিজিনাল" — ওই দুই রূপে মডিউলগুলো আগের মতো আলাদা,
     *   নাম আগের, অর্থের ড্যাশবোর্ড-সারির নাম আগের, রঙের তালিকা এক করার আগেরটা, ট্যাব নেই। ফোন তবু এক করা।
     */
    public function test_sap_and_dynamic_keep_the_modules_apart_as_before(): void
    {
        foreach (['tiles', 'dynamic'] as $look) {
            $this->owner->forceFill(['ui' => $look])->save();
            $this->actingAs($this->owner->fresh());
            $menu = $this->menu();
            $codes = array_column($menu, 'code');

            foreach (self::FAMILIES as $host => $family) {
                foreach ($family['guests'] as $guest) {
                    $this->assertContains($guest, $codes, "⛔ {$look}: {$guest} নিজের মডিউল নয় — এক করা মেনু এই রূপে ঢুকেছে");
                }
                $this->assertSame([], $this->entry($menu, $host)['members'], "⛔ {$look}: {$host}-এ ড্যাশবোর্ডের ট্যাব");
            }

            $this->assertNotSame('হিসাব ও অর্থ', $this->entry($menu, 'accounts')['label'], "⛔ {$look}: হিসাবের নাম বদলেছে");
            $this->assertSame(__('finance::dashboard.title'), collect($this->entry($menu, 'finance')['groups']['dashboard'])->first()['label'], "⛔ {$look}: অর্থের ড্যাশবোর্ড-সারির নাম বদলেছে");
            $this->assertArrayNotHasKey('order', MenuLook::data(), "⛔ {$look}: এক করা মেনুর রঙের তালিকা পড়ছে");
        }

        $this->assertNotContains('finance', array_column(app(MenuBuilder::class)->forUser($this->owner->fresh(), merged: true), 'code'), '⛔ ফোনের মেনু এক করা নয়');
    }

    public function test_search_finds_a_merged_in_module_by_its_old_name(): void
    {
        $this->owner->forceFill(['ui' => 'rose'])->save();

        // ⓘ গ্রাহক ১৬ ডিসেম্বর ২০২৬ থেকে নিজের টাইলে — এক করা অতিথির উদাহরণ এখন বাকি নিয়ন্ত্রণ
        $body = (string) $this->actingAs($this->owner->fresh())->getJson(route('search', ['q' => 'বাকি নিয়ন্ত্রণ']))->assertOk()->getContent();
        $this->assertStringContainsString('বিক্রয় › বাকি নিয়ন্ত্রণ', json_encode(json_decode($body, true), JSON_UNESCAPED_UNICODE),
            '⛔ "বাকি নিয়ন্ত্রণ" লিখে মডিউলটা পাওয়া গেল না — এক করার পর নিজের টাইল নেই, খোঁজার ঘরও ভুলে গেল');

        $body = (string) $this->actingAs($this->owner->fresh())->getJson(route('search', ['q' => 'ব্যাকআপ']))->assertOk()->getContent();
        $this->assertStringContainsString('সিস্টেম ও প্রশাসন › ব্যাকআপ ও পুনরুদ্ধার', json_encode(json_decode($body, true), JSON_UNESCAPED_UNICODE),
            '⛔ "ব্যাকআপ" লিখে মডিউলটা পাওয়া গেল না');
    }

    /** @return list<array<string, mixed>> */
    private function menu(): array
    {
        return app(MenuBuilder::class)->forUser($this->owner->fresh());
    }

    /**
     * @param  list<array<string, mixed>>  $menu
     * @return array<string, mixed>
     */
    /** ⓘ ঠিকানা থেকে `_via` বাদ — কোন টাইল থেকে এলেন, পাতা একই ([[MenuBuilder::keepTheHost()]]) */
    private function withoutVia(string $url): string
    {
        $url = (string) preg_replace('/([?&])_via=[a-z_]+(&|$)/', '$1', $url);

        return rtrim($url, '?&');
    }

    private function entry(array $menu, string $code): array
    {
        $entry = collect($menu)->firstWhere('code', $code);
        $this->assertNotNull($entry, "⛔ মেনুতে {$code} নেই");

        return $entry;
    }

    /** @return list<array<string, mixed>> */
    private function phoneMenu(string $token): array
    {
        $this->app['auth']->forgetGuards();

        return (array) $this->withToken($token)->getJson('/api/v1/me')->assertOk()->json('menu');
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    /**
     * ⭐ মালিকের ২০ ডিসেম্বরের নিয়ম — "এক সারির দল মাথা ছাড়া" ([[MenuLook::forRows()]] তখন kind null দেয়)। সারিটা তবু দল-হারা নয়:
     *   ক্যাটালগে তার দল আছে, আর এই মেনুতে সেই দলে সে একাই। তখন দলের নাম; নাহলে null (সত্যিই কোনো দলে নেই, বা খোলা 'direct')।
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function soleRowGroup(string $module, array $rows, int $i): ?string
    {
        $catalog = MenuLook::data()['modules'][$module] ?? [];
        $kind = $catalog[(string) ($rows[$i]['key'] ?? '')][0] ?? null;
        // ⓘ 'direct' দল-ছাড়া খোলা সারি — কেবল যে মডিউলের ক্রমে 'direct' নামে দল নেই (বিক্রয়ে ওটা "সরাসরি বিক্রয়" দল)
        if ($kind === null || ($kind === 'direct' && ! in_array('direct', MenuLook::data()['order'][$module] ?? [], true))) {
            return null;
        }
        $same = count(array_filter($rows, fn (array $r): bool => ($catalog[(string) ($r['key'] ?? '')][0] ?? null) === $kind));

        return $same === 1 ? $kind : null;
    }
}
