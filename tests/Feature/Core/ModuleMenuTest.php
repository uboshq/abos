<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\SettingsService;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * মেনুতে ঘোষিত প্রতিটা সারি সত্যিই কোথাও নিয়ে যায় কি না।
 *
 * এই পরীক্ষাটা একটা আসল ভুল থেকে এসেছে: Customer মডিউল পাঁচটা স্ক্রিন
 * ঘোষণা করেছিল যার একটাও লেখা হয়নি। MenuBuilder অনুপস্থিত রুটে url null
 * বসায়, তাই কিছুই ভাঙত না — মেনুতে শুধু পাঁচটা সারি থাকত যেগুলোয় ক্লিক
 * করলে কিছু হয় না।
 *
 * "সব মডিউলের উপর" চালানো হয়, নাম ধরে নয় — নতুন মডিউল যোগ হলে এই
 * ফাইলটা ছুঁতে হবে না (সেকশন ১৯.৭)।
 */
class ModuleMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_live_menu_item_leads_somewhere(): void
    {
        $missing = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->menu as $group => $items) {
                foreach ($items as $item) {
                    if (($item['planned'] ?? false) === false && ! Route::has($item['route'])) {
                        $missing[] = "{$module->code}: {$group} → {$item['route']}";
                    }
                }
            }
        }

        $this->assertSame([], $missing, implode("\n", array_merge(
            ['মেনুতে আছে কিন্তু রুট নেই — ক্লিক করলে কিছু হবে না:'],
            $missing,
            ["স্ক্রিনটা তৈরি করুন, নয়তো module.php-তে 'planned' => true বসান।"],
        )));
    }

    /**
     * সারিটা কেবল কোথাও নয়, **খোলে** এমন জায়গায় নিয়ে যায়।
     *
     * ── কেন উপরেরটা যথেষ্ট ছিল না ───────────────────────────────────
     * উপরের পরীক্ষাটা দেখে রুটের **নাম** নিবন্ধিত কি না। কিন্তু ন-টা
     * হিসাবের রিপোর্ট একই রুট ভাগ করে (`accounts.report.show`), আর
     * তফাত কেবল `slug` প্যারামিটারে। কন্ট্রোলারের তালিকায় ওই slug না
     * থাকলে পাতাটা ৪০৪ দেয় — অথচ রুটের নাম আছে বলে পুরনো পরীক্ষা
     * সবুজ থাকত।
     *
     * ঠিক এটাই ঘটেছিল "আদায়ের তালিকা"-য়: রিপোর্ট লেখা, ইঞ্জিনে
     * নিবন্ধিত, মেনুতে সারি — কিন্তু ঠিকানা থেকে ওই রিপোর্টে পৌঁছানোর
     * সেতুটা কেউ বসায়নি। HP-র পরীক্ষক ২২টা মেনু একে একে খুলে ধরেন
     * (১৪ আগস্ট); ততদিন কেউ জানত না।
     *
     * এখানে প্রতিটা সারি সত্যিই খোলা হয়। ৪০৩ চলে — ওটা অনুমতির কথা
     * বলে, আর ওই ব্যবহারকারীর অনুমতি নেই মানে পর্দাটা নেই তা নয়।
     */
    public function test_every_menu_row_actually_opens(): void
    {
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        /*
         * সব অনুমতিওয়ালা ব্যবহারকারী।
         *
         * কম অনুমতিতে চালালে সারিগুলো ৪০৩ দিত আর পরীক্ষাটা কিছুই
         * প্রমাণ করত না — ভাঙা পাতা আর অনুমতি-নেই পাতা দেখতে এক।
         */
        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }
        }

        $user = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $user->givePermissionTo(Permission::all());

        $broken = [];

        /*
         * ঘোষণা নয়, **তৈরি মেনু** ধরে হাঁটা।
         *
         * ── কেন ─────────────────────────────────────────────────────
         * `module.php`-এর কাঁচা তালিকায় এমন সারিও আছে যেগুলো Control
         * Panel-এ বন্ধ (কাউন্টার, বহুমুদ্রা, বহর, মেয়াদের রিপোর্ট)।
         * বন্ধ পর্দা ৪০৪ দেয় — আর সেটাই ঠিক, `RefuseSwitchedOffScreens`
         * ঠিক ওই কাজটাই করে। কাঁচা তালিকা ধরে চললে পরীক্ষাটা নিজের
         * ব্যবস্থার সঠিক আচরণকেই ভাঙা বলত।
         *
         * `MenuBuilder` ইতিমধ্যেই অনুমতি, planned ও সুইচ তিনটাই মেনে
         * তালিকা বানায় — অর্থাৎ ব্যবহারকারী যা সত্যিই দেখেন। প্রশ্নটাও
         * ঠিক সেটাই: **যা দেখা যাচ্ছে, তাতে ক্লিক করলে কি কিছু খোলে?**
         */
        foreach (app(MenuBuilder::class)->forUser($user->fresh()) as $module) {
            foreach ($module['groups'] as $group => $rows) {
                foreach ($rows as $row) {
                    if ($row['url'] === null) {
                        continue;
                    }

                    // কেবল GET — POST সারি ঠিকানা নয়, কাজ
                    if (! in_array('GET', Route::getRoutes()->getByName($row['route'])->methods(), true)) {
                        continue;
                    }

                    $status = $this->actingAs($user)->get($row['url'])->getStatusCode();

                    if ($status >= 400) {
                        $broken[] = "{$module['code']}: {$group} → {$row['url']} = {$status}";
                    }
                }
            }
        }

        $this->assertSame([], $broken, implode("\n", array_merge(
            ['মেনুতে দেখা যাচ্ছে, ক্লিক করলে ভাঙে:'],
            $broken,
        )));
    }

    /**
     * পতাকাটা যেন তুলে ফেলতে ভুল না হয়।
     *
     * স্ক্রিন তৈরি হয়ে গেছে অথচ planned => true থেকে গেছে — তাহলে কাজটা
     * শেষ, কিন্তু মেনুতে কোথাও দেখা যাবে না। এই পরীক্ষাটা না থাকলে সেই
     * ভুলটা কেউ কখনো ধরত না, কারণ ভাঙা কিছুই দেখা যেত না।
     */
    public function test_nothing_is_still_marked_planned_once_its_screen_exists(): void
    {
        $stale = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->menu as $group => $items) {
                foreach ($items as $item) {
                    if (($item['planned'] ?? false) === true && Route::has($item['route'])) {
                        $stale[] = "{$module->code}: {$group} → {$item['route']}";
                    }
                }
            }
        }

        $this->assertSame([], $stale, implode("\n", array_merge(
            ['স্ক্রিনটা তৈরি হয়ে গেছে, কিন্তু মেনুতে এখনো লুকানো:'],
            $stale,
            ["module.php থেকে 'planned' => true সরান।"],
        )));
    }

    /**
     * পরিকল্পিত সারি দেখা যায়, কিন্তু **কোথাও নিয়ে যায় না**।
     *
     * ── নিয়মটা ৩ সেপ্টেম্বর ২০২৬-এ উল্টেছে ───────────────────────────
     * আগে এই পরীক্ষা দাবি করত planned সারি মেনুতে **আসেই না**। মালিক
     * রেস্টুরেন্ট মডিউলের জন্য উল্টোটা চেয়েছেন: *"eigulo shudu fontend
     * menute rako Coming soon diye"* — সারিগুলো দেখানোই উদ্দেশ্য, কী কী
     * আসছে তা জানানোর জন্য।
     *
     * ── কিন্তু যেটা পাহারা দেওয়া দরকার ছিল, সেটা এখনো দেওয়া হচ্ছে ───
     * আসল বিপদ কখনোই "সারিটা দেখা যাচ্ছে" ছিল না — বিপদ ছিল **ক্লিক
     * করলে কী হয়**। রুটটা নেই, তাই `route()` ডাকলে ব্যতিক্রম, আর
     * `href=""` বসলে পাতাটা নিজেকেই আবার খুলত।
     *
     * তাই দাবিটা এখন দুইটা: planned সারির `url` **সবসময় `null`**, আর
     * যে সারির `url` আছে তার রুটও সত্যিই আছে। প্রথমটা না থাকলে একটা
     * মরা লিংক মেনুতে বসত; দ্বিতীয়টা না থাকলে পতাকা নামাতে ভুলে গেলে
     * ধরা পড়ত না।
     */
    public function test_planned_items_are_shown_but_never_lead_anywhere(): void
    {
        $planned = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->menu as $items) {
                foreach ($items as $item) {
                    if ($item['planned'] ?? false) {
                        $planned[] = $item['route'];
                    }
                }
            }
        }

        /*
         * ── তালিকাটা সত্যিই ভরেছে তো ─────────────────────────────────
         * নিচের দাবিগুলো `$planned` খালি হলে **আপনাআপনি সত্য** —
         * খালি তালিকার সব সারিই শর্ত মানে, আর `array_diff` খালি ফেরে।
         * অর্থাৎ চাবিটার নাম একদিন বদলালে বা module.php-র গঠন বদলালে
         * পরীক্ষাটা নীরবে অর্থহীন হয়ে সবুজ থাকত।
         *
         * ⚠️ এই রিপোতে ঠিক এই আকারের ভুল আগে তিনবার ধরা পড়েছে — একটা
         * ছাড় যা অরক্ষিত রুট দেখেও ছেড়ে দিত, একটা পাহারা যা ৪% ফাইল
         * দেখত, আর একটা গণনা যা "নেই" আর "দেখা যাচ্ছে না" মেলাত।
         * তিনটাই সবুজ ছিল আর কিছুই দেখত না।
         */
        /*
         * ⭐ ১৮ ডিসেম্বর ২০২৬ (Mac রান fc20) — রেস্টুরেন্টের ধাপ ৪-এ (902298df8) শেষ পরিকল্পিত সারিটাও পর্দা হয়ে গেল, তাই
         *   module.php-তে আর একটাও নেই। ⓘ পাহারাটা তবু দরকার (CO): কাল কেউ "শীঘ্রই" সারি বসালে সে যেন দেখা যায় আর কোথাও না
         *   নিয়ে যায়। তাই আসল কোনো না থাকলে এই পরীক্ষা নিজেই একটা নমুনা পরিকল্পিত সারি বিক্রয়ের মেনুতে বসায় — কেবল এই
         *   প্রক্রিয়ার রেজিস্ট্রিতে, কোনো ফাইলে নয় — আর নিচের দাবিগুলো সেটাকেই মাপে।
         */
        if ($planned === []) {
            $planned[] = $this->plantAPlannedRow();
        }

        $this->assertNotEmpty($planned,
            "module.php-তে একটাও 'planned' => true সারি পাওয়া যায়নি। "
            .'সত্যিই সব স্ক্রিন তৈরি হয়ে থাকলে এই পরীক্ষাটাই আর দরকার নেই; '
            .'নাহলে চাবিটা পড়া বন্ধ হয়ে গেছে, আর নিচের দাবিগুলো এখন ফাঁকা।');

        // সব অনুমতিওয়ালা ব্যবহারকারী — কিছু লুকানো থাকলে সেটা যেন
        // অনুমতির অভাবে না হয়, তাহলে পরীক্ষাটা কিছুই প্রমাণ করত না
        /*
         * ⓘ এই টেস্টটা কোনো সিডার চালায় না — সে কেবল `module.php`-র
         * ঘোষণাগুলো পড়ে। ⚠️ তাই কোম্পানিটা এখানেই বানাতে হয়।
         *
         * ⛔ কেন লাগে: teams-এর পর অনুমতি বসে `company_id` সহ, আর
         * "কোনো কোম্পানির নয়" এমন ব্যবহারকারীকে আর অনুমতি দেওয়া যায় না।
         */
        $company = Company::query()->firstOr(fn () => Company::create([
            'code' => 'MENU',
            'name_en' => 'Menu Probe',
            'currency' => 'BDT',
            'locale' => 'bn',
        ]));

        $user = User::factory()->create();
        $user->companies()->attach($company->id, ['is_active' => true]);

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }
        }

        /*
         * ── ⚠️ অনুমতিটা এখন একটা কোম্পানির ভেতরে, ৭ সেপ্টেম্বর ২০২৬ ────────
         *
         * ⓘ আগে ব্যবহারকারীটা **কোনো কোম্পানিরই ছিল না** — শুধু "সব
         * অনুমতি আছে" দেখানোর একটা পুতুল। ⛔ teams-এর পর সেটা আর সম্ভব
         * নয়: `model_has_permissions`-এ `company_id` লাগে।
         *
         * ⭐ আর বদলটা দাবিটাকে **আরও সত্যি** করেছে: মেনু তো কোনো
         * কোম্পানিতে দাঁড়িয়েই দেখা হয়, শূন্যে নয়।
         */
        CompanyContext::forCompany($company->id, fn () => $user->givePermissionTo(Permission::all()));

        /*
         * ⚠️ মেনুটাও **ওই কোম্পানির ভেতরেই** বানাতে হয়।
         *
         * ⓘ `MenuBuilder` প্রতিটা সারিতে `$user->can()` দেখে, আর teams-এর
         * পর সেই প্রশ্নের উত্তর চলতি টিমের উপর নির্ভর করে। ⛔ প্রসঙ্গের
         * বাইরে বানালে `can()` সবসময় "না" বলত, আর অনুমতি-নির্ভর প্রতিটা
         * সারি নীরবে বাদ পড়ত — মেনুটা খালি দেখাত।
         *
         * ⭐ আর এটাই সত্যিকারের অবস্থা: মানুষ মেনু দেখেন একটা কোম্পানিতে
         * দাঁড়িয়ে, শূন্যে নয়।
         */
        /*
         * ⭐ প্রতিটা মডিউলের সুইচ খোলা হয় — ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ পাহারাটা তিন দিন লাল ছিল, আর কেউ টের পায়নি ──────
         * ২২ সেপ্টেম্বরে (`3ad894e2`) রেস্টুরেন্ট মডিউলটা ইচ্ছাকৃতভাবে
         * বন্ধ হয়েছে — `restaurant.enabled`, default `false`, কারণ কেউ এখনো
         * রান্নাঘর চালায় না। ⓘ বন্ধ মডিউলের সারি মেনুতে আসে না, আর
         * এই পাহারার পরিকল্পিত সারিগুলো সবই রেস্টুরেন্টের।
         *
         * ── ⚠️ কেন সুইচ খোলা, আশার তালিকা ছাঁটা নয় ────────────
         * ⓘ তালিকা ছাঁটলে দাবিটা আজকের **সুইচের অবস্থা** মাপত —
         * যা ব্যবসার সিদ্ধান্ত, ঘোষণার সত্যতা নয়। ⛔ আর কালকে আরেকটা
         * মডিউল বন্ধ হলে পাহারাটা আবার লাল হত, আর কেউ আবার ছাঁটত।
         *
         * ⭐ সুইচ খুললে দাবিটা যা বলে ঠিক তাই মাপে।
         */
        CompanyContext::forCompany($company->id, function (): void {
            $switches = app(SettingsService::class);

            // ⓘ a module with no menu row (the messenger, 21 Nov 2026) has no switch — nothing to turn on
            $declared = $switches->definitions();
            foreach (app(ModuleRegistry::class)->all() as $one) {
                if (isset($declared[$one->code.'.enabled'])) {
                    $switches->set($one->code.'.enabled', true);
                }
            }

            $switches->flush();
        });

        $rendered = CompanyContext::forCompany(
            $company->id,
            fn () => collect(app(MenuBuilder::class)->forUser($user->fresh()))
                ->flatMap(fn (array $module) => collect($module['groups'])->flatten(1)),
        );

        /*
         * ── প্রথম দাবি: planned সারি কোথাও নিয়ে যায় না ──────────────
         * এটাই আসল পাহারা। `url` থেকে গেলে মেনুতে একটা মরা লিংক বসত,
         * আর সেটা "শীঘ্রই" লেখা থাকা সত্ত্বেও ক্লিক করা যেত।
         */
        $clickable = $rendered
            ->filter(fn (array $row) => in_array($row['route'], $planned, true))
            ->filter(fn (array $row) => $row['url'] !== null)
            ->pluck('route')
            ->values()
            ->all();

        $this->assertSame([], $clickable, implode("\n", array_merge(
            ['এই সারিগুলো এখনো তৈরি হয়নি, তবু ক্লিক করা যায়:'],
            $clickable,
        )));

        /*
         * ── দ্বিতীয় দাবি: দেখানোই যদি হয়, তবে সারিটা দেখা যাক ───────
         * উপরের দাবিটা একা রাখলে "সব সারি বাদ দাও" লিখেও পাস করানো
         * যেত — আর তখন মালিকের চাওয়া জিনিসটাই আবার হারাত।
         */
        $shown = $rendered->pluck('route')->all();

        $this->assertSame(
            [], array_values(array_diff($planned, $shown)),
            'পরিকল্পিত সারিগুলো মেনুতে দেখা যাওয়ার কথা ("শীঘ্রই" লেখা নিয়ে), কিন্তু যায়নি।',
        );

        // আর যে সারিতে ঠিকানা আছে, তার রুটও সত্যিই আছে
        foreach ($rendered as $row) {
            if ($row['url'] !== null) {
                $this->assertTrue(Route::has($row['route']), "মেনুতে {$row['route']} আছে অথচ রুট নেই।");
            }
        }
    }

    /** লেবেলগুলো দুই ভাষাতেই অনুবাদ আছে কি না — নিয়ম ৯। */
    public function test_every_menu_label_is_translated_in_both_languages(): void
    {
        $missing = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->menu as $items) {
                foreach ($items as $item) {
                    foreach (['bn', 'en'] as $locale) {
                        if (! Lang::has($item['label'], $locale)) {
                            $missing[] = "{$module->code}: {$item['label']} ({$locale})";
                        }
                    }
                }
            }
        }

        $this->assertSame([], $missing, "অনুবাদ নেই:\n".implode("\n", $missing));
    }

    /**
     * ⓘ বিক্রয়ের module.php আবার পড়ে প্রথম দলে একটা `planned` সারি যোগ করে সংজ্ঞাটা নতুন করে বানায়, আর রেজিস্ট্রির ভিতরের
     *   তালিকায় বসায় (একই অবজেক্ট — MenuBuilder সেটাই পড়ে)। রুটটা ইচ্ছা করে নেই: পরিকল্পিত সারির রুট থাকে না।
     */
    private function plantAPlannedRow(): string
    {
        $registry = app(ModuleRegistry::class);
        $sales = $registry->get('sales');
        $this->assertNotNull($sales, 'বিক্রয় মডিউল নেই — নমুনা সারি বসানো গেল না।');

        $raw = require $sales->path;
        // ⓘ ড্যাশবোর্ডের দল নয় — সেটা আলাদা করে আঁকা হয়
        $group = collect(array_keys($raw['menu']))->first(fn ($name) => $name !== 'dashboard');
        $route = 'sales.planned_probe';
        $raw['menu'][$group][] = [
            'label' => 'sales::menu.planned_probe', 'icon' => 'list', 'route' => $route,
            'permission' => (string) ($raw['menu'][$group][0]['permission'] ?? 'sales.view'), 'planned' => true,
        ];

        $modules = $registry->all();
        $modules['sales'] = \App\Core\Module\ModuleDefinition::fromArray($raw, $sales->path, $sales->namespace);

        $property = new \ReflectionProperty(ModuleRegistry::class, 'modules');
        $property->setValue($registry, $modules);
        app()->forgetInstance(MenuBuilder::class);

        $this->assertFalse(Route::has($route), 'নমুনা সারির রুট সত্যিই আছে — তাহলে সেটা পরিকল্পিত নয়।');

        return $route;
    }
}
