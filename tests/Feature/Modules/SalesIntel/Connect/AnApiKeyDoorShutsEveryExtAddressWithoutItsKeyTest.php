<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\SalesIntel\Http\Middleware\AuthenticatesAnApiKey;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * The proof behind [[EveryRouteIsGuardedTest::DOORS_THAT_CHECK_THEIR_OWN_KEY]]'s AuthenticatesAnApiKey row (20 Dec 2026): every
 * /api/v1/sales-intel/ext address is 401 with no key, a key of the wrong shape, an unknown key or a revoked one; a live key
 * reads.
 */
final class AnApiKeyDoorShutsEveryExtAddressWithoutItsKeyTest extends TestCase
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

    public function test_every_ext_address_is_401_without_a_live_key(): void
    {
        $routes = array_values(array_filter(Router::getRoutes()->getRoutes(),
            fn (Route $r) => in_array(AuthenticatesAnApiKey::class, $r->gatherMiddleware(), true)));
        $this->assertGreaterThanOrEqual(7, count($routes), 'the outside software\'s addresses sit behind AuthenticatesAnApiKey');

        [$revoked, $revokedToken] = ApiKey::issue(['name' => 'Old ERP', 'kind' => 'api', 'scopes' => ['read']], $this->owner->id);
        $revoked->forceFill(['revoked_at' => now()])->save();

        foreach ([null, 'not-a-key', ApiKey::PREFIX.str_repeat('x', 40), $revokedToken] as $token) {
            foreach ($routes as $route) {
                $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];
                $this->withHeaders($headers)->json($route->methods()[0], '/'.$route->uri())->assertStatus(401);
            }
        }

        [, $live] = ApiKey::issue(['name' => 'Rahman Tally', 'kind' => 'api', 'scopes' => ['read']], $this->owner->id);
        $this->withHeaders(['Authorization' => 'Bearer '.$live])->getJson('/api/v1/sales-intel/ext/products')->assertOk();
    }
}
