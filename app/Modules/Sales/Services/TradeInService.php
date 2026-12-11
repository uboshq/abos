<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Engines\Posting\PostingEngine;
use App\Core\Support\CompanyContext;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\TradeIn;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বদল — ক্রেতার পুরনো ফোন নিয়ে নতুন বিলের একটা অংশ শোধ (মালিক, ১১ ডিসেম্বর ২০২৬; গ্যাজেট কাউন্টার)।
 *
 * ── NEXUS-এর একই হিসাব (Nexus CO, ১১ ডিসেম্বর ২০২৬: "main a6b97665d-এর নিয়ম অপরিবর্তিত") ──────────────────
 * ⓘ ডেবিট মজুদ (পুরনো ফোনের নিজের পণ্যে, দেওয়া দামে) / ক্রেডিট ক্রেতার পাওনা, নাম ধরে। বিলটা একই লেনদেনে ক্রেতার
 *   পাওনায় ডেবিট — তাই ক্রেতার খাতা বদলের অংশে মিলে শূন্য, আর বিলের গায়ে বদলের টাকা নিজের সারি ([[SalesInvoice::tradedAmount()]])।
 * ⓘ বদলের টাকা বিলের বেশি নয় — বেশি হলে সেটা পুরনো কেনা (BB), টাকা ড্রয়ার থেকে যায়, বদল নয়।
 * ⓘ ফোনটা ঢোকে `in_qc`, গ্রেডসহ — QC পাসের আগে বেচা যায় না ([[SerialNumberService::issue()]])।
 * ⛔ পরিচয় ছাড়া নয়: নামের ক্রেতা (খুচরা নয়), NID, ঘোষণায় সই, ফোনের তথ্য মোছা, NEIR দেখা — কে দেখলেন সেটা খাতায়।
 *
 * ⓘ ডাকা হয় বিল পাকা হওয়ার একই লেনদেনে ([[PosService::confirmAndTakeMoney()]]) — একটা না মিললে পুরো বিল ফেরে।
 */
