<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use App\Core\Support\SpreadsheetCell;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\CodeMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কোড Excel-এ মেলানো — নমুনা v6-এর পর্দা ২৫ ("⤓ Excel-এ মেলান"; ১০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ নামানো: এই চাবির এই রকমের (SR/দোকান/পণ্য/ডিস্ট্রিবিউটর) প্রতিটা কোড এক সারিতে — তাদের কোড, নাম, ফোন/বারকোড, আর
 *   "our_code": মেলানো থাকলে আমাদের কোড, প্রস্তাব থাকলে প্রস্তাবের কোড, নইলে ফাঁকা। মানুষ Excel-এ ফাঁকাগুলো ভরেন।
 * ⓘ তোলা: যে সারিতে our_code আছে কেবল সেটা; ফাঁকা সারি ছোঁয়া হয় না।
 * ⛔ একটা ভুল সারি থাকলে কিছুই বসে না (মাস্টার আমদানির নিয়ম): অচেনা তাদের কোড, আমাদের অচেনা কোড, বা আগে অন্য সারিতে
 *   মেলানো কোড বদলানোর চেষ্টা — সবগুলোর তালিকা সারি নম্বরসহ ফেরে।
 * ⛔ মেলানো বদলায় না — একবার মেলানো কোড পর্দাতেও বদলায় না ([[CodeMapController::map()]] 409); শিটে একই কোড এলে চুপচাপ বাদ।
 */
final class CodeSheet
{
    public const HEADER = ['their_code', 'their_name', 'their_phone', 'our_code'];

    /** ⓘ এক ফাইলে সর্বোচ্চ সারি — বড় হলে ভাগ করে তুলতে বলা হয় */
    public const MAX_ROWS = 20000;

    public function __construct(private readonly CodeBook $codes) {}

    /** CSV লেখা (UTF-8 BOM — Excel বাংলা ঠিক দেখায়) */
    public function export(ApiKey $key, string $kind): string
    {
        $rows = CodeMap::query()->where('api_key_id', $key->id)->where('kind', $kind)->orderBy('their_code')->get();
        $ids = $rows->map(fn (CodeMap $r) => $r->our_id ?? $r->suggested_id)->filter()->unique()->values()->all();
        $ours = $ids === [] ? [] : $this->codes->candidates($key, $kind)->whereKey($ids)->get()
            ->mapWithKeys(fn (Model $m) => [(int) $m->getKey() => (string) $m->getAttribute('code')])->all();

        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, self::HEADER, ',', '"', '');
        foreach ($rows as $r) {
            $id = $r->our_id ?? $r->suggested_id;
            fputcsv($out, [SpreadsheetCell::text((string) $r->their_code), SpreadsheetCell::text((string) $r->hint_name),
                SpreadsheetCell::phone((string) ($r->hint_phone ?: $r->hint_barcode)),
                SpreadsheetCell::text($id !== null ? (string) ($ours[(int) $id] ?? '') : '')], ',', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * শিট তোলা — সব ঠিক হলে একসাথে মেলানো, নইলে কিছুই না।
     *
     * @return array{mapped: int, same: int, blank: int}
     *
     * @throws ValidationException
     */
    public function import(ApiKey $key, string $kind, string $path, int $by): array
    {
        $lines = self::read($path);
        $plan = [];
        $errors = [];
        $same = 0;
        $blank = 0;

        foreach ($lines as $n => $row) {
            // ⓘ নামানোর সময় সূত্র-পাহারার ' ([[export()]]) — ফেরার পথে উঠে যায়
            $theirs = SpreadsheetCell::unguard(trim($row['their_code'] ?? ''));
            $ourCode = SpreadsheetCell::unguard(trim($row['our_code'] ?? ''));
            if ($ourCode === '') {
                $blank++;

                continue;
            }
            $map = $theirs === '' ? null : CodeMap::query()->where('api_key_id', $key->id)->where('kind', $kind)->where('their_code', $theirs)->first();
            if ($map === null) {
                $errors[] = __('sales_intel::connect.codes.sheet.e_their', ['line' => $n, 'code' => $theirs]);

                continue;
            }
            $target = $this->codes->candidates($key, $kind)->where('code', $ourCode)->first();
            if ($target === null) {
                $errors[] = __('sales_intel::connect.codes.sheet.e_ours', ['line' => $n, 'code' => $ourCode]);

                continue;
            }
            if ($map->isMapped()) {
                if ((int) $map->our_id === (int) $target->getKey()) {
                    $same++;
                } else {
                    $errors[] = __('sales_intel::connect.codes.sheet.e_changed', ['line' => $n, 'code' => $theirs]);
                }

                continue;
            }
            if (isset($plan[$map->id]) && $plan[$map->id][1] !== (int) $target->getKey()) {
                $errors[] = __('sales_intel::connect.codes.sheet.e_twice', ['line' => $n, 'code' => $theirs]);

                continue;
            }
            $plan[$map->id] = [$map, (int) $target->getKey()];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 20)]);
        }

        DB::transaction(function () use ($plan, $by): void {
            foreach ($plan as [$map, $ourId]) {
                $this->codes->map($map, $ourId, $by);
            }
        });

        return ['mapped' => count($plan), 'same' => $same, 'blank' => $blank];
    }

    /**
     * CSV পড়া — মাথার সারিতে their_code আর our_code লাগবেই; সারি নম্বর Excel-এর মতো (মাথা = ১)।
     *
     * @return array<int, array<string, string>>
     *
     * @throws ValidationException
     */
    public static function read(string $path): array
    {
        $fh = @fopen($path, 'r');
        if ($fh === false) {
            throw ValidationException::withMessages(['file' => __('sales_intel::connect.codes.sheet.e_file')]);
        }
        $head = fgetcsv($fh, null, ',', '"', '');
        if (! is_array($head)) {
            fclose($fh);
            throw ValidationException::withMessages(['file' => __('sales_intel::connect.codes.sheet.e_head')]);
        }
        $head = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h) ?? '')), $head);
        if (! in_array('their_code', $head, true) || ! in_array('our_code', $head, true)) {
            fclose($fh);
            throw ValidationException::withMessages(['file' => __('sales_intel::connect.codes.sheet.e_head')]);
        }

        $out = [];
        $n = 1;
        while (($cells = fgetcsv($fh, null, ',', '"', '')) !== false) {
            $n++;
            if ($cells === [null]) {
                continue;
            }
            if (count($out) >= self::MAX_ROWS) {
                fclose($fh);
                throw ValidationException::withMessages(['file' => __('sales_intel::connect.codes.sheet.e_big', ['max' => self::MAX_ROWS])]);
            }
            $row = [];
            foreach ($head as $i => $h) {
                $row[$h] = (string) ($cells[$i] ?? '');
            }
            $out[$n] = $row;
        }
        fclose($fh);

        return $out;
    }
}
