<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Http\Middleware\OpensTheShopDoor;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\MasterData\Models\PriceList;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * The proof behind [[EveryRouteIsGuardedTest::DOORS_THAT_CHECK_THEIR_OWN_KEY]]'s OpensTheShopDoor row (20 Dec 2026): every page
 * of the open shop - front page, product, feed, pictures, sign-in, checkout, the shop app... - is 404 for an unknown shop,
 * a shop that is not live, and a company with Commerce off; a live shop opens.
 */
final class AShopDoorShutsEveryShopPageUnlessTheShopIsLiveTest extends TestCase
{
    use RefreshDatabase;

    private const NOBODY = '00000000-0000-4000-8000-000000000000';

    private Company $company;

    private Branch $branch;

    private Storefront $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        $this->commerce(true);
        $list = PriceList::query()->create(['code' => 'TSHOPDOOR', 'name_en' => 'Web', 'is_active' => true]);
        $this->shop = Storefront::query()->create(['code' => 'SHOPDOOR', 'name_en' => 'Shop door', 'branch_id' => $this->branch->id,
            'price_list_id' => $list->id, 'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
    }

    public function test_every_page_behind_the_shop_door_is_404_unless_the_shop_is_live(): void
    {
        $routes = $this->behindTheShopDoor();
        $this->assertGreaterThanOrEqual(20, count($routes), 'the open shop\'s pages sit behind OpensTheShopDoor');
        /*
         * ⓘ দরজার দাবি — প্রতিটা পাতা চার দফায় ডাকা হয়; চেকআউট (ফোনপ্রতি ৩/মিনিট) আর my-data (৩/মিনিট)-র গোনা তৃতীয় দফায় 429 দিত
         *   (rt22b) — সেটা গতির সীমার কাজ, তার নিজের পরীক্ষা আছে; এখানে কেবল দরজা: গতির সীমা বন্ধ।
         */
        $this->withoutMiddleware([\Illuminate\Routing\Middleware\ThrottleRequests::class, \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class]);

        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk();

        // an unknown shop, or not a shop id at all
        foreach ([self::NOBODY, 'not-a-shop'] as $id) {
            foreach ($routes as $route) {
                $this->call($route->methods()[0], $this->urlFor($route, $id))->assertStatus(404);
            }
        }

        // a shop that is not live
        $this->shop->forceFill(['status' => StorefrontStatus::DRAFT])->save();
        foreach ($routes as $route) {
            $this->call($route->methods()[0], $this->urlFor($route, (string) $this->shop->public_id))->assertStatus(404);
        }

        // a live shop of a company with Commerce off
        $this->shop->forceFill(['status' => StorefrontStatus::LIVE])->save();
        $this->commerce(false);
        foreach ($routes as $route) {
            $this->call($route->methods()[0], $this->urlFor($route, (string) $this->shop->public_id))->assertStatus(404);
        }
    }

    /** @return list<Route> */
    private function behindTheShopDoor(): array
    {
        return array_values(array_filter(Router::getRoutes()->getRoutes(),
            fn (Route $r) => str_contains($r->uri(), '{shop}') && in_array(OpensTheShopDoor::class, $r->gatherMiddleware(), true)));
    }

    private function urlFor(Route $route, string $shop): string
    {
        $uri = strtr($route->uri(), ['{shop}' => $shop, '{token}' => str_repeat('a', 40), '{kind}' => 'logo', '{action}' => 'pause',
            '{bill}' => self::NOBODY, '{slug}' => 'some-page']);

        return '/'.ltrim((string) preg_replace('/\{[a-z_]+\??\}/', '1', $uri), '/');
    }

    /** A guest page clears the company context, so the switch is set for the company again. */
    private function commerce(bool $on): void
    {
        CompanyContext::set($this->company->id, $this->branch->id);
        app(SettingsService::class)->set('commerce.enabled', $on);
    }
}
