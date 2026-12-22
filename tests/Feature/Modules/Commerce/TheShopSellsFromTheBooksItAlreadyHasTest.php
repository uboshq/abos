<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\ShopShelf;
use App\Modules\Commerce\Services\Storefronts;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ ডিজিটাল কমার্স D1 (মালিক, ১৬ ডিসেম্বর ২০২৬): দোকান নতুন করে কিছু রাখে না।
 * দাম আসে দোকানের দামের তালিকা থেকে, মজুদ আসে দোকানের গুদাম থেকে, ধরে রাখা মাল বাদ দিয়ে।
 * দাম না থাকলে পণ্য লুকায়; পণ্যের নিজের দামে নামে না।
 */
final class TheShopSellsFromTheBooksItAlreadyHasTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    private Warehouse $warehouse;

    private PriceList $list;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $this->product = Product::query()->whereNotNull('unit_id')->where('is_active', true)->orderBy('id')->firstOrFail();
        $this->warehouse = Warehouse::query()
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', CompanyContext::branchId()))
            ->orderBy('id')->firstOrFail();
        $this->list = PriceList::query()->create(['code' => 'TWEB', 'name_en' => 'Web', 'is_active' => true]);
    }

    public function test_the_price_comes_from_the_shops_list_and_the_stock_leaves_out_what_is_held(): void
    {
        $shop = $this->liveShop();
        $before = $this->sellableNow();

        $stock = app(StockService::class);
        $stock->move(product: $this->product, warehouse: $this->warehouse, sourceType: 'test.opening', sourceId: $this->product->id, floor: '10');
        $stock->move(product: $this->product, warehouse: $this->warehouse, sourceType: 'test.order', sourceId: 1, reserved: '3');

        $line = app(ShopShelf::class)->lineFor($shop, $this->product);

        $this->assertSame('32500.0000', $line->price);
        $this->assertSame(0, bccomp($line->sellable, bcadd($before, '7', 4), 4), 'ধরে রাখা মাল বিক্রয়যোগ্য গোনা হল');
        $this->assertTrue($line->state->canBeBought());
    }

    public function test_without_a_price_on_the_list_the_product_hides_and_never_falls_back_to_its_own_price(): void
    {
        $shop = $this->liveShop(price: null);
        $this->product->forceFill(['sale_price' => '999'])->save();

        $line = app(ShopShelf::class)->lineFor($shop, $this->product);

        $this->assertNull($line->price, '⛔ দামের তালিকা ছাড়া পণ্যের নিজের দাম ওয়েবে গেল');
        $this->assertSame(ShelfState::NO_PRICE, $line->state);
        $this->assertFalse($line->state->buyerSees());
    }

    public function test_sold_out_shows_or_hides_by_the_shops_rule_and_the_window_is_kept(): void
    {
        $shop = $this->liveShop();
        $empty = Product::query()->whereNotNull('unit_id')->whereKeyNot($this->product->id)->where('is_active', true)
            ->get()->first(fn (Product $p) => bccomp(app(StockService::class)->availableQty($p, $this->warehouse), '0', 4) <= 0)
            // ⓘ ডেমো বীজে সব পণ্যের মজুদ থাকতে পারে (cm19) — তখন একটা নতুন, মজুদহীন পণ্য
            ?? Product::query()->create(['code' => 'WEB-EMPTY', 'name_en' => 'Web empty', 'name_bn' => 'Web empty',
                'unit_id' => $this->product->unit_id, 'is_active' => true]);
        $this->priceAndPlace($shop, $empty);

        $this->assertSame(ShelfState::SOLD_OUT, app(ShopShelf::class)->lineFor($shop, $empty)->state);
        $shop->forceFill(['show_sold_out' => false])->save();
        $this->assertSame(ShelfState::SOLD_OUT_HIDDEN, app(ShopShelf::class)->lineFor($shop, $empty)->state);

        StorefrontProduct::query()->where('product_id', $this->product->id)->update(['publish_from' => now()->addDay()]);
        $this->assertSame(ShelfState::OUT_OF_WINDOW, app(ShopShelf::class)->lineFor($shop, $this->product)->state);
    }

    public function test_a_shop_goes_live_only_with_a_list_a_warehouse_and_an_address(): void
    {
        $shop = $this->draftShop();
        $desk = app(Storefronts::class);

        $shop->forceFill(['price_list_id' => null])->save();
        $this->assertRefused(fn () => $desk->goLive($shop), 'দামের তালিকা ছাড়া চালু হল');

        $shop->forceFill(['price_list_id' => $this->list->id])->save();
        $this->assertRefused(fn () => $desk->goLive($shop), 'গুদাম ছাড়া চালু হল');

        $desk->addWarehouse($shop, $this->warehouse);
        $this->assertRefused(fn () => $desk->goLive($shop), 'ঠিকানা ছাড়া চালু হল');

        $desk->addDomain($shop, 'https://Shop.Example.test/');
        $desk->goLive($shop);
        $this->assertSame(StorefrontStatus::LIVE, $shop->status);
        $this->assertFalse($shop->noindex);
        $this->assertSame('shop.example.test', $shop->domains()->value('host'));

        // ⓘ close() তালা দিয়ে নতুন পড়া সারি বদলায় আর সেটাই ফেরায় (sv23) — পুরনো বস্তু পুরনোই থাকে, তাই ফেরতটা (rt22b)
        $shop = $desk->close($shop);
        $this->assertTrue($shop->noindex, 'বন্ধ দোকান গুগলে রয়ে গেল');
        $this->assertRefused(fn () => $desk->addDomain($this->draftShop('SF-2'), 'shop.example.test'), 'একই ঠিকানা দুই দোকানে বসল');
    }

    private function liveShop(?string $price = '32500'): Storefront
    {
        $shop = $this->draftShop();
        $desk = app(Storefronts::class);
        $desk->addWarehouse($shop, $this->warehouse);
        $desk->addDomain($shop, 'web-'.$shop->code.'.example.test');
        $desk->goLive($shop);

        if ($price !== null) {
            $this->priceAndPlace($shop, $this->product, $price);
        } else {
            StorefrontProduct::query()->create(['company_id' => $this->company->id, 'storefront_id' => $shop->id, 'product_id' => $this->product->id, 'published' => true]);
        }

        return $shop->refresh();
    }

    private function draftShop(string $code = 'SF-1'): Storefront
    {
        return Storefront::query()->create([
            'company_id' => $this->company->id, 'branch_id' => CompanyContext::branchId(), 'code' => $code,
            'name_en' => 'Web '.$code, 'price_list_id' => $this->list->id, 'status' => StorefrontStatus::DRAFT,
        ])->refresh();
    }

    private function priceAndPlace(Storefront $shop, Product $product, string $price = '100'): void
    {
        PriceListItem::query()->create(['price_list_id' => $this->list->id, 'product_id' => $product->id, 'price' => $price, 'valid_from' => now()->subDay()->toDateString()]);
        StorefrontProduct::query()->create(['company_id' => $this->company->id, 'storefront_id' => $shop->id, 'product_id' => $product->id, 'published' => true]);
    }

    private function sellableNow(): string
    {
        return app(StockService::class)->availableQty($this->product, $this->warehouse);
    }

    private function assertRefused(callable $act, string $why): void
    {
        try {
            $act();
        } catch (ValidationException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('⛔ '.$why);
    }
}
