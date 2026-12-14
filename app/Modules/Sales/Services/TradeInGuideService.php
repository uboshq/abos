<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Sales\Models\TradeInGuide;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ পুরনো ফোনের দামের গাইড বসানো — একটা একটা, বা CSV থেকে একসাথে ([[TradeInGuide]]; NEXUS-এর নিয়ম)।
 *
 * ⛔ কেবল নম্বর-রাখা নতুন মডেলে (পুরনো জোড়া নয়), জানা গ্রেডে, শূন্যের বেশি সাধারণ দামে — কাউন্টারের বদলের একই শর্ত
 *   ([[TradeInService::assertCanTakeIn()]]), যাতে গাইড এমন মডেলে না বসে যেটা কোনোদিন বদলে আসতেই পারে না।
 * ⛔ CSV: সব সারি ঠিক হলে তবেই বসে, একটাও ভুল থাকলে একটাও নয় — প্রতিটা ভুল সারি তার নম্বরসহ বলা হয়। অর্ধেক বসা গাইড
 *   মানে কিছু মডেলে পুরনো দাম, কিছুতে নতুন, আর কেউ জানে না কোনটা কোনটা।
 */
final class TradeInGuideService
{
    /** CSV-তে একবারে কত সারি — বড় ফাইল এক লেনদেনে আটকে না থাকে */
    public const MAX_ROWS = 2000;

    public function set(int $modelId, int $gradeId, string $price): TradeInGuide
    {
        $errors = $this->problems($modelId, $gradeId, $price);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $this->write($modelId, $gradeId, $price);
    }

    /**
     * CSV-র সারি — মডেলের কোড, গ্রেডের কোড, দাম; প্রথম সারি শিরোনাম হলে বাদ।
     *
     * @param  list<list<string|null>>  $rows
     * @return array{added: int, changed: int, same: int}
     */
    public function import(array $rows): array
    {
        if ($rows !== [] && ! is_numeric(trim((string) ($rows[0][2] ?? '')))) {
            array_shift($rows);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('sales::trade_in_guide.empty')]);
        }
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('sales::trade_in_guide.too_many', ['max' => self::MAX_ROWS])]);
        }

        $products = Product::query()->pluck('id', 'code');
        $grades = UsedGrade::query()->pluck('id', 'code');

        $plan = [];
        $errors = [];
        $seen = [];

        foreach ($rows as $i => $row) {
            $line = $i + 1;
            $code = trim((string) ($row[0] ?? ''));
            $grade = strtoupper(trim((string) ($row[1] ?? '')));
            $price = trim((string) ($row[2] ?? ''));

            $modelId = (int) ($products[$code] ?? 0);
            $gradeId = (int) ($grades[$grade] ?? 0);

            $problems = $this->problems($modelId, $gradeId, $price);

            if (isset($seen["{$modelId}:{$gradeId}"]) && $problems === []) {
                $problems = ['row' => __('sales::trade_in_guide.twice', ['line' => $seen["{$modelId}:{$gradeId}"]])];
            }

            if ($problems !== []) {
                $errors["rows.{$line}"] = __('sales::trade_in_guide.bad_row', [
                    'line' => $line, 'code' => $code, 'grade' => $grade, 'why' => implode(' ', $problems),
                ]);

                continue;
            }

            $seen["{$modelId}:{$gradeId}"] = $line;
            $plan[] = [$modelId, $gradeId, $price];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($plan) {
            $count = ['added' => 0, 'changed' => 0, 'same' => 0];

            foreach ($plan as [$modelId, $gradeId, $price]) {
                $before = TradeInGuide::priceFor($modelId, $gradeId);
                $this->write($modelId, $gradeId, $price);

                $count[match (true) {
                    $before === null => 'added',
                    bccomp($before, $price, 4) !== 0 => 'changed',
                    default => 'same',
                }]++;
            }

            return $count;
        });
    }

    /** @return array<string, string> ঘর → কেন নয়; ফাঁকা মানে ঠিক আছে */
    private function problems(int $modelId, int $gradeId, string $price): array
    {
        $errors = [];

        $model = $modelId > 0 ? Product::query()->find($modelId) : null;
        if ($model === null || ! $model->track_serial || $model->used_twin_of !== null) {
            $errors['model_product_id'] = __('sales::trade_in_guide.bad_model');
        }

        if ($gradeId <= 0 || UsedGrade::query()->whereKey($gradeId)->doesntExist()) {
            $errors['grade_id'] = __('sales::trade_in_guide.bad_grade');
        }

        // ⓘ সাধারণ দশমিক মাত্র — `1e3` bcmath-এ ভাঙে
        if (! preg_match('/^\d{1,12}(\.\d{1,4})?$/', $price) || bccomp($price, '0', 4) <= 0) {
            $errors['price'] = __('sales::trade_in_guide.bad_price');
        }

        return $errors;
    }

    private function write(int $modelId, int $gradeId, string $price): TradeInGuide
    {
        // ⓘ মোছা সারিও — এক মডেল-গ্রেডে একটাই সারি (unique), তাই মোছাটাই ফিরে আসে, নতুন নয়
        $guide = TradeInGuide::withTrashed()->firstOrNew(['model_product_id' => $modelId, 'grade_id' => $gradeId]);
        $guide->deleted_at = null;
        $guide->price = bcadd($price, '0', 4);
        $guide->created_by ??= auth()->id();
        $guide->save();

        return $guide;
    }
}
