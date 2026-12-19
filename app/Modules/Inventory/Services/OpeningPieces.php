<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\Imei;

/**
 * ⭐ খোলা মজুদের পিস — IMEI-১, IMEI-২, সিরিয়াল, রং: যাচাই আর খাতায় বসানো (MRG, ২১ ডিসেম্বর ২০২৬)।
 * ⓘ আগে খোলা মজুদের কার্টের controller-এর ভিতরে ছিল; এখন কার্ট আর ফাইল থেকে তোলা ([[OpeningStockImporter]]) দুজনেই এটাই
 *   ডাকে — আলাদা পথ নয়।
 */
final class OpeningPieces
{
    /**
     * কার্টের এক সারির পিস — খালি লাইন বাদ, বড় হাতের অক্ষরে।
     *
     * @return list<array{imei1: string, imei2: string, serial: string, color: string}>
     */
    public function clean(array $raw): array
    {
        $out = [];

        foreach (array_slice($raw, 0, 2000) as $p) {
            $p = (array) $p;
            $piece = [
                'imei1' => SerialIdentifier::normalise((string) ($p['imei1'] ?? '')),
                'imei2' => SerialIdentifier::normalise((string) ($p['imei2'] ?? '')),
                'serial' => SerialIdentifier::normalise((string) ($p['serial'] ?? '')),
                'color' => mb_substr(trim((string) ($p['color'] ?? '')), 0, 40),
            ];

            if ($piece['imei1'] !== '' || $piece['imei2'] !== '' || $piece['serial'] !== '') {
                $out[] = $piece;
            }
        }

        return $out;
    }

    /** ⛔ পিসের সংখ্যা = পরিমাণ + ফ্রি, পণ্যে নম্বর-ধরা চালু, প্রতিটা পিসে IMEI-১ বা সিরিয়াল, IMEI ঠিক */
    public function problem(Product $product, array $pieces, string $want): ?string
    {
        if (! $product->track_serial) {
            return __('inventory::validation.serial_not_tracked', ['product' => $product->name()]);
        }

        if (bccomp($want, (string) count($pieces), 4) !== 0) {
            return __('inventory::message.opening_pieces_count', ['n' => count($pieces), 'qty' => rtrim(rtrim($want, '0'), '.')]);
        }

        foreach ($pieces as $p) {
            if ($p['imei1'] === '' && $p['serial'] === '') {
                return __('inventory::message.opening_pieces_needs_number');
            }

            foreach (array_filter([$p['imei1'], $p['imei2']]) as $n) {
                if (! Imei::valid($n)) {
                    return __('inventory::validation.imei_invalid', ['no' => $n]);
                }
            }
        }

        return null;
    }

    /**
     * ⛔ একই নম্বর কার্টে দুইবার, বা আগেই খাতায় — সারি ধরে লাল।
     *
     * @param  array<int, list<array<string, string>>>  $pieces
     * @return array<int, string>  সারি → কারণ
     */
    public function twice(array $pieces): array
    {
        $seen = [];
        $errors = [];

        foreach ($pieces as $i => $list) {
            foreach ($list as $p) {
                foreach (array_filter([$p['imei1'], $p['imei2'], $p['serial']]) as $n) {
                    if (isset($seen[$n])) {
                        $errors[$i] = __('inventory::message.opening_scan_twice', ['no' => $n]);
                    }
                    $seen[$n] = $i;
                }
            }
        }

        $taken = $seen === [] ? [] : SerialIdentifier::query()->whereIn('value', array_keys($seen))->pluck('value')->all();

        foreach ($taken as $n) {
            $i = $seen[SerialIdentifier::normalise((string) $n)] ?? null;

            if ($i !== null) {
                $errors[$i] = __('inventory::validation.serial_twice', ['no' => $n]);
            }
        }

        return $errors;
    }

    /** পিসগুলো খাতায় — IMEI-ওয়ালা আর কেবল-সিরিয়াল আলাদা দলে; তারপর রং আর বাড়তি সিরিয়াল */
    public function receive(Product $product, array $pieces, Warehouse $warehouse, string $date, ?StockMovement $movement): void
    {
        $byImei = array_values(array_filter($pieces, fn ($p) => $p['imei1'] !== ''));
        $bySerial = array_values(array_filter($pieces, fn ($p) => $p['imei1'] === ''));
        $base = [
            'warehouse_id' => $warehouse->id,
            'received_on' => $date,
            'batch_id' => $movement?->batch_id,
            'source_type' => OpeningStockService::SOURCE_TYPE,
            'source_id' => $movement?->id,
        ];
        $service = app(SerialNumberService::class);
        $made = [];

        if ($byImei !== []) {
            $made = array_merge($made, $service->receive($product, array_map(fn ($p) => ['no' => $p['imei1'], 'no2' => $p['imei2']], $byImei), $base + ['kind' => 'imei']));
        }

        if ($bySerial !== []) {
            $made = array_merge($made, $service->receive($product, array_map(fn ($p) => ['no' => $p['serial']], $bySerial), $base + ['kind' => 'serial']));
        }

        $info = collect($pieces)->keyBy(fn ($p) => $p['imei1'] !== '' ? $p['imei1'] : $p['serial']);

        foreach ($made as $piece) {
            $p = $info[SerialIdentifier::normalise((string) $piece->serial_no)] ?? null;

            if ($p === null) {
                continue;
            }

            if ($p['color'] !== '') {
                $piece->forceFill(['color' => $p['color']])->save();
            }

            if ($p['imei1'] !== '' && $p['serial'] !== '') {
                $piece->identifiers()->create(['company_id' => $piece->company_id, 'kind' => SerialIdentifier::SERIAL, 'value' => $p['serial']]);
            }
        }
    }
}
