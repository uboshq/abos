<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\Webhooks;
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
 * ⭐ গ্যাপ ৬৯ — ক্রেতাকে অর্ডারের SMS: সুইচ বন্ধে কিছু নয়; চালু হলে নেওয়া / পাঠানো (কুরিয়ার আর ট্র্যাকিংসহ) / পৌঁছানো —
 *    আসল আউটবক্সে, প্রতিটি একবারই।
 */
final class TheBuyerIsTextedWhenTheOrderMovesTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    public function test_order_texts_go_only_when_the_shop_switch_is_on_and_once_each(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBSM', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBSM', 'name_en' => 'Web Texts', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        $send = fn (string $phone) => $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'Text Buyer', 'phone' => $phone,
            'fulfilment' => 'delivery', 'ship_address' => 'House 1', 'ship_area' => 'Mymensingh', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1']]);
        $texts = fn () => SmsOutbox::query()->where('source', 'like', 'commerce_order_%');

        // ⓘ সুইচ বন্ধ (ডিফল্ট) — কোনো SMS নয়
        $this->assertFalse((bool) $shop->fresh()->order_sms);
        $send('01719690001')->assertSessionHasNoErrors();
        $this->assertSame(0, $texts()->count());

        // ⓘ চালু — অর্ডার নেওয়ার SMS, অর্ডার নম্বরসহ
        $shop->forceFill(['order_sms' => true])->save();
        $send('01719690002')->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->where('ship_phone', '01719690002')->firstOrFail();
        $placed = SmsOutbox::query()->where('source', 'commerce_order_placed')->sole();
        $this->assertSame('01719690002', $placed->phone);
        $this->assertSame($order->id, (int) $placed->source_id);
        $this->assertStringContainsString('Web Texts', (string) $placed->body);

        // ⓘ পাঠানো — কুরিয়ার আর ট্র্যাকিং নম্বর
        $method = PaymentMethod::query()->create(['code' => 'SFSM', 'name_en' => 'Steadfast COD', 'kind' => 'mfs', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        $courier = CourierAccount::query()->create(['courier' => 'steadfast', 'payment_method_id' => $method->id, 'sandbox' => false,
            'is_active' => true, 'hook_token' => str_repeat('t', 40), 'credentials' => ['api_key' => 'k', 'secret_key' => 's']]);
        Shipment::query()->create(['company_id' => $company->id, 'online_order_id' => $order->id, 'courier_id' => $courier->id, 'courier' => 'steadfast',
            'consignment_id' => '6901', 'tracking_code' => 'SFTXT69', 'status' => ShipmentStatus::BOOKED, 'cod_amount' => '230']);
        app(Webhooks::class)->tell($order, 'order.handed_over');
        $shipped = SmsOutbox::query()->where('source', 'commerce_order_shipped')->sole();
        $this->assertStringContainsString('SFTXT69', (string) $shipped->body);
        $this->assertStringContainsString('Steadfast', (string) $shipped->body);

        // ⓘ পৌঁছানো
        app(Webhooks::class)->tell($order, 'shipment.delivered');
        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_order_delivered')->where('source_id', $order->id)->count());

        // ⓘ একই ঘটনা আবার — দ্বিতীয় SMS নয়; অন্য ঘটনায় SMS নয়
        app(Webhooks::class)->tell($order, 'order.handed_over');
        app(Webhooks::class)->tell($order, 'shipment.delivered');
        app(Webhooks::class)->tell($order, 'order.paid');
        $this->assertSame(3, $texts()->count());
    }
}
