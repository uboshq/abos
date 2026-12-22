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
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ বাকির সীমা "ক"-এর কিনারা, বাইরের দিক থেকে — [[AnOnlineOrderPaidAheadSkipsTheCreditLimitTest]]-এর পাশে, তার কাজ দ্বিগুণ না করে।
 *
 * ⓘ যা ধরে: আগাম টাকার অর্ডার টাকা না এলে "হাতে দেওয়া"-ও হয় না, আর টাকা এসে ফিরে গেলে আবার আটকায়; ক্যাশ অন ডেলিভারি টাকা ছাড়াই
 *   এগোয়; ফেরত দেওয়া ভুলে সীমা বা বকেয়ার কোনো অঙ্ক নেই; নিয়মের সেটিং কেবল সুপার অ্যাডমিন বদলান, তালিকার বাইরের মান বসে না;
 *   always-তে ক্যাশ অন ডেলিভারিও আটকায়, never-তে আগাম টাকাও চলে; সীমার সুইচ বন্ধে ক্যাশ অন ডেলিভারি চলে;
 *   পুরনো (pay_mode না-লেখা) অর্ডার cod।
 */
final class TheOnlineCreditRuleHoldsAtItsEdgesTest extends TestCase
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

        $list = PriceList::query()->create(['code' => 'TWEB6', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);

        $this->shop = Storefront::query()->create(['code' => 'WEBE', 'name_en' => 'Web Edge', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT', 'show_sold_out' => true]);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bank = $this->aBankLeaf();
        $method = PaymentMethod::query()->create(['code' => 'WEBP4', 'name_en' => 'Web card', 'kind' => 'card', 'account_id' => $bank->id, 'is_active' => true]);
        PaymentGateway::query()->create(['gateway' => 'sslcommerz', 'payment_method_id' => $method->id,
            'credentials' => ['store_id' => 's', 'store_password' => 'p'], 'sandbox' => true, 'is_active' => true]);
    }

    public function test_a_paid_ahead_order_is_not_handed_over_without_the_money_and_stops_again_if_it_goes_back(): void
    {
        $order = $this->place('prepaid');
        $this->actingAs($this->owner());

        $order->forceFill(['payment_state' => 'paid'])->save();
        $this->post(route('commerce.order.ready', $order))->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrderStatus::READY, $order->fresh()?->status);

        // ⓘ টাকা ফিরে গেল (ফেরত/চার্জব্যাক) — হাতে দেওয়া আবার আটকায়
        $order->forceFill(['payment_state' => 'refunded'])->save();
        $this->post(route('commerce.order.hand_over', $order))
            ->assertSessionHasErrors(['status' => __('commerce::order.refuse.not_paid_yet')]);
        $this->assertSame(OnlineOrderStatus::READY, $order->fresh()?->status);

        $order->forceFill(['payment_state' => 'paid'])->save();
        $this->post(route('commerce.order.hand_over', $order))->assertSessionHasNoErrors();
        $this->assertNotSame(OnlineOrderStatus::READY, $order->fresh()?->status);
    }

    public function test_cash_on_delivery_moves_on_without_money_in_hand(): void
    {
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        $order = $this->place('cod');
        $this->assertNotSame('paid', $order->payment_state);

        $this->actingAs($this->owner());
        $this->post(route('commerce.order.ready', $order))->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrderStatus::READY, $order->fresh()?->status);
    }

    /**
     * ⓘ ফেরানোর কথা বদলেছে CO-র সিদ্ধান্তে (২০ ডিসেম্বর ২০২৬, ccf72f015): "আপনার বাকির সীমা ৳X, এই অর্ডার ৳Y" — কিন্তু সীমা দেখে কেবল
     *   নিজের ক্রেতা: নতুন ক্রেতা (সীমা দোকানের শুরুর অঙ্ক, সবার একই) বা লগইন করা। ⛔ চেনা ফোন লিখে লগইন ছাড়া — কেবল অর্ডারের অঙ্ক,
     *   অন্যের সীমা বা বকেয়া কখনো নয় (আগের এই দাবির আসল পাহারা, এখনো বহাল)। ভুল কেবল pay_mode ঘরে।
     */
    public function test_the_refusal_shows_a_limit_only_to_a_new_buyer_and_never_someone_elses(): void
    {
        $bag = fn () => session('errors')?->getBag('default');
        $onlyPayMode = fn () => $this->assertSame([], array_values(array_diff(array_keys($bag()?->messages() ?? []), ['pay_mode'])),
            '⛔ pay_mode ছাড়া অন্য ঘরে (customer_id/credit) ভুল ফিরল — সেখানে অঙ্ক থাকে।');

        // ⓘ নতুন ক্রেতা — দোকানের শুরুর সীমা (ডিফল্ট ০) আর অর্ডারের অঙ্ক
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), $this->buyer('cod', '3'))->assertSessionHasErrors('pay_mode');
        $this->assertSame([__('commerce::checkout.refuse.cod_over_limit', ['limit' => \App\Core\Support\Money::format('0'), 'total' => \App\Core\Support\Money::format('510')])],
            $bag()?->get('pay_mode'));
        $onlyPayMode();

        // ⛔ চেনা ফোন, লগইন ছাড়া — আগের অর্ডারে ফোনটা গ্রাহক হলো; এখন কেবল অর্ডারের অঙ্ক, সীমা নয়
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), $this->buyer('cod'))->assertSessionHasNoErrors();
        app(SettingsService::class)->set('commerce.online_credit_rule', 'prepaid_free');
        $this->flushSession();
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), $this->buyer('cod', '3'))->assertSessionHasErrors('pay_mode');
        $said = $bag()?->get('pay_mode') ?? [];
        $this->assertSame([__('commerce::checkout.refuse.cod_over_limit_known', ['total' => \App\Core\Support\Money::format('510')])], $said);
        $this->assertStringNotContainsString('0.00,', implode(' ', $said), '⛔ চেনা ফোনে লগইন ছাড়া কারো সীমা দেখা গেল।');
        $onlyPayMode();
    }

    public function test_only_a_super_admin_may_change_the_rule_and_only_to_a_listed_value(): void
    {
        $settings = app(SettingsService::class);
        $this->assertTrue($settings->mayChange('commerce.online_credit_rule', $this->owner()));
        $this->assertFalse($settings->mayChange('commerce.online_credit_rule', User::query()->where('email', 'accounts@abos.test')->firstOrFail()));
        $this->assertFalse($settings->mayChange('commerce.online_credit_rule', User::query()->where('email', 'sales@abos.test')->firstOrFail()));
        $this->assertFalse($settings->mayChange('commerce.online_credit_rule', null));

        try {
            $settings->set('commerce.online_credit_rule', 'sometimes');
            $this->fail('⛔ তালিকার বাইরের নিয়ম বসে গেল।');
        } catch (\Throwable) {
            $this->assertSame('prepaid_free', $settings->get('commerce.online_credit_rule', 'prepaid_free'));
        }
    }

    public function test_always_stops_cash_on_delivery_too_and_never_lets_paying_ahead_through(): void
    {
        $settings = app(SettingsService::class);

        $settings->set('commerce.online_credit_rule', 'always');
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), $this->buyer('cod'))->assertSessionHasErrors('pay_mode');

        $settings->set('commerce.online_credit_rule', 'never');
        $this->assertSame(OnlineOrder::PREPAID, $this->place('prepaid')->pay_mode);
    }

    public function test_with_the_limit_switched_off_cash_on_delivery_goes_through(): void
    {
        app(SettingsService::class)->set('customer.credit_limit_enabled', false);

        $this->assertSame(OnlineOrder::COD, $this->place('cod')->pay_mode);
    }

    public function test_an_order_written_before_pay_mode_is_cash_on_delivery(): void
    {
        $order = $this->place('prepaid');
        DB::table('commerce_orders')->where('id', $order->id)->update(['pay_mode' => DB::raw('DEFAULT(pay_mode)')]);

        $this->assertSame(OnlineOrder::COD, $order->fresh()?->pay_mode);
    }

    private function place(string $payMode): OnlineOrder
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), $this->buyer($payMode))->assertSessionHasNoErrors();

        return OnlineOrder::query()->latest('id')->firstOrFail();
    }

    private function owner(): User
    {
        return User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function buyer(string $payMode, string $qty = '1'): array
    {
        return ['name' => 'Edge Web', 'phone' => '01999-135790', 'fulfilment' => 'pickup', 'pay_mode' => $payMode, 'qty' => [$this->tea->id => $qty]];
    }
}
