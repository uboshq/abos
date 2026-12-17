<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services;

use App\Core\Engines\Audit\AuditEngine;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Inventory\Support\Imei;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ক্রয়ে প্রতিটা পিসের নম্বর (IMEI/সিরিয়াল) — রিটেইল পরিকল্পনা অংশ ৬, কাজ ২ (কোঅর্ডিনেটর, 12 Dec 2026)।
 *
 * ── কোথায় কী ───────────────────────────────────────────────────────────
 * - খসড়া (সরাসরি ক্রয়ের বিল, মাল গ্রহণ, ক্রয় ফেরত): [[forLine()]] যাচাই করে সারির `serials` ঘরে রাখে — ⛔ খাতায় কিছু ওঠে না।
 * - পাকা হওয়া: মাল যেখানে গুদামে ঢোকে ঠিক সেখানে [[bringIn()]] — [[SerialNumberService::receive()]] দিয়ে, কাগজকে উৎস ধরে।
 * - বাতিল: [[takeBack()]] — ওই কাগজে ঢোকা পিস; একটাও বেরিয়ে গেলে বাতিল থামে।
 * - সরবরাহকারীকে ফেরত: [[sendBack()]], ফেরত বাতিল হলে [[undoSendBack()]]।
 *
 * ⛔ পরিমাণ এখানে নড়ে না — মজুদের হিসাব [[StockService]]-এর; এখানে কেবল "কোন পিস" (দুইবার গোনা নয়)।
 *
 * ── ইতিহাস মোছে না (কোঅর্ডিনেটরের শর্ত ২) ──────────────────────────────
 * বাতিল বা ফেরতে পিস soft-delete হয়, কিন্তু আগে out_source (কোন কাগজ), তারিখ আর কারণ লেখা হয়, আর কাগজের অডিটে নম্বরের সংখ্যা
 * ও নম্বরগুলো ([[AuditEngine::recordAction()]])। ⓘ নম্বরের টেবিলে company+নম্বর ইউনিক (মোছা পিসসহ) — তাই একই ফোন পরে আবার
 * কেনা হলে নতুন সারি নয়, মোছা পিসটাই ফেরে ([[revive()]]), নতুন কাগজকে উৎস করে; আগের ঘটনাগুলো অডিটে থাকে।
 */
final class PurchaseSerials
{
    public const KINDS = ['serial', 'imei'];

    public function __construct(
        private readonly SerialNumberService $serials,
        private readonly AuditEngine $audit,
    ) {}

    /**
     * খসড়ার এক সারি — যাচাই করে রাখার মতো রূপ, বা নম্বর-না-রাখা পণ্যে `null`।
     *
     * @param  array<string, true>  $seen  একই কাগজের আগের সারিগুলোর নম্বর (একই কাগজে দুইবার নয়)
     * @return array{kind: string, pieces: list<array{no: string, no2: string|null}>}|null
     */
    public function forLine(Product $product, mixed $raw, mixed $kind, string $qty, string $free, array &$seen): ?array
    {
        $pieces = $this->pieces($raw);

        if (! $product->track_serial) {
            if ($pieces !== []) {
                throw ValidationException::withMessages([
                    'serials' => __('inventory::validation.serial_not_tracked', ['product' => $product->name()]),
                ]);
            }

            return null;
        }

        /*
         * ⭐ নম্বরের ধরন পণ্যের নিজের ([[Product::SERIAL_KINDS]], মালিক ১৭ ডিসেম্বর ২০২৬) — পর্দা যা-ই পাঠাক, সার্ভার এটাই মানে।
         * ⓘ সিরিয়াল-পণ্যে দ্বিতীয় নম্বর (IMEI-২) নেওয়া হয় না, শেষ অঙ্কও (Luhn) দেখা হয় না।
         * ⓘ `$kind` ঘর পুরনো ডাকের জন্য রইল — মান আর মানা হয় না।
         */
        $kind = in_array($product->serial_kind, self::KINDS, true) ? (string) $product->serial_kind : 'imei';

        if ($kind === 'serial') {
            $pieces = array_map(fn (array $p): array => ['no' => $p['no'], 'no2' => null], $pieces);
        }

        // ⓘ ফ্রি মালও পিস — বাক্সে আসা প্রতিটা ফোনের নম্বর লাগে, দাম থাকুক বা না থাকুক
        $want = bcadd($qty, $free, 4);

        if (bccomp($want, bcadd($want, '0', 0), 4) !== 0) {
            throw ValidationException::withMessages([
                'serials' => __('purchase::validation.serial_whole_qty', ['product' => $product->name()]),
            ]);
        }

        if (count($pieces) !== (int) $want) {
            throw ValidationException::withMessages([
                'serials' => __('purchase::validation.serial_count', [
                    'product' => $product->name(), 'want' => (int) $want, 'got' => count($pieces),
                ]),
            ]);
        }

        foreach ($pieces as $piece) {
            foreach (array_filter([$piece['no'], $piece['no2']]) as $n) {
                if ($kind === 'imei' && ! Imei::valid($n)) {
                    throw ValidationException::withMessages(['serials' => __('inventory::validation.imei_invalid', ['no' => $n])]);
                }

                if (isset($seen[$n])) {
                    throw ValidationException::withMessages(['serials' => __('inventory::validation.serial_twice', ['no' => $n])]);
                }

                $seen[$n] = true;
            }
        }

        $this->assertFree($product, $pieces);

        return ['kind' => $kind, 'pieces' => $pieces];
    }

