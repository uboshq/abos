<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services\CompanyLink;

use App\Core\Support\DocumentStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Purchase\Models\PurchaseBillLine;
use App\Modules\Purchase\Models\CompanyLink\CompanyLink;
use App\Modules\Purchase\Models\CompanyLink\LinkProduct;
use Illuminate\Support\Collection;

/**
 * ⭐ পণ্য মেলানো — নমুনা v5 পর্দা ২৪ (৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ "কোম্পানির পণ্য" মানে: এই সরবরাহকারী থেকে কোনোদিন পাকা ক্রয়বিলে কেনা পণ্য। IMS-এ কেবল এগুলোই যায় — অন্য কোম্পানির
 *   পণ্যের বিক্রি এই কোম্পানির জানার কথা নয়।
 * ⓘ কোড এক হলে নিজে মেলে (`same_code`); হাতে বসানোটা (`by_hand`) আবার আনায় বদলায় না।
 */
class ProductMatcher
{
    public function __construct(private readonly CompanyLinkClient $client) {}

    /**
     * কোম্পানির তালিকা আবার এনে কোড-এক পণ্য নিজে মেলানো।
     *
     * @return int কয়টা নতুন মিলল
     */
    public function refresh(CompanyLink $link): int
    {
        $remote = $this->client->products($link);
        $have = $link->products()->pluck('product_id')->all();
        $new = 0;

        foreach ($this->companyProducts($link) as $product) {
            if (in_array($product->id, $have, true)) {
                $row = $link->products()->where('product_id', $product->id)->first();
                if ($row !== null && isset($remote[$row->remote_code])) {
                    $row->update(['remote_name' => $remote[$row->remote_code]]);
                }

                continue;
            }
            if (isset($remote[$product->code])) {
                $link->products()->create(['product_id' => $product->id, 'remote_code' => $product->code,
                    'remote_name' => $remote[$product->code], 'how' => 'same_code']);
                $new++;
            }
        }

        return $new;
    }

    /** @return Collection<int, Product> এই সরবরাহকারী থেকে পাকা বিলে কেনা পণ্য, কোড ধরে */
    public function companyProducts(CompanyLink $link): Collection
    {
        $ids = PurchaseBillLine::query()
            ->whereHas('bill', fn ($q) => $q->where('supplier_id', $link->supplier_id)->whereIn('status', DocumentStatus::POSTED))
            ->distinct()->pluck('product_id');

        return Product::query()->whereIn('id', $ids)->orderBy('code')->get(['id', 'code', 'name_en', 'name_bn']);
    }

    /** @return array<int, string> আমার পণ্যের id → কোম্পানির কোড */
    public function codes(CompanyLink $link): array
    {
        return $link->products()->pluck('remote_code', 'product_id')->map(fn ($c) => (string) $c)->all();
    }

    /** হাতে বসানো — খালি দিলে মেলানো মুছে যায় (আবার "মেলেনি") */
    public function setByHand(CompanyLink $link, int $productId, ?string $remoteCode, ?string $remoteName = null): void
    {
        $remoteCode = $remoteCode !== null ? trim($remoteCode) : '';
        if ($remoteCode === '') {
            $link->products()->where('product_id', $productId)->delete();

            return;
        }
        LinkProduct::query()->updateOrCreate(['link_id' => $link->id, 'product_id' => $productId],
            ['remote_code' => $remoteCode, 'remote_name' => $remoteName, 'how' => 'by_hand']);
    }
}
