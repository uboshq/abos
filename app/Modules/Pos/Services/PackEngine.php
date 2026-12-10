<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Modules\Inventory\Models\Product;
use App\Modules\Pos\Models\BusinessKind;
use App\Modules\Pos\Models\CategoryKind;
use App\Modules\Pos\Models\KindField;
use App\Modules\Pos\Models\KindSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ⭐ প্যাক ইঞ্জিন — POS-এর সবচেয়ে ভেতরের নিয়ম (মালিক, ৪ ডিসেম্বর ২০২৬; পরিকল্পনা ধাপ ১, ইঞ্জিন ১২)।
 *
 *   ১. কোথায় কোন ধরন চালু — কাউন্টার > শাখা > কোম্পানি; নিচের স্তরে সারি না থাকলে উপরেরটা; কোথাও না থাকলে বন্ধ।
 *   ২. পণ্য কোন ধরনের — পণ্যের শ্রেণি থেকে ([[CategoryKind]])।
 *   ৩. বিলের সারিতে কোন ঘর আসবে — পণ্যের ধরনের ঘর, কেবল ধরনটা ওই কাউন্টারে চালু থাকলে। ⛔ বন্ধ প্যাকের একটা ঘরও আসে না।
 *   ৪. দরকারি ঘর খালি বা ভুল হলে বাংলায় কারণ — পর্দা পরিশোধ বন্ধ রাখে, ⛔ সার্ভারও এখানে ফিরিয়ে দেয় (পর্দা এড়িয়ে আসা বিলও)।
 *
 * ⓘ সংখ্যা বা মাপের ঘর টাকা নয় (গেজ, দৈর্ঘ্য, ওজন) — তবু ভগ্নাংশে পড়া হয় না, লেখাটাই সংখ্যা কিনা দেখা হয়।
 */
final class PackEngine
{
    /**
     * এই কাউন্টারে চালু ধরন।
     *
     * @return Collection<int, BusinessKind> চাবি = business_kind_id
     */
    public function enabledKinds(int $companyId, ?int $branchId = null, ?int $tillId = null): Collection
    {
        $rows = KindSetting::query()->withoutGlobalScope('company')
            ->where('company_id', $companyId)
            ->where(function ($q) use ($branchId, $tillId): void {
                $q->where(fn ($w) => $w->whereNull('branch_id')->whereNull('cash_till_id'));
                if ($branchId !== null) {
                    $q->orWhere(fn ($w) => $w->where('branch_id', $branchId)->whereNull('cash_till_id'));
                }
                if ($tillId !== null) {
                    $q->orWhere('cash_till_id', $tillId);
                }
            })
            ->get();

        // কাউন্টার (৩) > শাখা (২) > কোম্পানি (১) — প্রতিটা ধরনে সবচেয়ে কাছের স্তরের সিদ্ধান্ত
        $decided = [];
        foreach ($rows as $row) {
            $level = $row->cash_till_id !== null ? 3 : ($row->branch_id !== null ? 2 : 1);
            $id = (int) $row->business_kind_id;
            if (! isset($decided[$id]) || $decided[$id][0] < $level) {
                $decided[$id] = [$level, (bool) $row->enabled];
            }
        }

        $on = array_keys(array_filter($decided, fn (array $d): bool => $d[1]));

        return BusinessKind::query()->visibleTo($companyId)->where('is_active', true)
            ->whereIn('id', $on)->orderBy('sort')->get()->keyBy('id');
    }

    /** পণ্যটা কোন ধরনের — শ্রেণি থেকে; শ্রেণি কোনো ধরনে বাঁধা না থাকলে নাল (সাধারণ পণ্য, বাড়তি ঘর নেই) */
    public function kindOf(Product $product): ?BusinessKind
    {
        if ($product->category_id === null) {
            return null;
        }

        /** @var BusinessKind|null $kind */
        $kind = CategoryKind::query()->withoutGlobalScope('company')
            ->where('company_id', $product->company_id)
            ->where('product_category_id', $product->category_id)
            ->first()?->kind;

        return $kind;
    }

    /**
     * বিলের সারিতে এই পণ্যের ঘর — ধরনটা এই কাউন্টারে চালু থাকলে; নইলে খালি।
     *
     * @return Collection<int, KindField>
     */
    public function fieldsFor(Product $product, ?int $branchId = null, ?int $tillId = null): Collection
    {
        $kind = $this->kindOf($product);
        if ($kind === null || ! $this->enabledKinds((int) $product->company_id, $branchId, $tillId)->has($kind->id)) {
            return collect();
        }

        return KindField::query()->where('business_kind_id', $kind->id)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $product->company_id))
            ->orderBy('sort')->get();
    }

    /**
     * সারির ঘর যাচাই — খালি দরকারি ঘর, তালিকার বাইরের বাছাই, সংখ্যা নয় এমন সংখ্যা, ভুল তারিখ।
     *
     * @param  array<string, mixed>  $values  ঘরের চাবি => লেখা
     * @return list<string> বাংলা কারণ; খালি = ঠিক আছে
     */
    public function refusals(Product $product, array $values, ?int $branchId = null, ?int $tillId = null): array
    {
        $out = [];
        $name = (string) ($product->name_bn ?: $product->name_en ?: $product->code);

        foreach ($this->fieldsFor($product, $branchId, $tillId) as $field) {
            $raw = $values[$field->key] ?? null;
            $text = is_string($raw) || is_numeric($raw) ? trim((string) $raw) : '';

            if ($text === '') {
                if ($field->required) {
                    $out[] = __('pos::pack.missing', ['field' => $field->label_bn, 'product' => $name]);
                }

                continue;
            }

            $bad = match ($field->type) {
                'number', 'measure' => preg_match('/^\d+(\.\d+)?(\s*[x×]\s*\d+(\.\d+)?)?$/u', $text) !== 1,
                // ⓘ বিলে আসে স্থায়ী কোড (LEFT, K22 …), লেখা নয়
                'choice' => ! in_array($text, array_map(fn ($c): string => (string) ($c[0] ?? $c), (array) $field->choices), true),
                'date' => ! $this->isDate($text),
                default => mb_strlen($text) > 191,
            };

            if ($bad) {
                $out[] = __('pos::pack.bad_'.($field->type === 'measure' ? 'number' : (in_array($field->type, ['number', 'choice', 'date'], true) ? $field->type : 'text')), [
                    'field' => $field->label_bn, 'product' => $name,
                    'choices' => implode(' / ', array_map(fn ($c): string => (string) ($c[2] ?? $c), (array) $field->choices)),
                ]);
            }
        }

        return $out;
    }

    private function isDate(string $text): bool
    {
        foreach (['Y-m-d', 'd-m-Y'] as $format) {
            try {
                $d = Carbon::createFromFormat($format, $text);
            } catch (\Throwable) {
                continue;
            }
            if ($d instanceof Carbon && $d->format($format) === $text) {
                return true;
            }
        }

        return false;
    }
}
