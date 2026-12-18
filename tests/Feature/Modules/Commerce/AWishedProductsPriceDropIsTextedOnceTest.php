<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\WishlistItem;
use App\Modules\Commerce\Services\Wishlists;
use App\Modules\Commerce\Support\StorefrontStatus;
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
 * ⭐ গ্যাপ ৪৭ — পছন্দের পণ্যের দাম নতুন করে কমলে SMS: রাখার সময়ের দাম মনে থাকে, কেবল নতুন নিচু দামে (1%-এর বেশি) একবার,
 *    উঠে আবার আগের নিচুতে ফিরলে নয়, খবর বন্ধ রাখা ক্রেতাকে নয়; সকালের কাজ থেকেই চলে।
 */
final class AWishedProductsPriceDropIsTextedOnceTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    public function test_only_a_new_low_price_is_texted_once(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBPD', 'name_en' => 'Web', 'is_active' => true]);
        $price = PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBPD', 'name_en' => 'Web Drops', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        [$wants, $quiet] = $this->branchCustomers((int) $branch->id, 2);
        $wants->forceFill(['phone' => '01719470001'])->save();
        $quiet->forceFill(['phone' => '01719470002'])->save();

        $wishes = app(Wishlists::class);
        $this->assertTrue($wishes->toggle($shop, $wants, (int) $tea->id));
        $this->assertTrue($wishes->toggle($shop, $quiet, (int) $tea->id));
        // ⛔ রিভিউ (abos-64) — "মজুদ ফিরলে জানান" (notify) দাম কমার সম্মতি নয়: quiet-এর notify চালু, price_alert_ok খালি
        $this->assertTrue((bool) WishlistItem::query()->where('customer_id', $quiet->id)->value('notify'));
        $wishes->setPriceAlerts($shop, $wants, true);
        $this->assertSame(0, bccomp('170', (string) WishlistItem::query()->where('customer_id', $wants->id)->value('low_price'), 4), 'price when wished');

        $texts = fn () => SmsOutbox::query()->where('source', 'commerce_price_drop')->count();
        $setPrice = function (string $p) use ($price, $wishes): void {
            $price->forceFill(['price' => $p])->save();
            $wishes->runPriceDrops();
        };

        // ⓘ দোকানের সুইচ বন্ধ (ডিফল্ট) — দাম কমলেও নয়
        $setPrice('150');
        $this->assertSame(0, $texts(), 'shop switch off by default');

        // ⓘ চালু; দোকানের ভাষা বাংলা — বাংলা নাম
        $shop->forceFill(['price_drop_sms' => true, 'default_locale' => 'bn'])->save();
        $tea->forceFill(['name_bn' => 'প্রিমিয়াম চা'])->save();
        $this->artisan('commerce:back-in-stock')->assertSuccessful();
        $this->assertSame(1, $texts());
        $body = (string) SmsOutbox::query()->where('source', 'commerce_price_drop')->value('body');
        $this->assertStringContainsString('150.00', $body);
        $this->assertStringContainsString('প্রিমিয়াম চা', $body);
        $this->assertSame((string) $wants->phone, (string) SmsOutbox::query()->where('source', 'commerce_price_drop')->value('phone'));

        // ⓘ দিনে একবার — আজ আবার কমলেও নয়, কাল পাঠানো হয় (নিচু দাম ধরে রাখা)
        $setPrice('140');
        $this->assertSame(1, $texts(), 'once a day');
        $this->travel(1)->days();
        $wishes->runPriceDrops();
        $this->assertSame(2, $texts());
        $this->assertSame(0, bccomp('140', (string) WishlistItem::query()->where('customer_id', $wants->id)->value('low_price'), 4));

        $this->travel(1)->days();
        $setPrice('140');
        $this->assertSame(2, $texts(), 'not again at the same price');
        $setPrice('200');
        $setPrice('140');
        $this->assertSame(2, $texts(), 'not when it comes back to the old low');
        $setPrice('139');
        $this->assertSame(2, $texts(), 'not for a move under 1%');

        $this->assertSame(0, SmsOutbox::query()->where('source', 'commerce_price_drop')->where('phone', $quiet->phone)->count(), 'no separate consent, no text');

        // ⓘ ক্রেতা বন্ধ করলে আর নয়
        $wishes->setPriceAlerts($shop, $wants, false);
        $this->travel(1)->days();
        $setPrice('100');
        $this->assertSame(2, $texts(), 'buyer said stop');
    }
}
