<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Platform\Models\CompanyWebhook;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Jobs\SendCompanyWebhook;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Support\SalesOrderStatus;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ ডিজিটাল কমার্স D2-২ (18 Dec 2026): খোলা দোকান — লগইন ছাড়া ক্রেতা এক পাতায় অর্ডার দেন, পেমেন্ট লিংক পান।
 *
 * ⛔ এক ইঞ্জিন: অর্ডার বিক্রয় আদেশ (source online), গ্রাহক [[CustomerService]] দিয়ে, দোকানের শাখায়, ফোনে চেনা;
 *    webhook কোম্পানির "সংযোগ"-এর [[CompanyWebhook]] দিয়ে। দরজা বন্ধ থাকে: দোকান খোলা নয়, কমার্স বন্ধ, ভুল লিংক।
 */
final class ABuyerOrdersOnTheWebAndGetsALinkToPayTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private const PHONE = '01999-123457';

    private Company $company;

    private Branch $branch;

    private Storefront $shop;

    private Product $tea;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $this->company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($this->company->id, $this->branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $this->warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();

        $list = PriceList::query()->create(['code' => 'TWEB3', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);

        $this->shop = Storefront::query()->create(['code' => 'WEBP', 'name_en' => 'Web Pay', 'branch_id' => $this->branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT', 'show_sold_out' => true]);
        $this->shop->warehouses()->create(['company_id' => $this->company->id, 'warehouse_id' => $this->warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        // ⓘ নতুন ওয়েব ক্রেতার বাকির সীমা 0 — আগাম টাকার পথ লাগে, তাই একটা চালু গেটওয়ে (মালিকের ক, 17 Dec 2026)
        $bank = $this->aBankLeaf();
        $method = PaymentMethod::query()->create(['code' => 'WEBP2', 'name_en' => 'Web card', 'kind' => 'card', 'account_id' => $bank->id, 'is_active' => true]);
        PaymentGateway::query()->create(['gateway' => 'sslcommerz', 'payment_method_id' => $method->id,
            'credentials' => ['store_id' => 's', 'store_password' => 'p'], 'sandbox' => true, 'is_active' => true]);
    }

    public function test_a_guest_checks_out_on_one_page_and_lands_on_the_link_to_pay(): void
    {
        Queue::fake();
        CompanyWebhook::query()->create(['company_id' => $this->company->id, 'url' => 'https://example.com/hook', 'secret' => 'abc',
            'events' => ['online_order.placed'], 'is_active' => true]);

        $stock = app(StockService::class);
        $before = $stock->availableQty($this->tea, $this->warehouse);
        $customers = Customer::query()->count();

        $this->assertGuest();
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertOk()->assertSee('Premium Tea 250gm')->assertSee('170.00');

        $response = $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Karim Web', 'phone' => self::PHONE, 'fulfilment' => 'delivery', 'pay_mode' => 'prepaid',
            'ship_address' => 'House 9, Road 4', 'ship_area' => 'Mymensingh', 'qty' => [$this->tea->id => '2'],
        ])->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->with('salesOrder', 'customer')->latest('id')->firstOrFail();
        $response->assertRedirect(route('commerce.pay.show', $order->pay_token));

        $this->assertSame('web', $order->channel);
        $this->assertSame('unpaid', $order->payment_state);
        $this->assertSame(40, strlen((string) $order->pay_token));
        $this->assertSame(SalesOrderStatus::SOURCE_ONLINE, $order->salesOrder?->source);
        $this->assertSame($customers + 1, Customer::query()->count(), 'নতুন ফোনে নতুন গ্রাহক হলো না');
        $this->assertSame($this->branch->id, (int) $order->customer?->branch_id, 'গ্রাহক দোকানের শাখায় বসল না');
        $this->assertSame(0, bccomp(bcsub($before, '2', 4), $stock->availableQty($this->tea, $this->warehouse), 4), 'ওয়েবের অর্ডার মাল ধরল না');

        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()
            ->assertSee((string) $order->salesOrder?->document_no)->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        Queue::assertPushed(SendCompanyWebhook::class, fn (SendCompanyWebhook $job) => $job->event === 'online_order.placed'
            && $job->data['id'] === $order->public_id && ! array_key_exists('pay_token', $job->data));

        // ⓘ একই ফোন (অন্যভাবে লেখা) আবার — একই গ্রাহক, নতুন নয়
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Karim', 'phone' => '+8801999123457', 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '1'],
        ])->assertSessionHasNoErrors();
        $this->assertSame($customers + 1, Customer::query()->count(), 'একই ফোনে দ্বিতীয় গ্রাহক তৈরি হলো');
        $this->assertSame($this->branch->id, (int) OnlineOrder::query()->latest('id')->value('pickup_branch_id'));
    }

    public function test_the_door_stays_shut_for_a_shop_not_live_a_switched_off_module_or_a_wrong_link(): void
    {
        $this->get(route('commerce.pay.show', str_repeat('a', 40)))->assertNotFound();
        $this->get('/store/not-a-uuid')->assertNotFound();

        $this->shop->update(['status' => StorefrontStatus::DRAFT]);
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertNotFound();

        $this->shop->update(['status' => StorefrontStatus::LIVE]);
        // ⓘ the guest request above ran ResolveCompanyContext (no user → context cleared) and the draft door stopped before setting it
        //    again; without this the switch below was written as a company-less row, while the door reads the shop company's own row
        CompanyContext::set($this->company->id, $this->branch->id);
        app(SettingsService::class)->set('commerce.enabled', false);
        $this->get(route('commerce.storefront.show', $this->shop->public_id))->assertNotFound();
    }

    public function test_a_bot_filling_the_trap_field_or_a_bad_phone_writes_nothing(): void
    {
        $count = OnlineOrder::query()->count();
        $customers = Customer::query()->count();

        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'website' => 'http://spam', 'name' => 'Bot', 'phone' => self::PHONE, 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => '1'],
        ])->assertRedirect();
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Short', 'phone' => '12345', 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => '1'],
        ])->assertSessionHasErrors('phone');
        // ⓘ বেশি চাইলে অর্ডারও নয়, গ্রাহকও নয় — এক লেনদেন
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Greedy', 'phone' => '01888-765432', 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => '999'],
        ])->assertSessionHasErrors('lines');

        $this->assertSame($count, OnlineOrder::query()->count());
        $this->assertSame($customers, Customer::query()->count());
    }

    public function test_staff_see_the_link_on_the_order_and_can_make_one_for_an_old_order(): void
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'Old', 'phone' => self::PHONE, 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$this->tea->id => '1'],
        ])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        $order->forceFill(['pay_token' => null])->save();

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee(__('commerce::order.make_pay_link'));
        $this->post(route('commerce.order.pay_link', $order))->assertSessionHasNoErrors();

        $token = (string) $order->fresh()?->pay_token;
        $this->assertSame(40, strlen($token));
        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee(route('commerce.pay.show', $token));
    }
}
