<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\BuyerLogins;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Services\DeliveryChallanService;
use App\Modules\Sales\Services\SalesInvoiceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ২৪ — ক্রেতা নিজের বিল নিজে নামান (PDF)।
 * ⛔ ক্রেতা সেশন থেকে, ঠিকানার id থেকে নয়: লগইন ছাড়া 403; অন্য ক্রেতার সেশনে একই বিল 404; অচেনা বিল 404।
 */
final class ABuyerDownloadsOnlyTheirOwnBillTest extends TestCase
{
    use \Tests\Concerns\HasBranchCustomers;
    use RefreshDatabase;

    public function test_the_bill_opens_only_for_the_buyer_it_belongs_to(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBBL', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBBL', 'name_en' => 'Web Bills', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        // ⓘ শাখার ক্রেতা — ডেমো বীজের গ্রাহক কোম্পানি-জোড়া (branch_id null), তাই শাখায় খুঁজলে কেউ নেই; [[HasBranchCustomers]] (rt21v2/rt22b)
        [$buyer, $other] = $this->branchCustomers((int) $branch->id, 2);
        // ⓘ after the branch buyers exist — branchCustomers() may make new ones, who start at a zero limit (rt22b: challan refused 340 over 0)
        Customer::query()->update(['credit_limit' => '1000000000']);
        $orders = app(OnlineOrders::class);
        $order = $orders->place($shop, ['customer_id' => (int) $buyer->id, 'fulfilment' => 'pickup', 'pay_mode' => 'cod',
            'pickup_branch_id' => (int) $branch->id], [['product_id' => $tea->id, 'qty' => '2']]);

        $so = $order->salesOrder()->firstOrFail();
        $soLine = $so->lines()->firstOrFail();
        $challans = app(DeliveryChallanService::class);
        $challan = $challans->confirm($challans->create([
            'sales_order_id' => $so->id, 'customer_id' => $so->customer_id, 'warehouse_id' => $so->warehouse_id,
            'trx_date' => now()->toDateString(), 'own_transport' => true,
        ], [['product_id' => $soLine->product_id, 'sales_order_line_id' => $soLine->id, 'delivered_qty' => '2', 'rate' => '170']])->fresh());
        $cLine = $challan->lines()->firstOrFail();
        $invoices = app(SalesInvoiceService::class);
        $bill = $invoices->confirm($invoices->create(
            ['delivery_challan_id' => $challan->id, 'customer_id' => $challan->customer_id, 'warehouse_id' => $challan->warehouse_id, 'trx_date' => now()->toDateString()],
            [['product_id' => $cLine->product_id, 'delivery_challan_line_id' => $cLine->id, 'qty' => '2', 'rate' => '170', 'discount' => '0']],
        ));
        $orders->markReady($order->fresh());

        $url = route('commerce.account.bill', [$shop->public_id, $bill->public_id]);

        // ⛔ লগইন ছাড়া নয়
        $this->get($url)->assertForbidden();

        // ⛔ অন্য ক্রেতার সেশনে একই বিল নয় (ঠিকানার id জানলেও)
        $this->withSession([BuyerLogins::SESSION.$shop->id => (int) $other->id])->get($url)->assertNotFound();

        // ⓘ নিজের সেশনে — অ্যাকাউন্টে লিংক, আর PDF
        $this->withSession([BuyerLogins::SESSION.$shop->id => (int) $buyer->id])->get(route('commerce.account.show', $shop->public_id))
            ->assertOk()->assertSee($url, false);
        $this->withSession([BuyerLogins::SESSION.$shop->id => (int) $buyer->id])->get($url)
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        // ⛔ অচেনা বিল
        $this->withSession([BuyerLogins::SESSION.$shop->id => (int) $buyer->id])
            ->get(route('commerce.account.bill', [$shop->public_id, '00000000-0000-0000-0000-000000000000']))->assertNotFound();
    }
}
