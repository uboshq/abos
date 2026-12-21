<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Platform\Models\CompanyApiKey;
use App\Http\Middleware\AuthenticatesCompanyKey;
use App\Models\Company;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * ⭐ নিজের চাবির দরজা সত্যিই চাবি মেলায় — EveryRouteIsGuardedTest::DOORS_THAT_CHECK_THEIR_OWN_KEY-এর প্রমাণ
 *   (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "ক-১")।
 *
 * ⓘ রুটপ্রতি ছাড়ের সারি উঠে গেছে দরজাটার ভরসায়; তাই এখানে দরজাটাই খুলে দেখা:
 *   - দরজার পেছনের **প্রতিটা** রুট (আজকের আর পরে যা আসবে) চাবি ছাড়া আর অচেনা চাবিতে 401;
 *   - চালু চাবিতে পরের ধাপে যায় (নইলে "401" মানে কেবল ভাঙা দরজা);
 *   - বাতিল চাবিতে 401, ক্ষমতা (scope) না থাকলে 403, কোম্পানি বন্ধে 403;
 *   - প্ল্যাটফর্ম বন্ধে দরজাই নেই (404)।
 */
final class ACompanyKeyDoorRefusesWithoutItsKeyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['abos.platform.enabled' => true]);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
    }

    public function test_every_route_behind_the_door_says_401_without_its_key(): void
    {
        $routes = $this->doorRoutes();
        $this->assertNotEmpty($routes, 'AuthenticatesCompanyKey-এর পেছনে একটাও রুট পাওয়া যায়নি — খোঁজটা অন্ধ');

        foreach ($routes as $route) {
            // ⓘ ঠিক রুটের নিজের ছাঁচে ভরা — `whereUuid` রুটে "1" কোনো রুটই মেলাত না (৪০৪, দরজা নয়; বিউটির বুকিং, Mac run rt21re)
            $uri = '/'.ltrim((string) preg_replace_callback('/\{([^}?]+)\??\}/', function (array $m) use ($route): string {
                $pattern = (string) ($route->wheres[$m[1]] ?? '');

                return str_contains($pattern, 'a-fA-F') || str_contains($pattern, 'a-f') ? '00000000-0000-4000-8000-000000000001' : '1';
            }, $route->uri()), '/');
            $method = $route->methods()[0];

            $this->json($method, $uri)->assertStatus(401);
            $this->json($method, $uri, [], ['Authorization' => 'Bearer mgo_'.str_repeat('x', 40)])->assertStatus(401);
        }
    }

    public function test_a_live_key_goes_through_and_a_revoked_or_wrong_one_does_not(): void
    {
        [$key, $plain] = CompanyApiKey::issue((int) $this->company->id, 'Test', ['read'], null);
        $as = fn (string $token) => ['Authorization' => 'Bearer '.$token];

        // ⓘ চালু চাবি, ঠিক ক্ষমতা — দরজা পেরোয়
        $this->getJson(route('api.open.company'), $as($plain))->assertOk();

        // ⛔ একই চাবি, অন্য ক্ষমতা (scim) — 403
        $this->getJson(route('api.scim.users'), $as($plain))->assertStatus(403);

        // ⛔ বাতিল চাবি — 401
        $key->forceFill(['revoked_at' => now()])->save();
        $this->getJson(route('api.open.company'), $as($plain))->assertStatus(401);

        // ⛔ কোম্পানি বন্ধ — নতুন চাবিতেও 403
        [, $fresh] = CompanyApiKey::issue((int) $this->company->id, 'Test 2', ['read'], null);
        Company::query()->whereKey($this->company->id)->update(['is_active' => false]);
        $this->getJson(route('api.open.company'), $as($fresh))->assertStatus(403);
    }

    public function test_with_the_platform_off_there_is_no_door(): void
    {
        [, $plain] = CompanyApiKey::issue((int) $this->company->id, 'Test', ['read'], null);
        config(['abos.platform.enabled' => false]);

        $this->getJson(route('api.open.company'), ['Authorization' => 'Bearer '.$plain])->assertNotFound();
    }

    /** @return list<Route> */
    private function doorRoutes(): array
    {
        $out = [];

        foreach (Router::getRoutes()->getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && ($middleware === AuthenticatesCompanyKey::class || str_starts_with($middleware, AuthenticatesCompanyKey::class.':'))) {
                    $out[] = $route;
                    break;
                }
            }
        }

        return $out;
    }
}
