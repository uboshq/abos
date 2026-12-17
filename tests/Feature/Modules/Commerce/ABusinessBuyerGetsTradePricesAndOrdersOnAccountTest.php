<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\MasterData\Support\PartyKinds;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ D5গ (23 Dec 2026) — B2B দোকান:
 *    প্রাতিষ্ঠানিক (দলের ধরন B2B) লগইন করা ক্রেতা পাইকারি দাম দেখেন আর বাকিতে অর্ডার দেন (সীমা বিক্রয়ের নিয়মে),
 *    PO নম্বর অর্ডারে থাকে, সর্বনিম্ন অর্ডার মানা হয়, দ্রুত অর্ডার কোডে, আবার অর্ডার কেবল নিজেরটা;
 *    অতিথি বা সাধারণ ক্রেতা কখনো পাইকারি দাম বা বাকি পান না।
 */
final class ABusinessBuyerGetsTradePricesAndOrdersOnAccountTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $trader;

    private Customer $retail;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $shelf = PriceList::query()->create(['code' => 'TWEBB', 'name_en' => 'Web', 'is_active' => true]);
        $trade = PriceList::query()->create(['code' => 'TTRADE', 'name_en' => 'Trade', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $shelf->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        PriceListItem::query()->create(['price_list_id' => $trade->id, 'product_id' => $this->tea->id, 'price' => '150', 'valid_from' => now()->subDay()->toDateString()]);

        $this->shop = Storefront::query()->create(['code' => 'WEBB', 'name_en' => 'Web B2B', 'branch_id' => $branch->id, 'price_list_id' => $shelf->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT',
            'trade_open' => true, 'trade_price_list_id' => $trade->id, 'trade_min_order' => '1000']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $b2b = PartyType::query()->create(['code' => 'TWB', 'name_en' => 'Test Wholesale', 'name_bn' => 'পরীক্ষার পাইকারি', 'applies_to' => 'customer',
            'segment' => PartyKinds::B2B, 'is_active' => true]);
        $b2c = PartyType::query()->create(['code' => 'TRT', 'name_en' => 'Test Retail', 'name_bn' => 'পরীক্ষার সাধারণ', 'applies_to' => 'customer',
            'segment' => PartyKinds::B2C, 'is_active' => true]);

        [$this->trader, $this->retail] = Customer::query()->where('branch_id', $branch->id)->where('is_active', true)->orderBy('id')->limit(2)->get()->all();
        $this->trader->forceFill(['phone' => '01719100001', 'party_type_id' => $b2b->id, 'credit_limit' => '1000000000'])->save();
        $this->retail->forceFill(['phone' => '01719100002', 'party_type_id' => $b2c->id, 'credit_limit' => '1000000000'])->save();
    }

    public function test_a_guest_and_a_retail_buyer_see_the_shop_price_and_cannot_order_on_account(): void
    {
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('170.00')->assertDontSee('150.00');

        $this->logInAs('01719100002');
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('170.00')->assertDontSee('150.00');

        $this->checkout(['pay_mode' => OnlineOrder::ON_ACCOUNT, 'qty' => [$this->tea->id => 10]])->assertSessionHasErrors('pay_mode');
        $this->assertSame(0, OnlineOrder::query()->count());
    }

    public function test_a_business_buyer_orders_on_account_at_trade_price_with_their_po(): void
    {
        $this->logInAs('01719100001');
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('150.00')->assertSee(__('commerce::checkout.trade_badge'));

        $this->checkout(['pay_mode' => OnlineOrder::ON_ACCOUNT, 'buyer_ref' => 'PO-7781', 'qty' => [$this->tea->id => 10]])->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->with('salesOrder.lines')->sole();
        $this->assertSame((int) $this->trader->id, (int) $order->customer_id, 'লগইন করা ক্রেতার নামে — ফোনে নতুন গ্রাহক নয়');
        $this->assertSame(OnlineOrder::ON_ACCOUNT, $order->pay_mode);
        $this->assertSame('PO-7781', $order->buyer_ref);
        $this->assertSame(0, bccomp('150', (string) $order->salesOrder->lines->first()->rate, 4), 'পাইকারি দাম');
    }

    public function test_on_account_always_checks_the_credit_limit(): void
    {
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        $this->trader->forceFill(['credit_limit' => '1'])->save();
        $this->logInAs('01719100001');

        $this->checkout(['pay_mode' => OnlineOrder::ON_ACCOUNT, 'qty' => [$this->tea->id => 10]])->assertSessionHasErrors('pay_mode');
        $this->assertSame(0, OnlineOrder::query()->count());
    }

    public function test_the_trade_minimum_and_the_quick_order(): void
    {
        $this->logInAs('01719100001');

        // ⛔ 150 x 5 = 750 < 1000
        $this->checkout(['pay_mode' => OnlineOrder::ON_ACCOUNT, 'qty' => [$this->tea->id => 5]])->assertSessionHasErrors('lines');

        $this->checkout(['pay_mode' => OnlineOrder::ON_ACCOUNT, 'quick' => "NOPE-CODE 3"])->assertSessionHasErrors('quick');

        $this->checkout(['pay_mode' => OnlineOrder::ON_ACCOUNT, 'quick' => $this->tea->code." 8\n".$this->tea->code.' 2'])->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp('10', (string) OnlineOrder::query()->with('salesOrder.lines')->sole()->salesOrder->lines->sum('ordered_qty'), 4));
    }

    public function test_order_again_fills_only_own_orders_and_a_closed_trade_door_shows_shop_prices(): void
    {
        $this->logInAs('01719100001');
        $this->checkout(['pay_mode' => OnlineOrder::ON_ACCOUNT, 'qty' => [$this->tea->id => 12]])->assertSessionHasNoErrors();
        $mine = OnlineOrder::query()->sole();

        $this->get(route('commerce.storefront.show', [$this->shop->public_id, 'reorder' => $mine->id]))->assertOk()->assertSee('value="12"', false);

        $this->post(route('commerce.account.logout', $this->shop->public_id));
        $this->logInAs('01719100002');
        $this->get(route('commerce.storefront.show', [$this->shop->public_id, 'reorder' => $mine->id]))->assertOk()->assertDontSee('value="12"', false);

        $this->shop->forceFill(['trade_open' => false])->save();
        $this->post(route('commerce.account.logout', $this->shop->public_id));
        $this->logInAs('01719100001');
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('170.00')->assertDontSee('150.00');
    }

    /** @param array<string, mixed> $extra */
    private function checkout(array $extra): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Buyer', 'phone' => '01719100009', 'fulfilment' => 'pickup', ...$extra,
        ]);
    }

    private function logInAs(string $phone): void
    {
        $this->post(route('commerce.account.code', $this->shop->public_id), ['phone' => $phone])->assertSessionHasNoErrors();
        $body = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $this->post(route('commerce.account.enter', $this->shop->public_id), ['phone' => $phone, 'code' => $m[1]])
            ->assertRedirect(route('commerce.account.show', $this->shop->public_id));
    }
}