final class TradeInService
{
    /** পুরনো ফোনের পণ্যের কোডের শেষ — NEXUS-এর `usedSkuSuffix`-এর একই ডিফল্ট */
    public const USED_SUFFIX = '-U';

    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly PostingEngine $posting,
        private readonly StockService $stock,
        private readonly CostLayerService $costs,
        private readonly SerialNumberService $serials,
    ) {}

    /**
     * কাউন্টারে পাঠানো বদলের ঘরগুলো যাচাই — বিল বসার আগেই, যাতে ভুল বদলে কোনো খসড়া বা নম্বর খরচ না হয়।
     *
     * @param  array<string, mixed>  $in
     */
    public function assertCanTakeIn(array $in, Customer $customer, int $walkInId): void
    {
        $fail = fn (string $field, string $key, array $r = []) => throw ValidationException::withMessages(["trade_in.{$field}" => __("sales::trade_in.{$key}", $r)]);

        if ((int) $customer->id === $walkInId) {
            $fail('customer', 'needs_customer');
        }
        if (trim((string) ($in['nid'] ?? '')) === '') {
            $fail('nid', 'needs_nid');
        }
        if (! filter_var($in['declared'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $fail('declared', 'needs_declaration');
        }
        if (! filter_var($in['data_wiped'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $fail('data_wiped', 'needs_wipe');
        }
        if (! filter_var($in['neir_checked'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $fail('neir_checked', 'needs_neir');
        }

        $price = trim((string) ($in['price'] ?? ''));
        if (! is_numeric($price) || bccomp($price, '0', 4) <= 0) {
            $fail('price', 'needs_price');
        }

        $model = Product::query()->find((int) ($in['product_id'] ?? 0));
        if ($model === null || ! $model->track_serial || $model->used_twin_of !== null) {
            $fail('product_id', 'needs_model');
        }

        if (UsedGrade::query()->whereKey((int) ($in['grade_id'] ?? 0))->doesntExist()) {
            $fail('grade_id', 'needs_grade');
        }

        if (trim((string) ($in['imei'] ?? '')) === '') {
            $fail('imei', 'needs_imei');
        }
    }

    /**
     * ফোনটা নেওয়া, আর বিলের গায়ে খরচ — বিল পাকা হওয়ার লেনদেনের ভেতরে ডাকতে হয়।
     *
     * @param  array<string, mixed>  $in
     */
    public function takeIn(array $in, Customer $customer, SalesInvoice $invoice): TradeIn
    {
        $price = bcadd((string) $in['price'], '0', 4);

        // ⛔ বদলের টাকা বিলের বেশি নয় — বেশিটা ড্রয়ার থেকে যেত, সেটা পুরনো কেনা (BB), বদল নয়
        if (bccomp($price, (string) $invoice->total, 4) > 0) {
            throw ValidationException::withMessages(['trade_in.price' => __('sales::trade_in.over_bill', [
                'price' => $price, 'total' => (string) $invoice->total,
            ])]);
        }

        $model = Product::query()->findOrFail((int) $in['product_id']);
        $used = $this->usedTwinOf($model);
        $warehouse = Warehouse::query()->findOrFail((int) $invoice->warehouse_id);
        $date = $invoice->trx_date?->toDateString() ?? now()->toDateString();

        $trade = TradeIn::create([
            'branch_id' => $invoice->branch_id,
            'document_no' => $this->numbers->next('EX', $invoice->branch_id),
            'trx_date' => $date,
            'status' => TradeIn::SPENT,
            'customer_id' => $customer->id,
            'seller_nid' => mb_substr(trim((string) $in['nid']), 0, 30),
            'declared' => true,
            'data_wiped' => true,
            'neir_checked_by' => auth()->id(),
            'neir_checked_at' => now(),
            'model_product_id' => $model->id,
            'used_product_id' => $used->id,
            'grade_id' => (int) $in['grade_id'],
            'warehouse_id' => $warehouse->id,
            'accessories' => filled($in['accessories'] ?? null) ? mb_substr(trim((string) $in['accessories']), 0, 300) : null,
            'price' => $price,
            'sales_invoice_id' => $invoice->id,
            'created_by' => auth()->id(),
        ]);

        // ⭐ পিস — দুই নম্বরসহ, পুরনো, গ্রেডসহ, `in_qc`; নম্বর আগে থেকে খাতায় থাকলে এখানেই থামে (বাংলা বার্তায়)
        $imei2 = trim((string) ($in['imei2'] ?? ''));
        [$piece] = $this->serials->receive($used, [['no' => trim((string) $in['imei']), 'no2' => $imei2 !== '' ? $imei2 : null]], [
            'kind' => ctype_digit(trim((string) $in['imei'])) && strlen(trim((string) $in['imei'])) === 15 ? 'imei' : 'serial',
            'item_condition' => SerialNumber::USED,
            'grade_id' => (int) $in['grade_id'],
            'warehouse_id' => $warehouse->id,
            'source_type' => TradeIn::STOCK_SOURCE,
            'source_id' => $trade->id,
            'received_on' => $date,
        ]);

        $this->stock->move(
            product: $used,
            warehouse: $warehouse,
            sourceType: TradeIn::STOCK_SOURCE,
            sourceId: $trade->id,
            floor: '1',
            date: $date,
            documentNo: $trade->document_no,
        );

        // ⭐ দাম — দেওয়া টাকাই পুরনো ফোনের খরচ; পুরনো ফোন বেচলে মুনাফা এটা থেকেই
        $this->costs->receive($used, '1', $price, TradeIn::STOCK_SOURCE, $trade->id, $trade->document_no, $date);

        $this->posting->post(
            sourceType: TradeIn::STOCK_SOURCE,
            sourceId: $trade->id,
            trxDate: $date,
            documentNo: $trade->document_no,
            branchId: $invoice->branch_id,
            lines: [
                [
                    'account_id' => StandardChart::accountFor(StandardChart::INVENTORY)->id,
                    'debit' => $price,
                    'narration' => __('sales::trade_in.narration', ['no' => $trade->document_no, 'bill' => $invoice->document_no]),
                ],
                [
                    'account_id' => StandardChart::accountFor(StandardChart::RECEIVABLE)->id,
                    'party_type' => 'customer',
                    'party_id' => $customer->id,
                    'credit' => $price,
                    'narration' => __('sales::trade_in.narration', ['no' => $trade->document_no, 'bill' => $invoice->document_no]),
                ],
            ],
        );

        $trade->forceFill(['serial_number_id' => $piece->id])->save();

        $trade->auditAction('trade_in_taken', __('sales::trade_in.audit', [
            'no' => $trade->document_no, 'imei' => trim((string) $in['imei']), 'price' => $price, 'bill' => $invoice->document_no,
        ]));

        return $trade;
    }

    /**
     * পুরনো ফোনের নিজের পণ্য — প্রথমবার বানানো হয়, তারপর একই জোড়া।
     *
     * ⓘ নাম "… (পুরনো)", কোড মূলের কোড + `-U`; বারকোড নেই (বাক্সের বারকোড নতুন ফোনের)। নম্বর-রাখা, কারণ প্রতিটা পুরনো ফোন
     *   তার IMEI দিয়েই চেনা।
     */
    public function usedTwinOf(Product $model): Product
    {
        $twin = Product::query()->where('used_twin_of', $model->id)->first();

        if ($twin !== null) {
            return $twin;
        }

        $twin = $model->replicate(['public_id', 'barcode', 'primary_image_id']);
        $twin->forceFill([
            'code' => mb_substr((string) $model->code, 0, 40).self::USED_SUFFIX,
            'name_bn' => trim((string) $model->name_bn).' (পুরনো)',
            'name_en' => trim((string) ($model->name_en ?? $model->name_bn)).' (Used)',
            'track_serial' => true,
            'used_twin_of' => $model->id,
            'company_id' => $model->company_id ?? CompanyContext::id(),
        ])->save();

        return $twin;
    }
}