    /**
     * ফেরতের খসড়ার এক সারি — নম্বরগুলো এই পণ্যের, এই গুদামে, "মজুদে" থাকতে হবে।
     *
     * @param  array<string, true>  $seen
     * @return array{kind: string, pieces: list<array{no: string, no2: string|null}>}|null
     */
    public function forReturnLine(Product $product, mixed $raw, string $qty, ?Warehouse $warehouse, array &$seen): ?array
    {
        $pieces = $this->pieces($raw);

        if (! $product->track_serial) {
            if ($pieces !== []) {
                throw ValidationException::withMessages([
                    'serials' => __('inventory::validation.serial_not_tracked', ['product' => $product->name()]),
                ]);
            }

            return null;
        }

        if (bccomp($qty, bcadd($qty, '0', 0), 4) !== 0) {
            throw ValidationException::withMessages([
                'serials' => __('purchase::validation.serial_whole_qty', ['product' => $product->name()]),
            ]);
        }

        if (count($pieces) !== (int) $qty) {
            throw ValidationException::withMessages([
                'serials' => __('purchase::validation.serial_count', ['product' => $product->name(), 'want' => (int) $qty, 'got' => count($pieces)]),
            ]);
        }

        foreach ($pieces as $piece) {
            if (isset($seen[$piece['no']])) {
                throw ValidationException::withMessages(['serials' => __('inventory::validation.serial_twice', ['no' => $piece['no']])]);
            }

            $seen[$piece['no']] = true;
            $this->returnable($product, $piece['no'], $warehouse, false);
        }

        return ['kind' => 'serial', 'pieces' => array_map(fn (array $p) => ['no' => $p['no'], 'no2' => null], $pieces)];
    }

