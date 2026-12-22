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
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ CO 18 Dec — "অর্ডারে ফোনের কোড লাগবে": ডিফল্ট বন্ধ (চেকআউট আগের মতো); চালু হলে প্রতিটা অতিথি অর্ডারে কোড,
 *    কোড SMS-এ যায়, ঠিক কোডে অর্ডার বসে; লগইন করা ক্রেতা পার।
 */
final class AShopCanAskAPhoneCodeOnEveryOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_off_by_default_and_when_on_every_guest_order_needs_the_code(): void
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
        $list = PriceList::query()->create(['code' => 'TWEBPC', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBPC', 'name_en' => 'Web Phone', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $send = fn (string $phone, array $extra = []) => $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Code Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '1'], ...$extra]);

        // ⓘ ডিফল্ট বন্ধ — কোড ছাড়াই অর্ডার
        $this->assertFalse((bool) $shop->fresh()->phone_code_required);
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertDontSee('data-cod-code', false);
        $send('01719620001')->assertSessionHasNoErrors();
        $this->assertSame(0, SmsOutbox::query()->where('source', 'commerce_cod_code')->count());

        // ⓘ চালু — প্রথমবার ফেরে, কোড SMS-এ; ভুল কোড ফেরে; ঠিক কোডে বসে
        $shop->forceFill(['phone_code_required' => true])->save();
        $send('01719620002')->assertSessionHasErrors(['phone_code' => __('commerce::cod_check.needed_all')]);
        $this->assertSame(1, OnlineOrder::query()->count());
        $body = (string) SmsOutbox::query()->where('source', 'commerce_cod_code')->where('phone', '01719620002')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $body, $m));
        $send('01719620002', ['phone_code' => $m[1] === '000000' ? '111111' : '000000'])->assertSessionHasErrors('phone_code');
        $send('01719620002', ['phone_code' => $m[1]])->assertSessionHasNoErrors();
        $this->assertSame(2, OnlineOrder::query()->count());

        // ⓘ লগইন করা ক্রেতা পার (লগইনের কোডেই ফোন যাচাই)
        $this->post(route('commerce.account.code', $shop->public_id), ['phone' => '01719620001'])->assertSessionHasNoErrors();
        $login = (string) SmsOutbox::query()->where('source', 'commerce_login')->latest('id')->value('body');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $login, $l));
        $this->post(route('commerce.account.enter', $shop->public_id), ['phone' => '01719620001', 'code' => $l[1]]);
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertDontSee('data-cod-code', false);
        $send('01719620001')->assertSessionHasNoErrors();
        $this->assertSame(3, OnlineOrder::query()->count());
    }
}
