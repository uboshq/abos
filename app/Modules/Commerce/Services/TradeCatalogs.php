<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\TradeCatalog;
use App\Modules\Commerce\Models\TradeCatalogItem;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\PriceList;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ১৩ — প্রতিষ্ঠানের নিজের ক্যাটালগ: নিজের দামের তালিকা আর (চাইলে) কেবল বাছা পণ্য।
 *
 * ⓘ দাম আসে [[ShopShelf::linesFor()]]-এ — নিজের তালিকা আগে, তারপর দোকানের পাইকারি, তারপর সাধারণ; তালিকায় না থাকা পণ্য পরেরটায়।
 * ⛔ "কেবল বাছা পণ্য" চালু থাকলে বাকি পণ্য তাকে দেখায় না আর অর্ডারেও বসে না (অর্ডার একই তাক দেখে — [[OnlineOrders::place()]])।
 * ⛔ কেবল এই দোকানের B2B গ্রাহক ([[TradeBuyers]]), কোম্পানির সক্রিয় দামের তালিকা, দোকানে তোলা পণ্য।
 */
final class TradeCatalogs
{
    /** @var array<string, TradeCatalog|null> এক অনুরোধে একবার পড়া */
    private array $seen = [];

    public function __construct(private readonly TradeBuyers $trade) {}

    public function for(Storefront $shop, ?int $customerId): ?TradeCatalog
    {
        if ($customerId === null) {
            return null;
        }

        $key = $shop->id.'|'.$customerId;

        if (! array_key_exists($key, $this->seen)) {
            $this->seen[$key] = TradeCatalog::query()->where('storefront_id', $shop->id)->where('customer_id', $customerId)->where('is_active', true)->first();
        }

        return $this->seen[$key];
    }

    /** @return list<int> ক্যাটালগের পণ্যগুলো */
    public function productIds(TradeCatalog $catalog): array
    {
        return TradeCatalogItem::query()->where('trade_catalog_id', $catalog->id)->pluck('product_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  string  $codes  পণ্যের কোড, কমা বা নতুন লাইনে
     */
    public function save(Storefront $shop, Customer $customer, ?int $priceListId, bool $onlyListed, string $codes, ?int $userId): TradeCatalog
    {
        if (! $this->trade->isTrade($shop, $customer)) {
            throw ValidationException::withMessages(['customer_id' => __('commerce::trade_catalog.refuse.not_trade')]);
        }

        if ($priceListId !== null && ! PriceList::query()->whereKey($priceListId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['price_list_id' => __('commerce::trade_catalog.refuse.no_list')]);
        }
        // ⛔ a catalog's list never reprices the counter either — a GENERAL list is refused ([[ShopPriceLists]])
        \App\Modules\Commerce\Support\ShopPriceLists::assertNotGeneral($priceListId, 'price_list_id');

        $wanted = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $codes) ?: []), fn ($c) => $c !== '')));

        if (count($wanted) > TradeCatalog::MAX_ITEMS) {
            throw ValidationException::withMessages(['codes' => __('commerce::trade_catalog.refuse.too_many', ['n' => TradeCatalog::MAX_ITEMS])]);
        }

        $found = Product::query()->whereIn('code', $wanted)->pluck('id', 'code');
        $missing = array_values(array_diff($wanted, $found->keys()->all()));
        $onShelf = StorefrontProduct::query()->where('storefront_id', $shop->id)->whereIn('product_id', $found->values())->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        $notInShop = $found->filter(fn ($id) => ! in_array((int) $id, $onShelf, true))->keys()->all();

        if ($missing !== [] || $notInShop !== []) {
            throw ValidationException::withMessages(['codes' => __('commerce::trade_catalog.refuse.codes', ['codes' => implode(', ', array_slice(array_merge($missing, $notInShop), 0, 20))])]);
        }

        if ($onlyListed && $found->isEmpty()) {
            throw ValidationException::withMessages(['codes' => __('commerce::trade_catalog.refuse.empty')]);
        }

        return DB::transaction(function () use ($shop, $customer, $priceListId, $onlyListed, $found, $userId): TradeCatalog {
            $catalog = TradeCatalog::query()->where('storefront_id', $shop->id)->where('customer_id', $customer->id)->lockForUpdate()->first()
                ?? new TradeCatalog(['storefront_id' => $shop->id, 'customer_id' => $customer->id, 'created_by' => $userId]);
            $catalog->fill(['price_list_id' => $priceListId, 'only_listed' => $onlyListed, 'is_active' => true])->save();

            $keep = $found->values()->map(fn ($id) => (int) $id)->all();
            TradeCatalogItem::query()->where('trade_catalog_id', $catalog->id)->whereNotIn('product_id', $keep)->get()->each->delete();
            $have = $this->productIds($catalog);

            foreach (array_diff($keep, $have) as $productId) {
                TradeCatalogItem::query()->create(['trade_catalog_id' => $catalog->id, 'product_id' => $productId]);
            }

            unset($this->seen[$shop->id.'|'.$customer->id]);

            return $catalog;
        });
    }

    public function close(TradeCatalog $catalog): void
    {
        DB::transaction(function () use ($catalog): void {
            TradeCatalog::query()->whereKey($catalog->id)->lockForUpdate()->first()?->update(['is_active' => false]);
        });
        $this->seen = [];
    }
}
