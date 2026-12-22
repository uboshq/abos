<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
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
 * ⭐ গ্যাপ ৬১ — বড় COD-তে ফোনের কোড: অঙ্কের নিচে লাগে না; উপরে প্রথমবার ফেরে আর কোড SMS-এ যায় (নতুন ক্রেতার ফোনেও);
 *    ভুল কোড ফেরে; ঠিক কোডে অর্ডার বসে, কোড একবারই চলে; বন্ধ (0) হলে লাগে না। কর্মী দেখেন ফোনে আগের ফেরত পার্সেল।
 */
final class BigCashOnDeliveryNeedsAPhoneCodeTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    public function test_cash_on_delivery_over_the_amount_needs_the_texted_code(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBOT', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBOT', 'name_en' => 'Web OTP', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT', 'cod_otp_over' => '400']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        $send = fn (string $phone, string $qty, array $extra = []) => $this->post(route('commerce.storefront.checkout', $shop->public_id), ['name' => 'Cod Buyer', 'phone' => $phone,
            'fulfilment' => 'delivery', 'ship_address' => 'House 1', 'ship_area' => 'Mymensingh', 'pay_mode' => 'cod', 'qty' => [$tea->id => $qty], ...$extra]);

        // ⓘ 170 + 60 = 230 — নিচে, কোড লাগে না
        $send('01719610001', '1')->assertSessionHasNoErrors();
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk();
        $this->assertSame(0, SmsOutbox::query()->where('source', 'commerce_cod_code')->count());

        // ⓘ 340 + 60 = 400 — সমান, কোড লাগে; নতুন ক্রেতার ফোনেও SMS
        $send('01719610002', '2')->assertSessionHasErrors('phone_code');
        $this->assertSame(1, OnlineOrder::query()->count());
        $sms = SmsOutbox::query()->where('source', 'commerce_cod_code')->where('phone', '01719610002')->sole();
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', (string) $sms->body, $m));

        $send('01719610002', '2', ['phone_code' => '000000' === $m[1] ? '111111' : '000000'])->assertSessionHasErrors('phone_code');
        $send('01719610002', '2', ['phone_code' => $m[1]])->assertSessionHasNoErrors();
        $this->assertSame(2, OnlineOrder::query()->count());

        // ⓘ একই কোড আবার নয়
        // ⓘ the 4th checkout from one phone inside a minute meets commerce-checkout's 3/min limit — a 429 has no session errors, so the refusal under test never ran (com2)
        $this->travel(61)->seconds();
        $send('01719610002', '2', ['phone_code' => $m[1]])->assertSessionHasErrors('phone_code');
        $this->assertSame(2, OnlineOrder::query()->count());

        // ⓘ দোকানে বন্ধ (0) হলে কোড নয়
        $shop->forceFill(['cod_otp_over' => '0'])->save();
        $send('01719610003', '2')->assertSessionHasNoErrors();

        // ⓘ কর্মী দেখেন — এই ফোনে আগের ফেরত পার্সেল
        $first = OnlineOrder::query()->where('ship_phone', '01719610001')->firstOrFail();
        $method = PaymentMethod::query()->create(['code' => 'SFOT', 'name_en' => 'Steadfast COD', 'kind' => 'mfs', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        $courier = CourierAccount::query()->create(['courier' => 'steadfast', 'payment_method_id' => $method->id, 'sandbox' => false,
            'is_active' => true, 'hook_token' => str_repeat('c', 40), 'credentials' => ['api_key' => 'k', 'secret_key' => 's']]);
        Shipment::query()->create(['company_id' => $company->id, 'online_order_id' => $first->id, 'courier_id' => $courier->id, 'courier' => 'steadfast',
            'consignment_id' => '6101', 'tracking_code' => 'SFRET61', 'status' => ShipmentStatus::RETURNED, 'cod_amount' => '230']);
        $send('01719610001', '1')->assertSessionHasNoErrors();
        $again = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->get(route('commerce.order.show', $again))->assertOk()->assertSee('data-returned-parcels="1"', false);
    }
}
