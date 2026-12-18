<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Http\Middleware\ChecksTheShopsOwnKey;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\MasterData\Models\PriceList;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * ⭐ হেডলেস দোকানের চাবির দরজা ([[ChecksTheShopsOwnKey]]) সত্যিই বন্ধ করে — EveryRouteIsGuardedTest::DOORS_THAT_CHECK_THEIR_OWN_KEY-এর
 *   প্রমাণ (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "ক-২")।
 *
 * ⓘ দরজার পেছনের **প্রতিটা** রুট: দোকানে চাবি নেই → 404; চাবি আছে কিন্তু পাঠানো হয়নি বা ভুল → assertStatus(401);
 *   ঠিক চাবি (হেডার বা Bearer) → দরজা পেরোয়, দোকানের তথ্য 200।
 */
final class AShopKeyDoorShutsTheHeadlessShopWithoutItsKeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_route_behind_the_door_needs_the_shops_own_key(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $list = PriceList::query()->create(['code' => 'TWEBKEY', 'name_en' => 'Web', 'is_active' => true]);
        $shop = Storefront::query()->create(['code' => 'WEBKEY', 'name_en' => 'Web key', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);

        $routes = $this->doorRoutes();
        $this->assertGreaterThanOrEqual(4, count($routes), 'চাবির দরজার পেছনে চারটার কম রুট — খোঁজটা অন্ধ, নাকি দরজা খসে পড়েছে?');
        $uri = fn (Route $route) => '/'.ltrim((string) preg_replace('/\{slug\}/', 'about-us', str_replace('{shop}', (string) $shop->public_id, $route->uri())), '/');

        // ⛔ দোকানে চাবিই নেই — API নেই
        foreach ($routes as $route) {
            $this->getJson($uri($route))->assertNotFound();
        }

        $key = 'sfk_'.str_repeat('a', 40);
        Storefront::query()->whereKey($shop->id)->update(['api_key_hash' => hash('sha256', $key)]);

        // ⛔ চাবি ছাড়া আর ভুল চাবিতে 401
        foreach ($routes as $route) {
            $this->getJson($uri($route))->assertStatus(401);
            $this->getJson($uri($route), ['X-Storefront-Key' => 'sfk_'.str_repeat('b', 40)])->assertStatus(401);
            $this->getJson($uri($route), ['Authorization' => 'Bearer sfk_'.str_repeat('b', 40)])->assertStatus(401);
        }

        // ⓘ ঠিক চাবি — দরজা পেরোয়
        $this->getJson(route('api.commerce.storefront.shop', $shop->public_id), ['X-Storefront-Key' => $key])->assertOk();
        $this->getJson(route('api.commerce.storefront.shop', $shop->public_id), ['Authorization' => 'Bearer '.$key])->assertOk();
    }

    /** @return list<Route> */
    private function doorRoutes(): array
    {
        return array_values(array_filter(Router::getRoutes()->getRoutes(),
            fn (Route $route) => in_array(ChecksTheShopsOwnKey::class, $route->gatherMiddleware(), true)));
    }
}
