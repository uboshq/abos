<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Services\Digital\BookNowLinks;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty digital D8: every brand's booking pages install as an app - its own manifest (start inside its own scope), icon,
 * and worker served under /book/{brand}/ (network first, only the offline page kept, POSTs untouched); the pages link them
 * without inline script. Behind the brand door: an unknown or inactive brand has no app (404). Opened from the app, the
 * booking is counted under "pwa".
 */
final class ABrandsBookingPagesInstallAsAnAppTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $this->brand = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true, 'accent' => '#0F766E']);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $branch->id, 'brand_id' => $this->brand->id,
            'opens' => json_encode(array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']])), 'booking_lead_min' => 60, 'booking_horizon_days' => 30]);
    }

    public function test_the_brand_page_links_its_app_and_the_app_parts_answer(): void
    {
        $this->get(route('beauty.public.book', 'glow'))->assertOk()
            ->assertSee('rel="manifest" href="'.route('beauty.public.pwa.manifest', 'glow').'"', false)
            ->assertSee('beauty-pwa.js', false)
            ->assertSee('data-sw="/book/glow/sw.js"', false);

        $manifest = $this->get(route('beauty.public.pwa.manifest', 'glow'))->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();
        $this->assertSame('/book/glow/', $manifest['scope']);
        $this->assertStringStartsWith('/book/glow/', $manifest['start_url'], 'the start page is inside the scope');
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('#0f766e', $manifest['theme_color']);
        $this->assertSame('Glow Studio', $manifest['name']);
        $this->assertNotEmpty($manifest['icons']);

        $icon = $this->get(route('beauty.public.pwa.icon', 'glow'))->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('fill="#0f766e"', (string) $icon->getContent());
        $this->assertStringContainsString('>G</text>', (string) $icon->getContent());

        $worker = $this->get(route('beauty.public.pwa.worker', 'glow'))->assertOk()->assertHeader('Service-Worker-Allowed', '/book/glow/');
        $this->assertStringStartsWith('application/javascript', (string) $worker->headers->get('Content-Type'));
        $js = (string) $worker->getContent();
        $this->assertStringContainsString("'/book/glow/offline'", $js);
        $this->assertStringContainsString("'bw-pwa-2-glow'", $js);
        // plan row 36 - a worker drops only its own family's older caches, never another brand's or the staff app's
        $this->assertStringContainsString("var FAMILY = 'glow';", $js);
        $this->assertStringNotContainsString('__FAMILY__', $js);
        $this->assertStringNotContainsString('__VERSION__', $js);
        $this->assertStringContainsString("request.method !== 'GET'", $js, 'writes are never answered from the phone');

        $this->get(route('beauty.public.pwa.offline', 'glow'))->assertOk()->assertSee('data-offline', false);
    }

    public function test_opened_from_the_app_the_visit_counts_as_pwa_and_no_brand_no_app(): void
    {
        $this->get($this->manifestStart())->assertOk();
        $this->assertSame('pwa', session(BookNowLinks::SESSION_SOURCE));

        $this->get('/book/nope/manifest.webmanifest')->assertNotFound();
        $this->get('/book/nope/sw.js')->assertNotFound();

        $this->brand->update(['active' => false]);
        $this->get(route('beauty.public.pwa.manifest', 'glow'))->assertNotFound();
        $this->get(route('beauty.public.pwa.worker', 'glow'))->assertNotFound();
    }

    private function manifestStart(): string
    {
        return (string) $this->get(route('beauty.public.pwa.manifest', 'glow'))->json('start_url');
    }
}
