<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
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
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৩০ — আগাম টাকার অর্ডারে দোকানের ঠিক করা ঘণ্টায় টাকা না এলে নিজে বাতিল; সুইচ বন্ধ থাকলে কিছুই নয়।
 * ⛔ বাদ: সময় না পেরোনো, সদ্য শুরু গেটওয়ে চেষ্টা, কিছু টাকা আসা, আটকানো, সুইচ চালুর আগের অর্ডার;
 *    ⓘ ছেড়ে যাওয়া (পুরনো) চেষ্টা আটকায় না; SMS কেবল সম্মতিতে, একবারই।
 */
final class AnUnpaidOrderIsCancelledAfterTheShopsHoursTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    public function test_only_the_old_untouched_unpaid_order_is_cancelled(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBUC', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBUC', 'name_en' => 'Web Unpaid', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $method = PaymentMethod::query()->create(['code' => 'WEBUC', 'name_en' => 'Web card', 'kind' => 'card', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        $gateway = PaymentGateway::query()->create(['gateway' => 'sslcommerz', 'payment_method_id' => $method->id,
            'credentials' => ['store_id' => 's', 'store_password' => 'p'], 'sandbox' => true, 'is_active' => true]);

        // ⓘ সম্মতি আছে — SMS যাবে
        $this->app->instance(CustomerConsent::class, new class implements CustomerConsent
        {
            public function allows(int $customerId, string $channel): ?bool
            {
                return true;
            }
        });

        foreach (['01719900031', '01719900032', '01719900033', '01719900034', '01719900035', '01719900036', '01719900037'] as $phone) {
            $this->post(route('commerce.storefront.checkout', $shop->public_id),
                ['name' => 'Unpaid Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'prepaid', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        }
        [$old, $fresh, $pending, $partly, $held, $left, $before] = OnlineOrder::query()->orderBy('id')->get()->all();
        $this->assertSame(OnlineOrder::PREPAID, $old->pay_mode);

        OnlineOrder::query()->whereKey([$old->id, $pending->id, $partly->id, $held->id, $left->id])->update(['created_at' => now()->subHours(5)]);
        // ⓘ সুইচ চালুর আগের অর্ডার
        OnlineOrder::query()->whereKey($before->id)->update(['created_at' => now()->subDays(3)]);
        OnlinePayment::query()->create(['company_id' => $company->id, 'online_order_id' => $pending->id, 'gateway_id' => $gateway->id, 'gateway' => 'sslcommerz',
            'amount' => '170', 'currency' => 'BDT', 'status' => PaymentStatus::STARTED, 'tran_id' => 'UC-PENDING']);
        OnlinePayment::query()->create(['company_id' => $company->id, 'online_order_id' => $partly->id, 'gateway_id' => $gateway->id, 'gateway' => 'sslcommerz',
            'amount' => '50', 'currency' => 'BDT', 'status' => PaymentStatus::PAID, 'tran_id' => 'UC-PARTLY']);
        $held->forceFill(['held_at' => now(), 'hold_reason' => 'Checking the address'])->save();
        // ⓘ ক্রেতা গেটওয়ে খুলে চলে গেছেন — দুই ঘণ্টা আগের "শুরু" চেষ্টা আর খোলা নয়
        $abandoned = OnlinePayment::query()->create(['company_id' => $company->id, 'online_order_id' => $left->id, 'gateway_id' => $gateway->id, 'gateway' => 'sslcommerz',
            'amount' => '170', 'currency' => 'BDT', 'status' => PaymentStatus::STARTED, 'tran_id' => 'UC-LEFT']);
        OnlinePayment::query()->whereKey($abandoned->id)->update(['created_at' => now()->subHours(2)]);

        // ⛔ সুইচ বন্ধ (ডিফল্ট) — কিছুই বাতিল নয়
        $this->artisan('commerce:unpaid-cancels')->assertSuccessful();
        $this->assertSame(0, OnlineOrder::query()->where('status', OnlineOrderStatus::CANCELLED->value)->count());

        $shop->update(['unpaid_cancel_hours' => 2, 'unpaid_cancel_since' => now()->subDay()]);
        $this->artisan('commerce:unpaid-cancels')->assertSuccessful();
        // ⓘ গ্যাপ ৪৩ রিভিউ — প্রথম দফায় কেবল মনে করানো, বাতিল নয় (মনে করানোর পরে অর্ধেক সময়)
        $this->assertSame(0, OnlineOrder::query()->where('status', OnlineOrderStatus::CANCELLED->value)->count(), 'মনে করানো ছাড়া বাতিল নয়');
        $this->assertNotNull($old->fresh()->unpaid_reminded_at);
        OnlineOrder::query()->whereNotNull('unpaid_reminded_at')->update(['unpaid_reminded_at' => now()->subHour()]);
        $this->artisan('commerce:unpaid-cancels')->assertSuccessful();

        $this->assertSame(OnlineOrderStatus::CANCELLED, $old->fresh()->status);
        $this->assertSame(OnlineOrderStatus::CANCELLED, $left->fresh()->status, 'ছেড়ে যাওয়া চেষ্টা অর্ডার চিরকাল ধরে রাখে না');
        $this->assertNotNull($old->fresh()->cancel_reason);
        foreach ([$fresh, $pending, $partly, $held, $before] as $kept) {
            $this->assertSame(OnlineOrderStatus::PLACED, $kept->fresh()->status);
        }
        $this->assertSame(2, SmsOutbox::query()->where('source', 'commerce_unpaid_cancel')->count());

        // ⓘ আবার চললেও কিছু বদলায় না — দ্বিতীয় SMS নয়
        $this->artisan('commerce:unpaid-cancels')->assertSuccessful();
        $this->assertSame(2, SmsOutbox::query()->where('source', 'commerce_unpaid_cancel')->count());
        $this->assertSame(2, OnlineOrder::query()->where('status', OnlineOrderStatus::CANCELLED->value)->count());
    }

    public function test_no_shop_starts_with_it_on(): void
    {
        $this->seed(DemoSeeder::class);
        $this->assertSame(0, Storefront::query()->whereNotNull('unpaid_cancel_hours')->count(), 'নতুন বা পুরনো কোনো দোকানে নিজে থেকে চালু নয়');
        $this->assertSame(0, Storefront::query()->whereNotNull('unpaid_cancel_since')->count());
    }
}
