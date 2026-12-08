<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Engines\Dashboard\CardColours;
use App\Core\Engines\Dashboard\Stat;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ মডিউল ড্যাশবোর্ড মালিকের রঙিন নমুনার রং পরে (মালিক, ৩১ অক্টোবর ২০২৬: "desh board e multi color ba 10 12 ti color used korte
 * bolecilam", "Sample file dekhe koro"; নমুনা: claude.ai artifact 4YJNJQosVyXzJjEYzEMvbv "সব মডিউলের রঙিন ড্যাশবোর্ড")।
 *
 * ⛔ আগে (প্রথম খসড়া): গোটা ড্যাশবোর্ড এক মডিউলের এক রঙে — নমুনায় বারো রং, প্রতিটা কার্ড আলাদা।
 *
 * দাবি:
 *   ক — মানহীন কার্ড নমুনার ক্রমে (বিক্রয়: নীল · আকাশি · কমলা · সবুজ);
 *   খ — "এখনই দেখুন" লাল, "নজর দিন" হলুদ; একই মানের দ্বিতীয়টা পরের ছায়ায় — চারটার মধ্যে কোনো রং দুইবার নয়;
 *   গ — মানহীন কার্ডে লাল বা হলুদ কখনো নয় (নমুনায় পরের রং লাল হলেও);
 *   ঘ — নমুনার প্রতিটা রং `tokens.css`-এ আছে, আর সাদা লেখা তার উপরে ≥ ৪.৫ঃ১;
 *   ঙ — পাতায় মাথার পট্টি নমুনার দুই রঙের ঢাল, আর কার্ডগুলো এই নিয়মের রং পরে;
 *   চ — "নজরে রাখুন"-এর সারি মানের রঙে (লাল এখনই, হলুদ নজর, সবুজ ভালো, বাকি আকাশি), আর পাতা সেই নিয়মই পড়ে;
 *   ছ — নমুনার সারি: মাথায় মডিউলের নাম আর কোম্পানি-শাখার চিপ; প্রথম চার্ট আর "নজরে রাখুন" পাশাপাশি, কিছু বাকি না থাকলে সবুজ "সব ঠিক"।
 */
final class TheDashboardWearsTheSamplesColoursTest extends TestCase
{
    use RefreshDatabase;

    public function test_k_cards_without_meaning_follow_the_sample(): void
    {
        $this->assertSame(['blue', 'sky', 'orange', 'green'], CardColours::names('sales', [Stat::GOOD, Stat::NEUTRAL, Stat::GOOD, Stat::NEUTRAL]),
            '⛔ রঙিন ড্যাশবোর্ড: বিক্রয়ের কার্ড নমুনার রঙে নয় (নীল · আকাশি · কমলা · সবুজ)।');
    }

    public function test_kh_meaning_colours_and_no_colour_twice(): void
    {
        $this->assertSame(['red', 'amber', 'purple', 'yellow'], CardColours::names('purchase', [Stat::BAD, Stat::NEUTRAL, Stat::GOOD, Stat::WARN]),
            '⛔ রঙিন ড্যাশবোর্ড: "জরুরি" লাল নয়, বা "সতর্কতা" হলুদ নয়।');

        $two = CardColours::names('inventory', [Stat::NEUTRAL, Stat::NEUTRAL, Stat::WARN, Stat::WARN]);
        $this->assertSame(['yellow', 'amber'], array_slice($two, 2), '⛔ রঙিন ড্যাশবোর্ড: দুই "সতর্কতা" পাশাপাশি একই হলুদ — পরেরটা অ্যাম্বার হওয়ার কথা।');

        foreach (array_keys((array) config('abos.dashboard_colours')) as $module) {
            foreach ([[Stat::BAD, Stat::BAD, Stat::WARN, Stat::WARN], [Stat::GOOD, Stat::GOOD, Stat::GOOD, Stat::GOOD]] as $tones) {
                $names = CardColours::names($module, $tones);
                $this->assertSame(count($names), count(array_unique($names)), "⛔ রঙিন ড্যাশবোর্ড: {$module}-এ একই রং দুইবার: ".implode(', ', $names));
            }
        }
    }

    public function test_g_red_and_yellow_only_carry_meaning(): void
    {
        foreach (array_keys((array) config('abos.dashboard_colours')) as $module) {
            $names = CardColours::names($module, [Stat::GOOD, Stat::NEUTRAL, Stat::GOOD, Stat::NEUTRAL]);
            $this->assertSame([], array_values(array_intersect($names, ['red', 'yellow'])),
                "⛔ রঙিন ড্যাশবোর্ড: {$module}-এ মানহীন কার্ড লাল বা হলুদ — লাল মানে \"এখনই দেখুন\", সব মডিউলে।");
        }
    }

    public function test_gh_every_sample_colour_exists_and_carries_white_text(): void
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(resource_path('css/tokens.css')));
        $names = collect((array) config('abos.dashboard_colours'))->flatMap(fn (array $p) => [...$p['head'], ...$p['cards']])
            ->merge(['red', 'yellow', 'amber', 'pink', 'orange', 'green', 'purple', 'teal', 'sky', 'indigo', 'blue', 'lime'])->unique();
        $problems = [];
        foreach ($names as $name) {
            if (preg_match('/--color-pal-'.$name.':\s*(#[0-9a-fA-F]{6})\s*;/', $css, $hit) !== 1) {
                $problems[] = "{$name}: --color-pal-{$name} নেই";

                continue;
            }
            if (($ratio = $this->onWhite($hit[1])) < 4.5) {
                $problems[] = sprintf('%s: %s — সাদা লেখা %.2f:1', $name, $hit[1], $ratio);
            }
        }
        $this->assertSame([], $problems, "⛔ রঙিন ড্যাশবোর্ড: নমুনার রং নেই, বা তার উপরে সাদা লেখা পড়া যায় না:\n".implode("\n", $problems));
    }

    public function test_ch_the_watch_list_rows_wear_their_meaning(): void
    {
        $this->assertSame(['var(--color-pal-red)', 'var(--color-pal-yellow)', 'var(--color-pal-green)', 'var(--color-pal-sky)', 'var(--color-pal-sky)'],
            array_map(fn (?string $t) => CardColours::watch($t), [Stat::BAD, Stat::WARN, Stat::GOOD, Stat::NEUTRAL, null]),
            '⛔ নজরে রাখুন: সারির রং মানে বলে না — এখনই লাল, নজর হলুদ, ভালো সবুজ, বাকি আকাশি।');

        // ⓘ বাক্সটা নিজের ফাইলে (২০ নভেম্বর ২০২৬ থেকে module-v2 তাকে দুই জায়গার একটায় ডাকে)
        $view = (string) file_get_contents(resource_path('views/dashboard/watch-box.blade.php'));
        $this->assertMatchesRegularExpression('/CardColours::watch\(\$item->tone\).*?data-watch-row=.*?background: color-mix\(in srgb, \{\{ \$c \}\}/s', $view,
            '⛔ নজরে রাখুন: সারি নিয়মের রং পরে না — পাতায় হাতে লেখা রং।');
    }

    public function test_ng_the_page_wears_the_head_gradient_and_the_card_colours(): void
    {
        config(['abos.dashboards_v2' => true]);
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        // ⓘ গ্রাহকের ড্যাশবোর্ড — বিক্রয়, হিসাব, অর্থ আর মজুদ মালিকের চূড়ান্ত নমুনার বোর্ড (১০ নভেম্বর ২০২৬ রাত), রঙিন কার্ডের সাজ বাকিদের।
        //   ২০ নভেম্বর ২০২৬ থেকে ক্রয়ের দুই কার্ড আর প্রথম চার্ট মাথার গ্রাফের বোর্ডে (একই তথ্য দুইবার নয়), তাই চার কার্ড আর জোড়া-সারি
        //   এখন গ্রাহকের পাতায় দেখা — সেখানে বোর্ডের নিচে আগের সাজ পুরো আছে
        $owner->forceFill(['ui' => 'rose'])->save(); // ⓘ ABOS-এর নিজের রূপ (ডিফল্ট) — স্পষ্ট করে
        $html = (string) $this->actingAs($owner->refresh())->get(route('module.dashboard', 'customer'))->assertOk()->getContent();

        // ⛔ মাথার পট্টি, নাম আর উপশিরোনাম নেই — মালিক, ১০ নভেম্বর ২০২৬ রাত: "একদম প্লেন থাকবে, কোনো ড্যাশবোর্ড লেখার দরকার নাই"
        $this->assertStringNotContainsString('data-dashboard-head', $html, '⛔ ড্যাশবোর্ডের মাথায় আবার নাম-উপশিরোনামের পট্টি বসেছে।');
        $accounts = (string) $this->get(route('module.dashboard', 'accounts'))->assertOk()->getContent();
        $this->assertStringNotContainsString(e((string) __('accounts::dashboard.subtitle')), $accounts,
            '⛔ হিসাবের ড্যাশবোর্ডে "টাকা কোথায়, কার কাছে পাওনা…" উপশিরোনাম ফিরে এসেছে।');
        /*
         * ⓘ উপরের চার রঙিন কার্ড এখন কেবল নকল রূপে (এখানে dynamic — আগের ছক হুবহু)। ABOS-এর নিজের রূপে সেই চারটা অঙ্ক গ্রাফের
         *   বোর্ডের প্রথম কার্ড "এক নজরে"-তে ওঠে (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts-7-dec "ঠিক আছে";
         *   [[DashboardDefinition::onOwnBoard()]]) — নিচে নিজের রূপের দাবি; একই অঙ্ক দুই জায়গায় নয়।
         */
        $owner->forceFill(['ui' => 'dynamic'])->save();
        $copied = (string) $this->actingAs($owner->refresh())->get(route('module.dashboard', 'customer'))->assertOk()->getContent();
        preg_match_all('/data-stat-colour="([^"]+)"/', $copied, $cards);
        $this->assertCount(4, $cards[1], '⛔ রঙিন ড্যাশবোর্ড (নকল রূপ): উপরে চারটা রঙিন কার্ড নেই।');
        $this->assertSame(count($cards[1]), count(array_unique($cards[1])), '⛔ রঙিন ড্যাশবোর্ড: পাতায় একই রঙের দুই কার্ড।');

        $this->assertStringNotContainsString('data-stat-colour=', $html, '⛔ নিজের রূপে রঙিন কার্ডও আছে — একই অঙ্ক "এক নজরে" আর কার্ডে দুইবার।');
        // ⓘ ৮ ডিসেম্বর ২০২৬ থেকে "এক নজরে" প্রথম পর্দার শেষে (প্রথম পর্দা চার্ট দিয়ে খোলে) — তবু প্রথম পর্দাতেই
        $this->assertMatchesRegularExpression('~data-viz-first[^>]*>(?:(?!data-viz-rest).)*?<section class="viz-card" data-viz-card="kpis"~s', $html,
            '⛔ নিজের রূপে প্রথম পর্দায় "এক নজরে" নেই — উপরের চার অঙ্ক কোথাও উঠল না।');
        preg_match('~<section class="viz-card" data-viz-card="kpis".*?</section>~s', $html, $glance);
        $this->assertSame(4, substr_count($glance[0] ?? '', 'data-viz-kpi '), '⛔ নিজের রূপে "এক নজরে"-তে উপরের চারটা অঙ্ক নেই।');

        /*
         * ছ — নমুনার সারি: প্রথম চার্ট আর "নজরে রাখুন" পাশাপাশি।
         * ⓘ ২০ নভেম্বর ২০২৬ থেকে চার্টের বড় অংশ মাথার গ্রাফের বোর্ডে; বোর্ডের বাইরে যে চার্ট থাকে তা অনেক পাতায় তথ্য-নির্ভর (যেমন গ্রাহকের
         *   "মেয়াদ পেরোনো" — কেউ পেরোলে তবেই)। তাই কয়েকটা পাতা দেখা: যার চার্ট আছে তার প্রথমটা জোড়া-সারিতে, যার নেই তার জোড়া-সারিতে
         *   কেবল "নজরে রাখুন"; আর অন্তত একটা পাতায় চার্ট থাকতেই হবে — নাহলে দাবি অন্ধ।
         */
        // ⓘ ২০ নভেম্বর ২০২৬ (মালিক): গ্রাফের বোর্ডের পাতায় "নজরে রাখুন" জোড়া-সারিতে নয়, সবার শেষে — সেটা
        //   [[TheWatchBoxSitsLastUnderTheChartsTest]] দেখে। জোড়া-সারি এখন কেবল SAP আর Dynamic রূপে (সেখানে পাতা হুবহু আগের মতো)।
        $owner->forceFill(['ui' => 'dynamic'])->save();
        $withChart = 0;
        foreach (['customer', 'hr', 'supplier', 'documents', 'master_data', 'backup', 'approval', 'purchase'] as $code) {
            $page = $this->actingAs($owner->refresh())->get(route('module.dashboard', $code));
            if ($page->status() !== 200) {
                continue;
            }
            $page = (string) $page->getContent();
            if (preg_match('/<section[^>]*data-panel[ >=]/', $page) === 1) {
                $withChart++;
                $this->assertMatchesRegularExpression('/data-dashboard-pair[^>]*lg:grid-cols-2.*?data-panel.*?data-dashboard-exceptions/s', $page,
                    "⛔ নমুনার সারি ({$code}): প্রথম চার্ট আর \"নজরে রাখুন\" পাশাপাশি নয়।");
            } else {
                $this->assertMatchesRegularExpression('/data-dashboard-pair.*?data-dashboard-exceptions/s', $page,
                    "⛔ নমুনার সারি ({$code}): চার্ট না থাকলেও \"নজরে রাখুন\" জোড়া-সারিতে থাকার কথা।");
            }
        }
        $this->assertGreaterThan(0, $withChart, '⛔ কোনো পাতায় বোর্ডের বাইরে চার্ট নেই — জোড়া-সারির দাবি অন্ধ।');
        $this->assertMatchesRegularExpression('/data-watch-row="good"[^>]*var\(--color-pal-green\)/s', $html,
            '⛔ নজরে রাখুন: কিছু বাকি না থাকলে সবুজ "সব ঠিক" সারি নেই — খালি বাক্স।');
    }

    /**
     * ⛔ পুরনো ধাঁচের ড্যাশবোর্ডেও (সুইচ বন্ধ — লাইভ এখন এটাই) বড় "ড্যাশবোর্ড" আর উপশিরোনাম নেই
     * (মালিক, 10 নভেম্বর 2026 রাত, অর্থ আর বিক্রয়ের পাতার ছবিতে লাল দাগ দিয়ে: "মালিকের টাকা — কত ঢুকল, কত বেরোল")।
     */
    public function test_the_old_dashboard_carries_no_title_or_subtitle_either(): void
    {
        config(['abos.dashboards_v2' => false]);
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        foreach (['accounts', 'sales', 'finance'] as $module) {
            $html = (string) $this->actingAs($owner)->get(route('module.dashboard', $module))->assertOk()->getContent();

            // ⓘ data-gold-hairline কেবল x-ui.page-header-এর ভিতরে বসে — থাকলে মানে শিরোনামের মাথাটাই ফিরে এসেছে
            $this->assertStringNotContainsString('data-gold-hairline', $html, "⛔ {$module}: পুরনো ড্যাশবোর্ডে বড় শিরোনামের মাথা ফিরে এসেছে।");
            $subtitle = (string) __($module.'::dashboard.subtitle');
            if ($subtitle !== $module.'::dashboard.subtitle') {
                $this->assertStringNotContainsString(e($subtitle), $html, "⛔ {$module}: পুরনো ড্যাশবোর্ডে উপশিরোনাম ফিরে এসেছে।");
            }
        }
    }

    private function onWhite(string $hex): float
    {
        $channel = function (int $v): float {
            $c = $v / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        $hex = ltrim($hex, '#');
        $l = 0.2126 * $channel((int) hexdec(substr($hex, 0, 2)))
            + 0.7152 * $channel((int) hexdec(substr($hex, 2, 2)))
            + 0.0722 * $channel((int) hexdec(substr($hex, 4, 2)));

        return 1.05 / ($l + 0.05);
    }
}
