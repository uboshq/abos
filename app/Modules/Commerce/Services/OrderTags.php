<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\OnlineOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৪৪ — কর্মীর হাতের অর্ডার-ট্যাগ (Shopify order tags): লিখে বসানো, মোছা; তালিকায় ট্যাগ ধরে ছাঁকা।
 * ⓘ একই ঘর যেখানে Flow-এর নিয়ম ট্যাগ বসায় ([[Flows]]) — কর্মী পুরো তালিকা লেখেন (Flow-এরটাও মুছতে পারেন, Shopify-র মতো)।
 * ⓘ ট্যাগ: অক্ষর, সংখ্যা, ফাঁকা, - আর _; বড়জোর [[MAX_LENGTH]] অক্ষর, [[MAX_TAGS]]টা; একই ট্যাগ একবার।
 * ⛔ কেবল চিহ্ন — অর্ডারের ধাপ, টাকা, মাল কিছুই বদলায় না।
 */
final class OrderTags
{
    public const MAX_TAGS = 20;

    public const MAX_LENGTH = 30;

    /** @return list<string> */
    public static function parse(string $text): array
    {
        $tags = [];

        foreach (preg_split('/,/u', $text) ?: [] as $raw) {
            $tag = trim((string) preg_replace('/\s+/u', ' ', $raw));

            if ($tag === '') {
                continue;
            }

            if (mb_strlen($tag) > self::MAX_LENGTH || preg_match('/^[\p{L}\p{M}\p{N} _-]+$/u', $tag) !== 1) {
                throw ValidationException::withMessages(['tags' => __('commerce::order_tags.refuse.bad', ['tag' => mb_substr($tag, 0, 40), 'max' => self::MAX_LENGTH])]);
            }

            $tags[mb_strtolower($tag)] ??= $tag;
        }

        if (count($tags) > self::MAX_TAGS) {
            throw ValidationException::withMessages(['tags' => __('commerce::order_tags.refuse.too_many', ['max' => self::MAX_TAGS])]);
        }

        return array_values($tags);
    }

    /** @return list<string> */
    public function set(OnlineOrder $order, string $text): array
    {
        $tags = self::parse($text);

        DB::transaction(function () use ($order, $tags): void {
            OnlineOrder::query()->lockForUpdate()->findOrFail($order->id)->forceFill(['tags' => $tags === [] ? null : $tags])->save();
        });

        return $tags;
    }
}
