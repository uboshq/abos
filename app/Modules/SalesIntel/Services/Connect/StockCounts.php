<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\StockCount;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ ডিপোর মজুদ রাখা — পরিকল্পনার গ-৫ (নমুনা v6: "ডিপোর মজুদ · দেখবেন: NSM · দিনশেষে পণ্য ধরে কত আছে")।
 *
 * ⓘ একটা পাঠানো = ঐ দিনের পুরো ছবি, এই সংযোগের দিক থেকে: যে পণ্য এল তার পরিমাণ বসে (আগে থাকলে বদলায়); এই সংযোগ ঐ দিনে আগে
 *   যে পণ্য পাঠিয়েছিল কিন্তু এবার পাঠায়নি, সেটা উঠে যায় (শেষ হয়ে গেছে বা ভুলে পাঠানো ছিল)। অন্য সংযোগের পাঠানো পণ্যে হাত নেই।
 * ⓘ শূন্যও একটা মজুদ — "শেষ" আর "জানা নেই" আলাদা।
 */
final class StockCounts
{
    /**
     * @param  array{distributor_id: int, as_of: string, lines: array<int, string>}  $stock
     * @return array{products: int, removed: int}
     */
    public function record(ApiKey $key, array $stock): array
    {
        return DB::transaction(function () use ($key, $stock): array {
            $removed = 0;
            $gone = StockCount::query()->where('distributor_id', $stock['distributor_id'])->whereDate('as_of', $stock['as_of'])
                ->where('api_key_id', $key->id)->whereNotIn('product_id', array_keys($stock['lines']))->get();
            foreach ($gone as $row) {
                $row->delete();
                $removed++;
            }
            foreach ($stock['lines'] as $productId => $qty) {
                $row = StockCount::query()->where('distributor_id', $stock['distributor_id'])->whereDate('as_of', $stock['as_of'])
                    ->where('product_id', $productId)->lockForUpdate()->first()
                    ?? new StockCount(['distributor_id' => $stock['distributor_id'], 'as_of' => $stock['as_of'], 'product_id' => $productId]);
                $row->fill(['qty' => $qty, 'api_key_id' => $key->id])->save();
            }

            return ['products' => count($stock['lines']), 'removed' => $removed];
        });
    }
}
