<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Contracts\OrderLinePricedElsewhere;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\ShopAgreedRates;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Models\PricingRule;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\DeliveryChallanService;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Sales\Services\SalesOrderService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ ডেমো হাঁটা, 20 Dec 2026: দোকানের দর 357, পণ্যের দাম 420, দাম-নিয়ম "নিচে নয়, 0%" — অনলাইন অর্ডারের বিল থেমে যেত।
 *    CO-র সিদ্ধান্ত: মান দাম = আদেশ-সারির দর, কেবল যখন বিল-সারি → চালান-সারি → আদেশ-সারি বাঁধা আর আদেশ-সারির দর দোকানের রাখা দরের সমান
 *    ([[OrderLinePricedElsewhere]], [[ShopAgreedRates]])।
 * ⛔ ঢিল নয়: বিলে হাতে নিচু দর থামে; আদেশে কেউ হাতে দর বদলালে থামে; সাধারণ আদেশ আগের মতোই থামে।
 */
final class AnOnlineOrderIsBilledAtTheShopsOwnPriceTest extends TestCase
{
    use RefreshDatabase;

    /** ⓘ পণ্যের দাম 165 (DemoSeeder) — দোকানের দর তার নিচে */
    private const SHOP_RATE = '150';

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
        $settings->set('commerce.online_credit_rule', 'never');
        $settings->set(PricingRule::POLICY, PricingRule::BLOCK);
        $settings->set(PricingRule::BELOW, true);
        $settings->set(PricingRule::ABOVE, false);
        $settings->set(PricingRule::TOLERANCE, '0');
        $settings->flush();
        Customer::query()->update(['credit_limit' => '1000000000']);

        $this->warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $this->assertSame(1, bccomp((string) $this->tea->sale_price, self::SHOP_RATE, 4), 'দৃশ্যটাই ভুল — দোকানের দর পণ্যের দামের নিচে নয়');

