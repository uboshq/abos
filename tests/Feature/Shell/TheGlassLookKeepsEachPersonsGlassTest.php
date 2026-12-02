<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Support\CompanyContext;
use App\Core\Support\GlassPrefs;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ লিকুইড গ্লাস (ABOS Navy-র জায়গায়; মালিক, ২ ডিসেম্বর ২০২৬) — প্রত্যেকের নিজের ছবি আর কাচ, সার্ভারে জমা, সীমার ভিতরে;
 * পর্দা নিজের বাছাই নিয়েই খোলে, আর হালকা ছবিতে লেখা কালো হওয়ার চিহ্ন বসে।
 */
final class TheGlassLookKeepsEachPersonsGlassTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->user = tap(User::query()->where('email', 'owner@abos.test')->firstOrFail(), fn (User $u) => $u->forceFill(['ui' => 'glass'])->save());
        $this->actingAs($this->user);
    }

    public function test_the_choices_are_kept_and_held_inside_their_limits(): void
    {
        $this->postJson(route('look.glass'), ['wall' => 'gold', 'ga' => 0.9, 'gs' => 1.2, 'gb' => -5, 'lens' => 75])
            ->assertOk()->assertJsonPath('light', true);

        $saved = $this->user->fresh()->look_prefs;
        $this->assertSame('gold', $saved['wall']);
        $this->assertEqualsWithDelta(0.4, $saved['ga'], 0.0001, '⛔ স্বচ্ছতা সীমা (০.৪) ছাড়াল।');
        $this->assertEqualsWithDelta(1.2, $saved['gs'], 0.0001);
        $this->assertSame(0, $saved['gb'], '⛔ ঋণাত্মক ঝাপসা জমা হল।');
        $this->assertSame(75, $saved['lens']);

        // ⓘ পরের বদলে আগের বাছাই হারায় না
        $this->postJson(route('look.glass'), ['gb' => 12])->assertOk();
        $this->assertSame('gold', $this->user->fresh()->look_prefs['wall'], '⛔ ঝাপসা বদলাতে গিয়ে ছবি হারাল।');
    }

    public function test_a_wallpaper_outside_the_list_is_refused(): void
    {
        $this->postJson(route('look.glass'), ['wall' => '../../etc/passwd'])->assertUnprocessable();
    }

    public function test_the_page_opens_with_the_persons_own_glass(): void
    {
        $this->user->forceFill(['look_prefs' => ['wall' => 'day', 'ga' => 0.12, 'gs' => 0.8, 'gb' => 10, 'lens' => 40]])->save();
        $html = (string) $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('--ga:0.12;--gs:0.8;--gb:10px', $html, '⛔ পর্দা নিজের কাচ নিয়ে খোলেনি।');
        $this->assertMatchesRegularExpression('/<html[^>]*data-glass-light/s', $html, '⛔ হালকা ছবিতে লেখা কালো হওয়ার চিহ্ন নেই।');
        $this->assertStringContainsString('looks/glass/iOS27_Default_Light.jpg', $html, '⛔ বাছা ছবি পিছনে নেই।');
        $this->assertStringContainsString('scale="40"', $html, '⛔ বাঁকানো আলো নিজের মানে নেই।');
        $this->assertStringContainsString('data-glass-controls', $html, '⛔ প্রোফাইল মেনুতে কাচের নিয়ন্ত্রণ নেই।');
    }

    public function test_other_looks_carry_no_glass(): void
    {
        // ⛔ মালিক, ২ ডিসেম্বর রাত: ABOS Smart আর ABOS Navy নিজের রূপ, লিকুইড গ্লাস আলাদা — কাচের একটা দাগও ওদের পাতায় নয়
        foreach (['rose', 'navy', 'blue'] as $look) {
            $this->user->forceFill(['ui' => $look, 'look_prefs' => ['wall' => 'day']])->save();
            $html = (string) $this->actingAs($this->user->fresh())->get(route('dashboard'))->assertOk()->getContent();

            $this->assertStringNotContainsString('data-glass-wall', $html, "⛔ {$look}-এ কাচের ছবি বসল।");
            $this->assertStringNotContainsString('data-glass-controls', $html, "⛔ {$look}-এ কাচের নিয়ন্ত্রণ।");
            $this->assertDoesNotMatchRegularExpression('/<html[^>]*data-glass-light/s', $html, "⛔ {$look}-এ হালকা-ছবির চিহ্ন।");
            $this->assertSame('', GlassPrefs::style($this->user->fresh()), "⛔ {$look}-এ কাচের মান।");
        }
    }
}
