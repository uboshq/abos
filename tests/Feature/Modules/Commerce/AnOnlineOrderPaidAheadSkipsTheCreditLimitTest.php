<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ মালিক চূড়ান্ত করেছেন "ক" (17 Dec 2026, CO মারফত): অনলাইনে আগাম টাকার অর্ডারে বাকির সীমা দেখা হয় না,
 *    ক্যাশ অন ডেলিভারিতে হয়। সেটিং `commerce.online_credit_rule` (prepaid_free ডিফল্ট / always / never)।
 * ⛔ শর্ত: আগাম টাকার অর্ডার টাকা না এলে তৈরি বা হাতে দেওয়া যায় না। ⛔ ক্রেতার পাতায় বকেয়া বা সীমার অঙ্ক দেখা যায় না।
 */
final class AnOnlineOrderPaidAheadSkipsTheCreditLimitTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private Company $company;

    private Storefront $shop;

    private Product $tea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('customer.credit_limit_enabled', true);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();

        $list = PriceList::query()->create(['code' => 'TWEB5', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);

        $this->shop = Storefront::query()->create(['code' => 'WEBC', 'name_en' => 'Web Credit', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT', 'show_sold_out' => true]);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bank = $this->aBankLeaf();
        $method = PaymentMethod::query()->create(['code' => 'WEBP3', 'name_en' => 'Web card', 'kind' => 'card', 'account_id' => $bank->id, 'is_active' => true]);
        PaymentGateway::query()->create(['gateway' => 'sslcommerz', 'payment_method_id' => $method->id,
            'credentials' => ['store_id' => 's', 'store_password' => 'p'], 'sandbox' => true, 'is_active' => true]);
    }

    public function test_by_default_paying_ahead_skips_the_limit_and_cash_on_delivery_does_not(): void
    {
        $this->assertSame('prepaid_free', app(SettingsService::class)->get('commerce.online_credit_rule'));

        /*
         * ⓘ নতুন ওয়েব ক্রেতা — সীমা 0; ক্যাশ অন ডেলিভারি ফেরে, কিছুই লেখা হয় না।
         * ⓘ ফেরানোর কথা: "আপনার বাকির সীমা ৳X, এই অর্ডার ৳Y" (CO-র সিদ্ধান্ত, ২০ ডিসেম্বর ২০২৬, ccf72f015) — নতুন ক্রেতার সীমা দোকানের
         *   শুরুর অঙ্ক, সবার একই, তাই কারো গোপন অঙ্ক নয়; আগের "cod_not_allowed" কথাটা ওই সিদ্ধান্তের আগের ([[StorefrontController::codRefusal()]])
         */
        $orders = OnlineOrder::query()->count();
        $customers = Customer::query()->count();
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), $this->buyer('cod'))
            ->assertSessionHasErrors(['pay_mode' => __('commerce::checkout.refuse.cod_over_limit', ['limit' => \App\Core\Support\Money::format('0'), 'total' => \App\Core\Support\Money::format('170')])])
            ->assertSessionDoesntHaveErrors('customer_id');
        $this->assertSame($orders, OnlineOrder::query()->count());
        $this->assertSame($customers, Customer::query()->count());

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), $this->buyer('prepaid'))->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->assertSame(OnlineOrder::PREPAID, $order->pay_mode);
    }

    public function test_a_paid_ahead_order_is_not_readied_before_the_money_arrives(): void
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), $this->buyer('prepaid'))->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->post(route('commerce.order.ready', $order))->assertSessionHasErrors('status');
        $this->assertSame(OnlineOrderStatus::PLACED, $order->fresh()?->status);

        $order->forceFill(['payment_state' => 'paid'])->save();
        $this->post(route('commerce.order.ready', $order))->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrderStatus::READY, $order->fresh()?->status);
    }

    public function test_the_company_can_pick_always_or_never_instead(): void
    {
        app(SettingsService::class)->set('commerce.online_credit_rule', 'always');
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), $this->buyer('prepaid'))->assertSessionHasErrors('pay_mode');

        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), $this->buyer('cod'))->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrder::COD, OnlineOrder::query()->latest('id')->value('pay_mode'));
    }

    /** @return array<string, mixed> */
    private function buyer(string $payMode): array
    {
        return ['name' => 'Credit Web', 'phone' => '01999-246813', 'fulfilment' => 'pickup', 'pay_mode' => $payMode, 'qty' => [$this->tea->id => '1']];
    }
}
