<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\SearchWord;
use App\Modules\Commerce\Models\Storefront;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ১৫ — দোকানের খোঁজে সমার্থক শব্দ।
 *
 * ⓘ ক্রেতা যা লিখলেন তা কোনো দলের একটা শব্দের সাথে হুবহু মিললে (ছোট-বড় হাত না দেখে) দলের বাকি শব্দগুলোও খোঁজা হয়;
 *    না মিললে কেবল তাঁর লেখাটাই — আগের মতো ([[StorefrontController::filtered()]])।
 * ⛔ দলে ২ থেকে ১০টা শব্দ, প্রতিটা ৪০ অক্ষরের মধ্যে; দোকানে সর্বোচ্চ [[SearchWord::MAX_PER_SHOP]] দল; দোকানের সারি তালা দিয়ে গোনা।
 */
final class SearchWords
{
    /** @return list<string> খোঁজার শব্দগুলো — প্রথমটা ক্রেতার নিজের */
    public function terms(Storefront $shop, ?string $q): array
    {
        if ($q === null || trim($q) === '') {
            return [];
        }

        $q = mb_strtolower(trim($q));
        $terms = [$q];

        foreach (SearchWord::query()->where('storefront_id', $shop->id)->where('is_active', true)->limit(SearchWord::MAX_PER_SHOP)->get() as $group) {
            $words = $group->list();

            if (in_array($q, $words, true)) {
                $terms = array_merge($terms, $words);
            }
        }

        return array_values(array_unique($terms));
    }

    public function add(Storefront $shop, string $text, ?int $userId): SearchWord
    {
        $words = array_values(array_unique(array_filter(array_map(fn ($w) => mb_strtolower(trim($w)), explode(',', $text)), fn ($w) => $w !== '')));

        if (count($words) < 2 || count($words) > 10 || collect($words)->contains(fn ($w) => mb_strlen($w) > 40)) {
            throw ValidationException::withMessages(['words' => __('commerce::search_words.refuse.shape')]);
        }

        return DB::transaction(function () use ($shop, $words, $userId): SearchWord {
            Storefront::acrossBranches()->whereKey($shop->id)->lockForUpdate()->first();

            if (SearchWord::query()->where('storefront_id', $shop->id)->where('is_active', true)->count() >= SearchWord::MAX_PER_SHOP) {
                throw ValidationException::withMessages(['words' => __('commerce::search_words.refuse.full', ['n' => SearchWord::MAX_PER_SHOP])]);
            }

            return SearchWord::query()->create(['storefront_id' => $shop->id, 'words' => implode(', ', $words), 'is_active' => true, 'created_by' => $userId]);
        });
    }

    public function stop(SearchWord $group): void
    {
        DB::transaction(function () use ($group): void {
            SearchWord::query()->whereKey($group->id)->lockForUpdate()->first()?->update(['is_active' => false]);
        });
    }
}
