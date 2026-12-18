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
        WishlistItem::query()->where('customer_id', $quiet->id)->update(['notify' => false]);
        $this->assertSame(0, bccomp('170', (string) WishlistItem::query()->where('customer_id', $wants->id)->value('low_price'), 4), 'রাখার সময়ের দাম');

        $texts = fn () => SmsOutbox::query()->where('source', 'commerce_price_drop')->count();
        $setPrice = function (string $p) use ($price, $wishes): void {
            $price->forceFill(['price' => $p])->save();
            $wishes->runPriceDrops();
        };

        $setPrice('170');
        $this->assertSame(0, $texts());

        $price->forceFill(['price' => '150'])->save();
        $this->artisan('commerce:back-in-stock')->assertSuccessful();
        $this->assertSame(1, $texts());
        $this->assertStringContainsString('150.00', (string) SmsOutbox::query()->where('source', 'commerce_price_drop')->value('body'));
        $this->assertSame((string) $wants->phone, (string) SmsOutbox::query()->where('source', 'commerce_price_drop')->value('phone'));

        $setPrice('150');
        $this->assertSame(1, $texts(), 'একই দামে আবার নয়');

        $setPrice('200');
        $setPrice('150');
        $this->assertSame(1, $texts(), 'উঠে আবার আগের নিচুতে ফিরলে নয়');

        $setPrice('149');
        $this->assertSame(1, $texts(), '1%-এর কম নড়াচড়ায় নয়');

        $setPrice('140');
        $this->assertSame(2, $texts());
        $this->assertSame(0, bccomp('140', (string) WishlistItem::query()->where('customer_id', $wants->id)->value('low_price'), 4));
        $this->assertSame(0, SmsOutbox::query()->where('source', 'commerce_price_drop')->where('phone', $quiet->phone)->count(), 'খবর বন্ধ রাখা ক্রেতা নয়');
    }
}