        // ⓘ the shop's own list — tied to a party type no ordinary customer has. A list with no customer, type or area is a GENERAL list
        //   ([[SalesPrice::listsFor()]], 5 Oct 2026), so it priced every counter order at the shop's rate and the "plain order" refusal never came;
        //   the shop reads its list by id ([[ShopShelf]]), so the online side is unchanged
        $webOnly = \App\Modules\MasterData\Models\PartyType::query()->create(['code' => 'TWEBONLY', 'name_en' => 'Web only', 'name_bn' => 'শুধু ওয়েব', 'applies_to' => 'customer']);
        $list = PriceList::query()->create(['code' => 'TWEBP', 'name_en' => 'Web', 'is_active' => true, 'party_type_id' => $webOnly->id]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => self::SHOP_RATE, 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBP', 'name_en' => 'Web Price', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $this->warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_bill_of_an_online_order_goes_at_the_shops_price(): void
    {
        $order = $this->onlineOrder();
        $this->assertSame(0, bccomp(self::SHOP_RATE, (string) ($order->placed_rates[array_key_first($order->placed_rates)] ?? '0'), 4), 'অর্ডারে দোকানের দর রাখা হয়নি');

        $bill = $this->bill($this->challanOf($order->salesOrder()->firstOrFail()), self::SHOP_RATE);

        $this->assertSame(0, bccomp(self::SHOP_RATE, (string) $bill->lines()->firstOrFail()->rate, 4));
    }

    public function test_a_rate_lowered_by_hand_on_the_bill_is_still_refused(): void
    {
        $challan = $this->challanOf($this->onlineOrder()->salesOrder()->firstOrFail());

        $this->assertRefused(fn () => $this->bill($challan, bcsub(self::SHOP_RATE, '10', 4)), 'বিলে হাতে নিচু দর পার হলো');
    }

    public function test_a_rate_changed_by_hand_on_the_sales_order_is_refused(): void
    {
        $order = $this->onlineOrder()->salesOrder()->firstOrFail();
        $line = $order->lines()->firstOrFail();
        $low = bcsub(self::SHOP_RATE, '10', 4);
        $line->forceFill(['rate' => $low])->save();

        $this->assertNull(app(OrderLinePricedElsewhere::class)->agreedRate((int) $line->id), 'আদেশে বদলানো দরকে দোকানের দর ধরা হলো');
        $this->assertRefused(fn () => $this->bill($this->challanOf($order), $low), 'আদেশে হাতে বদলানো দরে বিল পার হলো');
    }

    public function test_an_order_that_is_not_online_keeps_the_old_rule_and_commerce_off_answers_nothing(): void
    {
        $orders = app(SalesOrderService::class);
        $plain = $orders->confirm($orders->create(
            ['customer_id' => Customer::query()->orderBy('id')->value('id'), 'warehouse_id' => $this->warehouse->id, 'trx_date' => now()->toDateString()],
            [['product_id' => $this->tea->id, 'ordered_qty' => '5', 'rate' => self::SHOP_RATE]],
        ));
        $this->assertNull(app(OrderLinePricedElsewhere::class)->agreedRate((int) $plain->lines()->firstOrFail()->id));
        $this->assertRefused(fn () => $this->bill($this->challanOf($plain), self::SHOP_RATE), 'সাধারণ আদেশে নিচু দর পার হলো');

        $online = $this->onlineOrder()->salesOrder()->firstOrFail()->lines()->firstOrFail();
        app(SettingsService::class)->set('commerce.enabled', false);
        app(SettingsService::class)->flush();
        $this->assertNull(app(OrderLinePricedElsewhere::class)->agreedRate((int) $online->id), 'কমার্স বন্ধ, তবু দর জানাল');
    }

    public function test_the_snapshot_keys_each_line_by_its_number_and_product(): void
    {
        $order = $this->onlineOrder();
        $so = $order->salesOrder()->firstOrFail();
        $line = $so->lines()->firstOrFail();

        $this->assertSame([$line->line_no.':'.$line->product_id => bcadd(self::SHOP_RATE, '0', 4)], ShopAgreedRates::snapshot($so));
        $this->assertSame(0, bccomp(self::SHOP_RATE, (string) app(OrderLinePricedElsewhere::class)->agreedRate((int) $line->id), 4));
    }

    private function assertRefused(callable $bill, string $why): void
    {
        try {
            $bill();
            $this->fail($why);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors(), 'থামল দাম-নিয়মে, অন্য কিছুতে নয়');
        }
    }

    private function onlineOrder(): OnlineOrder
    {
        return app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => (int) Customer::query()->orderBy('id')->value('id'), 'fulfilment' => 'delivery', 'pay_mode' => 'cod',
            'ship_name' => 'Karim', 'ship_phone' => '01711222333', 'ship_address' => 'House 5', 'ship_area' => 'Mymensingh',
        ], [['product_id' => $this->tea->id, 'qty' => '5']])->fresh();
    }

    private function challanOf(SalesOrder $order): DeliveryChallan
    {
        $line = $order->lines()->firstOrFail();
        $challans = app(DeliveryChallanService::class);

        return $challans->confirm($challans->create([
            'sales_order_id' => $order->id, 'customer_id' => $order->customer_id, 'warehouse_id' => $order->warehouse_id,
            'trx_date' => now()->toDateString(), 'own_transport' => true,
        ], [['product_id' => $line->product_id, 'sales_order_line_id' => $line->id, 'delivered_qty' => '5', 'rate' => (string) $line->rate]])->fresh());
    }

    private function bill(DeliveryChallan $challan, string $rate): SalesInvoice
    {
        $line = $challan->lines()->firstOrFail();

        return app(SalesInvoiceService::class)->create(
            ['delivery_challan_id' => $challan->id, 'customer_id' => $challan->customer_id, 'warehouse_id' => $challan->warehouse_id, 'trx_date' => now()->toDateString()],
            [['product_id' => $line->product_id, 'delivery_challan_line_id' => $line->id, 'qty' => '5', 'rate' => $rate, 'discount' => '0']],
        );
    }
}
