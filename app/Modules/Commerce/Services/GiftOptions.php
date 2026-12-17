<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ E7 (4 Jan 2028) — উপহার বার্তা আর মোড়ক (Shopify gift note / Magento "Gift Options"-এর মতো)।
 *
 * - চেকআউটে "এটা উপহার" টিক, বার্তা (২৫০ অক্ষর, শুধু লেখা) আর মোড়ক চাই কি না।
 * - মোড়ক = দোকানের বাছা একটা পণ্য (`gift_wrap_product_id`); চাইলে অর্ডারে সেই পণ্যের একটা লাইন, দাম দোকানের তালিকা থেকে,
 *   মজুদ আর বিল আগের পথে ([[OnlineOrders::place()]])।
 * ⛔ মোড়কের নিজের দাম বা ছাড় নেই — ছাড় কেবল প্রোমোশনের সই-করা অফারে (মালিকের নিয়ম)।
 * ⛔ নিয়মিত অর্ডারে (D5ঙ) উপহার নয় — প্রতিবার একই বার্তা যেত।
 */
final class GiftOptions
{
    public const MAX_MESSAGE = 250;

    /**
     * ক্রেতার উপহারের ঘর যাচাই করে `$data`-তে বসায়; মোড়ক চাইলে লাইন যোগ করে ফেরত দেয়।
     *
     * @param  list<array{product_id: int, qty: string}>  $lines
     * @param  array<string, mixed>  $data
     * @return list<array{product_id: int, qty: string}>
     */
    public function lines(Request $request, Storefront $shop, array $lines, array &$data): array
    {
        $in = $request->validate([
            'is_gift' => ['nullable', 'boolean'],
            'gift_message' => ['nullable', 'string', 'max:'.self::MAX_MESSAGE],
            'gift_wrap' => ['nullable', 'boolean'],
        ]);

        $isGift = (bool) ($in['is_gift'] ?? false);
        $data['is_gift'] = $isGift;
        $data['gift_message'] = null;
        $data['gift_wrap'] = false;

        // ⓘ টিক না থাকলে বার্তা আর মোড়ক উপেক্ষা — ফর্মে লুকানো ঘরের পুরনো লেখা অর্ডারে যায় না
        if (! $isGift) {
            return $lines;
        }

        if (filled($data['repeat_every'] ?? null)) {
            throw ValidationException::withMessages(['is_gift' => __('commerce::gift.refuse.repeat')]);
        }

        $data['gift_message'] = self::plain($in['gift_message'] ?? null);

        if (! (bool) ($in['gift_wrap'] ?? false)) {
            return $lines;
        }

        $wrapId = $shop->gift_wrap_product_id === null ? null : (int) $shop->gift_wrap_product_id;
        $wrap = $wrapId === null ? null : Product::query()->find($wrapId);

        if ($wrap === null) {
            throw ValidationException::withMessages(['gift_wrap' => __('commerce::gift.refuse.no_wrap')]);
        }

        // ⓘ আগেভাগে পরিষ্কার কথা; লেনদেনের ভেতরে OnlineOrders::place() আবার যাচাই করে
        $line = app(ShopShelf::class)->lineFor($shop, $wrap);

        if (! in_array($line->state, [ShelfState::ON_SALE, ShelfState::LOW], true) || $line->price === null) {
            throw ValidationException::withMessages(['gift_wrap' => __('commerce::gift.refuse.wrap_off')]);
        }

        $data['gift_wrap'] = true;
        // ⓘ একই পণ্য আগে থাকলে OnlineOrders::mergeLines() এক লাইনে যোগ করে; নোট আগেরটা থাকে
        $lines[] = ['product_id' => $wrapId, 'qty' => '1'];
        $notes = (array) ($data['line_notes'] ?? []);
        $notes[$wrapId] ??= __('commerce::gift.wrap_note');
        $data['line_notes'] = $notes;

        return $lines;
    }

    /**
     * চেকআউটে মোড়কের ঘর: দোকানের মোড়কের পণ্য বিক্রিতে থাকলে নাম আর তাকের দাম, না হলে null (ঘর দেখায় না)।
     *
     * @return array{name: string, price: string}|null
     */
    public static function wrapOffer(Storefront $shop): ?array
    {
        $wrap = $shop->gift_wrap_product_id === null ? null : Product::query()->find((int) $shop->gift_wrap_product_id);

        if ($wrap === null) {
            return null;
        }

        $line = app(ShopShelf::class)->lineFor($shop, $wrap);

        if (! in_array($line->state, [ShelfState::ON_SALE, ShelfState::LOW], true) || $line->price === null) {
            return null;
        }

        return ['name' => app()->getLocale() === 'bn' && filled($wrap->name_bn) ? (string) $wrap->name_bn : (string) $wrap->name_en, 'price' => (string) $line->price];
    }

    /**
     * দোকানের ফর্মের মোড়কের পছন্দ — এই দোকানে প্রকাশিত পণ্য (নতুন দোকানে কিছু নয়)।
     *
     * @return array<int, string>
     */
    public static function wrapChoices(Storefront $shop): array
    {
        if (! $shop->exists) {
            return [];
        }

        $ids = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->pluck('product_id')->all();

        return Product::query()->whereIn('id', $ids)->orderBy('name_en')->get()
            ->mapWithKeys(fn (Product $p) => [(int) $p->id => $p->code.' · '.(app()->getLocale() === 'bn' && filled($p->name_bn) ? $p->name_bn : $p->name_en)])
            ->all();
    }

    /** শুধু লেখা: ট্যাগ আর নিয়ন্ত্রণ-অক্ষর বাদ, লাইন-ভাঙা থাকে, ২৫০ অক্ষরে কাটা; ফাঁকা হলে null */
    public static function plain(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = strip_tags($text);
        $text = (string) preg_replace('/[^\P{C}\n]/u', '', str_replace("\r\n", "\n", $text));
        $text = trim(mb_substr($text, 0, self::MAX_MESSAGE));

        return $text === '' ? null : $text;
    }
}
