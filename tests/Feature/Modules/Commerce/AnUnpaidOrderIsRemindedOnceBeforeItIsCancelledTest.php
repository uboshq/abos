<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\UnpaidOrderCancels;
use App\Modules\Commerce\Support\OnlineOrderStatus;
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
 * ⭐ গ্যাপ ৪৩ — বাতিলের আগে একবার মনে করানো: সময়ের অর্ধেক পেরোলে, এখনো বাতিলের সময় না হলে, অর্ডারপ্রতি একবার;
 *    SMS-এ টাকা দেওয়ার লিংক; সময় পেরোনো অর্ডারও আগে মনে করানো, বাতিল মনে করানোর অর্ধেক সময় পরে; লিংক ছাড়া অর্ডার বাদ।
 */
final class AnUnpaidOrderIsRemindedOnceBeforeItIsCancelledTest extends TestCase
{
    use \Tests\Concerns\HasABankLeaf;
    use RefreshDatabase;

    public function test_the_buyer_is_reminded_once_halfway(): void
    {
        $this->app->instance(CustomerConsent::class, new class implements CustomerConsent
        {
            public function allows(int $customerId, string $channel): ?bool
            {
                return true;
            }
        });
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
        $list = PriceList::query()->create(['code' => 'TWEBRM', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBRM', 'name_en' => 'Web Remind', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT',
            'unpaid_cancel_hours' => 4, 'unpaid_cancel_since' => now()->subDay()]);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);
        // ⓘ আগাম টাকার ঘর দেখায় কেবল চালু গেটওয়ে থাকলে (0c8969e0e, ১৭ ডিসেম্বর ২০২৬) — এই পরীক্ষা আগের, গেটওয়ে বসাত না (rt22b)
        $method = \App\Modules\MasterData\Models\PaymentMethod::query()->create(['code' => 'WEBPRM', 'name_en' => 'Web card', 'kind' => 'card', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        \App\Modules\Commerce\Models\PaymentGateway::query()->create(['gateway' => 'sslcommerz', 'payment_method_id' => $method->id,
            'credentials' => ['store_id' => 's', 'store_password' => 'p'], 'sandbox' => true, 'is_active' => true]);

        foreach (['01719140001', '01719140002', '01719140003', '01719140004'] as $phone) {
            $this->post(route('commerce.storefront.checkout', $shop->public_id),
                ['name' => 'Remind Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        }
        [$halfway, $fresh, $late, $noLink] = OnlineOrder::query()->orderBy('id')->get()->all();
        OnlineOrder::query()->whereKey($halfway->id)->update(['created_at' => now()->subHours(3)]);
        // ⓘ রাতে সময় পেরোনো (চালনা ০৮–২১টা) — আগে মনে করানো, বাতিল পরে
        OnlineOrder::query()->whereKey($late->id)->update(['created_at' => now()->subHours(5)]);
        // ⓘ রিভিউ — টাকা দেওয়ার লিংক নেই: বাদ, দাগও নয়
        OnlineOrder::query()->whereKey($noLink->id)->update(['created_at' => now()->subHours(3), 'pay_token' => null]);

        $service = app(UnpaidOrderCancels::class);
        $this->assertSame([2, 2], $service->remindDue(), '[দাগ, পাঠানো]');
        $this->assertSame([0, 0], $service->remindDue(), 'একবারই');

        $sms = SmsOutbox::query()->where('source', 'commerce_unpaid_reminder')->orderBy('id')->get();
        $this->assertCount(2, $sms);
        $this->assertStringContainsString((string) $halfway->fresh()->pay_token, (string) $sms->first()->body);
        $this->assertNotNull($halfway->fresh()->unpaid_reminded_at);
        $this->assertNotNull($late->fresh()->unpaid_reminded_at);
        $this->assertNull($fresh->fresh()->unpaid_reminded_at);
        $this->assertNull($noLink->fresh()->unpaid_reminded_at);

        // ⓘ সদ্য মনে করানো — সময় পেরোলেও এখনই বাতিল নয়
        $service->runDue();
        $this->assertSame(OnlineOrderStatus::PLACED, $late->fresh()->status, 'মনে করানোর পরে অর্ধেক সময় অপেক্ষা');

        // ⓘ মনে করানোর দুই ঘণ্টা পরে — সময় পেরোনোটা বাতিল, অর্ধেক-পথেরটা এখনো খোলা
        OnlineOrder::query()->whereNotNull('unpaid_reminded_at')->update(['unpaid_reminded_at' => now()->subHours(2)]);
        $service->runDue();
        $this->assertSame(OnlineOrderStatus::CANCELLED, $late->fresh()->status);
        $this->assertSame(OnlineOrderStatus::PLACED, $halfway->fresh()->status);
        $this->assertSame(OnlineOrderStatus::PLACED, $noLink->fresh()->status);
    }
}
