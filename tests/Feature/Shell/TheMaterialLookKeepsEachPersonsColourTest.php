<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Support\CompanyContext;
use App\Core\Support\MaterialColors;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ Material রূপের রঙের ধাঁচ (মালিক, ৩ ডিসেম্বর ২০২৬: "ম্যাটেরিয়ালের ডিফল্ট কালার হচ্ছে বেগুনি … গুগলের যে কালারগুলো আছে
 * সবগুলোই যাতে দেওয়া যায়") — ডিফল্ট বেগুনি, প্রত্যেকের নিজের বাছাই সার্ভারে, তালিকার বাইরের নাম নয়, কাচের বাছাই অক্ষত,
 * আর প্রতিটা নামের পুরো রঙের ব্লক (আলো ও অন্ধকার) CSS-এ আছে।
 */
final class TheMaterialLookKeepsEachPersonsColourTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->user = tap(User::query()->where('email', 'owner@abos.test')->firstOrFail(), fn (User $u) => $u->forceFill(['ui' => 'material', 'look_prefs' => null])->save());
        $this->actingAs($this->user);
    }

    public function test_purple_is_the_default_and_the_page_says_so(): void
    {
        $this->assertSame('purple', MaterialColors::chosen($this->user->fresh()));
        $html = (string) $this->get(route('dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<html[^>]*data-m3-color="purple"/s', $html, '⛔ Material রূপের পাতা ডিফল্ট বেগুনি নিয়ে খোলেনি।');
        $this->assertStringContainsString('data-m3-colors', $html, '⛔ প্রোফাইল মেনুতে রঙের ধাঁচের বাছাই নেই।');
    }

    public function test_a_choice_is_kept_and_the_glass_choices_survive_it(): void
    {
        $this->user->forceFill(['look_prefs' => ['wall' => 'gold', 'ga' => 0.1]])->save();

        $this->postJson(route('look.material'), ['m3' => 'green'])->assertOk()->assertJsonPath('m3', 'green');

        $saved = $this->user->fresh()->look_prefs;
        $this->assertSame('green', $saved['m3']);
        $this->assertSame('gold', $saved['wall'], '⛔ রং বদলাতে গিয়ে কাচের ছবি হারাল।');

        // ⓘ উল্টো দিকেও — কাচ বদলালে Material-এর রং হারায় না
        $this->postJson(route('look.glass'), ['gb' => 12])->assertOk();
        $this->assertSame('green', $this->user->fresh()->look_prefs['m3'], '⛔ কাচ বদলাতে গিয়ে Material-এর রং হারাল।');

        $html = (string) $this->actingAs($this->user->fresh())->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<html[^>]*data-m3-color="green"/s', $html, '⛔ পাতা নিজের বাছা রং নিয়ে খোলেনি।');
    }

    public function test_the_menu_opens_beside_or_over_the_page_as_each_person_picks(): void
    {
        // ⓘ মালিক, ৩ ডিসেম্বর ২০২৬: "২টার ব্যবস্থায় রাখবা, যে যেটা পছন্দ করে" — ডিফল্ট পাশে বসা (push)
        $html = (string) $this->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<html[^>]*data-m3-rail="push"/s', $html, '⛔ ডিফল্ট মেনু পাশে-বসা নয়।');
        $this->assertStringContainsString('data-m3-rail-pick', $html, '⛔ প্রোফাইল মেনুতে মেনু-খোলার ধরনের বাছাই নেই।');

        $this->user->forceFill(['look_prefs' => ['m3' => 'teal']])->save();
        $this->postJson(route('look.material'), ['rail' => 'overlay'])->assertOk()->assertJsonPath('rail', 'overlay');
        $saved = $this->user->fresh()->look_prefs;
        $this->assertSame(['overlay', 'teal'], [$saved['m3_rail'], $saved['m3']], '⛔ ধরন বদলাতে গিয়ে রং হারাল।');

        $html = (string) $this->actingAs($this->user->fresh())->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<html[^>]*data-m3-rail="overlay"/s', $html, '⛔ পাতা নিজের বাছা ধরন নিয়ে খোলেনি।');

        $this->postJson(route('look.material'), ['rail' => 'sideways'])->assertUnprocessable();
        $this->postJson(route('look.material'), [])->assertUnprocessable();
    }

    public function test_a_name_outside_the_list_is_refused(): void
    {
        $this->postJson(route('look.material'), ['m3' => 'url(evil)'])->assertUnprocessable();
        $this->user->forceFill(['look_prefs' => ['m3' => 'nope']])->save();
        $this->assertSame('purple', MaterialColors::chosen($this->user->fresh()), '⛔ অচেনা জমা নাম ডিফল্টে ফেরেনি।');
    }

    public function test_every_colour_has_its_full_light_and_dark_roles(): void
    {
        $css = (string) file_get_contents(resource_path('css/material-colors.css'));

        foreach (MaterialColors::ALL as $name) {
            $this->assertStringContainsString("[data-m3-color='{$name}']{", $css, "⛔ {$name}-এর আলোর ব্লক নেই।");
            $this->assertStringContainsString("[data-m3-color='{$name}'][data-theme='dark']{", $css, "⛔ {$name}-এর অন্ধকারের ব্লক নেই।");
            $this->assertStringContainsString("[data-m3-swatch='{$name}']{", $css, "⛔ {$name}-এর বাছাইয়ের গোল নেই।");
        }
        // ⓘ প্রতিটা ব্লকে মূল ভূমিকাগুলো — পাতার কোনো অংশ রং ছাড়া পড়ে না
        foreach (['primary', 'on-primary', 'primary-container', 'secondary-container', 'surface', 'surface-c-lowest', 'surface-c-highest', 'on-surface', 'on-surface-v', 'outline-v', 'error'] as $role) {
            $this->assertSame(count(MaterialColors::ALL) * 2, substr_count($css, "--m3-{$role}:"), "⛔ --m3-{$role} সব ধাঁচে (আলো+অন্ধকার) নেই।");
        }
    }

    public function test_other_looks_carry_no_material_colour(): void
    {
        foreach (['glass', 'rose', 'navy'] as $look) {
            $this->user->forceFill(['ui' => $look, 'look_prefs' => ['m3' => 'red']])->save();
            $html = (string) $this->actingAs($this->user->fresh())->get(route('dashboard'))->assertOk()->getContent();

            $this->assertDoesNotMatchRegularExpression('/<html[^>]*data-m3-color/s', $html, "⛔ {$look}-এ Material-এর রঙের চিহ্ন।");
            $this->assertStringNotContainsString('data-m3-colors', $html, "⛔ {$look}-এ Material-এর রঙের বাছাই।");
        }
    }
}