    /**
     * ⭐ মাল গুদামে ঢুকল — নম্বরগুলো খাতায়। ⓘ ডাকতে হবে stock->move-এর লেনদেনের ভেতরে।
     *
     * ⛔ পাকা করার মুহূর্তে আবার যাচাই (কোঅর্ডিনেটরের শর্ত ১): দুইটা খসড়ায় একই IMEI দুইটাই খসড়া-যাচাই পার হয়; প্রথমটা পাকা হলে
     * দ্বিতীয়টা এখানে থামে — টেবিলের ইউনিক শর্ত একসাথের দৌড়ও ধরে, আর সেটা বাংলা বার্তায় ফেরে।
     *
     * @param  array{kind?: string, pieces?: list<array{no: string, no2?: string|null}>}|null  $stored
     */
    public function bringIn(Product $product, ?array $stored, Warehouse $warehouse, Model $paper, string $sourceType, Carbon|string $date): void
    {
        $pieces = $this->pieces($stored['pieces'] ?? []);

        if (! $product->track_serial || $pieces === []) {
            if ($product->track_serial) {
                throw ValidationException::withMessages([
                    'serials' => __('purchase::validation.serial_numbers_missing', ['product' => $product->name()]),
                ]);
            }

            return;
        }

        $kind = (string) ($stored['kind'] ?? 'serial');
        $this->assertFree($product, $pieces);

        $fresh = [];
        $revived = [];

        foreach ($pieces as $piece) {
            $old = SerialNumber::query()->onlyTrashed()->numbered($piece['no'])->lockForUpdate()->first();

            if ($old !== null) {
                $revived[] = $this->revive($old, $piece, $warehouse, $sourceType, (int) $paper->getKey(), $date);
            } else {
                $fresh[] = $piece['no2'] === null ? $piece['no'] : ['no' => $piece['no'], 'no2' => $piece['no2']];
            }
        }

        if ($fresh !== []) {
            try {
                $this->serials->receive($product, $fresh, [
                    'kind' => $kind,
                    'warehouse_id' => $warehouse->id,
                    'source_type' => $sourceType,
                    'source_id' => $paper->getKey(),
                    'received_on' => Carbon::parse($date)->toDateString(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'serials' => __('inventory::validation.serial_taken', ['no' => implode(', ', array_slice(array_column($pieces, 'no'), 0, 5))]),
                ]);
            }
        }

        $this->audit->recordAction($paper, 'serials_in', __('purchase::message.serials_in', [
            'count' => count($pieces), 'product' => $product->name(), 'nos' => $this->list($pieces),
        ]));
    }

    /**
     * ⛔ কাগজ বাতিল — এই কাগজে ঢোকা পিসগুলো খাতা থেকে নামে। একটাও "মজুদে" না থাকলে (বেচা, ফেরত, QC) পুরো বাতিল থামে।
     */
    public function takeBack(Model $paper, string $sourceType, string $reason, Carbon|string|null $onDate = null): void
    {
        $pieces = SerialNumber::query()
            ->where('in_source_type', $sourceType)->where('in_source_id', $paper->getKey())
            ->lockForUpdate()->get();

        if ($pieces->isEmpty()) {
            return;
        }

        foreach ($pieces as $piece) {
            if ($piece->status !== SerialNumber::IN_STOCK) {
                throw ValidationException::withMessages([
                    'serials' => __('purchase::validation.serial_left_cannot_cancel', ['no' => $piece->serial_no]),
                ]);
            }
        }

        foreach ($pieces as $piece) {
            $piece->update([
                'out_source_type' => $sourceType.':cancel',
                'out_source_id' => $paper->getKey(),
                'issued_on' => Carbon::parse($onDate ?? now())->toDateString(),
                'remarks' => mb_substr($reason, 0, 250),
            ]);
            $piece->delete();
        }

        $this->audit->recordAction($paper, 'serials_taken_back', __('purchase::message.serials_taken_back', [
            'count' => $pieces->count(), 'nos' => $pieces->pluck('serial_no')->take(20)->implode(', '),
        ]));
    }

    /**
     * ⭐ সরবরাহকারীকে ফেরত পাকা — পিসগুলো এই গুদামে "মজুদে" থাকতে হবে; তালাসহ আবার দেখা হয়।
     *
     * @param  array{pieces?: list<array{no: string}>}|null  $stored
     */
    public function sendBack(Product $product, ?array $stored, ?Warehouse $warehouse, Model $paper, string $sourceType, Carbon|string $date): void
    {
        $pieces = $this->pieces($stored['pieces'] ?? []);

        if (! $product->track_serial) {
            return;
        }

        if ($pieces === []) {
            throw ValidationException::withMessages([
                'serials' => __('purchase::validation.serial_numbers_missing', ['product' => $product->name()]),
            ]);
        }

        foreach ($pieces as $p) {
            $piece = $this->returnable($product, $p['no'], $warehouse, true);
            $piece->update([
                'out_source_type' => $sourceType,
                'out_source_id' => $paper->getKey(),
                'issued_on' => Carbon::parse($date)->toDateString(),
            ]);
            $piece->delete();
        }

        $this->audit->recordAction($paper, 'serials_to_supplier', __('purchase::message.serials_to_supplier', [
            'count' => count($pieces), 'product' => $product->name(), 'nos' => $this->list($pieces),
        ]));
    }

    /** ফেরত বাতিল — ওই ফেরতে নামা পিসগুলো আবার গুদামে, আগের মতো */
    public function undoSendBack(Model $paper, string $sourceType): void
    {
        $pieces = SerialNumber::query()->onlyTrashed()
            ->where('out_source_type', $sourceType)->where('out_source_id', $paper->getKey())
            ->lockForUpdate()->get();

        if ($pieces->isEmpty()) {
            return;
        }

        foreach ($pieces as $piece) {
            $piece->restore();
            $piece->update(['status' => SerialNumber::IN_STOCK, 'out_source_type' => null, 'out_source_id' => null, 'issued_on' => null]);
        }

        $this->audit->recordAction($paper, 'serials_back_in', __('purchase::message.serials_back_from_supplier', [
            'count' => $pieces->count(), 'nos' => $pieces->pluck('serial_no')->take(20)->implode(', '),
        ]));
    }

    /**
     * ⓘ পর্দা/API যেভাবে পাঠায়: নম্বরের তালিকা, `{no, no2}`-এর তালিকা, বা নতুন লাইনে ভাগ করা একটা লেখা। বড় হরফ, খালি বাদ।
     *
     * @return list<array{no: string, no2: string|null}>
     */
    public function pieces(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\r\n,;]+/', $raw) ?: [];
        }

        $out = [];

