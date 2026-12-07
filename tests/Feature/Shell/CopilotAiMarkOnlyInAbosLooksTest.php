<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Support\AiMark;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * ⭐ The living "Ai" mark of Copilot — owner, 21 Nov 2026 (sample copilot-icon-options, option ★ o7; golden i-dot v5).
 *
 * (1) In the ABOS looks (ABOS Smart = rose, Navy, Blue) the top-bar Copilot button draws [[x-ui.ai-mark]] alone — no
 *     "Copilot" text — and keeps its tooltip/aria-label with Ctrl+J.
 * (2) ⛔ SAP (tiles) and Dynamic stay 100% as they were: no Ai mark anywhere on the page; the old brain stays.
 * (3) The component: no background, a gradient id of its own per instance, the golden dot, and a "thinking" state.
 */
final class CopilotAiMarkOnlyInAbosLooksTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();

        CompanyContext::set($company->id, $company->defaultBranch()?->id);
    }

    public function test_the_abos_looks_draw_the_ai_mark_in_the_top_bar_without_the_copilot_text(): void
    {
        foreach (AiMark::LOOKS as $look) {
            $button = $this->copilotButton($this->pageAs($look));

            $this->assertNotSame('', $button, "{$look}: the top bar has no Copilot button");
            $this->assertStringContainsString('data-ai-mark', $button, "{$look}: the top-bar Copilot button does not draw the Ai mark");
            $this->assertStringContainsString('cq-btn-ai', $button, "{$look}: the button is not sized to the search box");
            $this->assertStringContainsString('width="40" height="40"', $button, "{$look}: the mark is not as tall as the search box (40px)");
            $this->assertStringNotContainsString('cq-label', $button, "{$look}: the \"Copilot\" text is still under the mark");
            $this->assertStringNotContainsString('cq-orb-mark', $button, "{$look}: the old brain is still on the button");
            $this->assertStringContainsString('(Ctrl+J)', $button, "{$look}: the tooltip / aria-label lost Ctrl+J");
            $this->assertMatchesRegularExpression('/aria-label="[^"]*\(Ctrl\+J\)"/', $button, "{$look}: no aria-label on the button");
        }
    }

    public function test_sap_and_dynamic_keep_their_old_mark_and_never_draw_the_ai_mark(): void
    {
        foreach (['tiles', 'dynamic'] as $look) {
            $this->assertFalse(AiMark::isFor($look), "{$look} is counted as an ABOS look");

            $html = $this->pageAs($look);

            $this->assertStringNotContainsString('data-ai-mark', $html, "{$look}: the Ai mark leaked into a look that must stay 100% original");
            $this->assertStringNotContainsString('cq-btn-ai', $html, "{$look}: the ABOS button sizing leaked in");

            $button = $this->copilotButton($html);
            if ($button !== '') {
                $this->assertStringContainsString('cq-orb-mark', $button, "{$look}: the old Copilot mark is gone from the top bar");
            }
        }
    }

    /**
     * ⭐ মালিক, ২৩ নভেম্বর ২০২৬: রেলে কোপাইলটের টাইলে কোনো পট নেই, "Ai" চিহ্ন টাইলের পুরো মাপে (৩২px) — অন্য মডিউলের
     * রঙিন বাক্স যত বড়, তত বড়। SAP আর Dynamic-এ কিছুই বদলায় না।
     */
    public function test_the_rail_copilot_tile_is_bare_and_the_mark_fills_the_tile_in_the_abos_looks(): void
    {
        foreach (AiMark::LOOKS as $look) {
            $html = $this->pageAs($look);

            if (! str_contains($html, 'data-rail-copilot')) {
                continue; // ⓘ এই চেহারায় রেল নেই বা কোপাইলট রেলে নেই
            }

            $this->assertMatchesRegularExpression('/data-rail-tile-bare\s+style="background: transparent;/', $html, "{$look}: the Copilot tile still has a background");
            $this->assertMatchesRegularExpression('/<svg[^>]*width="32"[^>]*data-ai-mark[^>]*data-rail-copilot/s', $html, "{$look}: the rail Ai mark is not the tile's full size");
        }

        foreach (['tiles', 'dynamic'] as $look) {
            $this->assertStringNotContainsString('data-rail-tile-bare', $this->pageAs($look), "{$look}: the bare tile leaked into a look that must stay original");
        }
    }

    /**
     * ⭐ মালিক, ৭ ডিসেম্বর ২০২৬: "সব জায়গায় কমন এই দুইটা তারাই থাকবে, আর কোনো এর যে আগে ছবিটা ছিল এটা থাকবে না" — চিহ্নটা দুই তারা
     * (বড় চার-কোণা + ডানের উপরে ছোট), জীবন্ত; পুরোনো "Ai" (A, i, হলুদ বিন্দু, আলো) কোথাও নেই।
     */
    public function test_the_component_is_the_two_living_stars_with_no_background_and_its_own_gradient(): void
    {
        $one = Blade::render('<x-ui.ai-mark :size="40" />');
        $two = Blade::render('<x-ui.ai-mark :size="40" />');

        preg_match('/<linearGradient id="([^"]+)"/', $one, $a);
        preg_match('/<linearGradient id="([^"]+)"/', $two, $b);
        $this->assertNotEmpty($a[1] ?? null, 'the mark has no gradient');
        $this->assertNotSame($a[1], $b[1] ?? null, 'two marks share one gradient id');

        $this->assertStringContainsString('viewBox="0 0 48 48"', $one);
        $this->assertSame(1, substr_count($one, 'class="ai-mark-big"'), 'not one big star');
        $this->assertSame(1, substr_count($one, 'class="ai-mark-small"'), 'not one small star');
        foreach (['ai-mark-dot', 'ai-mark-comet', 'ai-mark-la', 'ai-mark-li', 'ai-mark-bd'] as $old) {
            $this->assertStringNotContainsString($old, $one, "the old Ai mark is still drawn ({$old})");
        }
        $this->assertStringNotContainsString('style=', $one, 'an inline style — the CSP refuses it');
        $this->assertStringNotContainsString('<animate', $one, 'SMIL — it cannot be stopped for reduce-motion');
        $this->assertStringNotContainsString('<rect', $one, 'a tile behind the mark');
        $this->assertStringNotContainsString('<circle', $one, 'a disc behind the mark');
        $this->assertStringNotContainsString('data-ai-busy', $one);

        $this->assertStringContainsString('data-ai-busy', Blade::render('<x-ui.ai-mark :size="40" :busy="true" />'), 'no "thinking" state');

        $css = (string) file_get_contents(resource_path('css/ai-mark.css'));
        $this->assertStringContainsString('@keyframes ai-mark-twinkle', $css, 'the small star does not twinkle');
        $this->assertStringContainsString('@keyframes ai-mark-breath', $css, 'the big star does not breathe');
        $this->assertStringContainsString('prefers-reduced-motion', $css, 'the mark moves even when motion is reduced');
        foreach (AiMark::LOOKS as $look) {
            $this->assertStringContainsString("[data-ui='{$look}']", $css, "the top-bar sizing misses {$look}");
        }
    }

    /** ⭐ Glass আর Material-এ একই দুই তারা, একই চলনে (মালিক, ৭ ডিসেম্বর ২০২৬); নকল রূপগুলো নিজের নিজের AI চিহ্নে */
    public function test_glass_and_material_show_the_same_living_stars_and_copied_looks_keep_their_own(): void
    {
        $this->assertSame(['rose', 'navy', 'blue'], AiMark::LOOKS);
        foreach (['tiles', 'dynamic', 'fno', 'suite', 'apps', 'redwood', 'salesforce', 'linear', 'classic'] as $copied) {
            $this->assertFalse(AiMark::isFor($copied), "{$copied} is a copied look — it keeps its own vendor's AI mark");
        }

        foreach (['glass', 'material'] as $look) {
            $css = (string) file_get_contents(resource_path("css/{$look}-look.css"));
            $this->assertStringContainsString(":root[data-ui='{$look}'] .cq-orb-mark > svg:not(.cq-star) { display: none !important; }", $css, "{$look}: the brain shows, not the stars");
        }
        $quick = (string) file_get_contents(resource_path('css/copilot-quick.css'));
        $this->assertStringContainsString('.cq-t1 { animation: ai-mark-c1', $quick, 'the Glass/Material stars do not flow');
        $this->assertStringContainsString('.cq-orb-mark .cq-star-big {', $quick, 'the big star does not breathe');
        $this->assertStringContainsString('ai-mark-twinkle', $quick, 'the small star does not twinkle');
        $this->assertStringContainsString('class="cq-star-big"', Blade::render('<x-shell.copilot-mark size="bare" />'), 'the big star is not wrapped — breathing would wipe its placement');

        $this->assertStringNotContainsString('data-ai-mark', $this->pageAs('glass'), 'Glass: its page changed — only the motion of its stars was asked');
    }

    private function pageAs(string $look): string
    {
        $this->owner->forceFill(['ui' => $look])->save();

        return (string) $this->actingAs($this->owner->fresh())->get(route('dashboard'))->assertOk()->getContent();
    }

    /** The top-bar Copilot button, from its opening tag to its closing tag. */
    private function copilotButton(string $html): string
    {
        return preg_match('/<button[^>]*data-copilot-button.*?<\/button>/s', $html, $m) ? $m[0] : '';
    }
}
