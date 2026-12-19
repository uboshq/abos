<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\ShipmentStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৩১ — ক্রেতা নিজের পার্সেল কোথায় দেখেন: কুরিয়ার, পার্সেল নম্বর, অবস্থা।
 * ⛔ বাতিল পার্সেল দেখায় না; COD-এর অঙ্ক বা কুরিয়ারের মাশুল ক্রেতার পাতায় নয়।
 */
final class ABuyerSeesWhereTheirParcelIsTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    public function test_the_pay_page_shows_the_live_parcel_and_not_the_cancelled_one(): void
    {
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

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBPC', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBPC', 'name_en' => 'Web Parcel', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Parcel Buyer', 'phone' => '01719900051', 'fulfilment' => 'pickup', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->sole();

        $method = PaymentMethod::query()->create(['code' => 'SFPC', 'name_en' => 'Steadfast COD', 'kind' => 'mfs', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        $courier = CourierAccount::query()->create(['courier' => 'steadfast', 'payment_method_id' => $method->id, 'sandbox' => false,
            'is_active' => true, 'hook_token' => str_repeat('b', 40), 'credentials' => ['api_key' => 'k', 'secret_key' => 's']]);
        $old = ['company_id' => $company->id, 'online_order_id' => $order->id, 'courier_id' => $courier->id, 'courier' => 'steadfast'];
        Shipment::query()->create($old + ['consignment_id' => '7001', 'tracking_code' => 'SFOLDCANCEL', 'status' => ShipmentStatus::CANCELLED, 'cod_amount' => '170']);
        Shipment::query()->create($old + ['consignment_id' => '7002', 'tracking_code' => 'SFLIVE77', 'status' => ShipmentStatus::IN_TRANSIT,
            'cod_amount' => '170', 'courier_fee' => '61.5']);

        auth()->logout();
        $this->get(route('commerce.pay.show', $order->fresh()->pay_token))->assertOk()
            ->assertSee('SFLIVE77')
            ->assertSee(__('commerce::shipment.status.in_transit'))
            ->assertDontSee('SFOLDCANCEL')
            ->assertDontSee('61.5');
    }
}
