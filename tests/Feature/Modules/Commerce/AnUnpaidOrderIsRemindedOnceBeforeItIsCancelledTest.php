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
 *    SMS-এ টাকা দেওয়ার লিংক; সময় পেরোনো অর্ডার মনে করানো নয়, বাতিল।
 */
final class AnUnpaidOrderIsRemindedOnceBeforeItIsCancelledTest extends TestCase
{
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
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBRM', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBRM', 'name_en' => 'Web Remind', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT',
            'unpaid_cancel_hours' => 4, 'unpaid_cancel_since' => now()->subDay()]);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        foreach (['01719140001', '01719140002', '01719140003'] as $phone) {
            $this->post(route('commerce.storefront.checkout', $shop->public_id),
                ['name' => 'Remind Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        }
        [$halfway, $fresh, $late] = OnlineOrder::query()->orderBy('id')->get()->all();
        OnlineOrder::query()->whereKey($halfway->id)->update(['created_at' => now()->subHours(3)]);
        OnlineOrder::query()->whereKey($late->id)->update(['created_at' => now()->subHours(5)]);

        $service = app(UnpaidOrderCancels::class);
        $this->assertSame(1, $service->remindDue());
        $this->assertSame(0, $service->remindDue(), 'একবারই');

        $sms = SmsOutbox::query()->where('source', 'commerce_unpaid_reminder')->get();
        $this->assertCount(1, $sms);
        $this->assertStringContainsString((string) $halfway->fresh()->pay_token, (string) $sms->first()->body);
        $this->assertNotNull($halfway->fresh()->unpaid_reminded_at);
        $this->assertNull($fresh->fresh()->unpaid_reminded_at);
        $this->assertNull($late->fresh()->unpaid_reminded_at);

        // ⓘ সময় পেরোনোটা বাতিল হয়, মনে করানোটা এখনো খোলা
        $service->runDue();
        $this->assertSame(OnlineOrderStatus::CANCELLED, $late->fresh()->status);
        $this->assertSame(OnlineOrderStatus::PLACED, $halfway->fresh()->status);
    }
}
