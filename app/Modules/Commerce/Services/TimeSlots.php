<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ E4 (3 Jan 2028) — পিকআপ আর ডেলিভারির সময় বাছা (Shopify "local delivery / pickup scheduling", Instacart-এর ঘরের মতো)।
 *
 * - [[offered()]]: আজ থেকে `slot_days` দিন, প্রতিদিন দোকানের ঘরগুলো; শুরু এখন + `slot_lead_minutes`-এর আগে হলে বাদ; ভরা ঘর বাদ।
 * - [[take()]]: চেকআউটে বাছা ঘর আবার যাচাই, দোকানের সারি আটকে (একই ঘরে শেষ জায়গায় দুই ক্রেতা — একজনই পান)।
 * ⓘ বাতিল অর্ডার জায়গা ধরে না। ⛔ দাম, মজুদ, চার্জ কিছুই বদলায় না — শুধু কখন।
 */
final class TimeSlots
{
    public const MAX_WINDOWS = 12;

    public const MAX_DAYS = 14;

    public const WINDOW = '/^([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-3]):[0-5]\d$/';

    /** @return list<array{value: string, date: string, window: string, label: string}> */
    public function offered(Storefront $shop, ?CarbonImmutable $now = null): array
    {
        if (! (bool) $shop->slots_on) {
            return [];
        }

        $now ??= CarbonImmutable::now();
        $earliest = $now->addMinutes((int) $shop->slot_lead_minutes);
        $windows = $this->windows($shop);
        $taken = $this->takenCounts($shop, $now->toDateString(), $now->addDays(max(1, (int) $shop->slot_days) - 1)->toDateString());
        $out = [];

        for ($d = 0; $d < min(self::MAX_DAYS, max(1, (int) $shop->slot_days)); $d++) {
            $day = $now->startOfDay()->addDays($d);

            foreach ($windows as $w) {
                $start = $day->setTimeFromTimeString(substr($w, 0, 5));

                if ($start->lt($earliest)) {
                    continue;
                }

                $key = $day->toDateString().'|'.$w;

                if ((int) $shop->slot_capacity > 0 && ($taken[$key] ?? 0) >= (int) $shop->slot_capacity) {
                    continue;
                }

                $out[] = ['value' => $key, 'date' => $day->toDateString(), 'window' => $w, 'label' => $day->translatedFormat('D, d M').' · '.$w];
            }
        }

        return $out;
    }

    /**
     * ⓘ চেকআউটের লেনদেনের ভেতরে ডাকা — দোকানের সারি আটকে গোনা, তাই শেষ জায়গা একজনই পান।
     *
     * @return array{slot_date: ?string, slot_window: ?string}
     */
    public function take(Storefront $shop, ?string $value): array
    {
        if (! (bool) $shop->slots_on) {
            return ['slot_date' => null, 'slot_window' => null];
        }

        Storefront::acrossBranches()->whereKey($shop->id)->lockForUpdate()->value('id');
        $fresh = Storefront::query()->findOrFail($shop->id);
        $pick = collect($this->offered($fresh))->firstWhere('value', (string) $value);

        if ($pick === null) {
            throw ValidationException::withMessages(['slot' => __('commerce::checkout.refuse.slot')]);
        }

        return ['slot_date' => $pick['date'], 'slot_window' => $pick['window']];
    }

    /** @return list<string> */
    public function windows(Storefront $shop): array
    {
        $out = array_values(array_filter((array) ($shop->slot_windows ?? []), fn ($w) => is_string($w) && preg_match(self::WINDOW, $w) === 1));
        sort($out);

        return array_slice($out, 0, self::MAX_WINDOWS);
    }

    /**
     * ⓘ দোকানের ফর্মের লেখা ("10:00-12:00, 16:00-18:00") → ঘরের তালিকা; ভুল হলে ফেরানো
     *
     * @return list<string>
     */
    public function parse(string $text): array
    {
        $out = [];

        foreach (preg_split('/[\s,;]+/', trim($text)) ?: [] as $w) {
            if ($w === '') {
                continue;
            }

            if (preg_match(self::WINDOW, $w) !== 1 || strcmp(substr($w, 0, 5), substr($w, 6, 5)) >= 0) {
                throw ValidationException::withMessages(['slot_windows' => __('commerce::shop.refuse.slot_window', ['w' => $w])]);
            }

            $out[$w] = $w;
        }

        if (count($out) > self::MAX_WINDOWS) {
            throw ValidationException::withMessages(['slot_windows' => __('commerce::shop.refuse.slot_many', ['n' => self::MAX_WINDOWS])]);
        }

        $out = array_values($out);
        sort($out);

        return $out;
    }

    /** @return array<string, int> "date|window" => অর্ডার */
    private function takenCounts(Storefront $shop, string $from, string $to): array
    {
        return OnlineOrder::query()->where('storefront_id', $shop->id)->whereNotNull('slot_date')
            ->whereBetween('slot_date', [$from, $to])->where('status', '!=', OnlineOrderStatus::CANCELLED->value)
            ->selectRaw('slot_date, slot_window, COUNT(*) as n')->groupBy('slot_date', 'slot_window')->get()
            ->mapWithKeys(fn ($r) => [substr((string) $r->slot_date, 0, 10).'|'.$r->slot_window => (int) $r->n])->all();
    }
}
