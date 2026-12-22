<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Navigation\MenuLook;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ উপরের বার বাঁয়ের মেনুর একই ক্রমে — মালিক, ২ ডিসেম্বর ২০২৬: ২৭ নভেম্বরের পরিকল্পনায় বিক্রয়ে "গ্রাহক" দ্বিতীয়, অথচ বারে সে
 * শেষে ছিল (demo-তে মাপা: ড্যাশবোর্ড, উদ্ধৃতি, অর্ডার, সরাসরি, ডেলিভারি, বিল, দাম, রিপোর্ট, **গ্রাহক, বাকি, অফার**)।
 * ⛔ কারণ: বারের ঘর আসত `module.php`-র ঘোষণার ক্রমে আর এক করা মডিউলের অতিথিরা সবার শেষে; ১.৩.৩০-এর পরীক্ষা কেবল
 * `menu-look.php`-এর ক্রম দেখত, পর্দাটা নয়। এই পরীক্ষা পর্দার বারটাই পড়ে।
 */
final class TheBarFollowsTheMenuPlanOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        // ⓘ মডিউল-বার ABOS-এর নিজের খোলসে ([[Ui::wearsAbosShell()]])
        $this->actingAs(tap(User::query()->where('email', 'owner@abos.test')->firstOrFail(), fn (User $u) => $u->forceFill(['ui' => 'blue'])->save()));
    }

    protected function tearDown(): void
    {
        CompanyContext::clear();
        parent::tearDown();
    }

    public function test_the_sales_bar_starts_with_its_dashboard_and_ends_with_reports(): void
    {
        $html = (string) $this->get(route('module.dashboard', 'sales'))->assertOk()->getContent();
        $start = strpos($html, 'background:var(--color-modulebar');
        $this->assertNotFalse($start, '⛔ পাতায় মডিউলের বার নেই।');
        $bar = substr($html, $start, strpos($html, '</nav>', $start) - $start);

        preg_match_all('/<div x-show="open"[^>]*data-modulebar-fold="([^"]+)"/', $bar, $m);
        $folds = $m[1];

        /*
         * ⓘ দশের বেশি ঘরে বার মেনুর দল ধরে ভাঁজ হয় (মালিক, ৯ নভেম্বর ২০২৬; `menu-look.php`-এর `order`): তখন ড্যাশবোর্ড থাকে
         *   'start' দলে। কাউন্টার সব সংস্করণে চালু হওয়ার পর (মালিক, ২২ ডিসেম্বর ২০২৬; 9f25a3346) বিক্রয়ের বার এই রূপেই — তাই
         *   প্রথম ঘর 'dashboard' (মেনুর দল) বা 'start' (দলের ভাঁজ), আর তার ভিতরে বিক্রয়ের ড্যাশবোর্ডের লিংক।
         */
        $this->assertContains('reports', $folds, "⛔ বিক্রয়ের বারে 'reports' ড্রপডাউন নেই: ".implode(', ', $folds));
        $this->assertNotSame([], $folds, '⛔ বিক্রয়ের বারে কোনো ড্রপডাউন নেই।');
        $this->assertContains($folds[0], ['dashboard', 'start'], '⛔ বারের প্রথম ঘর ড্যাশবোর্ড নয়: '.implode(', ', $folds));
        $at = strpos($bar, 'data-modulebar-fold="'.$folds[0].'"');
        $next = isset($folds[1]) ? strpos($bar, 'data-modulebar-fold="'.$folds[1].'"', (int) $at) : false;
        $firstFold = substr($bar, (int) $at, $next === false ? null : $next - (int) $at);
        // ⓘ বারের লিংকে `?_via=sales` লেগে থাকে — তাই শুরুটুকু মেলানো
        $this->assertMatchesRegularExpression('~href="'.preg_quote(e(route('module.dashboard', 'sales')), '~').'["?]~', $firstFold,
            '⛔ বারের প্রথম ঘরে বিক্রয়ের ড্যাশবোর্ড নেই।');
        // ⓘ গ্রাহক ১৬ ডিসেম্বর ২০২৬ থেকে নিজের মেনুতে (মালিক) — বিক্রয়ের বারে আর নেই
        $this->assertNotContains('customer', $folds, '⛔ "গ্রাহক" এখনো বিক্রয়ের বারে: '.implode(', ', $folds));
        $this->assertSame('reports', end($folds), '⛔ "রিপোর্ট" বারের শেষে নয়: '.implode(', ', $folds));

        // ⓘ অতিথি "বাকি নিয়ন্ত্রণ" বিলের পরে, রিপোর্টের আগে — শেষে নয়
        if (in_array('credit_control', $folds, true)) {
            $this->assertLessThan(array_search('reports', $folds, true), array_search('credit_control', $folds, true),
                '⛔ "বাকি নিয়ন্ত্রণ" রিপোর্টের পরে।');
        }
    }

    public function test_the_accounts_bar_ends_with_its_reports(): void
    {
        // ⓘ হিসাবের "রিপোর্ট" ভাঁজ খোলে দিনের খাতা দিয়ে ("দৈনিক") — প্রথম সারি ধরলে রিপোর্ট তৃতীয় ঘরে বসত (demo, ২ ডিসেম্বর)
        $folds = $this->folds(route('module.dashboard', 'accounts'));
        $this->assertSame('reports', end($folds), '⛔ হিসাবের বারে "রিপোর্ট" শেষে নয়: '.implode(', ', $folds));
    }

    /** @return list<string> */
    private function folds(string $url): array
    {
        $html = (string) $this->get($url)->assertOk()->getContent();
        $start = strpos($html, 'background:var(--color-modulebar');
        $this->assertNotFalse($start, '⛔ পাতায় মডিউলের বার নেই।');
        preg_match_all('/<div x-show="open"[^>]*data-modulebar-fold="([^"]+)"/', substr($html, $start, strpos($html, '</nav>', $start) - $start), $m);

        return $m[1];
    }

    public function test_the_bar_order_follows_the_plan_and_keeps_unlisted_kinds_in_place(): void
    {
        // পরিকল্পনা: start, price, …, reports — `*` নেই, তাই অচেনা দল শেষে, আগের ক্রমে
        $this->assertSame([0, 3, 1, 2, 4], MenuLook::barOrder('sales', ['start', 'reports', null, 'price', 'unknown']));

        // ⓘ `order` নেই এমন মডিউলে কিছুই নড়ে না
        $this->assertSame([0, 1, 2], MenuLook::barOrder('no-such-module', ['reports', 'start', null]));
    }
}
