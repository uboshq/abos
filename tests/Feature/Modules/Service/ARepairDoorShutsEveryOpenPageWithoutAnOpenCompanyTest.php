<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Http\Middleware\OpensTheRepairDoor;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * The proof behind [[EveryRouteIsGuardedTest::DOORS_THAT_CHECK_THEIR_OWN_KEY]]'s OpensTheRepairDoor row (20 Dec 2026): every
 * open repair page with a company code in its address (booking, the customer's own page, public prices, the waiting-room
 * screen) is 404 for an unknown or badly shaped code, a suspended company and a company with Service off; the booking page
 * of an open company with Service and booking on opens.
 */
final class ARepairDoorShutsEveryOpenPageWithoutAnOpenCompanyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->service(true);
        app(SettingsService::class)->set('service.booking.enabled', true);
    }

    public function test_every_page_behind_the_repair_door_is_404_without_an_open_company_with_service_on(): void
    {
        $routes = array_values(array_filter(Router::getRoutes()->getRoutes(),
            fn (Route $r) => in_array(OpensTheRepairDoor::class, $r->gatherMiddleware(), true)));
        $this->assertGreaterThanOrEqual(13, count($routes), 'the repair shop\'s open pages sit behind OpensTheRepairDoor');

        // ⓘ ~40 calls from one IP — the door, not the rate limit, is under test here (rt22b: 429 before the door answered)
        $this->withoutMiddleware([\Illuminate\Routing\Middleware\ThrottleRequests::class, \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class]);

        $code = strtolower((string) $this->company->code);
        $this->get(route('service.book.form', $code))->assertOk();

        foreach (['nobody', 'Bad Code!'] as $unknown) {
            foreach ($routes as $route) {
                $this->call($route->methods()[0], $this->urlFor($route, $unknown))->assertStatus(404);
            }
        }

        $was = $this->company->platform_status;
        $this->company->forceFill(['platform_status' => 'suspended'])->save();
        foreach ($routes as $route) {
            $this->call($route->methods()[0], $this->urlFor($route, $code))->assertStatus(404);
        }

        $this->company->forceFill(['platform_status' => $was])->save();
        $this->service(false);
        foreach ($routes as $route) {
            $this->call($route->methods()[0], $this->urlFor($route, $code))->assertStatus(404);
        }
    }

    private function urlFor(Route $route, string $company): string
    {
        $uri = strtr($route->uri(), ['{company}' => rawurlencode($company), '{token}' => str_repeat('a', 40)]);

        return '/'.ltrim((string) preg_replace('/\{[a-z_]+\??\}/', '1', $uri), '/');
    }

    /** A guest page clears the company context, so the switch is set for the company again. */
    private function service(bool $on): void
    {
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        app(SettingsService::class)->set('service.enabled', $on);
    }
}
