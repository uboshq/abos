<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\AuditFieldChange;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ abos-64-র পড়া (fe/commerce b5dd4cd9c):
 *  ১) হেডারের শাখা অনলাইন অর্ডার আর দোকানের তালিকাও ফিল্টার করে — দোকানের শাখা, আর এই শাখা থেকে নিতে আসা (pickup) অর্ডার;
 *     "সব শাখা"-য় সব।
 *  ২) গোপন ঘর (pay_token, preview_password_hash, feed_token) অডিটের ঘর-ধরা ইতিহাসে যায় না।
 */
final class OnlineOrdersAndShopsFollowTheHeaderBranchAndKeepSecretsOutOfAuditTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Company $company;

    private Branch $mms;

    private Branch $ntk;

    private User $owner;

    private Product $tea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->mms = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        $this->ntk = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('code', 'NTK')->firstOrFail();
        CompanyContext::set($this->company->id, $this->mms->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    public function test_the_order_and_shop_lists_show_only_the_picked_branch_and_its_pickups(): void
    {
        $mmsShop = $this->shop('WBMMS', $this->mms);
        $ntkShop = $this->shop('WBNTK', $this->ntk);
        $buyer = $this->branchCustomers((int) $this->mms->id, 1)[0];

        $mmsOrder = $this->order($mmsShop, (int) $buyer->id, $this->mms);
        $ntkOrder = $this->order($ntkShop, (int) $buyer->id, $this->ntk);
        // ⓘ নেত্রকোনার দোকানের অর্ডার, কিন্তু ময়মনসিংহ থেকে নিতে আসবে
        $pickupHere = $this->order($ntkShop, (int) $buyer->id, $this->mms);

        $this->choose($this->mms->id);
        $orders = $this->ids(route('commerce.order.index'), 'orders');
        $this->assertContains($mmsOrder->id, $orders);
        $this->assertContains($pickupHere->id, $orders, 'এই শাখা থেকে নিতে আসা অর্ডার দেখা যায়নি');
        $this->assertNotContains($ntkOrder->id, $orders, 'অন্য শাখার অর্ডার দেখা গেল');
        $shops = $this->ids(route('commerce.shop.index'), 'shops');
        $this->assertContains($mmsShop->id, $shops);
        $this->assertNotContains($ntkShop->id, $shops);

        $this->choose('all');
        $orders = $this->ids(route('commerce.order.index'), 'orders');
        $this->assertContains($ntkOrder->id, $orders);
        $this->assertContains($mmsOrder->id, $orders);
        $this->assertContains($ntkShop->id, $this->ids(route('commerce.shop.index'), 'shops'));
    }

    public function test_secret_fields_never_reach_the_audit_field_history(): void
    {
        $shop = $this->shop('WBSEC', $this->mms);
        $buyer = $this->branchCustomers((int) $this->mms->id, 1)[0];
        $order = $this->order($shop, (int) $buyer->id, $this->mms);

        $shop->forceFill(['feed_token' => Str::random(40), 'preview_password_hash' => bcrypt('secret-preview')])->save();
        $shop->forceFill(['feed_token' => Str::random(40)])->save();
        $order->forceFill(['pay_token' => Str::random(40)])->save();

        $this->assertSame(0, AuditFieldChange::query()->whereIn('field', ['pay_token', 'feed_token', 'preview_password_hash'])->count());
    }

    private function shop(string $code, Branch $branch): Storefront
    {
        // ⓘ মাল যেখানে আছে সেই গুদাম — এখানে প্রশ্ন দোকানের শাখা, গুদামের নয়
        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'L'.$code, 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => $code, 'name_en' => 'Web '.$code, 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        return $shop;
    }

    private function order(Storefront $shop, int $customerId, Branch $pickup): OnlineOrder
    {
        return app(OnlineOrders::class)->place($shop, [
            'customer_id' => $customerId, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'pickup_branch_id' => (int) $pickup->id,
        ], [['product_id' => $this->tea->id, 'qty' => '1']]);
    }

    /** @return list<int> */
    private function ids(string $url, string $key): array
    {
        $rows = $this->actingAs($this->owner)->get($url)->assertOk()->viewData($key);

        return collect($rows->items())->map(fn ($r) => (int) $r->id)->all();
    }

    private function choose(int|string $branch): void
    {
        $this->actingAs($this->owner->fresh())->post(route('branch.switch'), ['branch_id' => (string) $branch])->assertRedirect();
        $this->owner = $this->owner->fresh();
        CompanyContext::set($this->company->id, $this->owner->current_branch_id);
        app(DataScope::class)->forget();
        $this->app->forgetScopedInstances();
        $this->actingAs($this->owner);
    }
}
