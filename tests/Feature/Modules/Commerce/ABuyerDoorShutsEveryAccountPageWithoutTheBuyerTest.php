<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Http\Middleware\RequiresTheShopsBuyer;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\BuyerLogins;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\PriceList;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * ⭐ ক্রেতার দরজা ([[RequiresTheShopsBuyer]]) সত্যিই বন্ধ করে — EveryRouteIsGuardedTest::DOORS_THAT_CHECK_THEIR_OWN_KEY-এর প্রমাণ
 *   (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "ক-৩")।
 *
 * ⓘ দরজার পেছনের **প্রতিটা** রুট (আজকের আঠারোটা আর পরে যা আসবে):
 *   - সেশনে ক্রেতা নেই → assertStatus(403), অথবা `:login` রুটে লগইনের পাতায়;
 *   - বন্ধ গ্রাহক বা অন্য শাখার গ্রাহকের সেশন → একই;
 *   - চালু ক্রেতা → দরজা পেরোয় (নিজের পাতা 200), নইলে "403" মানে কেবল ভাঙা দরজা।
 */
final class ABuyerDoorShutsEveryAccountPageWithoutTheBuyerTest extends TestCase
{
    use \Tests\Concerns\HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Customer $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);

        $list = PriceList::query()->create(['code' => 'TWEBDOOR', 'name_en' => 'Web', 'is_active' => true]);
        $this->shop = Storefront::query()->create(['code' => 'WEBDOOR', 'name_en' => 'Web door', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        // ⓘ শাখার ক্রেতা — ডেমো বীজের গ্রাহক কোম্পানি-জোড়া (branch_id null), তাই শাখায় খুঁজলে কেউ নেই; [[HasBranchCustomers]] (rt21v2/rt22b)
        $this->buyer = $this->branchCustomers((int) $branch->id, 1)[0];
    }

    public function test_every_route_behind_the_door_is_shut_without_the_buyer(): void
    {
        $routes = $this->doorRoutes();
        $this->assertGreaterThanOrEqual(18, count($routes), 'ক্রেতার দরজার পেছনে আঠারোটার কম রুট — খোঁজটা অন্ধ, নাকি দরজা খসে পড়েছে?');

        foreach ($routes as $route) {
            $this->assertSame(403, $this->refusal($route), (string) $route->getName());
        }

        // ⓘ সরাসরি একটা: ঠিকানা যোগ, লগইন ছাড়া
        $this->post(route('commerce.account.address.store', $this->shop->public_id), ['label' => 'x'])->assertStatus(403);

        // ⛔ বন্ধ গ্রাহকের পুরনো সেশন — দরজা বন্ধ
        $this->buyer->forceFill(['is_active' => false])->save();
        foreach ($routes as $route) {
            $this->assertSame(403, $this->refusal($route, [BuyerLogins::SESSION.$this->shop->id => (int) $this->buyer->id]), (string) $route->getName());
        }
    }

    public function test_a_signed_in_buyer_goes_through(): void
    {
        $this->withSession([BuyerLogins::SESSION.$this->shop->id => (int) $this->buyer->id])
            ->get(route('commerce.account.show', $this->shop->public_id))->assertOk();

        // ⓘ লগইন নেই — নিজের পাতা লগইনের পাতায় পাঠায়, আগের মতোই
        $this->flushSession();
        $this->get(route('commerce.account.show', $this->shop->public_id))
            ->assertRedirect(route('commerce.account.login', $this->shop->public_id));
    }

    /**
     * `:login` রুট লগইনের পাতায় পাঠায় — সেটাকেও "বন্ধ" ধরা, 403-এর সমান; অন্য সব রুট সরাসরি 403।
     *
     * @param  array<string, mixed>  $session
     */
    private function refusal(Route $route, array $session = []): int
    {
        $uri = '/'.ltrim(str_replace('{shop}', (string) $this->shop->public_id, $route->uri()), '/');
        $uri = (string) preg_replace_callback('/\{([^}]+)\}/', fn (array $m) => match ($m[1]) {
            // ⓘ {order} is whereUuid on the cancel and address routes — '1' never matched the route, so 404 came before the door
            'bill', 'order' => '00000000-0000-4000-8000-000000000000',
            'action' => 'pause',
            'answer' => $route->getName() === 'commerce.account.trade' ? 'approve' : 'accept',
            default => '1',
        }, $uri);

        $response = $this->withSession($session)->call($route->methods()[0], $uri);
        $this->flushSession();

        if (in_array(RequiresTheShopsBuyer::class.':login', $route->gatherMiddleware(), true)) {
            $response->assertRedirect(route('commerce.account.login', $this->shop->public_id));

            return 403;
        }

        return $response->getStatusCode();
    }

    /** @return list<Route> */
    private function doorRoutes(): array
    {
        $out = [];

        foreach (Router::getRoutes()->getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && ($middleware === RequiresTheShopsBuyer::class || str_starts_with($middleware, RequiresTheShopsBuyer::class.':'))) {
                    $out[] = $route;
                    break;
                }
            }
        }

        return $out;
    }
}
