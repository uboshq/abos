<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\WishlistShare;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Commerce\TokenDoors\CartLinkDoor;
use App\Modules\Commerce\TokenDoors\PayLinkDoor;
use App\Modules\Commerce\TokenDoors\WishlistShareDoor;
use App\Modules\MasterData\Models\PriceList;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — কমার্সের তিন টোকেন-দরজার প্রমাণ (CO-র কাজ "খ"; [[EveryRouteIsGuardedTest::test_every_token_door_kind_is_proved()]]).
 *
 * ⓘ যা ধরে: প্রতিটা ধরনের কারণ লেখা; চালু টোকেনে দরজা টোকেনের কোম্পানি আর দোকানের শাখা চেনে; অচেনা টোকেন, বন্ধ করা
 *   শেয়ার, বন্ধ শাখা — দরজার পেছনের প্রতিটা পথে 404, আর কিছু বদলায় না।
 */
final class ACommerceTokenDoorShutsDeadLinksTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private Storefront $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $this->branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        $list = PriceList::query()->create(['code' => 'TWEBTD', 'name_en' => 'Web', 'is_active' => true]);
        $this->shop = Storefront::query()->create(['code' => 'WEBTD', 'name_en' => 'Web Doors', 'branch_id' => $this->branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
    }

    public function test_a_pay_link_door_shuts_an_unknown_link_on_every_path(): void
    {
        $door = app(PayLinkDoor::class);
        $this->assertNotSame('', $door->reason());
        $unknown = Str::random(40);
        $this->assertNull($door->open($unknown));

        $this->get('/pay/'.$unknown)->assertNotFound();
        $this->post('/pay/'.$unknown.'/return')->assertStatus(404);
        $this->post('/pay/'.$unknown.'/gift-card', ['code' => '1234567890123456'])->assertStatus(404);
        $this->get('/pay/short')->assertStatus(404);
    }

    public function test_a_wishlist_share_door_opens_a_live_share_and_shuts_a_stopped_one(): void
    {
        $door = app(WishlistShareDoor::class);
        $this->assertNotSame('', $door->reason());
        [$owner] = $this->branchCustomers((int) $this->branch->id, 1);
        $share = WishlistShare::query()->create(['storefront_id' => $this->shop->id, 'customer_id' => $owner->id, 'token' => Str::random(40)]);

        $key = $door->open((string) $share->token);
        $this->assertNotNull($key);
        $this->assertSame((int) $this->company->id, $key->companyId);
        $this->assertSame((int) $this->branch->id, $key->branchId);

        $this->get(route('commerce.wishlist.shared', [$this->shop->public_id, Str::random(40)]))->assertNotFound();
        $this->get(route('commerce.wishlist.give', [$this->shop->public_id, Str::random(40)]))->assertStatus(404);

        $token = (string) $share->token;
        $share->delete();
        $this->assertNull($door->open($token));
        $this->get(route('commerce.wishlist.shared', [$this->shop->public_id, $token]))->assertStatus(404);
        $this->get(route('commerce.wishlist.give', [$this->shop->public_id, $token]))->assertStatus(404);
    }

    public function test_a_cart_link_door_shuts_an_unknown_link_and_a_closed_branch(): void
    {
        $door = app(CartLinkDoor::class);
        $this->assertNotSame('', $door->reason());
        $cart = Cart::query()->create(['storefront_id' => $this->shop->id, 'phone' => '01719600001', 'phone_key' => '719600001', 'name' => 'Rahim',
            'lines' => [], 'consent' => true, 'status' => Cart::OPEN, 'token' => Str::random(40)]);
        $this->assertSame((int) $this->company->id, $door->open((string) $cart->token)?->companyId);

        $this->post(route('commerce.cart.stop', [$this->shop->public_id, Str::random(40)]))->assertNotFound();

        Branch::query()->withoutGlobalScopes()->whereKey($this->branch->id)->update(['is_active' => false]);
        $this->post(route('commerce.cart.stop', [$this->shop->public_id, $cart->token]))->assertStatus(404);
        $this->assertSame(Cart::OPEN, $cart->fresh()->status);
    }
}
