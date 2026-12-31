<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৭৫ — অর্ডারের সারি: এলাকা আর কুরিয়ার ধরে ছাঁকা; কুরিয়ারের ট্র্যাকিং CSV তুলে অনেক অর্ডার একসাথে "পাঠানো"।
 * ⛔ প্রতিটা সারি নিজে যাচাই: অচেনা অর্ডার, ফাইলে একই ট্র্যাকিং দুবার, তৈরি নয় এমন অর্ডার — কারণসহ তালিকায়, বাকিগুলো চলে।
 *    একই কুরিয়ারে একই নম্বর আবার তোলা যায় না; ভুল সারির ফাইল পুরোটাই ফেরে।
 */
final class StaffFilterTheQueueAndShipFromATrackingCsvTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    public function test_zone_and_courier_filters_and_the_tracking_csv(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন ক্রেতার শুরুর বাকি-সীমা — ক্যাশ অন ডেলিভারি সীমায় মাপা হয় (নিয়ম ক, মালিক ১৭ ডিসেম্বর ২০২৬), শূন্য মানে শূন্য (১ অক্টোবর),
        //    নতুন ক্রেতা সীমা পান কেবল দোকানের সেটিং থেকে (CO, ২০ ডিসেম্বর; ডিফল্ট ০) — এই পরীক্ষা সীমা নিয়ে নয়, তাই যথেষ্ট সীমা
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '100000');
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBQ', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBQ', 'name_en' => 'Web Queue', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        $mym = DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => 2, 'is_active' => true]);
        $dhk = DeliveryZone::query()->create(['name' => 'Dhaka city', 'areas' => 'Dhaka', 'charge' => '80', 'days' => 2, 'is_active' => true]);

        $place = function (string $name, string $phone, string $area) use ($shop, $tea): OnlineOrder {
            $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => $name, 'phone' => $phone,
                'fulfilment' => 'delivery', 'ship_address' => 'House 9', 'ship_area' => $area, 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();

            return OnlineOrder::query()->where('ship_phone', $phone)->with('salesOrder')->firstOrFail();
        };
        $a = $place('Queue Anis', '01719750001', 'Mymensingh');
        $b = $place('Queue Bably', '01719750002', 'Dhaka');
        $c = $place('Queue Chaity', '01719750003', 'Mymensingh');
        $this->assertSame($mym->id, $a->zone_id);
        $this->assertSame($dhk->id, $b->zone_id);
        app(OnlineOrders::class)->markReady($a);
        app(OnlineOrders::class)->markReady($b);
        // ⓘ $c তৈরি নয় — CSV-তে থাকলে কারণসহ ফেরে

        $method = PaymentMethod::query()->create(['code' => 'SFQ', 'name_en' => 'Steadfast COD', 'kind' => 'mfs', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        $steadfast = CourierAccount::query()->create(['courier' => 'steadfast', 'payment_method_id' => $method->id, 'sandbox' => false,
            'is_active' => true, 'hook_token' => str_repeat('q', 40), 'credentials' => ['api_key' => 'k', 'secret_key' => 's']]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.order.delivery'))->assertOk()->assertSee('data-tracking-import', false);

        // ⛔ ভুল সারির ফাইল পুরোটাই ফেরে
        $csv = fn (string $body) => UploadedFile::fake()->createWithContent('tracking.csv', $body);
        $this->post(route('commerce.order.tracking_import'), ['courier_id' => $steadfast->id, 'file' => $csv("order,tracking\n{$a->salesOrder->document_no},bad code!\n")])
            ->assertSessionHasErrors('file');
        $this->assertSame(0, Shipment::query()->count());

        // ⓘ ঠিক সারি চলে; অচেনা, দুবার, তৈরি-নয় — কারণসহ
        $rows = "order,tracking,consignment\n"
            ."{$a->salesOrder->document_no},SFQ75A,9001\n"
            ."SO-NONE-1,SFQ75X\n"
            ."{$b->salesOrder->document_no},SFQ75A\n"
            ."{$c->salesOrder->document_no},SFQ75C\n";
        $this->post(route('commerce.order.tracking_import'), ['courier_id' => $steadfast->id, 'file' => $csv($rows)])
            ->assertSessionHasNoErrors()->assertSessionHas('bulk_failed', fn (array $f) => count($f) === 3);

        $this->assertSame(OnlineOrderStatus::HANDED_OVER, $a->fresh()->status);
        $this->assertSame(OnlineOrderStatus::READY, $b->fresh()->status);
        $parcel = Shipment::query()->where('online_order_id', $a->id)->sole();
        $this->assertSame('SFQ75A', $parcel->tracking_code);
        $this->assertSame('9001', $parcel->consignment_id);
        $this->assertSame($steadfast->id, $parcel->courier_id);
        $this->assertSame(1, Shipment::query()->count());

        // ⛔ একই কুরিয়ারে একই নম্বর আবার নয়
        $this->post(route('commerce.order.tracking_import'), ['courier_id' => $steadfast->id, 'file' => $csv("{$b->salesOrder->document_no},SFQ75A\n")])
            ->assertSessionHas('bulk_failed', fn (array $f) => count($f) === 1);
        $this->assertSame(OnlineOrderStatus::READY, $b->fresh()->status);

        // ⓘ ছাঁকনি — কুরিয়ার আর এলাকা; মেলানো হয় তালিকার সারি, গোটা পাতা নয় — ছাঁকনির প্যানেলে সব ক্রেতার নাম বাছাই হিসেবে থাকে
        $rowsAre = fn (string ...$names) => fn ($orders) => $orders->pluck('ship_name')->sort()->values()->all() === $names;
        $this->get(route('commerce.order.delivery', ['courier' => (string) $steadfast->id]))->assertOk()
            ->assertSee('Queue Anis')->assertViewHas('orders', $rowsAre('Queue Anis'));
        $this->get(route('commerce.order.delivery', ['zone' => (string) $dhk->id]))->assertOk()
            ->assertSee('Queue Bably')->assertViewHas('orders', $rowsAre('Queue Bably'));
    }
}
