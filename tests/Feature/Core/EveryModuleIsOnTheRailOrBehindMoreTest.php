<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বাঁ মডিউল-রেল — প্রতিটা মডিউল হয় রেলে, নয় "⋯ আরও"-তে; পিন আর নিজের ক্রম নিজের সারিতে (মালিক, ২৪ অক্টোবর ২০২৬:
 * "বাঁ মডিউল বারে ১০০% জুমে সব মডিউলের আইকন আসে না")।
 *
 * রেল নিজে মাপে ([[rail-fit.js]], vitest-এ দাবি; আসল ব্রাউজারে ১৩৬৬×৭৬৮-এ ১১ + ৮)। এখানে সার্ভারের দিক: পাতায় রেল ঠিক মেনুর
 * মডিউলগুলো আঁকে (চাবিহীন একটাও নয়) আর "আরও"-র ঘর থাকে; শুরুর ক্রম খোলা পাতার অনুপাতে (মালিকের আগের মতোই); নিজের সাজ রাখা
 * যায়, তাতে অন্যের মডিউল ঢোকে না, নিরীক্ষায় যায় না, আর "আগের মতো করুন" মুছে দেয়; উপরের খোঁজায় মডিউলের নাম।
 */
class EveryModuleIsOnTheRailOrBehindMoreTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        // ⓘ মডিউল-বার আর রেল ABOS Blue-র খোলসের দাবি — নতুন ডিফল্ট "ABOS"-এ ওগুলো নেই (১৯ নভেম্বর ২০২৬), তাই এই মানুষ ABOS Blue-তে
        $this->owner->forceFill(['ui' => 'blue'])->save();
        $this->actingAs($this->owner);
    }

    /** @return list<string> রেলের মডিউল কোড, পাতার ক্রমে */
    private function rail(string $html): array
    {
        preg_match_all('/data-rail-module="([a-z_]+)"/', $html, $m);

        return $m[1];
    }

    /** @return list<string> */
    private function menuCodes(User $user): array
    {
        return array_column(app(MenuBuilder::class)->forUser($user), 'code');
    }

    private function person(array $keys): User
    {
        $user = User::factory()->create(['is_active' => true, 'ui' => 'blue', 'current_company_id' => $this->owner->current_company_id]);
        $user->companies()->attach($this->owner->current_company_id, ['is_active' => true]);
        CompanyContext::forCompany((int) $this->owner->current_company_id, fn () => $user->givePermissionTo(
            array_map(fn (string $k) => \Spatie\Permission\Models\Permission::findOrCreate($k, 'web'), $keys)));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    public function test_the_rail_draws_exactly_the_menus_modules_with_a_place_for_more(): void
    {
        $page = (string) $this->get(route('customer.index'))->assertOk()->getContent();
        $rail = $this->rail($page);

        $this->assertSame($this->menuCodes($this->owner), $rail, '⛔ মালিকের রেল মেনুর মডিউলগুলোই নয়, বা আগের ক্রমে নয় — মালিক সব খোলেন, ক্রম বদলানোর কথা নয়');
        // ⓘ মালিকের একত্র মডিউলে (২০ ও ২৩ নভেম্বর ২০২৬: হিসাব, বিক্রয়, ক্রয়, সিস্টেম ও প্রশাসন, যোগাযোগ) মেনু এখন ঠিক ১২ — তাতেও রেল ভরে
        $this->assertGreaterThanOrEqual(12, count($rail), 'প্রস্তুতিটাই ভুল — এত কম মডিউলে রেল ভরে না');
        // ⭐ "⋯ আরও" উঠে গেল — সব মডিউল রেলেই, চাকায় চলে, প্রতিটার নিচে নাম (মালিক, ৬ নভেম্বর ২০২৬)
        $this->assertStringNotContainsString('data-rail-more-button', $page, '⛔ রেলে এখনো "⋯ আরও" — মালিক সব মডিউল সরাসরি চান');
        $this->assertMatchesRegularExpression('/<nav class="rail-scroll[^"]*overflow-y-auto/', $page, '⛔ রেল চাকায় চলে না — যা ধরে না তা কাটা যেত');
        $this->assertSame(count($rail), substr_count($page, 'data-rail-label'), '⛔ রেলের প্রতিটা আইকনের নিচে নাম নেই');
        $this->assertStringContainsString('data-rail-arrange', $page, '⛔ "আরও" উঠে যাওয়ায় রেল সাজানোর দরজাও হারাল');
        $this->assertMatchesRegularExpression('/data-rail-sep=/', $page, '⛔ আগের দল-ক্রমে দলের রেখা থাকার কথা');
    }

    public function test_a_module_without_a_key_appears_nowhere_and_a_limited_persons_rail_follows_what_they_can_open(): void
    {
        /*
         * ⓘ এমন মানুষ, যার ক্রম অনুপাতে সত্যিই বদলায়: মেনুর শেষের দিকের একটা মডিউলের সব চাবি (অনুপাত ১), আর শুরুর দিকের একটার
         * কেবল একটা চাবি (অনুপাত ১-এর কম)। ⛔ আগে তিনটা হাতে-বাছা চাবি দেওয়া ছিল, তাতে ক্রম বদলাতই না — দাবিটা প্রস্তুতিতেই লাল
         * (a6-one9, ২৫ অক্টোবর ২০২৬)।
         */
        $keysOf = fn (string $code): array => collect(app(\App\Core\Module\ModuleRegistry::class)->get($code)?->menu ?? [])->flatten(1)
            ->reject(fn ($i) => ! is_array($i) || (bool) ($i['planned'] ?? false))->pluck('permission')->filter()->unique()->values()->all();
        $codes = $this->menuCodes($this->owner);
        $late = collect($codes)->reverse()->first(fn (string $c) => count($keysOf($c)) >= 2);
        $early = collect($codes)->first(fn (string $c) => $c !== $late && count($keysOf($c)) >= 2);
        $this->assertNotNull($late, 'প্রস্তুতিটাই ভুল — দুই বা বেশি চাবির মডিউল নেই');
        $this->assertNotNull($early, 'প্রস্তুতিটাই ভুল — দুই বা বেশি চাবির দ্বিতীয় মডিউল নেই');
        $sr = $this->person([...$keysOf($late), $keysOf($early)[0]]);
        $reachOf = array_column(app(MenuBuilder::class)->forUser($sr), 'reach', 'code');
        // ⓘ চাবিগুলো স্থির (একটার সব, আরেকটার একটা) — তাই এটা প্রস্তুতি নয়, MenuBuilder-এর গোনার দাবি (fe, ২৬ অক্টোবর ২০২৬: a6-এর P04)
        $this->assertGreaterThan($reachOf[$early] ?? 10000, $reachOf[$late] ?? 0,
            "⛔ খোলা পাতার অনুপাত গোনা ভুল — {$late} (সব পাতা খোলা)-এর অনুপাত {$early} (একটা পাতা)-এর চেয়ে বেশি নয়");

        // ⓘ মানুষটির নিজের একটা পাতা — শেষের দিকের মডিউলের প্রথম পাতা; গ্রাহকের তালিকা নয়, ওর চাবি তাঁর নেই (cb-ma-5-এ 403)
        $ownPage = collect(collect(app(MenuBuilder::class)->forUser($sr))->firstWhere('code', $late)['groups'] ?? [])->flatten(1)
            ->firstWhere('url', '!==', null)['url'] ?? null;
        $this->assertNotNull($ownPage, "প্রস্তুতিটাই ভুল — {$late}-এর খোলা যায় এমন পাতা নেই");
        $page = (string) $this->actingAs($sr)->get($ownPage)->assertOk()->getContent();
        $rail = $this->rail($page);
        $mine = $this->menuCodes($sr);

        $this->assertEqualsCanonicalizing($mine, $rail, '⛔ রেলে চাবিহীন মডিউল এল, বা নিজের একটা হারাল');
        /*
         * ⭐ মডিউলের ক্রম আন্তর্জাতিক নিয়মে স্থির — খোলা পাতার অনুপাতে আর ওলট-পালট নয় (মালিক, ১৬ ডিসেম্বর ২০২৬,
         *   b73761e07, [[MenuBuilder::arranged()]])। অনুপাত গোনা থাকে (উপরের দাবি), রেল মেনুর ক্রমেই।
         */
        $this->assertSame($mine, $rail, '⛔ রেল মেনুর ক্রম থেকে সরে গেছে — মালিক ১৬ ডিসেম্বর: ক্রম স্থির, অনুপাতে সাজানো নয়');
        $this->assertGreaterThan(array_search($early, $rail, true), array_search($late, $rail, true),
            "⛔ {$late} {$early}-এর আগে উঠে এল — খোলা পাতার অনুপাতে সাজানো (১৬ ডিসেম্বর থেকে নয়)");
        if (! in_array('accounts', [$late, $early], true)) {
            $this->assertNotContains('accounts', $rail, '⛔ হিসাবের চাবি নেই, তবু রেলে হিসাব');
        }

    }

    public function test_a_person_keeps_their_own_pins_and_order_unaudited_and_reset_brings_the_default_back(): void
    {
        $before = $this->rail((string) $this->get(route('customer.index'))->getContent());
        $last = end($before);
        $sr = $this->person(['customer.view']);
        // ⓘ গোনা দ্বিতীয় মানুষ বানানোর পরে — নতুন মানুষ বানানো নিজেই একটা নিরীক্ষার সারি লেখে (cb-ma-5-এ +১)
        $trails = AuditTrail::query()->where('auditable_type', User::class)->count();
        $saved = $this->actingAs($this->owner)->postJson(route('rail.layout'), ['order' => [$last, 'not_a_module'], 'pinned' => [$last, 'not_a_module']])
            ->assertOk()->json('nav_layout');
        // ⓘ assertEquals, assertSame নয় — MySQL-এর JSON ঘর চাবিগুলো নিজের ক্রমে রাখে ("order" আগে), ক্রমটা কোনো কথা নয় (a6-one9)
        $this->assertEquals(['pinned' => [$last], 'order' => [$last]], $saved, '⛔ রাখা সাজে মেনুর বাইরের কোড ঢুকল, বা নিজেরটা হারাল');

        $page = (string) $this->get(route('customer.index'))->getContent();
        $rail = $this->rail($page);
        $this->assertSame($last, $rail[0] ?? null, '⛔ নিজের ক্রম রাখার পরেও রেলের প্রথম মডিউল সেটা নয়');
        $this->assertMatchesRegularExpression('/data-rail-module="'.$last.'"[^>]*data-pinned="1"/s', $page, '⛔ পিন করা মডিউল পিন চিহ্নিত নয় — জায়গা কম হলে "আরও"-তে সরত');
        $this->assertDoesNotMatchRegularExpression('/data-rail-sep=/', $page, '⛔ নিজের ক্রমে দল মিশে যায়, তবু দলের রেখা আঁকা হলো');
        $this->assertSame($trails, AuditTrail::query()->where('auditable_type', User::class)->count(), '⛔ রেলের নিজের সাজ নিরীক্ষায় গেল — এটা নিজের পছন্দ, ব্যবসার তথ্য নয়');

        // ⓘ অন্যের সারিতে লেখা হয় না — বিক্রয়কর্মী নিজের পাঠালে মালিকেরটা অটুট
        $theirs = $this->actingAs($sr)->postJson(route('rail.layout'), ['order' => ['accounts'], 'pinned' => ['accounts']])->assertOk()->json('nav_layout');
        $this->assertEquals(['pinned' => [], 'order' => []], $theirs, '⛔ চাবিহীন মডিউল (হিসাব) বিক্রয়কর্মীর রাখা সাজে ঢুকল');
        $this->assertSame([$last], $this->owner->fresh()->nav_layout['order'] ?? null, '⛔ একজনের সাজ আরেকজনের সারিতে পড়ল');

        $this->actingAs($this->owner)->postJson(route('rail.layout'), ['reset' => true])->assertOk();
        $this->assertNull($this->owner->fresh()->nav_layout, '⛔ "আগের মতো করুন" নিজের সাজ মোছেনি');
        $this->assertSame($before, $this->rail((string) $this->get(route('customer.index'))->getContent()), '⛔ "আগের মতো করুন"-এর পরে রেল শুরুর ক্রমে ফেরেনি');
    }

    public function test_the_top_search_finds_a_module_by_its_name_and_opens_its_first_page(): void
    {
        $menu = app(MenuBuilder::class)->forUser($this->owner);
        /*
         * ⓘ স্থায়ী সম্পদ এখন "হিসাব ও অর্থ"-এর ভিতরের একটা দল (মালিক, ২০ নভেম্বর ২০২৬: এক করা মডিউল) — তাই মডিউলের নামে খোঁজার
         * সাক্ষী এক করা মডিউলটাই, তার পুরো নামে (নামটা কোনো পাতার নামে নেই, তাই ফলটা কেবল মডিউলের)।
         */
        $module = collect($menu)->firstWhere('code', 'accounts');
        $this->assertNotNull($module, 'প্রস্তুতিটাই ভুল — মালিকের মেনুতে হিসাব ও অর্থ নেই');
        $this->assertSame(__('accounts::menu.merged_title'), (string) $module['label'], '⛔ এক করা মডিউলের নাম "হিসাব ও অর্থ" নয়');
        $first = collect($module['groups'])->flatten(1)->firstWhere('url', '!==', null);

        $hits = $this->getJson(route('search', ['q' => (string) $module['label']]))->assertOk()->json('hits');
        $this->assertContains(['type' => __('core.search.module'), 'no' => '', 'label' => (string) $module['label'], 'url' => (string) $first['url']], $hits,
            '⛔ উপরের খোঁজায় মডিউলের নাম লিখলে মডিউলটা আসে না — "আরও"-তে থাকা মডিউলে পৌঁছানোর সোজা পথ নেই');

        /*
         * ⭐ শব্দের শুরুতে মিল আগে, মাঝখানের মিল পরে (fe, ২৫ অক্টোবর ২০২৬): "স্থায়ী" লিখলে প্রথম ফল শব্দের শুরুতে মেলা ("স্থায়ী সম্পদ")
         * — "অস্থায়ী"-ওয়ালা পাতা (বাকি নিয়ন্ত্রণ · অস্থায়ী সীমা) তার পরে। ⓘ খোঁজার শব্দ স্থায়ী সম্পদ মডিউলের নামের প্রথম শব্দ, পরীক্ষার ভাষা যা-ই হোক।
         */
        /*
         * ⓘ ২৪ ডিসেম্বর ২০২৬: মালিকের মেনু-ছাঁটাই (বাকি নিয়ন্ত্রণ, 5dceca918) "অস্থায়ী সীমা"-কে রিপোর্ট কেন্দ্রে পাঠাল — মেনুতে আর
         *   "স্থায়ী"-র মাঝখানের মিল নেই। ⭐ তাই শব্দটা আগে স্থায়ী সম্পদের নামের প্রথম শব্দ, সেটা না চললে মেনু নিজেই একটা জোড়া দেয়: এক
         *   পাতার নামের একটা শব্দ, যা আরেক পাতার নামে শব্দের মাঝখানে মেলে। ⛔ দাবি একই — শব্দের শুরুর মিল আগে।
         */
        $labels = collect($menu)->flatMap(fn (array $m) => collect($m['groups'] ?? [])->flatten(1))
            ->filter(fn (array $i) => ($i['url'] ?? null) !== null)
            ->map(fn (array $i) => mb_strtolower((string) ($i['label'] ?? '')))->unique()->values();
        $midIn = fn (string $w): bool => $labels->contains(fn (string $l) => preg_match('/\p{L}'.preg_quote($w, '/').'/u', $l) === 1);
        $assetsName = (string) app(\App\Core\Module\ModuleRegistry::class)->get('fixed_assets')?->label();
        $candidates = [mb_strtolower((string) preg_split('/\s+/u', trim($assetsName))[0])];
        foreach ($labels as $label) {
            foreach (preg_split('/[\s·,\-—\/()]+/u', $label) ?: [] as $w) {
                if (mb_strlen($w) >= 3) {
                    $candidates[] = $w;
                }
            }
        }
        $word = collect($candidates)->first(fn (string $w) => $w !== '' && $midIn($w));
        $this->assertNotNull($word, 'প্রস্তুতিটাই ভুল — মেনুতে কোনো শব্দ আরেক পাতার নামের মাঝখানে মেলে না, ক্রমের দাবি অর্থহীন');
        $word = (string) $word;
        $ranked = $this->getJson(route('search', ['q' => $word]))->assertOk()->json('hits');
        $this->assertMatchesRegularExpression('/(?:^|[\s·,\-—\/(])'.preg_quote($word, '/').'/u', mb_strtolower((string) ($ranked[0]['label'] ?? '')),
            "⛔ \"{$word}\" লিখলে প্রথম ফল শব্দের শুরুতে মেলা নয় — শব্দের মাঝখানের মিল (\"অস্থায়ী\") আগে বসেছে");

        $sr = $this->person(['customer.view']);
        $this->assertNotContains('accounts', $this->menuCodes($sr), 'প্রস্তুতিটাই ভুল — বিক্রয়কর্মীর হিসাবের চাবি আছে');
        $theirs = $this->actingAs($sr)->getJson(route('search', ['q' => (string) $module['label']]))->assertOk()->json('hits');
        $this->assertNotContains((string) $first['url'], array_column($theirs, 'url'), '⛔ চাবিহীন মডিউল খোঁজায় এল');
    }
}
