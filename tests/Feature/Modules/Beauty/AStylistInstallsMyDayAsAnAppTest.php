<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Http\Controllers\Digital\StaffAppController;
use App\Modules\Beauty\Models\Brand;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty plan row 36: "My day" installs on a stylist's phone as the staff app (PWA). The page links its manifest (asked with
 * the sign-in) and a registration file (no inline script); the manifest starts inside its own scope; the worker is the
 * brand app's one under /beauty/my-day (network first, only the offline page kept) and drops only its own family's old
 * caches, never a brand's. All of it sits behind the sign-in, like the page.
 */
final class AStylistInstallsMyDayAsAnAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);
        Brand::query()->create(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true, 'accent' => '#0F766E']);
    }

    public function test_my_day_links_its_app_without_inline_script(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->get(route('beauty.my_day'))->assertOk()
            ->assertSee('rel="manifest" href="'.route('beauty.my_day.app.manifest').'" crossorigin="use-credentials"', false)
            ->assertSee('beauty-staff-pwa.js', false)
            ->assertSee('data-staff-app-hint', false);

        $register = (string) file_get_contents(public_path('beauty-staff-pwa.js'));
        $this->assertStringContainsString("register('/beauty/my-day/sw.js', { scope: '/beauty/my-day' })", $register);
    }

    public function test_the_manifest_icon_worker_and_offline_page_answer(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $manifest = $this->get(route('beauty.my_day.app.manifest'))->assertOk()->assertHeader('Content-Type', 'application/manifest+json');
        $m = $manifest->json();
        $this->assertSame(StaffAppController::SCOPE, $m['scope']);
        $this->assertStringStartsWith($m['scope'], $m['start_url'], 'the app starts inside its own scope');
        $this->assertSame('standalone', $m['display']);
        $this->assertSame('#0f766e', $m['theme_color'], "the salon's colour");
        $this->assertSame(StaffAppController::SCOPE.'/icon.svg', $m['icons'][0]['src']);

        $this->assertStringContainsString('fill="#0f766e"', (string) $this->get(route('beauty.my_day.app.icon'))->assertOk()->getContent());

        $worker = $this->get(route('beauty.my_day.app.worker'))->assertOk()->assertHeader('Service-Worker-Allowed', StaffAppController::SCOPE);
        $js = (string) $worker->getContent();
        $this->assertStringContainsString("'/beauty/my-day/offline'", $js);
        $this->assertStringContainsString("var FAMILY = '~staff';", $js, 'its own cache family - a brand slug never has "~"');
        $this->assertStringContainsString("request.method !== 'GET'", $js, 'writes are never answered from the phone');
        $this->assertStringNotContainsString('__', str_replace('__proto__', '', $js), 'every placeholder filled');

        $this->get(route('beauty.my_day.app.offline'))->assertOk()->assertSee('data-staff-offline', false);
    }

    public function test_the_app_parts_need_the_sign_in(): void
    {
        foreach (['manifest', 'icon', 'worker', 'offline'] as $part) {
            $this->get(route('beauty.my_day.app.'.$part))->assertRedirect(route('login'));
        }
    }
}
