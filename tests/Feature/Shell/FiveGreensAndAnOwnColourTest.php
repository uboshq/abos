<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Support\Accent;
use App\Core\Support\AccentRamp;
use App\Core\Support\CompanyContext;
use App\Core\Support\MaterialColors;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ পাঁচটা সবুজ প্রতিটা রং বাছার জায়গায়, আর চেহারায় "নিজের রং" (মালিক, ২০ ডিসেম্বর ২০২৬):
 *   Emerald #10B981 · Royal Emerald #009B77 · Jade #00A86B · Deep Royal Green #0B7A55 · Mint Fresh #34D399।
 *
 * দাবি:
 *  - চেহারার রঙে পাঁচটা, ঘরে হুবহু মালিকের রং; Material রূপের রঙেও পাঁচটা, আলো-অন্ধকার দুই ভূমিকাসহ;
 *  - নিজের রং (#rrggbb) রাখা যায়, পাতার মাথায় তার ধাপ বসে; তালিকার রঙের একই পাহারা — বোতামের লেখা ≥ ৪.৫:১, গাঢ় ধাপ কার্ডে ≥ ৩:১;
 *  - ভুল রং ফেরে, কিছু বদলায় না।
 */
final class FiveGreensAndAnOwnColourTest extends TestCase
{
    use RefreshDatabase;

    private const GREENS = ['emerald_glow' => '#10b981', 'royal_emerald' => '#009b77', 'jade' => '#00a86b', 'royal_green' => '#0b7a55', 'mint' => '#34d399'];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_the_five_greens_are_offered_with_the_owners_exact_colour(): void
    {
        foreach (self::GREENS as $key => $hex) {
            $this->assertTrue(Accent::exists($key), "⛔ রং {$key} তালিকায় নেই।");
            $this->assertSame($hex, Accent::get($key)['swatch'], "⛔ {$key}-এর ঘর মালিকের রং নয়।");
        }
        foreach (['emerald', 'royal_emerald', 'jade', 'royal_green', 'mint'] as $seed) {
            $this->assertContains($seed, MaterialColors::ALL, "⛔ Material-এ {$seed} নেই।");
            $this->assertStringContainsString("[data-m3-color='{$seed}'][data-theme='dark']", (string) file_get_contents(resource_path('css/material-colors.css')));
        }

        $page = (string) $this->actingAs($this->owner)->get('/appearance')->assertOk()->getContent();
        foreach (array_keys(self::GREENS) as $key) {
            $this->assertStringContainsString('value="'.$key.'"', $page, "⛔ চেহারার পাতায় {$key} নেই।");
        }
        $this->assertStringContainsString('data-accent-custom', $page, '⛔ "নিজের রং" নেই।');
    }

    public function test_an_own_colour_is_kept_and_paints_the_page(): void
    {
        $this->actingAs($this->owner)->post(route('appearance.save'), ['accent' => '#7c3aed', 'theme' => 'light', 'locale' => 'bn'])
            ->assertSessionHasNoErrors();
        $this->assertSame('#7c3aed', $this->owner->fresh()->accent);

        $html = (string) $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('--accent-500:124 58 237;', $html, '⛔ নিজের রঙের ধাপ পাতার মাথায় বসেনি।');

        foreach (['red', '#12', '#ggg000', 'javascript:alert(1)'] as $bad) {
            $this->actingAs($this->owner->fresh())->post(route('appearance.save'), ['accent' => $bad, 'theme' => 'light', 'locale' => 'bn'])
                ->assertSessionHasErrors('accent');
        }
        $this->assertSame('#7c3aed', $this->owner->fresh()->accent, '⛔ ভুল রং রাখা হলো।');
    }

    public function test_any_own_colour_keeps_its_button_text_readable(): void
    {
        foreach (['#10b981', '#ffeb3b', '#808080', '#ffffff', '#000000', '#1e3a8a', '#ff00ff', '#0b7a55'] as $hex) {
            $r = AccentRamp::fromHex($hex);
            $rgb = fn (string $s): array => array_map('intval', explode(' ', $s));
            $this->assertGreaterThanOrEqual(4.5, AccentRamp::contrast($rgb($r['scale']['600']), $rgb($r['ink'])), "⛔ {$hex}: বোতামের লেখা");
            $this->assertGreaterThanOrEqual(4.5, AccentRamp::contrast($rgb($r['scale']['700']), $rgb($r['ink'])), "⛔ {$hex}: বাছা চিপ");
            $this->assertGreaterThanOrEqual(3.0, AccentRamp::contrast($rgb($r['dark']), [23, 24, 27]), "⛔ {$hex}: গাঢ় ধাপ কার্ডে");
            $this->assertGreaterThanOrEqual(4.5, AccentRamp::contrast($rgb($r['dark']), $rgb($r['dark_ink'])), "⛔ {$hex}: গাঢ় বোতামের লেখা");
        }
    }
}
