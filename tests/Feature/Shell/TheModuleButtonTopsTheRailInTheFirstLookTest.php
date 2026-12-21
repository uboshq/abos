<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Support\CompanyContext;
use App\Core\Support\RailLauncher;
use App\Core\Support\Ui;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১ নম্বর রূপে ⊞ রেলের মাথায় — মালিক, ৭ ডিসেম্বর ২০২৬: "টপ বারে মডিউল আইকনটাকে বাঁ পাশের মডিউল বারের সবার উপরে … রাখি এবং
 *   কোপাইলটের যে আইকনটা আছে এইটা এখান থেকে বাদ দিয়ে দেই … A লোগো … এটাই হোম বাটন … মডিউলগুলো এটার ডান পাশেই খুলবে";
 *   "শুধুমাত্র প্রথমে 1 নাম্বার যে রূপটা আছে এটাতে চেঞ্জ করলে হবে, আর কোনোটাতে হাত দেওয়ার দরকার নাই" ([[RailLauncher]])।
 *
 * দাবি, আসল পাতার দরজা দিয়ে:
 *  - ১ নম্বর রূপ (তালিকার প্রথম) রেলের মাথায় ⊞ আঁকে, তারপর A (হোম), তারপর মডিউল; কোপাইলট রেলে নেই, ⊞-এর তালিকায় আছে;
 *  - রেলের ⊞ একই তালিকা ডাকে (`open-module-launcher`), তালিকার পাতা একটাই; উপরের বারের ⊞ বড় পর্দায় লুকানো (navy-look.css);
 *  - বাকি রূপ ছোঁয়া হয়নি: রেলে ⊞ নেই, কোপাইলট আগের মতো রেলে।
 */
final class TheModuleButtonTopsTheRailInTheFirstLookTest extends TestCase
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
    }

    public function test_only_the_first_look_is_named(): void
    {
        // ⓘ মালিক বলেছিলেন "১ নম্বর রূপ" যখন UBOS (`navy`) ১ নম্বরে ছিল; ২০ ডিসেম্বর ২০২৬ Univer (`blue`) সামনে এল, বোতামটা UBOS-এরই রইল
        $this->assertSame(['navy'], RailLauncher::LOOKS, '⛔ রেলের মডিউল-বোতাম কেবল UBOS রূপে।');
        $this->assertSame('navy', Ui::APPEARANCE_ORDER[1], '⛔ UBOS আর ২ নম্বরে নয় — বোতামের রূপটা আবার দেখুন।');
    }

    public function test_the_first_look_tops_the_rail_with_the_module_button_then_home_and_no_copilot(): void
    {
        $page = $this->pageAs('navy');
        $nav = $this->rail($page);

        /*
         * ⭐ UBOS রূপ (navy) — মালিক, ১৮ ডিসেম্বর ২০২৬ (41c633919): রেলে হোম-টাইল (A) নেই, বারের কোম্পানি-লোগোই হোম।
         *   তাই রেলের ক্রম ⊞ → মডিউল, আর হোমের দরজা বারে — দুটোই দাবি করা হয়, একটাও ছাড়া নয়।
         */
        $launcher = strpos($nav, 'data-rail-launcher');
        $firstModule = strpos($nav, 'data-rail-module=');
        $this->assertTrue($launcher !== false && $firstModule !== false && $launcher < $firstModule,
            '⛔ রেলের ক্রম ⊞ → মডিউল নয়।');
        $this->assertStringNotContainsString('data-rail-home', $nav, '⛔ UBOS রূপে রেলে হোম-টাইল ফিরে এসেছে — বারের লোগোই হোম (মালিক, ১৮ ডিসেম্বর)।');
        $this->assertMatchesRegularExpression('/<a href="'.preg_quote(route('dashboard'), '/').'" data-shell-logo\b/', $page,
            '⛔ রেলে হোম নেই, বারের লোগোও হোমে নেয় না — হোমে ফেরার দরজাই হারাল।');
        $this->assertMatchesRegularExpression('/<button type="button" data-rail-launcher\s+@click="\$dispatch\(\'open-module-launcher\'\)"/', $nav,
            '⛔ রেলের ⊞ লঞ্চারের তালিকা ডাকে না।');
        $this->assertStringContainsString('aria-controls="module-launcher"', $nav);

        $this->assertStringNotContainsString('data-rail-module="assistant"', $nav, '⛔ কোপাইলট এখনো রেলে।');
        $this->assertStringNotContainsString('data-rail-copilot', $nav, '⛔ কোপাইলটের চিহ্ন এখনো রেলে।');
    }

    public function test_copilot_is_still_in_the_module_list_and_the_list_is_drawn_once(): void
    {
        $html = $this->pageAs('navy');

        $this->assertSame(1, substr_count($html, 'data-module-launcher-sheet'), '⛔ তালিকার পাতা একাধিক — Alt+M দুইটা খুলবে।');
        $sheet = substr($html, (int) strpos($html, 'data-module-launcher-sheet'));
        $this->assertStringContainsString('data-launcher-tile="assistant"', $sheet, '⛔ ⊞-এর তালিকায় কোপাইলট নেই।');

        $css = (string) file_get_contents(resource_path('css/navy-look.css'));
        $this->assertMatchesRegularExpression("/@media \\(min-width: 768px\\) \\{\\s*:root\\[data-ui='navy'\\] header\\[data-topbar\\] \\[data-menu-cell\\] \\{ display: contents !important; \\}\\s*:root\\[data-ui='navy'\\] header\\[data-topbar\\] \\[data-module-launcher\\] \\{ display: none !important; \\}/",
            $css, '⛔ উপরের বারে ⊞ এখনো দেখায়, বা ঘরটা `display: none` (তাহলে তালিকার পাতাও লুকাত)।');
    }

    public function test_the_other_looks_are_untouched(): void
    {
        foreach (['blue', 'glass', 'material', 'redwood'] as $look) {
            $nav = $this->rail($this->pageAs($look));
            $this->assertStringNotContainsString('data-rail-launcher', $nav, "⛔ {$look}: ⊞ রেলে চলে গেছে — মালিক কেবল ১ নম্বর রূপ বলেছেন।");
        }

        $blue = $this->rail($this->pageAs('blue'));
        $this->assertStringContainsString('data-rail-module="assistant"', $blue, '⛔ blue: কোপাইলট রেল থেকে সরে গেছে।');
    }

    private function pageAs(string $look): string
    {
        $this->owner->forceFill(['ui' => $look, 'locale' => 'bn'])->save();
        $this->app['auth']->forgetGuards();

        return (string) $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->getContent();
    }

    private function rail(string $html): string
    {
        $aside = substr($html, (int) strpos($html, '<aside'));
        $start = strpos($aside, '<nav class="rail-scroll');
        if ($start === false) {
            return '';
        }

        return substr($aside, $start, (int) strpos($aside, '</nav>', $start) - $start);
    }
}
