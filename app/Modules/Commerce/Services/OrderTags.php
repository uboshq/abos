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
 * ⓘ রিভিউ (abos-64) — রাখা হয় এক রূপে (ছোট হাতের), তাই ছাঁকনি বড়-ছোট মেলায়; Flow-ও একই নিয়মে আর তালায় ([[add()]]),
 *    আগের অচল ট্যাগ ফর্মে পরিষ্কার হয়ে আসে ([[clean()]]) — কর্মী সেভ করতে আটকান না।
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

            $tags[mb_strtolower($tag)] ??= mb_strtolower($tag);
        }

        if (count($tags) > self::MAX_TAGS) {
            throw ValidationException::withMessages(['tags' => __('commerce::order_tags.refuse.too_many', ['max' => self::MAX_TAGS])]);
        }

        return array_values($tags);
    }

    /** ⓘ যেকোনো লেখা থেকে চলনসই ট্যাগ: অচল চিহ্ন ফাঁকা, ছোট হাতের, দৈর্ঘ্য কাটা; কিছু না থাকলে null */
    public static function clean(string $text): ?string
    {
        $tag = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\p{M}\p{N} _-]+/u', ' ', $text)));
        $tag = mb_strtolower(trim(mb_substr($tag, 0, self::MAX_LENGTH)));

        return $tag === '' ? null : $tag;
    }

    /** ⓘ ফর্মে দেখানোর জন্য — রাখা ট্যাগ পরিষ্কার করে, একই একবার */
    public static function shown(?array $tags): string
    {
        return implode(', ', array_values(array_unique(array_filter(array_map(fn ($t) => self::clean((string) $t), $tags ?? [])))));
    }

    /**
     * ⭐ Flow-এর "ট্যাগ বসাও" ([[Flows]]) — পরিষ্কার করে, তালায়, আগেরগুলো রেখে; [[MAX_TAGS]] ভরা থাকলে বসে না।
     *
     * @return bool বসল কি না
     */
    public function add(OnlineOrder $order, string $text): bool
    {
        $tag = self::clean($text);

        if ($tag === null) {
            return false;
        }

        return DB::transaction(function () use ($order, $tag): bool {
            $fresh = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);
            $tags = array_values(array_filter(array_map(fn ($t) => self::clean((string) $t), $fresh->tags ?? [])));

            if (in_array($tag, $tags, true) || count(array_unique($tags)) >= self::MAX_TAGS) {
                return false;
            }

            $fresh->forceFill(['tags' => array_values(array_unique([...$tags, $tag]))])->save();

            return true;
        });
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
