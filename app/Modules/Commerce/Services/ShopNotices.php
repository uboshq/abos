<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\ShopNotice;
use App\Modules\Commerce\Models\Storefront;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ২৩ — দোকানের ওপরের ঘোষণার পট্টি, সময় ধরে (Shopify-র announcement bar-এর মতো, তবে শুরু-শেষ সহ)।
 *
 * ⓘ দোকানের প্রতিটা পাতার ওপরে ([[storefront.layout]]); একসাথে বড়জোর [[SHOWN]]টা, যেটা আগে শুরু সেটা আগে।
 * ⛔ এক দোকানে চালু ঘোষণা বড়জোর [[MAX_ACTIVE]]টা (দোকানের সারি তালা দিয়ে গোনা); শেষ শুরুর পরে; লিংক কেবল https।
 */
final class ShopNotices
{
    public const SHOWN = 3;

    public const MAX_ACTIVE = 10;

    /** @return Collection<int, ShopNotice> */
    public function current(Storefront $shop, ?CarbonInterface $at = null): Collection
    {
        $at ??= now();

        return ShopNotice::query()->where('storefront_id', $shop->id)->where('is_active', true)
            ->where('starts_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $at))
            ->orderBy('starts_at')->orderBy('id')->limit(self::SHOWN)->get();
    }

    /** @param array{starts_at: CarbonInterface, ends_at: ?CarbonInterface, text_en: string, text_bn: ?string, link_url: ?string, tone: string} $data */
    public function add(Storefront $shop, array $data, ?int $userId): ShopNotice
    {
        if ($data['ends_at'] !== null && ! $data['ends_at']->greaterThan($data['starts_at'])) {
            throw ValidationException::withMessages(['ends_at' => __('commerce::shop_notice.refuse.ends_before')]);
        }

        if ($data['link_url'] !== null && ! str_starts_with(strtolower($data['link_url']), 'https://')) {
            throw ValidationException::withMessages(['link_url' => __('commerce::shop_notice.refuse.https')]);
        }

        return DB::transaction(function () use ($shop, $data, $userId): ShopNotice {
            Storefront::acrossBranches()->whereKey($shop->id)->lockForUpdate()->first();

            if (ShopNotice::query()->where('storefront_id', $shop->id)->where('is_active', true)->count() >= self::MAX_ACTIVE) {
                throw ValidationException::withMessages(['text_en' => __('commerce::shop_notice.refuse.too_many', ['max' => self::MAX_ACTIVE])]);
            }

            return ShopNotice::query()->create([...$data, 'storefront_id' => $shop->id, 'is_active' => true, 'created_by' => $userId]);
        });
    }

    public function stop(ShopNotice $notice): void
    {
        DB::transaction(function () use ($notice): void {
            ShopNotice::query()->whereKey($notice->id)->lockForUpdate()->first()?->update(['is_active' => false]);
        });
    }
}
