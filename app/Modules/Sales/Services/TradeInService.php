<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Engines\Posting\PostingEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Models\ApprovalDecision;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Support\BuyBackChecks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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

    /** ⭐ পুরনো কেনার অনুমোদনের কাজ — Sales module.php-এর `approvals`-এ ([[waitForThePhone()]]) */
    public const APPROVAL_ACTION = 'buy_back';

    /** ⭐ কাউন্টারের অবস্থার যাচাইয়ের ঘর (নমুনা s3): পর্দা · বডি · ব্যাটারি % · ক্যামেরা/ফেস আইডি · চার্জিং/স্পিকার/মাইক · বাক্স ও চার্জার */
    public const CHECKS = ['screen', 'body', 'battery', 'camera', 'charging', 'box'];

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

        $this->assertNotARecentOwnSale(trim((string) $in['imei']), $fail);
    }

    /**
     * ⛔ আমাদেরই বেচা পিস, ফেরতের দিনের ভিতরে — এটা বিক্রয় ফেরত, বদল বা পুরনো কেনা নয় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)।
     *
     * ⓘ বদলের পর্দার "আমাদের বিক্রি — মূল বিল থেকে" বোতাম সার্ভারে পৌঁছাত না; দুই রকমই "পুরনো কেনা" হয়ে বসত: ফোন মজুদে ঢুকত
     *   দেওয়া দামে (প্রায়ই পুরো বিক্রির দাম), আর আগের আয় খাতায় থেকে যেত — মজুদ আর লাভ দুটোই বেশি। এখন সীমার ভিতরে থামে, ফেরত (F8)
     *   দিয়ে নিতে বলে — ফেরত আয় উল্টায়, মাল ফেরে আসল খরচে। সীমার পরে এলে আগের মতোই পুরনো কেনা (তখন সেটাই সত্যি)।
     */
    private function assertNotARecentOwnSale(string $imei, \Closure $fail): void
    {
        $days = (int) (app(SettingsService::class)->get('sales.own_sale_return_days', 7) ?: 0);
        if ($days <= 0 || $imei === '') {
            return;
        }

        $piece = SerialNumber::query()->numbered($imei)->where('status', SerialNumber::SOLD)
            ->where('out_source_type', SalesInvoice::drillSourceType())->latest('id')->first(['id', 'out_source_id']);
        $invoice = $piece === null ? null : SalesInvoice::acrossBranches()->whereKey((int) $piece->out_source_id)->first(['id', 'document_no', 'trx_date']);

        if ($invoice === null || $invoice->trx_date === null) {
            return;
        }

        $ago = (int) $invoice->trx_date->copy()->startOfDay()->diffInDays(now()->startOfDay());
        if ($ago <= $days) {
            $fail('imei', 'own_recent_sale', ['bill' => (string) $invoice->document_no, 'ago' => $ago, 'days' => $days]);
        }
    }

    /**
     * ⭐ কারও অনুমোদন লাগবে কি না — দামের গাইড আর (পুরনো কেনায়) নগদের সীমা; লাগলে আরেকজনের PIN যাচাই করে তাঁর id।
     *
     * ⛔ গাইডের বেশি দাম, বা এই মডেল-গ্রেডের গাইডই নেই — অনুমোদন (NEXUS-এর নিয়ম: "গাইডের বেশি দামে অনুমোদন")। গাইড না থাকলেও,
     *   কারণ তখন দামটা কেউ যাচাই করেনি — কাউন্টারের একার কথায় দোকানের টাকা যেত।
     * ⛔ পুরনো কেনায় নগদের সীমার বেশি — অনুমোদন ([[buyBack()]])। দুই কারণ একসাথে হলেও একজনের PIN-ই যথেষ্ট।
     * ⛔ নিজে নিজের অনুমোদন নয়। ⓘ ডাকতে হয় লেনদেনের বাইরে — ভুল পিনের গোনা যেন থেকে যায় ([[ShiftMovements]]-এর একই নিয়ম)।
     *
     * @param  array<string, mixed>  $in
     * @param  string|null  $cashLimit  কেবল পুরনো কেনায়; বদলে নগদ যায় না
     */
    public function approverFor(array $in, ?string $cashLimit = null): ?int
    {
        $reason = $this->approvalReason($in, $cashLimit);

        if ($reason === null) {
            return null;
        }

        $approver = (int) ($in['approver_id'] ?? 0);

        if ($approver <= 0) {
            throw ValidationException::withMessages(['trade_in.approver_id' => $reason]);
        }
        // ⛔ অনুমোদনের চাবিধারী, নিজে নন ([[CounterOverride]])
        app(CounterOverride::class)->assertMayApprove($approver, 'trade_in.approver_id', __('sales::trade_in.approver_is_you'));

        app(CounterPins::class)->verify($approver, (string) ($in['approver_pin'] ?? ''), 'trade_in.approver_pin');

        return $approver;
    }

    /**
     * কেন অনুমোদন লাগবে — গাইড নেই, গাইডের বেশি, বা (পুরনো কেনায়) নগদের সীমার বেশি; না লাগলে `null`।
     * ⓘ PIN-এর পথ ([[approverFor()]]) আর মোবাইলের পথ ([[waitForThePhone()]]) — দুটোই এই একই কারণ দেখে।
     *
     * @param  array<string, mixed>  $in
     */
    public function approvalReason(array $in, ?string $cashLimit = null): ?string
    {
        $price = bcadd((string) $in['price'], '0', 4);
        $guide = TradeInGuide::priceFor((int) $in['product_id'], (int) $in['grade_id']);

        return match (true) {
            $guide === null => __('sales::trade_in.needs_approver_no_guide'),
            bccomp($price, $guide, 4) > 0 => __('sales::trade_in.needs_approver_over_guide', ['guide' => Money::format($guide)]),
            $cashLimit !== null && bccomp($price, $cashLimit, 4) > 0 => __('sales::trade_in.needs_approver', ['limit' => $cashLimit]),
            default => null,
        };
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

        $trade = $this->intake($in, $customer, Warehouse::query()->findOrFail((int) $invoice->warehouse_id),
            $invoice->trx_date?->toDateString() ?? now()->toDateString(), $invoice->branch_id, [
                'kind' => TradeIn::KIND_TRADE_IN,
                'status' => TradeIn::SPENT,
                'document_no' => $this->numbers->next('EX', $invoice->branch_id),
                'sales_invoice_id' => $invoice->id,
                // ⓘ কাউন্টার আগেই যাচাই করে বসায় ([[approverFor()]], লেনদেনের বাইরে) — পর্দার পাঠানো ঘর নয়
                'approved_by' => $in['approved_by'] ?? null,
            ], (string) $invoice->document_no);

        $trade->auditAction('trade_in_taken', __('sales::trade_in.audit', [
            'no' => $trade->document_no, 'imei' => trim((string) $in['imei']), 'price' => $trade->price, 'bill' => $invoice->document_no,
        ]));

        return $trade;
    }

    /**
     * ⭐ পুরনো কেনা (BB-…) — ক্রেতার ফোন কিনে নেওয়া, টাকা ড্রয়ার থেকে (মালিক, ১১ ডিসেম্বর ২০২৬; POS তালিকা ৫, NEXUS-এর একই হিসাব)।
     *
     * ⓘ খাতায় দুই ধাপে, দুটোই দেখা যায়: ফোন ঢোকে ডেবিট মজুদ / ক্রেডিট ক্রেতার পাওনা (বদলের হুবহু), তারপর ড্রয়ার থেকে
     *   পরিশোধ ভাউচার ক্রেতাকে — ডেবিট পাওনা / ক্রেডিট টিল। মিলে: ডেবিট মজুদ / ক্রেডিট টিল; ক্রেতার খাতা শূন্য। ⓘ ফেরতের টাকার
     *   একই পথ ([[PosService::refund()]]), তাই দিনশেষে টিলের গোনায় টাকাটা ধরা পড়ে।
     * ⛔ নগদের সীমা (`sales.buyback_cash_limit`, ডিফল্ট ০) — তার বেশি হলে আরেকজনের (ম্যানেজারের) PIN; মালিক সংখ্যা না বসালে
     *   প্রতিটা পুরনো কেনাতেই PIN — কেউ সংখ্যা না দিলে ড্রয়ার খোলা থাকে না। নিজে নিজের অনুমোদন নয়।
     *
     * @param  array<string, mixed>  $in
     */
    public function buyBack(array $in, Customer $seller, int $walkInId, int $warehouseId, int $tillAccountId, ?array $photos = null): TradeIn
    {
        $in = $this->withKeptNid($in, $seller, $photos);
        $this->assertCanTakeIn($in, $seller, $walkInId);
        // ⭐ বিক্রেতার মোবাইলের কোড — দোকান চালু করলে তবেই; সই চাওয়ার আগেই, যাতে ম্যানেজারের কাছে অযাচাই বিক্রেতা না যায় ([[SellerOtp]])
        if ($photos !== null) {
            app(SellerOtp::class)->assertAgreed($seller, (int) auth()->id());
        }

        $price = bcadd((string) $in['price'], '0', 4);
        $limit = (string) (app(SettingsService::class)->get('sales.buyback_cash_limit', 0) ?: '0');

        // ⭐ PIN-এর বদলে ম্যানেজারের মোবাইলে (নমুনা s4 "অনুমোদন চান") — কাগজ বসে অপেক্ষায়, কিছুই নড়ে না; সই এলে শেষ
        $reason = $this->approvalReason($in, $limit);
        if ($reason !== null && $photos !== null && filter_var($in['ask_phone'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $this->waitForThePhone($in, $seller, $warehouseId, $tillAccountId, $photos, $price, $reason);
        }

        $approver = $this->approverFor($in, $limit);

        // ⭐ কাউন্টার থেকে (নমুনা s4) — ১২টা যাচাই, NID-র ছবি, টাকার পথ; পুরনো ডাকে ($photos === null) আগের মতো ড্রয়ার থেকে
        $pay = $photos === null ? ['by' => 'cash', 'method' => null, 'ref' => null] : $this->assertBuyBackEvidence($in, $photos);

        $warehouse = Warehouse::query()->findOrFail($warehouseId);
        $date = now()->toDateString();
        $branchId = $warehouse->branch_id ?? CompanyContext::branchId();

        return DB::transaction(function () use ($in, $seller, $warehouse, $date, $branchId, $price, $approver, $tillAccountId, $pay, $photos) {
            $trade = $this->intake($in, $seller, $warehouse, $date, $branchId, [
                'kind' => TradeIn::KIND_BUY_BACK,
                'status' => TradeIn::DONE,
                'document_no' => $this->numbers->next('BB', $branchId),
                'approved_by' => $approver,
            ], '—');

            $this->fillEvidence($trade, $in, $pay, $photos !== null);
            $voucher = $this->payOut($trade, $seller, $pay, $price, $date, $branchId, $tillAccountId);
            $this->keepPhotos($trade, $photos);

            $trade->auditAction('buy_back_taken', __('sales::trade_in.buy_audit', [
                'no' => $trade->document_no, 'imei' => trim((string) $in['imei']), 'price' => $price,
                'voucher' => $voucher === null ? __('sales::trade_in.pay_way.credit') : ($voucher->document_no ?? $voucher->id),
            ]));

            return $trade;
        });
    }

    /**
     * ⭐ পুরনো কেনা ম্যানেজারের মোবাইলে (CO, ১৯ ডিসেম্বর ২০২৬; নমুনা s4 "অনুমোদন চান") — PIN-এর বদলে অনুমোদনের ইঞ্জিন।
     *
     * ⓘ কাগজ (BB নম্বর, যাচাই, ছবি, টাকার পথ) এখনই বসে, অবস্থা [[TradeIn::WAITING]] — পিস, মজুদ, খাতা আর টাকা কিছুই নড়ে না।
     *   ইঞ্জিন সইকারীর ফোনে খবর পাঠায় (`approval.waiting`), কাউন্টার অবস্থা দেখে; সই এলে কাউন্টার শেষ করে ([[finishWaiting()]])।
     * ⛔ ছক না থাকলে (বা ছক এই অঙ্ক ধরে না) মোবাইলের পথ নেই — PIN দিতে বলে; কেউ সই ছাড়া টাকা নিতে পারে না।
     * ⛔ একই IMEI মজুদে, বা আরেকটা অপেক্ষার কাগজে — এখনই থামে, যাতে ম্যানেজার এমন কিছুতে সই না দেন যা শেষ হবে না।
     *
     * @param  array<string, mixed>  $in
     * @param  array<string, mixed>  $photos
     */
    private function waitForThePhone(array $in, Customer $seller, int $warehouseId, int $tillAccountId, array $photos, string $price, string $reason): TradeIn
    {
        $engine = app(ApprovalEngine::class);
        if (! $engine->requires(module: 'sales', action: self::APPROVAL_ACTION, amount: $price, documentType: class_basename(TradeIn::class))) {
            throw ValidationException::withMessages(['trade_in.approver_id' => __('sales::trade_in.no_phone_flow')]);
        }

        $pay = $this->assertBuyBackEvidence($in, $photos);

        $imei = trim((string) $in['imei']);
        $inStock = SerialNumber::query()->numbered($imei)->where('status', '!=', SerialNumber::SOLD)->exists();
        $waiting = TradeIn::acrossBranches()->where('status', TradeIn::WAITING)->where('held_input->imei', $imei)->exists();
        if ($inStock || $waiting) {
            throw ValidationException::withMessages(['trade_in.imei' => __('sales::trade_in.imei_taken', ['imei' => $imei])]);
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);
        $date = now()->toDateString();
        $branchId = $warehouse->branch_id ?? CompanyContext::branchId();

        return DB::transaction(function () use ($in, $seller, $warehouse, $date, $branchId, $price, $tillAccountId, $pay, $photos, $imei, $reason, $engine) {
            $trade = $this->openRow($in, $seller, $warehouse, $date, $branchId, [
                'kind' => TradeIn::KIND_BUY_BACK,
                'status' => TradeIn::WAITING,
                'document_no' => $this->numbers->next('BB', $branchId),
                'approved_by' => null,
            ]);

            $this->fillEvidence($trade, $in, $pay, true);
            $trade->forceFill(['held_input' => [
                'imei' => $imei,
                'imei2' => trim((string) ($in['imei2'] ?? '')),
                'till_account_id' => $tillAccountId,
            ]])->save();
            $this->keepPhotos($trade, $photos);

            $engine->request($trade, module: 'sales', action: self::APPROVAL_ACTION, amount: $price, reason: $reason);

            $trade->auditAction('buy_back_waiting', __('sales::trade_in.wait_audit', [
                'no' => $trade->document_no, 'imei' => $imei, 'price' => $price,
            ]));

            return $trade;
        });
    }

    /**
     * ⭐ সই এল — পুরনো কেনা শেষ: পিস `in_qc`-তে, মজুদ, খাতা, আর বিক্রেতাকে টাকা (PIN-এর পথের হুবহু, [[buyBack()]])।
     *
     * ⓘ কাউন্টার চাপলে তবেই — টাকা ড্রয়ার থেকে যায় ক্যাশিয়ার সামনে থাকলে; সইয়ের মুহূর্তে আপনাআপনি নয়।
     * ⛔ ফেরানো (বা ফেরত পাঠানো) হলে কাগজ বাতিল — কিছুই নড়ে না। সই বাকি থাকলে থামে। একবারই — সারি তালাবন্ধ।
     * ⓘ অনুমোদক = শেষ সইকারী; তারিখ = শেষ করার দিন (খাতা সেই দিনে)।
     */
    public function finishWaiting(TradeIn $trade): TradeIn
    {
        $engine = app(ApprovalEngine::class);

        return DB::transaction(function () use ($trade, $engine) {
            /** @var TradeIn $trade */
            $trade = TradeIn::acrossBranches()->whereKey($trade->id)->lockForUpdate()->firstOrFail();

            if ($trade->status !== TradeIn::WAITING) {
                throw ValidationException::withMessages(['trade' => __('sales::trade_in.not_waiting', ['no' => $trade->document_no])]);
            }

            $approval = $engine->latestFor($trade, self::APPROVAL_ACTION);
            $status = $approval?->status;

            if (in_array($status, [Approval::REJECTED, Approval::CANCELLED, Approval::RETURNED], true)) {
                $trade->forceFill(['status' => TradeIn::CANCELLED, 'held_input' => null])->save();
                $trade->auditAction('buy_back_refused', __('sales::trade_in.refused_audit', ['no' => $trade->document_no]));

                return $trade;
            }

            if ($status !== Approval::APPROVED) {
                throw ValidationException::withMessages(['trade' => __('sales::trade_in.still_waiting', ['no' => $trade->document_no])]);
            }

            $held = (array) ($trade->held_input ?? []);
            $in = [
                'price' => (string) $trade->price,
                'product_id' => (int) $trade->model_product_id,
                'grade_id' => (int) $trade->grade_id,
                'imei' => (string) ($held['imei'] ?? ''),
                'imei2' => (string) ($held['imei2'] ?? ''),
            ];
            $seller = Customer::query()->findOrFail((int) $trade->customer_id);
            $warehouse = Warehouse::query()->findOrFail((int) $trade->warehouse_id);
            $date = now()->toDateString();
            $branchId = $trade->branch_id;
            $price = bcadd((string) $trade->price, '0', 4);

            $signer = $approval->decisions()->where('decision', ApprovalDecision::APPROVED)->latest('id')->value('user_id');
            $trade->forceFill(['trx_date' => $date, 'approved_by' => $signer])->save();

            $this->receivePiece($trade, $in, $seller, $warehouse, $date, $branchId, '—');

            $method = $trade->pay_method_id !== null ? PaymentMethod::query()->find((int) $trade->pay_method_id) : null;
            $pay = ['by' => (string) ($trade->pay_by ?: 'cash'), 'method' => $method, 'ref' => $trade->pay_ref];
            $voucher = $this->payOut($trade, $seller, $pay, $price, $date, $branchId, (int) ($held['till_account_id'] ?? 0));

            $trade->forceFill(['status' => TradeIn::DONE, 'held_input' => null])->save();

            $trade->auditAction('buy_back_taken', __('sales::trade_in.buy_audit', [
                'no' => $trade->document_no, 'imei' => $in['imei'], 'price' => $price,
                'voucher' => $voucher === null ? __('sales::trade_in.pay_way.credit') : ($voucher->document_no ?? $voucher->id),
            ]));

            return $trade;
        });
    }

    /**
     * ⓘ পুরনো কেনার প্রমাণের ঘর — বিক্রেতা কত চাইলেন, ১২টা যাচাই, টাকার পথ (কাউন্টার থেকে এলে)।
     *
     * @param  array<string, mixed>  $in
     * @param  array{by: string, method: PaymentMethod|null, ref: string|null}  $pay
     */
    private function fillEvidence(TradeIn $trade, array $in, array $pay, bool $fromCounter): void
    {
        $trade->forceFill([
            'asked_price' => is_numeric($in['asked_price'] ?? null) ? bcadd((string) $in['asked_price'], '0', 4) : null,
            'checks' => $fromCounter ? BuyBackChecks::clean((array) ($in['checks'] ?? [])) : null,
            'pay_by' => $pay['by'],
            'pay_method_id' => $pay['method']?->id,
            'pay_ref' => $pay['ref'],
            // ⓘ আগের কেনার রাখা ছবি; নতুন ছবি এলে [[keepPhotos()]] সেটা বসায়
            'nid_photo_id' => $in['kept_nid_photo'] ?? null,
        ])->save();
    }

    /**
     * ⭐ পরিচয় একবার (পুরনো-পণ্য-বিক্রেতা-পরিকল্পনা, ধাপ ২; ২৯ ডিসেম্বর ২০২৬) — আগে বেচে যাওয়া মানুষের NID আর ছবি আবার চাইতে হয় না।
     *
     * ⓘ কাউন্টার `nid_kept` পাঠায় আর NID-র ঘর খালি রাখে; নম্বর সার্ভারই বসায়, তাই পুরো নম্বর পর্দায় যায় না।
     *   প্রতিটা কাগজে নিজের NID আর ছবির নির্দেশ থাকে — পুরনো কাগজ একা দাঁড়ায়।
     * ⛔ NID হাতে লেখা হলে রাখা ছবি চলে না — নতুন নম্বর মানে নতুন ছবি। ⛔ `kept_nid_photo` কখনো ফর্ম থেকে নয়।
     *
     * @param  array<string, mixed>  $in
     * @param  array<string, mixed>|null  $photos
     * @return array<string, mixed>
     */
    private function withKeptNid(array $in, Customer $seller, ?array $photos): array
    {
        $in['kept_nid_photo'] = null;
        if ($photos === null || trim((string) ($in['nid'] ?? '')) !== '' || ! filter_var($in['nid_kept'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $in;
        }

        $kept = TradeIn::keptNids([(int) $seller->id])->get((int) $seller->id);
        if ($kept !== null) {
            $in['nid'] = (string) $kept->seller_nid;
            $in['kept_nid_photo'] = (int) $kept->nid_photo_id;
        }

        return $in;
    }

    /**
     * ⓘ বিক্রেতাকে টাকা — পরিশোধ ভাউচার, ড্রয়ার/MFS/ব্যাংক থেকে; পাওনা হিসেবে রাখলে কিছুই নয় (`null`)।
     *
     * @param  array{by: string, method: PaymentMethod|null, ref: string|null}  $pay
     */
    private function payOut(TradeIn $trade, Customer $seller, array $pay, string $price, string $date, ?int $branchId, int $tillAccountId): ?Voucher
    {
        // ⓘ পাওনা হিসেবে রাখা — কোনো টাকা বেরোয় না; ঢোকার খাতায় বিক্রেতার নামে ক্রেডিটটাই দোকানের দেনা হয়ে থাকে
        if ($pay['by'] === 'credit') {
            return null;
        }

        $vouchers = app(VoucherService::class);
        $voucher = $vouchers->post($vouchers->create([
            'type' => Voucher::PAYMENT,
            'trx_date' => $date,
            'branch_id' => $branchId,
            'party_type' => 'customer',
            'party_id' => $seller->id,
            // ⛔ পথ আর খাতা মিলতে হয় — MFS-এর টাকা MFS খাতা থেকে, ব্যাংকের ব্যাংক থেকে (VoucherService নিজেও আটকায়)
            'instrument' => match ($pay['by']) {
                'mfs' => 'mfs',
                'bank' => 'transfer',
                default => 'cash',
            },
            'instrument_no' => $pay['ref'],
            'narration' => __('sales::trade_in.paid_narration', ['no' => $trade->document_no]),
            'origin' => Voucher::ORIGIN_COUNTER,
        ], $vouchers->twoLineEntry(
            type: Voucher::PAYMENT,
            fromAccountId: $pay['method'] !== null ? (int) $pay['method']->account_id : $tillAccountId,
            toAccountId: StandardChart::accountFor(StandardChart::RECEIVABLE)->id,
            amount: $price,
        )));

        $trade->forceFill(['voucher_id' => $voucher->id])->save();

        return $voucher;
    }

    /**
     * ⭐ ছবি — AttachmentEngine-এ, এই কাগজের নামে; ধরন আর মাপের পাহারা ইঞ্জিনের
     *
     * @param  array<string, mixed>|null  $photos
     */
    private function keepPhotos(TradeIn $trade, ?array $photos): void
    {
        foreach ((array) $photos as $slot => $file) {
            if ($file instanceof UploadedFile && in_array($slot, TradeIn::PHOTOS, true)) {
                $kept = app(AttachmentEngine::class)->store($file, 'sales', TradeIn::drillSourceType(), (int) $trade->id);
                if ($slot === 'nid') {
                    $trade->forceFill(['nid_photo_id' => $kept->id])->save();
                }
            }
        }
    }

    /**
     * ⭐ কাউন্টারের পুরনো কেনা — নমুনা s4-এর প্রমাণ (CO, ১৮ ডিসেম্বর ২০২৬): ১২টা অবস্থার যাচাইয়ের উত্তর, NID-র ছবি, আর টাকার পথ।
     *
     * ⛔ কেবল যোগ — পরিচয়, ঘোষণা, NEIR, গাইড আর PIN-এর নিয়ম ([[assertCanTakeIn()]], [[approverFor()]]) আগের মতোই আগে চলে।
     * ⛔ MFS বা ব্যাংকে: এই কোম্পানির চালু মাধ্যম, ঠিক ধরনের, খাতা বসানো — আর লেনদেনের নম্বর (পরে মেলানো যায়)।
     * ⓘ মোবাইলের OTP এখনো নেই (বিক্রেতাকে OTP পাঠানোর ব্যবস্থা কোডে নেই) — কাউন্টারে ঘরটা "শীঘ্রই"; জাল OTP নয়।
     *
     * @param  array<string, mixed>  $in
     * @param  array<string, mixed>  $photos
     * @return array{by: string, method: PaymentMethod|null, ref: string|null}
     */
    public function assertBuyBackEvidence(array $in, array $photos): array
    {
        $fail = fn (string $field, string $key, array $r = []) => throw ValidationException::withMessages([$field => __("sales::trade_in.{$key}", $r)]);

        $wrong = BuyBackChecks::firstWrong((array) ($in['checks'] ?? []));
        if ($wrong !== null) {
            $fail('trade_in.checks', 'needs_checks', ['check' => __('sales::trade_in.check.'.$wrong)]);
        }

        // ⓘ আগের কেনার রাখা ছবি চলে — কেবল NID-ও সেই কাগজেরটাই হলে ([[withKeptNid()]])
        if (! (($photos['nid'] ?? null) instanceof UploadedFile) && ($in['kept_nid_photo'] ?? null) === null) {
            $fail('photos.nid', 'needs_nid_photo');
        }

        $asked = trim((string) ($in['asked_price'] ?? ''));
        if ($asked !== '' && (! is_numeric($asked) || bccomp($asked, '0', 4) < 0)) {
            $fail('trade_in.asked_price', 'needs_asked');
        }

        $by = (string) ($in['pay_by'] ?? '') ?: 'cash';
        if (! in_array($by, TradeIn::PAY_WAYS, true)) {
            $fail('trade_in.pay_by', 'needs_pay_way');
        }

        if ($by === 'cash' || $by === 'credit') {
            return ['by' => $by, 'method' => null, 'ref' => null];
        }

        $method = PaymentMethod::query()->whereKey((int) ($in['pay_method_id'] ?? 0))->where('is_active', true)->first();
        if ($method === null || $method->account_id === null || $method->kind !== ($by === 'mfs' ? 'mfs' : 'bank')) {
            $fail('trade_in.pay_method_id', 'needs_pay_method');
        }

        $ref = mb_substr(trim((string) ($in['pay_ref'] ?? '')), 0, 60);
        if ($ref === '') {
            $fail('trade_in.pay_ref', 'needs_pay_ref');
        }

        return ['by' => $by, 'method' => $method, 'ref' => $ref];
    }

    /**
     * বদল আর পুরনো কেনার একই অংশ — কাগজ, পিস (`in_qc`, গ্রেডসহ), মজুদে এক, দেওয়া দামের স্তর, আর খাতায় ডেবিট মজুদ /
     * ক্রেডিট ক্রেতার পাওনা।
     *
     * @param  array<string, mixed>  $in
     * @param  array<string, mixed>  $head
     */
    private function intake(array $in, Customer $customer, Warehouse $warehouse, string $date, ?int $branchId, array $head, string $against): TradeIn
    {
        $trade = $this->openRow($in, $customer, $warehouse, $date, $branchId, $head);
        $this->receivePiece($trade, $in, $customer, $warehouse, $date, $branchId, $against);

        return $trade;
    }

    /**
     * ⓘ কেবল কাগজের সারি — পিস, মজুদ, খাতা কিছু নয় (পুরনো কেনা সইয়ের অপেক্ষায় এখানেই থামে, [[waitForThePhone()]])।
     *
     * @param  array<string, mixed>  $in
     * @param  array<string, mixed>  $head
     */
    private function openRow(array $in, Customer $customer, Warehouse $warehouse, string $date, ?int $branchId, array $head): TradeIn
    {
        $price = bcadd((string) $in['price'], '0', 4);
        $model = Product::query()->findOrFail((int) $in['product_id']);
        $used = $this->usedTwinOf($model);

        return TradeIn::create([
            ...$head,
            'branch_id' => $branchId,
            'trx_date' => $date,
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
            // ⭐ বদলে কাউন্টারের অবস্থার যাচাই (নমুনা s3) — পুরনো কেনার একই `checks` ঘরে; পুরনো কেনা নিজের ১২টা উত্তর পরে বসায় ([[buyBack()]])
            'checks' => ($head['kind'] ?? '') === TradeIn::KIND_BUY_BACK ? null : $this->checksOf($in['checks'] ?? null),
            'price' => $price,
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * ⓘ পিস (`in_qc`, গ্রেডসহ), মজুদে এক, দেওয়া দামের স্তর, আর খাতায় ডেবিট মজুদ / ক্রেডিট ক্রেতার পাওনা।
     *
     * @param  array<string, mixed>  $in
     */
    private function receivePiece(TradeIn $trade, array $in, Customer $customer, Warehouse $warehouse, string $date, ?int $branchId, string $against): void
    {
        $price = bcadd((string) $in['price'], '0', 4);
        $model = Product::query()->findOrFail((int) $in['product_id']);
        $used = $this->usedTwinOf($model);

        // ⭐ পিস — দুই নম্বরসহ, পুরনো, গ্রেডসহ, `in_qc`; নম্বর আগে থেকে খাতায় থাকলে এখানেই থামে (বাংলা বার্তায়)
        $imei = trim((string) $in['imei']);
        $imei2 = trim((string) ($in['imei2'] ?? ''));
        /*
         * ⭐ আমাদেরই বিক্রি করা ফোন ফেরত এলে (নমুনা s3 "আমাদের বিক্রি — মূল বিল থেকে") — নতুন পিস নয়, সেই পিসটাই খাতায় ফেরে:
         *   পুরনো-জোড়া পণ্যে, `in_qc`, গ্রেডসহ, এই বদলের সূত্রে (১৮ ডিসেম্বর ২০২৬)। ⛔ আগে নম্বরটা "আগেই খাতায়" বলে বদলটাই থামত।
         * ⓘ মূল বিলের কথা পিসের মন্তব্যে থাকে; মূল বিলের ফেরত এরপর এই পিস ধরে না (বিক্রির সূত্র মুছে যায়) — পিসটা তো দোকানে ফিরেছে।
         */
        $sold = SerialNumber::query()->numbered($imei)->where('status', SerialNumber::SOLD)->lockForUpdate()->first();
        $originBill = null;
        if ($sold !== null) {
            $originBill = (string) (SalesInvoice::acrossBranches()->whereKey((int) $sold->out_source_id)->value('document_no') ?? '');
            $sold->forceFill([
                'product_id' => $used->id,
                'status' => SerialNumber::IN_QC,
                'item_condition' => SerialNumber::USED,
                'grade_id' => (int) $in['grade_id'],
                'warehouse_id' => $warehouse->id,
                'in_source_type' => TradeIn::STOCK_SOURCE,
                'in_source_id' => $trade->id,
                'received_on' => $date,
                'out_source_type' => null,
                'out_source_id' => null,
                'issued_on' => null,
                'sold_to' => null,
                'remarks' => mb_substr(trim(((string) $sold->remarks).' '.__('sales::trade_in.came_back', [
                    'no' => $trade->document_no,
                    'bill' => $originBill !== '' ? $originBill : '—',
                ])), 0, 500),
            ])->save();
            $piece = $sold;
        } else {
            // ⓘ পণ্যের বাছা নম্বর-ধরন (মালিক, ১৭ ডিসেম্বর): সিরিয়ালের পণ্যে দ্বিতীয় নম্বর নেই, ধরনও সিরিয়াল
            $serialOnly = $model->usesSerialOnly() || $used->usesSerialOnly();
            [$piece] = $this->serials->receive($used, [['no' => $imei, 'no2' => ! $serialOnly && $imei2 !== '' ? $imei2 : null]], [
                'kind' => ! $serialOnly && ctype_digit($imei) && strlen($imei) === 15 ? 'imei' : 'serial',
                'item_condition' => SerialNumber::USED,
                'grade_id' => (int) $in['grade_id'],
                'warehouse_id' => $warehouse->id,
                'source_type' => TradeIn::STOCK_SOURCE,
                'source_id' => $trade->id,
                'received_on' => $date,
            ]);
        }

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

        $narration = __('sales::trade_in.narration', ['no' => $trade->document_no, 'bill' => $against]);
        $this->posting->post(
            sourceType: TradeIn::STOCK_SOURCE,
            sourceId: $trade->id,
            trxDate: $date,
            documentNo: $trade->document_no,
            branchId: $branchId,
            lines: [
                ['account_id' => StandardChart::accountFor(StandardChart::INVENTORY)->id, 'debit' => $price, 'narration' => $narration],
                ['account_id' => StandardChart::accountFor(StandardChart::RECEIVABLE)->id, 'party_type' => 'customer',
                    'party_id' => $customer->id, 'credit' => $price, 'narration' => $narration],
            ],
        );

        $trade->forceFill(['serial_number_id' => $piece->id, 'origin_bill_no' => $originBill !== '' ? $originBill : null])->save();
    }

    /** ⓘ কেবল চেনা ঘর ([[CHECKS]]), প্রতিটা ৪০ অক্ষরে; খালি হলে null */
    private function checksOf(mixed $checks): ?array
    {
        if (! is_array($checks)) {
            return null;
        }
        $out = [];
        foreach (self::CHECKS as $key) {
            $v = trim((string) ($checks[$key] ?? ''));
            if ($v !== '') {
                $out[$key] = mb_substr($v, 0, 40);
            }
        }

        return $out === [] ? null : $out;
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
