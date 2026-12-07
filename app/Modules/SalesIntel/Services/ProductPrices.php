<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\Money;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductUnit;
use App\Modules\SalesIntel\Models\ProductPrice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * পণ্যের তিন দর — নমুনা v4-এর পর্দা ১৪ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ পণ্য ABOS-এর পণ্য-তালিকাই; নতুন পণ্য বানানো হয় ইনভেন্টরিতে। এখানে কেবল তিন দর আর কবে থেকে।
 * ⓘ "এখনকার দর" = যে সারির `effective_from` আজ বা তার আগে, তার মধ্যে সবচেয়ে নতুন। ভবিষ্যতের তারিখের দর আগে থেকে বসানো যায়।
 * ⛔ দর বদলালে নতুন সারি; একই দিনের দর আবার বসালে সেই দিনের সারিটাই বদলায় (নিরীক্ষায় আগের মান থাকে)।
 * ⛔ Excel আনা সব-বা-কিছুই-না: একটা সারিও ভুল হলে কিছুই বসে না, আর কোন সারি ভুল তা লেখা থাকে।
 */
final class ProductPrices
{
    /** ⓘ Excel-এর কলাম, এই ক্রমে: পণ্যের কোড, কোম্পানির দর, ডিস্ট্রিবিউটর দর, দোকানের দর, কবে থেকে (YYYY-MM-DD) */
    public const IMPORT_COLUMNS = ['code', 'company_rate', 'distributor_rate', 'outlet_rate', 'effective_from'];

    /**
     * প্রতিটা পণ্যের সেই দিনের দর।
     *
     * @param  list<int>  $productIds
     * @return array<int, ProductPrice> পণ্যের id → দর
     */
    public function current(array $productIds, ?string $on = null): array
    {
        if ($productIds === []) {
            return [];
        }

        $on ??= now()->toDateString();
        $latest = ProductPrice::query()->whereIn('product_id', $productIds)->whereDate('effective_from', '<=', $on)
            ->selectRaw('product_id, MAX(effective_from) as effective_from')->groupBy('product_id');

        return ProductPrice::query()
            ->joinSub($latest, 'latest', fn ($j) => $j->on('latest.product_id', '=', 'si_product_prices.product_id')
                ->on('latest.effective_from', '=', 'si_product_prices.effective_from'))
            ->select('si_product_prices.*')
            ->get()->keyBy('product_id')->all();
    }

    /**
     * কার্টনে কত — ইনভেন্টরির প্যাক থেকে (পণ্যের সবচেয়ে বড় চালু প্যাক, base-এর হিসাবে)। প্যাক না থাকলে নেই।
     *
     * @param  list<int>  $productIds
     * @return array<int, string> পণ্যের id → base-এ কত
     */
    public function cartons(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return ProductUnit::query()->whereIn('product_id', $productIds)->where('is_active', true)->where('factor', '>', 1)
            ->selectRaw('product_id, MAX(factor) as factor')->groupBy('product_id')
            ->pluck('factor', 'product_id')->map(fn ($f) => rtrim(rtrim((string) $f, '0'), '.'))->all();
    }

    /**
     * একটা পণ্যের দর বসানো।
     *
     * @param  array{company_rate?: string|int|float|null, distributor_rate?: string|int|float|null, outlet_rate?: string|int|float|null, effective_from?: string|null}  $data  ⓘ তারিখ না এলে [[date()]] ঘরের ভুল তোলে
     */
    public function set(Product $product, array $data, User $by): ProductPrice
    {
        $rates = $this->rates($data, 'rates');
        $from = $this->date($data['effective_from'] ?? null, 'effective_from');

        return DB::transaction(fn () => $this->write((int) $product->id, $rates, $from, $by));
    }

    /**
     * Excel (CSV) থেকে অনেক পণ্যের দর — সব-বা-কিছুই-না।
     *
     * @param  list<list<string|null>>  $rows  মাথার সারিসহ বা ছাড়া
     * @return int কয়টা দর বসল
     */
    public function import(array $rows, User $by): int
    {
        $codes = Product::query()->pluck('id', 'code');
        $ready = [];
        $errors = [];
        $seen = [];

        foreach ($rows as $i => $cells) {
            $cells = array_map(fn ($c) => trim((string) $c, " \t\n\r\0\x0B\u{FEFF}"), $cells);
            if ($i === 0 && ! is_numeric(str_replace(',', '', $cells[1] ?? '')) && ($cells[1] ?? '') !== '') {
                continue; // ⓘ মাথার সারি
            }
            if (array_filter($cells, fn ($c) => $c !== '') === []) {
                continue;
            }

            [$code, $company, $distributor, $outlet, $from] = $cells + [null, null, null, null, null];
            $row = $i + 1;
            $id = $codes[$code] ?? null;
            if ($id === null) {
                $errors[] = __('sales_intel::product.import_unknown_code', ['row' => $row, 'code' => $code]);

                continue;
            }

            try {
                $rates = $this->rates(['company_rate' => $company, 'distributor_rate' => $distributor, 'outlet_rate' => $outlet], 'file');
                $date = $this->date($from, 'file');
            } catch (ValidationException) {
                $errors[] = __('sales_intel::product.import_bad_row', ['row' => $row]);

                continue;
            }

            $key = $id.'|'.$date;
            if (isset($seen[$key])) {
                $errors[] = __('sales_intel::product.import_twice', ['row' => $row, 'code' => $code]);

                continue;
            }
            $seen[$key] = true;
            $ready[] = [(int) $id, $rates, $date];
        }

        if ($errors !== [] || $ready === []) {
            throw ValidationException::withMessages(['file' => $errors === [] ? [__('sales_intel::product.import_empty')] : $errors]);
        }

        DB::transaction(function () use ($ready, $by) {
            foreach ($ready as [$id, $rates, $date]) {
                $this->write($id, $rates, $date, $by);
            }
        });

        return count($ready);
    }

    /** @param  array<string, string|null>  $rates */
    private function write(int $productId, array $rates, string $from, User $by): ProductPrice
    {
        $price = ProductPrice::query()->where('product_id', $productId)->whereDate('effective_from', $from)->lockForUpdate()->first()
            ?? new ProductPrice(['product_id' => $productId, 'effective_from' => $from, 'created_by' => $by->id]);
        $price->fill($rates)->save();

        return $price;
    }

    /**
     * ⛔ প্রতিটা দর খালি বা শূন্য-বা-বেশি সংখ্যা, চার দশমিক পর্যন্ত; অন্তত একটা দর লাগে।
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private function rates(array $data, string $field): array
    {
        $out = [];
        foreach (ProductPrice::RATES as $key) {
            $value = $data[$key] ?? null;
            $value = $value === null ? '' : str_replace(',', '', trim((string) $value));
            if ($value === '') {
                $out[$key] = null;

                continue;
            }
            if (! preg_match('/^\d{1,14}(\.\d{1,4})?$/', $value)) {
                throw ValidationException::withMessages([$field === 'rates' ? $key : $field => __('sales_intel::product.bad_rate')]);
            }
            $out[$key] = Money::of($value);
        }

        if (array_filter($out, fn ($v) => $v !== null) === []) {
            throw ValidationException::withMessages([$field === 'rates' ? 'company_rate' : $field => __('sales_intel::product.no_rate')]);
        }

        return $out;
    }

    private function date(mixed $value, string $field): string
    {
        $value = trim((string) $value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            throw ValidationException::withMessages([$field => __('sales_intel::product.bad_date')]);
        }

        return Carbon::parse($value)->toDateString();
    }
}
