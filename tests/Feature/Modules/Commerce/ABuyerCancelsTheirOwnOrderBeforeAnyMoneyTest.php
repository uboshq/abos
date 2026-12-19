<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\PaymentStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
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
 * ⭐ গ্যাপ ৩৩ — ক্রেতা নিজে অর্ডার বাতিল করেন (লিংক বা অ্যাকাউন্ট), কেবল দোকানের সুইচ চালু থাকলে, সময়ের ভেতরে,
 *    নতুন অর্ডারে আর কোনো টাকা না এলে বা টাকা দেওয়া না চললে। ⓘ বাতিল ইঞ্জিনের পথে — বিক্রয় আদেশও বাতিল।
 */
final class ABuyerCancelsTheirOwnOrderBeforeAnyMoneyTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (CO, 20 Dec 2026) — নিয়ম ক-তে ক্যাশ অন ডেলিভারি সীমায় মাপা হয়, আর নতুন ক্রেতা সীমা ০ নিয়ে
        //   জন্মান; এই পরীক্ষা বাকির নিয়মের নয়, তাই দোকানের নিজের সেটিংয়ে শুরুর সীমা (ch1, 20 Dec 2026)
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '1000000');
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBBC', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBBC', 'name_en' => 'Web Cancel', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_the_switch_is_off_by_default_and_nothing_is_cancelled(): void
    {
        $order = $this->order('01719300001', 'cod');

        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertDontSee('data-buyer-cancel', false);
        $this->post(route('commerce.pay.cancel', $order->pay_token))->assertSessionHasErrors('cancel');

        $this->assertSame(OnlineOrderStatus::PLACED, $order->fresh()->status);
    }

    public function test_a_new_unpaid_order_is_cancelled_from_the_pay_link_through_the_engine(): void
    {
        $this->shop->update(['buyer_cancel_minutes' => 30]);
        $order = $this->order('01719300002', 'cod');

        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertSee('data-buyer-cancel', false);
        $this->post(route('commerce.pay.cancel', $order->pay_token), ['note' => 'Ordered twice'])
            ->assertRedirect(route('commerce.pay.show', $order->pay_token))->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame(OnlineOrderStatus::CANCELLED, $order->status);
        $this->assertStringContainsString('Ordered twice', (string) $order->cancel_reason);
        $this->assertSame(SalesOrderStatus::CANCELLED, (string) $order->salesOrder->status);

        // ⓘ দ্বিতীয়বার — আর নতুন নয়
        $this->post(route('commerce.pay.cancel', $order->pay_token))->assertSessionHasErrors('cancel');
    }

    public function test_money_a_payment_under_way_a_hold_or_late_time_keeps_the_order(): void
    {
        $this->shop->update(['buyer_cancel_minutes' => 30]);

        // ⓘ গেটওয়ে আগে — চালু গেটওয়ে না থাকলে চেকআউটে "আগাম" বলে কিছু থাকে না (নিয়ম ক, 17 Dec 2026)
        $method = PaymentMethod::query()->create(['code' => 'WEBBC', 'name_en' => 'Web card', 'kind' => 'card', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        $gateway = PaymentGateway::query()->create(['gateway' => 'sslcommerz', 'payment_method_id' => $method->id,
            'credentials' => ['store_id' => 's', 'store_password' => 'p'], 'sandbox' => true, 'is_active' => true]);
        $started = $this->order('01719300003', 'prepaid');
        OnlinePayment::query()->create(['online_order_id' => $started->id, 'gateway_id' => $gateway->id, 'gateway' => 'sslcommerz', 'tran_id' => 'C000001ABCDEFGHIJKLMN0',
            'amount' => '170', 'currency' => 'BDT', 'status' => PaymentStatus::STARTED]);

        $part = $this->order('01719300004', 'prepaid');
        $part->update(['payment_state' => 'paid']);

        $held = $this->order('01719300005', 'cod');
        $held->update(['held_at' => now(), 'hold_reason' => 'Checking stock']);

        $late = $this->order('01719300006', 'cod');
        OnlineOrder::query()->whereKey($late->id)->update(['created_at' => now()->subMinutes(31)]);

        foreach ([$started, $part, $held, $late] as $order) {
            $this->post(route('commerce.pay.cancel', $order->pay_token))->assertSessionHasErrors('cancel');
            $this->assertSame(OnlineOrderStatus::PLACED, $order->fresh()->status);
        }

        // ⓘ রিভিউ — বোতামের জায়গায় কারণ
        $this->get(route('commerce.pay.show', $started->pay_token))->assertOk()->assertDontSee('data-buyer-cancel', false)
            ->assertSee(__('commerce::buyer_cancel.refuse.money'));
        $this->get(route('commerce.pay.show', $late->pay_token))->assertOk()->assertSee(__('commerce::buyer_cancel.refuse.late'));

        // ⓘ রিভিউ — তালিকায় একবারে (allowedIds) একই উত্তর, প্রতি অর্ডারের allowed()-এর মতোই
        $fresh = $this->order('01719300009', 'cod');
        $all = OnlineOrder::query()->whereIn('id', [$started->id, $part->id, $held->id, $late->id, $fresh->id])->get();
        $this->assertSame([(int) $fresh->id], app(\App\Modules\Commerce\Services\BuyerCancels::class)->allowedIds($all, $this->shop->fresh()));
    }

    public function test_the_buyer_cancels_from_their_account_but_never_someone_elses_order(): void
    {
        $this->shop->update(['buyer_cancel_minutes' => 30]);
        $mine = $this->order('01719300007', 'cod');
        $theirs = $this->order('01719300008', 'cod');

        $this->logInAs('01719300007');
        $this->get(route('commerce.account.show', $this->shop->public_id))->assertOk()->assertSee('data-buyer-cancel', false);

        $this->post(route('commerce.account.order.cancel', [$this->shop->public_id, $theirs->public_id]))->assertNotFound();
        $this->assertSame(OnlineOrderStatus::PLACED, $theirs->fresh()->status);

        $this->post(route('commerce.account.order.cancel', [$this->shop->public_id, $mine->public_id]))->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrderStatus::CANCELLED, $mine->fresh()->status);
    }

    private function order(string $phone, string $payMode): OnlineOrder
    {
        $this->post(route('commerce.storefront.checkout', $this->shop->public_id),
            ['name' => 'Cancel Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => $payMode, 'qty' => [$this->tea->id => '1']])->assertSessionHasNoErrors();

        return OnlineOrder::query()->latest('id')->firstOrFail();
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
