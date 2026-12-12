<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Support\Imei;
use App\Core\Services\DataScope;
use App\Models\UserDataScope;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * সিরিয়াল নম্বর বসানো, আর পিস ধরে ধরে পথ রাখা।
 *
 * ── ⚠️ এই সেবা মজুদ নাড়ে না, ইচ্ছাকৃতভাবে ───────────────────────────
 * ⓘ পরিমাণের হিসাব [[StockService]]-এর, আর সেখানে একটা পিস মানে
 * `floor` -এ এক। ⛔ এখানেও পরিমাণ নাড়লে একই মাল দুইবার গোনা হত, আর
 * দুইটা হিসাব একদিন আলাদা হয়েই যায়।
 *
 * ⭐ এই সেবার কাজ একটাই: **কোন পিসটা কোথায়** — আর সেটা পরিমাণের
 * প্রশ্ন নয়, পরিচয়ের।
 */
final class SerialNumberService
{
    /**
     * মাল ঢুকল — নম্বরগুলো বসাও।
     *
     * ── ⛔ একই নম্বর দুইবার নয় ───────────────────────────────────────
     * ⚠️ টেবিলে ইউনিক শর্ত আছে, কিন্তু সেটা ছুঁড়লে ব্যবহারকারী একটা
     * কাঁচা SQL ত্রুটি দেখতেন। ⓘ এখানে ধরলে বাংলা বার্তা পান, আর
     * **কোন নম্বরটা** দুইবার সেটাও বলা যায়।
     *
     * ── ⭐ দুই নম্বরের ফোন, আর পুরনো কেনা যন্ত্র (মালিক, ১১ ডিসেম্বর ২০২৬; গ্যাজেট কাউন্টার) ─────────────
     * ⓘ প্রতিটা পিস একটা নম্বর (string), অথবা `['no' => IMEI-১, 'no2' => IMEI-২]`। `$data['kind'] = 'imei'` হলে
     *   দুইটাই ১৫ অঙ্কের IMEI, শেষ অঙ্ক মিলিয়ে ([[Imei]])। `$data['item_condition'] = 'used'` হলে গ্রেড লাগে, আর পিস
     *   ঢোকে `in_qc` অবস্থায় — ⛔ QC পাসের আগে বেচা যায় না।
     *
     * @param  list<string|array{no: string, no2?: string|null}>  $serials
     * @param  array<string, mixed>  $data
     * @return list<SerialNumber>
     */
    public function receive(Product $product, array $serials, array $data = []): array
    {
        if (! $product->track_serial) {
            throw ValidationException::withMessages([
                'serials' => __('inventory::validation.serial_not_tracked', [
                    'product' => $product->name(),
                ]),
            ]);
        }

        $pieces = $this->cleanPieces($serials);

        if ($pieces === []) {
            throw ValidationException::withMessages([
                'serials' => __('inventory::validation.serial_needs_numbers'),
            ]);
        }

        $imei = ($data['kind'] ?? 'serial') === 'imei';

        if ($imei) {
            foreach ($pieces as [$no, $no2]) {
                foreach (array_filter([$no, $no2]) as $n) {
                    if (! Imei::valid($n)) {
                        throw ValidationException::withMessages([
                            'serials' => __('inventory::validation.imei_invalid', ['no' => $n]),
                        ]);
                    }
                }
            }
        }

        $used = ($data['item_condition'] ?? SerialNumber::NEW) === SerialNumber::USED;
        $grade = $used ? $this->gradeOf($data['grade_id'] ?? null) : null;

        $this->assertFree(array_merge(...array_map(fn (array $p) => array_values(array_filter($p)), $pieces)));

        $warehouse = Warehouse::query()->find($data['warehouse_id'] ?? null);
        $batch = Batch::query()->find($data['batch_id'] ?? null);

        return DB::transaction(function () use ($product, $pieces, $data, $warehouse, $batch, $imei, $used, $grade) {
            $made = [];

            foreach ($pieces as [$no, $no2]) {
                $piece = SerialNumber::create([
                    'company_id' => CompanyContext::id(),
                    'product_id' => $product->id,
                    'batch_id' => $batch?->id,
                    'serial_no' => $no,
                    'warehouse_id' => $warehouse?->id,
                    'in_source_type' => $data['source_type'] ?? null,
                    'in_source_id' => $data['source_id'] ?? null,
                    'received_on' => Carbon::parse($data['received_on'] ?? now())->toDateString(),
                    'status' => $used ? SerialNumber::IN_QC : SerialNumber::IN_STOCK,
                    'item_condition' => $used ? SerialNumber::USED : SerialNumber::NEW,
                    'grade_id' => $grade?->id,
                    'created_by' => auth()->id(),
                ]);

                if ($imei) {
                    $piece->identifiers()->update(['kind' => SerialIdentifier::IMEI1]);
                }

                if ($no2 !== null) {
                    $piece->identifiers()->create([
                        'company_id' => $piece->company_id,
                        'kind' => $imei ? SerialIdentifier::IMEI2 : SerialIdentifier::SERIAL,
                        'value' => $no2,
                    ]);
                }

                $made[] = $piece;
            }

            return $made;
        });
    }