        foreach ((array) $raw as $item) {
            $no = is_array($item) ? ($item['no'] ?? '') : $item;
            $no2 = is_array($item) ? ($item['no2'] ?? null) : null;
            $no = SerialIdentifier::normalise((string) $no);
            $no2 = filled($no2) ? SerialIdentifier::normalise((string) $no2) : null;

            if ($no === '') {
                continue;
            }

            $out[] = ['no' => $no, 'no2' => $no2 === '' ? null : $no2];
        }

        return $out;
    }

    /**
     * ⛔ কোম্পানিতে আগে থেকে চালু কোনো পিসে (মোছা নয়) এই নম্বর — IMEI-১, IMEI-২, সিরিয়াল, যেকোনোটা। ⓘ মোছা পিস (বাতিল বা
     * ফেরত যাওয়া) আবার আসতে পারে — একই পণ্যের হলে; অন্য পণ্যের মোছা পিসের নম্বর হলে থামে (একই নম্বর দুই পণ্যে নয়)।
     *
     * @param  list<array{no: string, no2: string|null}>  $pieces
     */
    private function assertFree(Product $product, array $pieces): void
    {
        $numbers = [];

        foreach ($pieces as $p) {
            $numbers[] = $p['no'];

            if ($p['no2'] !== null) {
                $numbers[] = $p['no2'];
            }
        }

        $taken = SerialIdentifier::query()->whereIn('value', $numbers)->get(['serial_number_id', 'value']);

        if ($taken->isEmpty()) {
            return;
        }

        $owners = SerialNumber::query()->withTrashed()->whereIn('id', $taken->pluck('serial_number_id'))->get()->keyBy('id');
        $blocked = $taken->filter(function (SerialIdentifier $id) use ($owners, $product): bool {
            $owner = $owners->get($id->serial_number_id);

            return $owner === null || ! $owner->trashed() || (int) $owner->product_id !== (int) $product->id;
        });

        if ($blocked->isNotEmpty()) {
            throw ValidationException::withMessages([
                'serials' => __('inventory::validation.serial_taken', ['no' => $blocked->pluck('value')->take(5)->implode(', ')]),
            ]);
        }
    }

    /**
     * মোছা পিসটা ফেরানো — নতুন কাগজকে উৎস করে, "মজুদে"। ⓘ IMEI-২ নতুন হলে বসে; আগেরটা আলাদা হলে থামে (অন্য ফোন)।
     *
     * @param  array{no: string, no2: string|null}  $piece
     */
    private function revive(SerialNumber $old, array $piece, Warehouse $warehouse, string $sourceType, int $sourceId, Carbon|string $date): SerialNumber
    {
        $old->restore();
        $old->update([
            'warehouse_id' => $warehouse->id,
            'in_source_type' => $sourceType,
            'in_source_id' => $sourceId,
            'received_on' => Carbon::parse($date)->toDateString(),
            'out_source_type' => null,
            'out_source_id' => null,
            'issued_on' => null,
            'sold_to' => null,
            'warranty_from' => null,
            'warranty_to' => null,
            'status' => SerialNumber::IN_STOCK,
        ]);

        if ($piece['no2'] !== null && ! $old->identifiers()->where('value', $piece['no2'])->exists()) {
            $old->identifiers()->create([
                'company_id' => $old->company_id,
                'kind' => SerialIdentifier::IMEI2,
                'value' => $piece['no2'],
            ]);
        }

        return $old;
    }

    /** ফেরত দেওয়ার মতো পিস — এই পণ্যের, এই গুদামের, "মজুদে"; `$lock` হলে তালাসহ */
    private function returnable(Product $product, string $no, ?Warehouse $warehouse, bool $lock): SerialNumber
    {
        $query = SerialNumber::query()->numbered($no);
        $piece = ($lock ? $query->lockForUpdate() : $query)->first();

        if ($piece === null) {
            throw ValidationException::withMessages(['serials' => __('inventory::validation.serial_unknown', ['no' => $no])]);
        }

        if ((int) $piece->product_id !== (int) $product->id) {
            throw ValidationException::withMessages(['serials' => __('inventory::validation.serial_other_product', ['no' => $no])]);
        }

        if ($warehouse !== null && $piece->warehouse_id !== null && (int) $piece->warehouse_id !== (int) $warehouse->id) {
            throw ValidationException::withMessages(['serials' => __('purchase::validation.serial_not_in_this_warehouse', ['no' => $no])]);
        }

        if ($piece->status !== SerialNumber::IN_STOCK) {
            throw ValidationException::withMessages(['serials' => __('purchase::validation.serial_not_returnable', ['no' => $no])]);
        }

        return $piece;
    }

    /** @param  list<array{no: string, no2: string|null}>  $pieces */
    private function list(array $pieces): string
    {
        return implode(', ', array_slice(array_column($pieces, 'no'), 0, 20)).(count($pieces) > 20 ? ' …' : '');
    }
}
