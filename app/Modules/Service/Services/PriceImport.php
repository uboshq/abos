<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\Actor;
use App\Modules\Inventory\Models\Product;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PriceItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩১ — মেরামতের দামের তালিকা CSV/XLSX থেকে: আগে দেখা (প্রতি সারির ভুলসহ), তারপর সব-না-কিছুই-না বসানো।
 *   ⓘ মেলানো (ধরন, ব্র্যান্ড, মডেল, কাজের নাম) দিয়ে — মিললে দাম/সময়/ওয়ারেন্টি বদলায়, না মিললে নতুন সারি। মোছে না।
 *   ⓘ নামানো ফাইল আর তোলা ফাইল একই কলামে ([[COLUMNS]]) — Excel-এ খুলে বদলে আবার তোলা যায়।
 */
final class PriceImport
{
    public const COLUMNS = ['device_type', 'brand', 'model', 'name', 'fault', 'labour_price', 'part_code', 'minutes', 'warranty_days', 'commission'];

    public const MAX_ROWS = 2000;

    /**
     * @return list<array{line: int, data: array<string, ?string>, errors: list<string>, match: ?int}>
     */
    public function read(string $path, string $extension): array
    {
        $raw = strtolower($extension) === 'xlsx' ? $this->xlsx($path) : $this->csv($path);
        if ($raw === []) {
            throw ValidationException::withMessages(['file' => __('service::validation.import_empty')]);
        }
        $head = array_map(fn ($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\u{FEFF}")), array_shift($raw));
        $at = [];
        foreach (self::COLUMNS as $c) {
            $i = array_search($c, $head, true);
            $at[$c] = $i === false ? null : $i;
        }
        if ($at['name'] === null || $at['labour_price'] === null) {
            throw ValidationException::withMessages(['file' => __('service::validation.import_columns', ['cols' => implode(', ', self::COLUMNS)])]);
        }
        if (count($raw) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('service::validation.import_too_many', ['max' => self::MAX_ROWS])]);
        }
        $out = [];
        $seen = [];
        foreach ($raw as $n => $cells) {
            $data = [];
            foreach (self::COLUMNS as $c) {
                $v = $at[$c] === null ? '' : trim((string) ($cells[$at[$c]] ?? ''));
                $data[$c] = $v === '' ? null : $v;
            }
            if (array_filter($data, fn ($v) => $v !== null) === []) {
                continue;
            }
            $v = Validator::make($data, [
                'device_type' => ['nullable', Rule::in(JobCard::DEVICE_TYPES)],
                'brand' => ['nullable', 'string', 'max:60'], 'model' => ['nullable', 'string', 'max:120'],
                'name' => ['required', 'string', 'max:160'], 'fault' => ['nullable', 'string', 'max:160'],
                'labour_price' => ['required', 'numeric', 'regex:/^\d{1,7}(\.\d{1,4})?$/'], 'part_code' => ['nullable', 'string', 'max:60'],
                'minutes' => ['nullable', 'integer', 'min:1', 'max:6000'], 'warranty_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
                'commission' => ['nullable', 'numeric', 'regex:/^\d{1,7}(\.\d{1,4})?$/', 'lte:labour_price'],
            ]);
            $errors = $v->errors()->all();
            if ($data['part_code'] !== null) {
                $part = Product::query()->where('code', $data['part_code'])->orWhere('barcode', $data['part_code'])->first();
                if ($part === null || $part->isService()) {
                    $errors[] = __('service::validation.part_unknown', ['code' => $data['part_code']]);
                }
            }
            $key = mb_strtolower(implode('|', [$data['device_type'], $data['brand'], $data['model'], $data['name']]));
            if (isset($seen[$key])) {
                $errors[] = __('service::validation.import_twice', ['line' => $seen[$key]]);
            }
            $seen[$key] = $n + 2;
            $out[] = ['line' => $n + 2, 'data' => $data, 'errors' => $errors, 'match' => $this->match($data)?->id];
        }

        return $out;
    }

    /** @param list<array{line: int, data: array<string, ?string>, errors: list<string>, match: ?int}> $rows */
    public function apply(array $rows): array
    {
        if ($rows === [] || collect($rows)->contains(fn (array $r) => $r['errors'] !== [])) {
            throw ValidationException::withMessages(['file' => __('service::validation.import_has_errors')]);
        }

        return DB::transaction(function () use ($rows): array {
            $made = 0;
            $changed = 0;
            foreach ($rows as $r) {
                $d = $r['data'];
                $partId = $d['part_code'] === null ? null : Product::query()->where('code', $d['part_code'])->orWhere('barcode', $d['part_code'])->value('id');
                $fill = ['device_type' => $d['device_type'], 'brand' => $d['brand'], 'model' => $d['model'], 'name' => $d['name'], 'fault' => $d['fault'],
                    'labour_price' => bcadd((string) $d['labour_price'], '0', 4), 'part_product_id' => $partId,
                    'minutes' => $d['minutes'] === null ? null : (int) $d['minutes'], 'warranty_days' => $d['warranty_days'] === null ? null : (int) $d['warranty_days'],
                    'commission' => $d['commission'] === null ? null : bcadd((string) $d['commission'], '0', 4)];
                // ⓘ দেখার পরে কেউ বদলালেও — বসানোর সময় আবার মেলানো, তালা দিয়ে
                $item = $this->match($d, true);
                if ($item !== null) {
                    $item->update($fill);
                    $changed++;
                } else {
                    PriceItem::query()->create([...$fill, 'is_active' => true, 'created_by' => Actor::userId()]);
                    $made++;
                }
            }

            return ['made' => $made, 'changed' => $changed];
        });
    }

    /** @param array<string, ?string> $d */
    private function match(array $d, bool $lock = false): ?PriceItem
    {
        $q = PriceItem::query();
        foreach (['device_type', 'brand', 'model', 'name'] as $c) {
            $d[$c] === null ? $q->whereNull($c) : $q->where($c, $d[$c]);
        }

        return ($lock ? $q->lockForUpdate() : $q)->orderBy('id')->first();
    }

    /** @return list<list<string>> */
    private function csv(string $path): array
    {
        $rows = [];
        $h = fopen($path, 'r');
        if ($h === false) {
            throw ValidationException::withMessages(['file' => __('service::validation.import_unreadable')]);
        }
        while (($cells = fgetcsv($h, 0, ',', '"', '')) !== false) {
            $rows[] = array_map(fn ($c) => (string) $c, $cells);
            if (count($rows) > self::MAX_ROWS + 1) {
                break;
            }
        }
        fclose($h);

        return $rows;
    }

    /** @return list<list<string>> */
    private function xlsx(string $path): array
    {
        $rows = [];
        $reader = new Reader(new Options());
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = array_map(fn ($cell) => (string) $cell->getValue(), $row->getCells());
                    if (count($rows) > self::MAX_ROWS + 1) {
                        break;
                    }
                }
                break; // ⓘ কেবল প্রথম শিট
            }
        } catch (OpenSpoutException) {
            throw ValidationException::withMessages(['file' => __('service::validation.import_unreadable')]);
        } finally {
            $reader->close();
        }

        return $rows;
    }
}