    /**
     * ⭐ QC পাস — পুরনো যন্ত্র এবার বেচা যায় (মালিক, ১১ ডিসেম্বর ২০২৬)।
     *
     * ⓘ `in_qc` বা মেরামত-ফেরত `in_repair` থেকে `in_stock`। QC-তে গ্রেড নামতে পারে — নতুন গ্রেড দিলে সেটাই বসে। কে কবে
     *   পাস করলেন, পিসে আর অডিটে লেখা (`serial_qc_passed`)। ⛔ নাগালের বাইরের গুদামের পিস নেই বলে ধরা।
     *
     * ⭐ পুরনো যন্ত্রে নিজের দাম আর দোকানের ওয়ারেন্টির দিন বাধ্যতামূলক (কোঅর্ডিনেটর, POS তালিকার ৬, ১১ ডিসেম্বর ২০২৬):
     *   একই মডেলের দুই পুরনো ফোন দুই দামে বিকোয়, তাই দাম পিসের; কাউন্টার ঐ দামেই বেচে ([[PosService]])। ⓘ ০ দিন মানে
     *   দোকানের ওয়ারেন্টি নেই। মেরামত-ফেরত নতুন পিসে দাম লাগে না (পণ্যের দামেই বিকোয়)।
     */
    public function passQc(SerialNumber $piece, ?int $gradeId = null, ?string $note = null, ?string $price = null, ?int $warrantyDays = null): SerialNumber
    {
        $this->assertReach($piece);
        $grade = $gradeId !== null ? $this->gradeOf($gradeId) : null;

        return DB::transaction(function () use ($piece, $grade, $note, $price, $warrantyDays) {
            $locked = SerialNumber::query()->whereKey($piece->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [SerialNumber::IN_QC, SerialNumber::IN_REPAIR], true)) {
                throw ValidationException::withMessages([
                    'serial' => __('inventory::validation.serial_not_in_qc', ['no' => $locked->serial_no]),
                ]);
            }

            if ($locked->item_condition === SerialNumber::USED) {
                if ($price === null || ! is_numeric($price) || bccomp($price, '0', 4) <= 0) {
                    throw ValidationException::withMessages(['sale_price' => __('inventory::validation.used_price_needed')]);
                }

                if ($warrantyDays === null || $warrantyDays < 0 || $warrantyDays > 3650) {
                    throw ValidationException::withMessages(['shop_warranty_days' => __('inventory::validation.used_warranty_days')]);
                }

                if ($grade === null && $locked->grade_id === null) {
                    throw ValidationException::withMessages(['grade_id' => __('inventory::validation.grade_needed')]);
                }
            }

            $locked->update([
                'status' => SerialNumber::IN_STOCK,
                'grade_id' => $grade?->id ?? $locked->grade_id,
                'qc_passed_at' => now(),
                'qc_passed_by' => auth()->id(),
                'sale_price' => $price ?? $locked->sale_price,
                'shop_warranty_days' => $warrantyDays ?? $locked->shop_warranty_days,
            ]);
            app(\App\Core\Engines\Audit\AuditEngine::class)->recordAction($locked, 'serial_qc_passed', $note);

            return $locked->fresh();
        });
    }

    /**
     * ⓘ QC-তে আটকাল — মেরামতে (`in_qc` → `in_repair`); ফিরলে আবার [[passQc()]]। ⛔ বেচা যায় না। অডিটে `serial_to_repair`।
     */
    public function sendToRepair(SerialNumber $piece, ?string $note = null): SerialNumber
    {
        $this->assertReach($piece);

        return DB::transaction(function () use ($piece, $note) {
            $locked = SerialNumber::query()->whereKey($piece->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== SerialNumber::IN_QC) {
                throw ValidationException::withMessages([
                    'serial' => __('inventory::validation.serial_not_in_qc', ['no' => $locked->serial_no]),
                ]);
            }

            $locked->update(['status' => SerialNumber::IN_REPAIR]);
            app(\App\Core\Engines\Audit\AuditEngine::class)->recordAction($locked, 'serial_to_repair', $note);

            return $locked->fresh();
        });
    }

    /** ⛔ এই কোম্পানির চালু গ্রেড ছাড়া নয় — অন্য কোম্পানির বা বন্ধ গ্রেড পিসে বসে না */
    private function gradeOf(mixed $id): UsedGrade
    {
        UsedGrade::ensureFor();

        $grade = is_numeric($id) ? UsedGrade::query()->active()->find((int) $id) : null;

        if ($grade === null) {
            throw ValidationException::withMessages([
                'grade_id' => __('inventory::validation.grade_needed'),
            ]);
        }

        return $grade;
    }

    /** ⓘ [[backToStock()]]-এর একই দেয়াল — নাগালের বাইরের গুদামের পিস "নেই" */
    private function assertReach(SerialNumber $piece): void
    {
        if (! $this->inReach($piece)) {
            abort(404);
        }
    }

    /**
     * পিস বেরোল — কার কাছে, আর ওয়ারেন্টির ঘড়ি কবে থেকে।
     *
     * ── ⚠️ ওয়ারেন্টি শুরু হয় বেরোনোর দিনে, ঢোকার দিনে নয় ─────────────
     * ⛔ গুদামে ছয় মাস পড়ে থাকা টিভির ওয়ারেন্টি ছয় মাস খেয়ে ফেলত,
     * আর ক্রেতা তার প্রাপ্যটুকু পেতেন না। ⓘ আর ওটা ধরা পড়ত কেবল
     * দাবির দিনে, যেদিন আর কিছু করার থাকে না।
     *
     * @param  list<string>  $serials
     * @param  array<string, mixed>  $data
     * @return list<SerialNumber>
     */
    public function issue(array $serials, array $data = []): array
    {
        $clean = $this->cleanNumbers($serials);

        if ($clean === []) {
            throw ValidationException::withMessages([
                'serials' => __('inventory::validation.serial_needs_numbers'),
            ]);
        }

        $issuedOn = Carbon::parse($data['issued_on'] ?? now());

        $months = (int) ($data['warranty_months'] ?? 0);

        return DB::transaction(function () use ($clean, $data, $issuedOn, $months) {
            $out = [];

            foreach ($clean as $serial) {
                /*
                 * ⛔ সারিতে তালা দিয়ে পড়া — abos-63-এর তালিকা (abos-bb-র নিরীক্ষার বাকি), ২ অক্টোবর ২০২৬
                 * ([[OneSerialWasSoldToTwoCustomersTest]])। ⓘ লেনদেনের ভিতরে হলেও সাধারণ পড়া: দুই কাউন্টার একই মুহূর্তে
                 * একই নম্বর বেচলে দুইজনেই "গুদামে" দেখত, আর দুইজনেই বেচত — নিচের "আগেই বেরিয়েছে" পাহারা কেবল পরের
                 * জনকে ধরত, একসাথের জনকে নয়।
                 */
                $piece = SerialNumber::query()->numbered($serial)->lockForUpdate()->first();

                /*
                 * ⛔ নাগালের বাইরের গুদামের পিস "নেই" — [[backToStock()]]-এর একই দেয়াল (মজুদ লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬)।
                 * ⓘ সিরিয়ালে কেবল কোম্পানির দেয়াল, তাই আগে এক শাখার কাউন্টার নম্বর টাইপ করে অন্য শাখার পিস "বিক্রি" করে দিতে পারতেন —
                 * অন্য শাখার তাকে টিভিটা রইল, খাতায় বেরিয়ে গেল।
                 */
                if ($piece !== null && ! $this->inReach($piece)) {
                    $piece = null;
                }

                if ($piece === null) {
                    throw ValidationException::withMessages([
                        'serials' => __('inventory::validation.serial_unknown', ['no' => $serial]),
                    ]);
                }

                /*
                 * ⛔ যে পিস ইতিমধ্যে বেরিয়ে গেছে সেটা আবার বেরোতে পারে না।
                 *
                 * ⚠️ পারলে একই নম্বর দুইজন ক্রেতার কাছে যেত, আর
                 * ওয়ারেন্টির দাবিতে দুইজনের কাগজেই ঐ এক নম্বর থাকত।
                 */
                if ($piece->status === SerialNumber::SOLD) {
                    throw ValidationException::withMessages([
                        'serials' => __('inventory::validation.serial_already_out', ['no' => $serial]),
                    ]);
                }

                /*
                 * ⛔ ফেরত আসা পিস সিদ্ধান্তের আগে আবার বেরোয় না (পুরো-ERP অডিট, মজুদ ছ৩; [[AReturnedPieceWaitsForItsDecisionTest]])।
                 * ⓘ `returned` মানে "ফেরত এসেছে, সিদ্ধান্ত বাকি" — খোলা বাক্সের টিভি কেউ না দেখেই নতুনের দামে যেত। কেউ দেখে গুদামে
                 * ফেরত নিলে ([[backToStock()]]) তবেই আবার বেচা যায়। ⓘ কেবল `in_stock` বেরোয়।
                 */
                /*
                 * ⛔ সারির পণ্যের পিস, আর বিলের গুদামের পিস — কাউন্টার বলে দিলে (১১ ডিসেম্বর ২০২৬)। ⓘ নাহলে A ফোনের সারিতে
                 *   B ফোনের IMEI বেরোত, বা মজুদ এক গুদামে কমত আর পিস আরেক গুদামের খাতা থেকে যেত। গুদামহীন পুরনো পিস ছাড় পায়।
                 */
                if (isset($data['product_id']) && (int) $piece->product_id !== (int) $data['product_id']) {
                    throw ValidationException::withMessages([
                        'serials' => __('inventory::validation.serial_other_product', ['no' => $serial]),
                    ]);
                }

                if (($data['warehouse_id'] ?? null) !== null && $piece->warehouse_id !== null
                    && (int) $piece->warehouse_id !== (int) $data['warehouse_id']) {
                    throw ValidationException::withMessages([
                        'serials' => __('inventory::validation.serial_other_warehouse', ['no' => $serial]),
                    ]);
                }

                /* ⛔ পুরনো কেনা যন্ত্র QC পাসের আগে, বা মেরামতে থাকা যন্ত্র — বেচা যায় না (১১ ডিসেম্বর ২০২৬) */
                if (in_array($piece->status, [SerialNumber::IN_QC, SerialNumber::IN_REPAIR], true)) {
                    throw ValidationException::withMessages([
                        'serials' => __('inventory::validation.serial_waiting_qc', ['no' => $serial]),
                    ]);
                }

                if ($piece->status !== SerialNumber::IN_STOCK) {
                    throw ValidationException::withMessages([
                        'serials' => __('inventory::validation.serial_waiting_decision', ['no' => $serial]),
                    ]);
                }

                /*
                 * ⭐ পুরনো যন্ত্রে দোকানের ওয়ারেন্টি — দিনে, QC-তে বসানো ([[passQc()]]); বিলের মাস এখানে খাটে না
                 *   (কোম্পানির ওয়ারেন্টি পুরনো যন্ত্রে থাকে না)। ০ দিন = ওয়ারেন্টি নেই, তারিখ দুইটাই খালি।
                 */
                $until = null;

                /*
                 * ⭐ নতুন মালে: কাউন্টারে লেখা মাস আগে; না লিখলে পণ্যের ওয়ারেন্টি-দিন (POS warranty/RMA, ১২ ডিসেম্বর ২০২৬) —
                 *   ⛔ আগে মাস না লিখলে ওয়ারেন্টিই বসত না, আর দাবির দিনে ফোনটা "ওয়ারেন্টি নেই" দেখাত।
                 */
                $productDays = $piece->item_condition === SerialNumber::USED ? null : $piece->product?->warranty_days;

                if ($piece->item_condition === SerialNumber::USED && $piece->shop_warranty_days !== null) {
                    $until = $piece->shop_warranty_days > 0 ? $issuedOn->copy()->addDays($piece->shop_warranty_days) : null;
                } elseif ($months > 0) {
                    $until = $issuedOn->copy()->addMonths($months);
                } elseif ($productDays !== null && $productDays > 0) {
                    $until = $issuedOn->copy()->addDays($productDays);
                }

                $piece->update([
                    'status' => SerialNumber::SOLD,
                    'out_source_type' => $data['source_type'] ?? null,
                    'out_source_id' => $data['source_id'] ?? null,
                    'issued_on' => $issuedOn->toDateString(),
                    'sold_to' => $data['sold_to'] ?? null,

                    /*
                     * ⓘ মাস শূন্য মানে *"ওয়ারেন্টি নেই"*, আর তখন তারিখ
                     * দুইটাই খালি থাকে। ⛔ শূন্য মাসের একটা তারিখ বসালে
                     * ওটা *"আজই শেষ"* বলত, যা মিথ্যা।
                     */
                    'warranty_from' => $until ? $issuedOn->toDateString() : null,
                    'warranty_to' => $until ? $until->toDateString() : null,
                ]);

                $out[] = $piece->fresh();
            }

            return $out;
        });
    }

    /**
     * ⓘ পিসটা এই মানুষের নাগালের গুদামে কি না — গুদাম-সীমা আর হেডারের শাখা গুদামের দেয়ালে, আর শাখা-সীমা আলাদা করে
     * ("সব শাখা"-তেও)। গুদামহীন পিস (পুরনো সারি) সবার নাগালে, আগের মতো।
     */
    private function inReach(SerialNumber $piece): bool
    {
        if ($piece->warehouse_id === null) {
            return true;
        }

        $warehouse = Warehouse::query()->find($piece->warehouse_id);
        $branches = app(DataScope::class)->idsFor(auth()->user(), UserDataScope::BRANCH);

        return $warehouse !== null
            && ($branches === null || $warehouse->branch_id === null || in_array((int) $warehouse->branch_id, $branches, true));
    }

    /**
     * ⭐ ফেরত আসা পিস দেখে গুদামে ফেরত নেওয়া — `returned` থেকে `in_stock` (পুরো-ERP অডিট, মজুদ ছ৩; fe-র সিদ্ধান্ত (ক),
     * ১০ অক্টোবর ২০২৬; [[AReturnedPieceWaitsForItsDecisionTest]])।
     *
     * ⓘ মডেলের নিয়ম বলে "ফেরত এসেছে, সিদ্ধান্ত বাকি" — এই দরজাটাই সেই সিদ্ধান্ত। কেবল `returned` পিস; তালাসহ পড়া, যাতে দুইজনে একসাথে
     * না চাপেন। ⛔ পিসের গুদাম দেখার নাগালে না থাকলে নেই বলে ধরা — সিরিয়ালে কেবল কোম্পানির দেয়াল, শাখা বা গুদামের নয়। ⓘ কে কবে
     * ফেরত নিলেন, অডিটে লেখা থাকে (`serial_back_to_stock`)।
     */
    public function backToStock(SerialNumber $piece, ?string $note = null): SerialNumber
    {
        $warehouse = Warehouse::query()->find($piece->warehouse_id);
        $branches = app(DataScope::class)->idsFor(auth()->user(), UserDataScope::BRANCH);

        // ⓘ গুদামের দেয়াল দেখে গুদাম-সীমা আর হেডারের শাখা; শাখা-সীমিত মানুষ "সব শাখা"-তে থাকলেও অন্য শাখার পিস নয়
        if ($warehouse === null || ($branches !== null && $warehouse->branch_id !== null && ! in_array((int) $warehouse->branch_id, $branches, true))) {
            abort(404);
        }

        return DB::transaction(function () use ($piece, $note) {
            $locked = SerialNumber::query()->whereKey($piece->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== SerialNumber::RETURNED) {
                throw ValidationException::withMessages([
                    'serial' => __('inventory::validation.serial_not_returned', ['no' => $locked->serial_no]),
                ]);
            }

            $locked->update(['status' => SerialNumber::IN_STOCK]);
            app(\App\Core\Engines\Audit\AuditEngine::class)->recordAction($locked, 'serial_back_to_stock', $note);

            return $locked->fresh();
        });
    }

    /**
     * ⭐ ফেরত পিস QC-তে — `returned` থেকে `in_qc` (কোঅর্ডিনেটর, POS তালিকার ৭, ১১ ডিসেম্বর ২০২৬)।
     *
     * ⓘ খোলা বাক্স বা দাগ-লাগা ফোন নতুনের তাকে নয়: QC-তে যায়, পাস হলে গ্রেড, নিজের দাম আর দোকানের ওয়ারেন্টি নিয়ে
     *   পুরনো যন্ত্র হিসেবে বিক্রির তালিকায় ([[passQc()]])। ⛔ QC পাসের আগে বেচা যায় না ([[issue()]])। অডিটে `serial_returned_to_qc`।
     */
    public function returnedToQc(SerialNumber $piece, ?string $note = null): SerialNumber
    {
        $this->assertReach($piece);

        return DB::transaction(function () use ($piece, $note) {
            $locked = SerialNumber::query()->whereKey($piece->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== SerialNumber::RETURNED) {
                throw ValidationException::withMessages([
                    'serial' => __('inventory::validation.serial_not_returned', ['no' => $locked->serial_no]),
                ]);
            }

            $locked->update(['status' => SerialNumber::IN_QC, 'item_condition' => SerialNumber::USED]);
            app(\App\Core\Engines\Audit\AuditEngine::class)->recordAction($locked, 'serial_returned_to_qc', $note);

            return $locked->fresh();
        });
    }

    /**
     * ⚠️ খালি ও পুনরাবৃত্ত নম্বর বাদ, আর বড় হরফে সাজানো।
     *
     * ⓘ কাগজে নম্বর বড় হরফে ছাপা থাকে, আর মানুষ যেভাবে পারেন টাইপ
     * করেন। ⛔ দুই রকম হরফে একই নম্বর দুইবার বসলে ইউনিক শর্তটা ধরত
     * না, অথচ মানুষের চোখে ওটা একই নম্বর।
     *
     * @param  list<string>  $serials
     * @return list<string>
     */
    private function cleanNumbers(array $serials): array
    {
        $seen = [];

        foreach ($serials as $serial) {
            $serial = mb_strtoupper(trim((string) $serial));

            if ($serial === '') {
                continue;
            }

            if (isset($seen[$serial])) {
                throw ValidationException::withMessages([
                    'serials' => __('inventory::validation.serial_twice', ['no' => $serial]),
                ]);
            }

            $seen[$serial] = true;
        }

        return array_keys($seen);
    }

    /**
     * ⓘ প্রতিটা পিস `[নম্বর, দ্বিতীয় নম্বর|null]` — বড় হরফে, খালি বাদ। ⛔ একই নম্বর এক চালানে দুইবার নয়, এক পিসের দুই
     *   নম্বরেও নয় (IMEI-১ = IMEI-২ মানে ভুল টাইপ)।
     *
     * @param  list<string|array{no: string, no2?: string|null}>  $serials
     * @return list<array{0: string, 1: string|null}>
     */
    private function cleanPieces(array $serials): array
    {
        $seen = [];
        $out = [];

        foreach ($serials as $entry) {
            $no = SerialIdentifier::normalise((string) (is_array($entry) ? ($entry['no'] ?? '') : $entry));
            $no2 = is_array($entry) ? SerialIdentifier::normalise((string) ($entry['no2'] ?? '')) : '';

            if ($no === '') {
                continue;
            }

            foreach (array_filter([$no, $no2]) as $n) {
                if (isset($seen[$n])) {
                    throw ValidationException::withMessages([
                        'serials' => __('inventory::validation.serial_twice', ['no' => $n]),
                    ]);
                }

                $seen[$n] = true;
            }

            $out[] = [$no, $no2 === '' ? null : $no2];
        }

        return $out;
    }

    /**
     * ⛔ এই নম্বরগুলোর একটাও যেন আগে থেকে না থাকে।
     *
     * ⚠️ একবারে জিজ্ঞেস করা হয়, নম্বর ধরে ধরে নয় — ⓘ একশো পিসের
     * চালানে একশোটা কোয়েরি হত, আর কাউন্টারে দাঁড়ানো মানুষ সেটা টের
     * পেতেন।
     *
     * @param  list<string>  $serials
     */
    private function assertFree(array $serials): void
    {
        /*
         * ⭐ নম্বরের টেবিলে — সব ধরন মিলিয়ে (১১ ডিসেম্বর ২০২৬): এক ফোনের IMEI-১ আরেক ফোনের IMEI-২ হয়ে ঢুকতে পারে না।
         * ⓘ মুছে ফেলা পিসের নম্বরও ধরে (টেবিলের ইউনিক শর্তও ধরত — এখানে ধরলে বাংলা বার্তা)।
         */
        $taken = SerialIdentifier::query()
            ->whereIn('value', $serials)
            ->pluck('value')
            ->all();

        if ($taken !== []) {
            throw ValidationException::withMessages([
                'serials' => __('inventory::validation.serial_taken', [
                    'no' => implode(', ', array_slice($taken, 0, 5)),
                ]),
            ]);
        }
    }
}
