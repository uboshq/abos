<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\NewBuyerReadiness;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\WebBuyers;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Services\DeliveryChallanService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ ডেমো হাঁটা, 20 Dec 2026 — CO-র সিদ্ধান্ত (নিয়ম ক বহাল):
 *    (1) নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা সেটিং থেকে ([[WebBuyers::startingLimit()]]); ডিফল্ট 0 = আগের মতো।
 *    (2) সীমা ছাড়ালে পর্দায় সীমা আর অর্ডারের অঙ্ক; gateway নেই আর সীমা 0 হলে দোকানের পাতায় সতর্কতা ([[NewBuyerReadiness]])।
 *    (3) অর্ডার পাতায় "চালান বাকি" আর "চালান বানাও"; চালান ছাড়া হাতে দিলে সতর্কতা, থামায় না।
 */
final class ANewWebBuyerStartsWithTheShopsCodLimitTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        $settings = app(SettingsService::class);
        $settings->set('commerce.enabled', true);
        $settings->set('commerce.online_credit_rule', 'always');
        $settings->flush();

        $this->warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBL', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBL', 'name_en' => 'Web Limit', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $this->warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_by_default_a_new_buyer_is_born_without_a_limit_as_before(): void
    {
        $buyer = app(WebBuyers::class)->forPhone($this->shop, 'Notun', '01799000111');

        $this->assertSame(0, bccomp('0', (string) $buyer->credit_limit, 4), 'ডিফল্টে লাইভের আচরণ বদলাল');
        $this->assertNull(app(WebBuyers::class)->startingLimit());
    }

    public function test_the_setting_gives_a_new_buyer_the_starting_limit_and_an_old_buyer_keeps_theirs(): void
    {
        // ⓘ পুরনো ক্রেতা দোকানের শাখারই — ক্রেতা খোঁজা হয় কেবল দোকানের শাখায় (মালিক, ১২ ডিসেম্বর ২০২৬: প্রতি শাখায় আলাদা গ্রাহক,
        //    [[WebBuyers::known()]]); অন্য শাখার গ্রাহক নিলে নতুন গ্রাহক বানত আর তার ৫০০০ এর সঙ্গে মেলানো হত (rt22b)
        $old = Customer::query()->where('branch_id', $this->shop->branch_id)->whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->firstOrFail();
        $before = (string) $old->credit_limit;
        $this->limit('5000');

        $buyer = app(WebBuyers::class)->forPhone($this->shop, 'Notun', '01799000222');

        $this->assertSame(0, bccomp('5000', (string) $buyer->fresh()->credit_limit, 4), 'নতুন ক্রেতা শুরুর সীমা পেলেন না');
        $this->assertSame(0, bccomp($before, (string) app(WebBuyers::class)->forPhone($this->shop, 'Old', (string) $old->phone)->fresh()->credit_limit, 4), 'পুরনো ক্রেতার সীমা বদলে গেল');
    }

    public function test_a_starting_limit_that_is_not_a_plain_positive_amount_means_none(): void
    {
        foreach (['-5', 'abc', '0', '1e5', ''] as $bad) {
            $this->limit($bad);
            $this->assertNull(app(WebBuyers::class)->startingLimit(), "'{$bad}' was taken as a limit");
        }
    }

    public function test_the_refusal_names_the_limit_and_the_order_total(): void
    {
        $this->limit('100');

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Notun', 'phone' => '01799000333', 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$this->tea->id => '5'],
        ])->assertSessionHasErrors();

        $total = app(\App\Modules\Commerce\Services\TradeMembers::class)->estimate($this->shop, [['product_id' => $this->tea->id, 'qty' => '5']], null);
        $said = __('commerce::checkout.refuse.cod_over_limit', ['limit' => \App\Core\Support\Money::format('100'), 'total' => \App\Core\Support\Money::format($total)]);
        $errors = collect(session('errors')?->all() ?? [])->implode(' ');
        $this->assertStringContainsString($said, $errors, 'বার্তায় সীমা আর অর্ডারের অঙ্ক নেই');
        $this->assertSame(0, Customer::query()->where('phone', 'like', '%99000333')->count(), 'ফেরানো অর্ডারে ক্রেতা থেকে গেল');
    }

    public function test_the_shop_warns_when_a_new_buyer_cannot_order_at_all(): void
    {
        $readiness = app(NewBuyerReadiness::class);
        $this->assertTrue($readiness->newBuyersCannotOrder(), 'gateway নেই, সীমা 0 — তবু সতর্কতা নেই');

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.shop.index'))->assertOk()->assertSee('data-shop-new-buyers-blocked', false);

        $this->limit('5000');
        $this->assertFalse($readiness->newBuyersCannotOrder());
        $this->get(route('commerce.shop.index'))->assertOk()->assertDontSee('data-shop-new-buyers-blocked', false);

        $this->limit('0');
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        app(SettingsService::class)->flush();
        $this->assertFalse($readiness->newBuyersCannotOrder(), 'নিয়ম "কখনো না" — COD সীমায় মাপা হয় না');
    }

    public function test_the_order_page_shows_the_challan_is_pending_and_hand_over_warns_but_goes(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        app(SettingsService::class)->flush();
        Customer::query()->update(['credit_limit' => '1000000000']);

        $orders = app(OnlineOrders::class);
        $order = $orders->place($this->shop, [
            'customer_id' => (int) Customer::query()->orderBy('id')->value('id'), 'fulfilment' => 'delivery', 'pay_mode' => 'cod',
            'ship_name' => 'Karim', 'ship_phone' => '01711222333', 'ship_address' => 'House 5', 'ship_area' => 'Mymensingh',
        ], [['product_id' => $this->tea->id, 'qty' => '5']]);

        $this->assertTrue($order->challanPending());
        $this->get(route('commerce.order.show', $order))->assertOk()
            ->assertSee('data-order-challan-pending', false)->assertSee('data-order-make-challan', false);

        $orders->markReady($order);
        $this->post(route('commerce.order.hand_over', $order))->assertSessionHas('warning', __('commerce::order.handed_over_no_challan'));
        $this->assertSame('handed_over', $order->fresh()->status->value, 'সতর্কতা দিল কিন্তু থামাল');

        $this->challanAll($order->fresh());
        $this->assertFalse($order->fresh()->challanPending(), 'পুরো চালানের পরেও চালান বাকি দেখায়');
        $this->get(route('commerce.order.show', $order))->assertOk()->assertDontSee('data-order-challan-pending', false);
    }

    private function challanAll(OnlineOrder $online): void
    {
        $order = $online->salesOrder()->firstOrFail();
        $line = $order->lines()->firstOrFail();
        $challans = app(DeliveryChallanService::class);
        $challans->confirm($challans->create([
            'sales_order_id' => $order->id, 'customer_id' => $order->customer_id, 'warehouse_id' => $order->warehouse_id,
            'trx_date' => now()->toDateString(), 'own_transport' => true,
        ], [['product_id' => $line->product_id, 'sales_order_line_id' => $line->id, 'delivered_qty' => (string) $line->ordered_qty, 'rate' => (string) $line->rate]])->fresh());
    }

    private function limit(string $value): void
    {
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', $value);
        app(SettingsService::class)->flush();
    }
}
