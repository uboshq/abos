<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Prepaid;

use App\Modules\Beauty\Models\Service;
use App\Modules\Inventory\Models\Product;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ প্যাকেজ আর সদস্যপদের সারির ছক — পর্দা যত খুশি সারি পাঠায়, এখানে যাচাই, একই জিনিস জোড়া, আর ইঞ্জিনের রূপ
 *   (মালিকের আদেশ, CO ২০ ডিসেম্বর ২০২৬: "৩টা লাইনে প্যাকেজ হবে না")।
 *
 * - সারি = ['type' => service|product, 'id' => …, 'qty' => সেশন বা পরিমাণ, 'value' => সারির মোট মূল্যমান]; অঙ্ক bcmath-এ।
 * - ইঞ্জিনের `lines` = সেবা "<id>" => সেশন, পণ্য "p<id>" => পরিমাণ (সেবার চাবি আগের মতোই, তাই পুরোনো পথ অটুট)।
 * - প্রতি-সেশন মূল্য ([[unitValues()]]) = প্যাকেজের দাম × সারির মূল্যমান ÷ মোট মূল্যমান ÷ পরিমাণ — IFRS 15-এর আপেক্ষিক
 *   একক বিক্রয়মূল্যে ভাগ; বিক্রির দিনে জিনিসে বসে (snapshot), পরিকল্পনা পরে বদলালেও বদলায় না।
 */
final class PlanBuilder
{
    public const SERVICE = 'service';

    public const PRODUCT = 'product';

    public const MAX_ROWS = 100;

    public const MAX_QTY = 999;

    /**
     * @param  mixed  $rows  পর্দার সারি
     * @return list<array{type: string, id: int, qty: int, value: string}>
     */
    public function items(mixed $rows, string $field, bool $productsToo = true, bool $valued = true): array
    {
        $rows = is_array($rows) ? array_values($rows) : [];
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages([$field => __('beauty::plan.too_many', ['n' => self::MAX_ROWS])]);
        }

        $out = [];
        foreach ($rows as $i => $row) {
            $row = is_array($row) ? $row : [];
            $id = (int) ($row['id'] ?? 0);
            $qtyRaw = $row['qty'] ?? null;
            if ($id <= 0 && trim((string) ($row['unit'] ?? '')) === '') {
                continue; // ⓘ কিছু বাছা হয়নি (সংখ্যার ঘরে আগে থেকে ১ থাকে) — খালি সারি, ভুল নয়
            }
            $type = (string) ($row['type'] ?? self::SERVICE);
            $at = $field.'.'.$i;
            if (! in_array($type, $productsToo ? [self::SERVICE, self::PRODUCT] : [self::SERVICE], true)) {
                throw ValidationException::withMessages([$at.'.type' => __('beauty::plan.bad_type')]);
            }
            $known = $type === self::SERVICE
                ? Service::query()->whereKey($id)->exists()
                : Product::query()->whereKey($id)->exists();
            if (! $known) {
                throw ValidationException::withMessages([$at.'.id' => __('beauty::plan.unknown_item')]);
            }
            if (! is_numeric($qtyRaw) || (int) $qtyRaw != $qtyRaw || (int) $qtyRaw < 1 || (int) $qtyRaw > self::MAX_QTY) {
                throw ValidationException::withMessages([$at.'.qty' => __('beauty::plan.bad_qty', ['max' => self::MAX_QTY])]);
            }
            // ⭐ সারির মূল্যমান = সংখ্যা × একক দাম — সার্ভারে bcmath-এ; পর্দার দেখানো যোগে ভরসা নয় (CO, ডেমো ২০ ডিসেম্বর ২০২৬:
            //   "Body scrub × 2 দেখায় 3,000, হওয়ার কথা 6,000")। ⓘ পর্দা কেবল একক দাম পাঠায় (হাতে বদলানো যায়)।
            $unit = '0.0000';
            $value = '0.0000';
            if ($valued) {
                $raw = trim((string) ($row['unit'] ?? ''));
                if ($raw === '' || ! is_numeric($raw) || bccomp($raw, '0', 4) < 0 || bccomp($raw, '99999999', 4) > 0) {
                    throw ValidationException::withMessages([$at.'.unit' => __('beauty::plan.bad_value')]);
                }
                $unit = bcadd($raw, '0', 4);
                $value = bcmul($unit, (string) (int) $qtyRaw, 4);
            }

            $key = $type.':'.$id;
            if (isset($out[$key])) {
                // ⓘ একই সেবা দুই সারিতে — জোড়া, যাতে ইঞ্জিনের এক চাবিতে এক সংখ্যা
                $out[$key]['qty'] += (int) $qtyRaw;
                $out[$key]['value'] = bcadd($out[$key]['value'], $value, 4);
                if ($out[$key]['qty'] > self::MAX_QTY) {
                    throw ValidationException::withMessages([$at.'.qty' => __('beauty::plan.bad_qty', ['max' => self::MAX_QTY])]);
                }
                // ⓘ দুই সারির দাম আলাদা হলে গড় একক দাম (মোট মূল্যমান ঠিক থাকে)
                $out[$key]['unit'] = bcdiv($out[$key]['value'], (string) $out[$key]['qty'], 4);

                continue;
            }
            $out[$key] = ['type' => $type, 'id' => $id, 'qty' => (int) $qtyRaw, 'unit' => $unit, 'value' => $value];
        }

        return array_values($out);
    }

    /**
     * ইঞ্জিনের রূপ — সেবা "<id>", পণ্য "p<id>"।
     *
     * @param  list<array{type: string, id: int, qty: int, value?: string}>  $items
     * @return array<string, int>
     */
    public static function lines(array $items): array
    {
        $lines = [];
        foreach ($items as $it) {
            $lines[self::key($it['type'], (int) $it['id'])] = (int) $it['qty'];
        }

        return $lines;
    }

    public static function key(string $type, int $id): string
    {
        return $type === self::PRODUCT ? 'p'.$id : (string) $id;
    }

    /** @param list<array{value: string}> $items */
    public static function totalValue(array $items): string
    {
        $sum = '0.0000';
        foreach ($items as $it) {
            $sum = bcadd($sum, (string) ($it['value'] ?? '0'), 4);
        }

        return $sum;
    }

    /** মূল্যমানের চেয়ে কত % কম — মূল্যমান শূন্য হলে ০; দাম বেশি হলে ঋণাত্মক (পর্দা লাল দেখায়) */
    public static function savingPercent(string $total, string $price): string
    {
        if (bccomp($total, '0', 4) <= 0) {
            return '0.0';
        }

        return bcdiv(bcmul(bcsub($total, $price, 4), '100', 6), $total, 1);
    }

    /**
     * প্রতি-সেশন মূল্য, জিনিসের নিট দামে — চাবি => টাকা (দুই দশমিক)। মোট মূল্যমান শূন্য হলে null (ইঞ্জিন সমান ভাগ নেয়)।
     *
     * @param  mixed  $items
     * @return array<string, string>|null
     */
    public static function unitValues(mixed $items, string $net): ?array
    {
        if (! is_array($items) || $items === []) {
            return null;
        }
        $total = self::totalValue($items);
        if (bccomp($total, '0', 4) <= 0) {
            return null;
        }

        $out = [];
        foreach ($items as $it) {
            $qty = max(1, (int) ($it['qty'] ?? 1));
            $share = bcdiv(bcmul($net, (string) ($it['value'] ?? '0'), 8), $total, 8);
            $out[self::key((string) $it['type'], (int) $it['id'])] = bcadd(bcdiv($share, (string) $qty, 2), '0', 4);
        }

        return $out;
    }
}
