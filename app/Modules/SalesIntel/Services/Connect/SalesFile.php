<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use App\Models\User;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\WaitingEntry;
use App\Modules\SalesIntel\Models\Entry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * ⭐ Excel/CSV দিয়ে বিক্রয় তোলা — পরিকল্পনার গ-৬ (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা v6-এর পর্দা ২৬: "আমাদের খালি ছাঁচ, অথবা তাদের নিজের
 * Excel একবার কলাম মিলিয়ে")।
 *
 * ⓘ যার সফটওয়্যার আছে কিন্তু API নেই — রোজের বিক্রির ফাইল। একটা সারি = একটা পণ্যের লাইন; একই দিন + ডিস্ট্রিবিউটর + SR + দোকানের
 *   সারিগুলো মিলে একটা এন্ট্রি।
 * ⛔ সব পথে একই যাচাই — API-র [[EntryPayload]] হুবহু: চাবির অনুমতি, ডিপোর সীমা, অচেনা কোড অপেক্ষায় ([[WaitingEntries]]), টাকা সার্ভারে।
 * ⛔ একটা এন্ট্রিতেও অন্য ভুল থাকলে কিছুই ঢোকে না (আমদানির একই নিয়ম) — অচেনা কোড ভুল নয়, সেটা অপেক্ষা।
 * ⛔ একই ফাইল দুবার নয় — ফাইলের ছাপ এন্ট্রির `reference`-এ আর অপেক্ষার `idempotency_key`-তে (`file:<ছাপ>-<ক্রম>`)।
 */
final class SalesFile
{
    public const MAX_ROWS = 5000;

    /** আমাদের ঘর → দরকারি কি না */
    public const FIELDS = [
        'date' => true, 'distributor' => true, 'sr' => false, 'outlet' => false,
        'product' => true, 'qty' => true, 'qty_free' => false, 'qty_returned' => false, 'rate' => false,
    ];

    /** কলামের নাম আন্দাজ — ছোট হাতের, ফাঁকা/চিহ্ন বাদে মেলে */
    private const ALIASES = [
        'date' => ['date', 'entrydate', 'invoicedate', 'salesdate', 'তারিখ'],
        'distributor' => ['distributor', 'distributorcode', 'depot', 'depotcode', 'dbcode', 'ডিস্ট্রিবিউটর', 'ডিপো'],
        'sr' => ['sr', 'srcode', 'salesman', 'salesmancode', 'dsr', 'এসআর'],
        'outlet' => ['outlet', 'outletcode', 'shop', 'shopcode', 'retailer', 'retailercode', 'দোকান'],
        'product' => ['product', 'productcode', 'sku', 'skucode', 'item', 'itemcode', 'পণ্য'],
        'qty' => ['qty', 'quantity', 'salesqty', 'soldqty', 'পরিমাণ'],
        'qty_free' => ['free', 'qtyfree', 'freeqty', 'ফ্রি'],
        'qty_returned' => ['return', 'returnqty', 'qtyreturned', 'returned', 'ফেরত'],
        'rate' => ['rate', 'price', 'unitprice', 'দর'],
    ];

    public function __construct(
        private readonly EntryPayload $payload,
        private readonly WaitingEntries $waiting,
    ) {}

    /** @return list<string> ফাইলের প্রথম সারি — কলামের নাম */
    public function headers(string $path): array
    {
        $h = fopen($path, 'r') ?: throw new RuntimeException('The uploaded file could not be opened.');
        try {
            $header = fgetcsv($h);
        } finally {
            fclose($h);
        }
        if ($header === false) {
            throw ValidationException::withMessages(['file' => __('core.import.empty_file')]);
        }

        return array_values(array_map(fn ($c) => trim(str_replace("\u{FEFF}", '', (string) $c)), $header));
    }

    /**
     * কোন ঘর কোন কলামে — আগে মেলানো থাকলে সেটা (কলামটা এখনো ফাইলে থাকলে), নইলে নাম দেখে আন্দাজ।
     *
     * @param  list<string>  $headers
     * @param  array<string, string>|null  $saved
     * @return array<string, string|null>
     */
    public function guess(array $headers, ?array $saved): array
    {
        $norm = fn (string $s) => preg_replace('/[\s_\-.:#()]+/u', '', mb_strtolower($s));
        $byNorm = [];
        foreach ($headers as $h) {
            $byNorm[$norm($h)] ??= $h;
        }
        $map = [];
        foreach (array_keys(self::FIELDS) as $field) {
            $was = $saved[$field] ?? null;
            if ($was !== null && in_array($was, $headers, true)) {
                $map[$field] = $was;

                continue;
            }
            $map[$field] = null;
            foreach (self::ALIASES[$field] as $alias) {
                if (isset($byNorm[$alias])) {
                    $map[$field] = $byNorm[$alias];
                    break;
                }
            }
        }

        return $map;
    }

    /** @param  array<string, string|null>  $map  @return list<string> দরকারি কিন্তু মেলানো হয়নি */
    public static function unmapped(array $map): array
    {
        return array_values(array_filter(array_keys(self::FIELDS), fn ($f) => self::FIELDS[$f] && ($map[$f] ?? null) === null));
    }

    /**
     * ফাইল → এন্ট্রির দল (কিছু বসে না)।
     *
     * @param  array<string, string|null>  $map
     * @return array{groups: list<array{lines: list<int>, in: array<string, mixed>, errors: list<string>}>, rows: int}
     */
    public function group(string $path, array $map, string $kind): array
    {
        $h = fopen($path, 'r') ?: throw new RuntimeException('The uploaded file could not be opened.');
        try {
            $headers = array_map(fn ($c) => trim(str_replace("\u{FEFF}", '', (string) $c)), fgetcsv($h) ?: []);
            $index = [];
            foreach ($map as $field => $col) {
                $index[$field] = $col === null ? false : array_search($col, $headers, true);
            }
            $groups = [];
            $rows = 0;
            $line = 1;
            while (($v = fgetcsv($h)) !== false) {
                $line++;
                if (count(array_filter($v, fn ($x) => trim((string) $x) !== '')) === 0) {
                    continue;
                }
                if (++$rows > self::MAX_ROWS) {
                    throw ValidationException::withMessages(['file' => __('core.import.too_many_rows', ['max' => number_format(self::MAX_ROWS)])]);
                }
                $cell = fn (string $f) => $index[$f] === false ? '' : trim((string) ($v[$index[$f]] ?? ''));

                $errors = [];
                $date = self::date($cell('date'));
                if ($date === null) {
                    $errors[] = __('sales_intel::import.sales.bad_date', ['value' => $cell('date')]);
                }
                $qty = self::number($cell('qty'));
                if ($qty === null) {
                    $errors[] = __('sales_intel::import.sales.bad_qty', ['value' => $cell('qty')]);
                }
                $key = implode('|', [$date ?? '?'.$line, $cell('distributor'), $cell('sr'), $cell('outlet')]);
                $groups[$key] ??= ['lines' => [], 'errors' => [], 'in' => array_filter([
                    'kind' => $kind, 'entry_date' => $date, 'distributor' => $cell('distributor'),
                    'sr' => $cell('sr') ?: null, 'outlet' => $cell('outlet') ?: null, 'lines' => [],
                ], fn ($x) => $x !== null)];
                $groups[$key]['lines'][] = $line;
                array_push($groups[$key]['errors'], ...array_map(fn ($e) => __('sales_intel::import.sales.on_line', ['line' => $line, 'error' => $e]), $errors));
                $groups[$key]['in']['lines'][] = array_filter([
                    'product' => $cell('product'), 'qty' => $qty ?? '0',
                    'qty_free' => self::number($cell('qty_free')), 'qty_returned' => self::number($cell('qty_returned')),
                    'rate' => self::number($cell('rate')),
                ], fn ($x) => $x !== null && $x !== '');
            }
        } finally {
            fclose($h);
        }

        return ['groups' => array_values($groups), 'rows' => $rows];
    }

    /**
     * দেখে নিন — প্রতিটা এন্ট্রি: ঢুকবে · অপেক্ষায় (কোন কোড) · থামবে (কারণ)। কিছু বসে না।
     *
     * @param  list<array{lines: list<int>, in: array<string, mixed>, errors: list<string>}>  $groups
     * @return list<array{lines: list<int>, in: array<string, mixed>, will: string, why: list<string>}>
     */
    public function check(ApiKey $key, array $groups): array
    {
        $out = [];
        foreach ($groups as $g) {
            $out[] = ['lines' => $g['lines'], 'in' => $g['in']] + $this->judge($key, $g);
        }

        return $out;
    }

    /**
     * আনুন — সব একসাথে; একটাও "থামবে" থাকলে কিছুই নয়। ঢুকবে → এন্ট্রি (জমা, অনুমোদনের অপেক্ষায়), অপেক্ষায় → অপেক্ষার সারি।
     *
     * @param  list<array{lines: list<int>, in: array<string, mixed>, errors: list<string>}>  $groups
     * @return array{landed: int, waiting: int}
     */
    public function bring(ApiKey $key, array $groups, string $hash, User $by): array
    {
        $mark = 'file:'.substr($hash, 0, 16);
        if (Entry::query()->where('reference', 'like', $mark.'-%')->exists()
            || WaitingEntry::query()->where('api_key_id', $key->id)->where('idempotency_key', 'like', $mark.'-%')->exists()) {
            throw ValidationException::withMessages(['file' => __('sales_intel::import.sales.already')]);
        }

        return DB::transaction(function () use ($key, $groups, $mark, $by): array {
            $landed = $waiting = 0;
            foreach (array_values($groups) as $n => $g) {
                $in = $g['in'] + ['reference' => $mark.'-'.($n + 1)];
                $judged = $this->judge($key, ['in' => $in, 'errors' => $g['errors']]);
                if ($judged['will'] === 'stop') {
                    throw ValidationException::withMessages(['file' => __('sales_intel::import.sales.changed')]);
                }
                try {
                    $data = $this->payload->resolve($in, WaitingEntries::source($key), $key->distributor_id, $key);
                } catch (CodesNotMapped $why) {
                    $this->waiting->hold($key, $in, $why, $mark.'-'.($n + 1));
                    $waiting++;

                    continue;
                }
                $this->waiting->land($key, $data, $by);
                $landed++;
            }

            return ['landed' => $landed, 'waiting' => $waiting];
        });
    }

    /**
     * @param  array{in: array<string, mixed>, errors: list<string>}  $g
     * @return array{will: string, why: list<string>}
     */
    private function judge(ApiKey $key, array $g): array
    {
        if ($g['errors'] !== []) {
            return ['will' => 'stop', 'why' => $g['errors']];
        }
        if (! $key->may((string) $g['in']['kind'])) {
            return ['will' => 'stop', 'why' => [__('sales_intel::connect.scope_missing', ['scope' => $g['in']['kind']])]];
        }
        try {
            $this->payload->resolve($g['in'], WaitingEntries::source($key), $key->distributor_id, $key);
        } catch (CodesNotMapped $why) {
            return ['will' => 'waiting', 'why' => array_map(fn (array $m) => __('sales_intel::connect.codes.tab.'.$m['kind']).' '.$m['code'], $why->missing)];
        } catch (ValidationException $e) {
            return ['will' => 'stop', 'why' => array_values(array_unique(array_merge(...array_values($e->errors()))))];
        } catch (Throwable $e) {
            report($e);

            return ['will' => 'stop', 'why' => [__('sales_intel::import.sales.unreadable')]];
        }

        return ['will' => 'ready', 'why' => []];
    }

    /** তারিখ — 2026-12-07, 07/12/2026, 07-12-2026, 07.12.2026, বা Excel-এর দিনের সংখ্যা */
    public static function date(string $v): ?string
    {
        $v = trim($v);
        if ($v === '') {
            return null;
        }
        if (preg_match('/^\d{5}$/', $v) === 1) {
            return Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
        }
        // ⓘ কড়া মিল — 31/02/2026 পরের মাসে গড়িয়ে যায় না (লেখা আর ফিরে-লেখা হুবহু এক হলে তবেই)
        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y', 'd.m.Y', 'j.n.Y', 'Y/m/d'] as $f) {
            try {
                $d = Carbon::createFromFormat('!'.$f, $v);
            } catch (Throwable) {
                continue;
            }
            if ($d instanceof Carbon && $d->format($f) === $v) {
                return $d->toDateString();
            }
        }

        return null;
    }

    /**
     * সংখ্যা — হাজারের কমা বাদ; ফাঁকা = null; সংখ্যা না হলে, ঋণাত্মক হলে বা 1e3-এর মতো লেখায় null।
     * ⛔ float-এ নয় (MoneyIsNeverAFloatTest) — লেখাটা নিজেই দেখা: কেবল অঙ্ক আর একটা দশমিক বিন্দু।
     */
    public static function number(string $v): ?string
    {
        $v = str_replace([',', ' '], '', trim($v));

        return preg_match('/^\d*\.?\d+$/', $v) === 1 ? $v : null;
    }
}
