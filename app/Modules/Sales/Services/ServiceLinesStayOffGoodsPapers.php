<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Inventory\Models\Product;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সেবা পণ্য (`is_service`) বিক্রয় আদেশ আর চালানে নয় — সরাসরি বিলে বা কাউন্টারে (CO সিদ্ধান্ত ক, ১৬–১৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ আদেশ মাল আটকায়, চালান মাল বের করে — দুইটাই গুদামের কাগজ, আর সেবার মাল নেই। ⛔ চুপচাপ বাদ দিলে আদেশ থেকে চালান হয়ে বিলে
 *   পৌঁছানো পথে সেবার লাইনটা হারাত (আয় হারাত); তাই স্পষ্ট বার্তায় থামানো। ⓘ SAP-এর আদেশে সেবা-লাইন থাকে, কিন্তু চালান এড়িয়ে
 *   সরাসরি বিলে যায় — সেই পথ পরে লাগলে এখানেই খোলা যাবে।
 */
final class ServiceLinesStayOffGoodsPapers
{
    /** @param  array<int|string, mixed>  $lines */
    public function refuse(array $lines, string $field = 'lines'): void
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($l) => (int) (is_array($l) ? ($l['product_id'] ?? 0) : 0), $lines))));
        if ($ids === []) {
            return;
        }

        $services = Product::query()->whereKey($ids)->where('is_service', true)->get(['id', 'code'])->keyBy('id');
        if ($services->isEmpty()) {
            return;
        }

        foreach ($lines as $i => $line) {
            $product = $services->get((int) (is_array($line) ? ($line['product_id'] ?? 0) : 0));
            if ($product !== null) {
                throw ValidationException::withMessages(["{$field}.{$i}.product_id" => __('sales::validation.service_not_on_goods_paper', ['code' => $product->code])]);
            }
        }
    }
}
