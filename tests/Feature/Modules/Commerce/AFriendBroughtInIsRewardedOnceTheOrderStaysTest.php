<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\Referral;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\Referrals;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Services\DeliveryChallanService;
use App\Modules\Sales\Services\SalesInvoiceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ D5ছ (25 Dec 2026) — রেফারাল:
 *    লিংকে আসা একেবারে নতুন ক্রেতার গ্রাহক-সারিতে "কে আনলেন"; পুরস্কার কেবল প্রথম অর্ডার হাতে পৌঁছে ফেরতের দিন পেরোলে আর বিল পোস্ট হলে,
 *    একবারই, নির্দিষ্ট + শতকরা, স্টোর ক্রেডিটে (কাউন্টারের একই পথ); পুরনো ক্রেতা বা নিজের লিংক কিছু নয়; ফেরত চাইলে বাদ।
 */
final class AFriendBroughtInIsRewardedOnceTheOrderStaysTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $friend;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('pos.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        app(SettingsService::class)->set('commerce.return_days', 7);

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBR', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBR', 'name_en' => 'Web Ref', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT',
            'referral_on' => true, 'referral_reward' => '50', 'referral_percent' => '2', 'referral_min_order' => '100']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->friend = $this->branchCustomers((int) $branch->id, 1)[0];
        $this->friend->forceFill(['phone' => '01719300001'])->save();
        $this->code = app(Referrals::class)->codeFor($this->friend);
    }

    public function test_a_new_buyer_through_the_link_earns_the_friend_store_credit_once_after_the_return_days(): void
    {
        $order = $this->newBuyerOrders('01719300009', 2);
        $buyer = Customer::query()->findOrFail($order->customer_id);
        $this->assertSame((int) $this->friend->id, (int) $buyer->referred_by_id, 'গ্রাহকের নিজের ঘরে "কে আনলেন"');
        $row = Referral::query()->sole();

        $this->assertNull(app(Referrals::class)->settle($row->id), 'পৌঁছায়নি — অপেক্ষা');

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $orders = app(OnlineOrders::class);
        $orders->handOver($orders->markReady($order->fresh()));
        $this->assertNull(app(Referrals::class)->settle($row->id), 'ফেরতের দিন চলছে — অপেক্ষা');

        $this->travel(8)->days();
        $this->assertNull(app(Referrals::class)->settle($row->id), 'বিল নেই — অপেক্ষা');

        $buyer->forceFill(['credit_limit' => '1000000000'])->save();
        $this->bill($order, '2');

        $this->artisan('commerce:referral-rewards')->assertSuccessful();
        $this->artisan('commerce:referral-rewards')->assertSuccessful();

        $row->refresh();
        $this->assertSame(Referral::REWARDED, $row->status);
        $this->assertSame(0, bccomp('56.80', (string) $row->amount, 2), '50 + 340-এর 2%');
        $cards = GiftCard::query()->where('customer_id', $this->friend->id)->where('kind', GiftCard::CREDIT)->get();
        $this->assertCount(1, $cards, 'একবারই');
        $this->assertSame(0, bccomp('56.80', (string) $cards->first()->balance, 2));
    }

    public function test_an_old_buyer_or_ones_own_link_brings_nothing(): void
    {
        // ⓘ নিজের লিংকে নিজের ফোনে — পুরনো গ্রাহক, নিজেকে নিজে
        $this->get(route('commerce.storefront.show', [$this->shop->public_id, 'ref' => $this->code]))->assertOk();
        $this->checkout('01719300001', 1)->assertSessionHasNoErrors();

        $this->assertSame(0, Referral::query()->count());
        $this->assertNull($this->friend->fresh()->referred_by_id);

        // ⓘ অচেনা কোড চুপচাপ বাদ
        $this->get(route('commerce.storefront.show', [$this->shop->public_id, 'ref' => 'ZZZZZZZZ']))->assertOk();
        $this->assertSame(0, Referral::query()->count());
    }

    public function test_a_return_request_voids_the_reward(): void
    {
        $order = $this->newBuyerOrders('01719300008', 2);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $orders = app(OnlineOrders::class);
        $orders->handOver($orders->markReady($order->fresh()));

        OnlineReturn::query()->create(['company_id' => $order->company_id, 'online_order_id' => $order->id, 'status' => OnlineReturn::REQUESTED,
            'lines' => [['product_id' => $this->tea->id, 'qty' => '1']], 'reason' => 'did not like', 'asked_by' => 'buyer']);
        $this->travel(8)->days();

        $this->assertSame(Referral::VOID, app(Referrals::class)->settle(Referral::query()->sole()->id));
        $this->assertSame(0, GiftCard::query()->where('customer_id', $this->friend->id)->count());
    }

    private function newBuyerOrders(string $phone, int $qty): OnlineOrder
    {
        $this->get(route('commerce.storefront.show', [$this->shop->public_id, 'ref' => $this->code]))->assertOk();
        $this->checkout($phone, $qty)->assertSessionHasNoErrors();

        return OnlineOrder::query()->latest('id')->firstOrFail();
    }

    private function checkout(string $phone, int $qty): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), [
            'name' => 'New Friend', 'phone' => $phone, 'fulfilment' => 'pickup', 'qty' => [$this->tea->id => $qty],
        ]);
    }

    private function bill(OnlineOrder $order, string $qty): void
    {
        $so = $order->salesOrder()->firstOrFail();
        $line = $so->lines()->firstOrFail();
        $challans = app(DeliveryChallanService::class);
        $challan = $challans->confirm($challans->create([
            'sales_order_id' => $so->id, 'customer_id' => $so->customer_id, 'warehouse_id' => $so->warehouse_id,
            'trx_date' => now()->toDateString(), 'own_transport' => true,
        ], [['product_id' => $line->product_id, 'sales_order_line_id' => $line->id, 'delivered_qty' => $qty, 'rate' => '170']])->fresh());

        $cLine = $challan->lines()->firstOrFail();
        $invoices = app(SalesInvoiceService::class);
        $invoices->confirm($invoices->create(
            ['delivery_challan_id' => $challan->id, 'customer_id' => $challan->customer_id, 'warehouse_id' => $challan->warehouse_id, 'trx_date' => now()->toDateString()],
            [['product_id' => $cLine->product_id, 'delivery_challan_line_id' => $cLine->id, 'qty' => $qty, 'rate' => '170', 'discount' => '0']],
        ));
    }
}
