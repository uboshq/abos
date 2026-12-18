<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Review;
use App\Modules\Commerce\Models\ReviewAsk;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\ReviewAsks;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ১৭ — হাতে পাওয়ার ৩ দিন পরে একবার রিভিউ চাওয়া।
 * ⛔ খুব নতুন (৩ দিনের কম) বা খুব পুরনো (১৪ দিনের বেশি) অর্ডার নয়; দুবার চললেও একবার; সব রিভিউ দেওয়া থাকলে SMS নয় (তবু "দেখা হয়েছে")।
 */
final class ABuyerIsAskedOnceForAReviewAfterHandOverTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBRA', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBRA', 'name_en' => 'Web Review Ask', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_one_sms_per_handed_over_order_inside_the_window(): void
    {
        [$a, $b, $c, $d] = $this->branchCustomers((int) $this->shop->branch_id, 4);
        foreach ([$a, $b, $c, $d] as $i => $cu) {
            $cu->forceFill(['phone' => '0171960000'.$i])->save();
        }

        $due = $this->handedOver($a, 4);
        $tooNew = $this->handedOver($b, 1);
        $tooOld = $this->handedOver($c, 20);
        $reviewed = $this->handedOver($d, 5);
        Review::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'customer_id' => $d->id,
            'online_order_id' => $reviewed->id, 'rating' => 5, 'body' => 'Good', 'status' => 'published']);

        $this->assertSame(1, app(ReviewAsks::class)->runDue());
        $this->assertSame(0, app(ReviewAsks::class)->runDue(), 'দুবার চললেও একবার');
        $this->artisan('commerce:review-asks')->assertSuccessful();

        $this->assertSame(1, SmsOutbox::query()->where('source', 'commerce_review_ask')->count());
        $this->assertTrue(SmsOutbox::query()->where('source', 'commerce_review_ask')->where('source_id', $due->id)->exists());
        $this->assertSame(ReviewAsk::SENT, ReviewAsk::query()->where('online_order_id', $due->id)->value('outcome'));
        $this->assertSame(ReviewAsk::SKIPPED, ReviewAsk::query()->where('online_order_id', $reviewed->id)->value('outcome'));
        $this->assertFalse(ReviewAsk::query()->whereIn('online_order_id', [$tooNew->id, $tooOld->id])->exists());
    }

    private function handedOver(Customer $buyer, int $daysAgo): OnlineOrder
    {
        $order = app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => (int) $buyer->id, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'pickup_branch_id' => (int) $this->shop->branch_id,
        ], [['product_id' => $this->tea->id, 'qty' => '1']]);
        $order = app(OnlineOrders::class)->markReady($order);
        $order = app(OnlineOrders::class)->handOver($order);
        $order->forceFill(['handed_over_at' => now()->subDays($daysAgo)])->save();

        return $order;
    }
}
