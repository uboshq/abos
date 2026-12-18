<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\Actor;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ S4 — জব কার্ড থেকে বিল, আর যন্ত্র হাতে তুলে দেওয়া (পরিকল্পনার অংশ ৮)।
 *
 * ⓘ বিল বিক্রয়ের: [[PosService::park()]] একটা ধরে রাখা বিল বানায়, ক্যাশিয়ার কাউন্টারে তুলে টাকা নেন — নিজের কোনো টাকার পথ নেই।
 * ⓘ যন্ত্রাংশ মজুদের পণ্য হিসেবে বিলে যায় (বিক্রিতে মজুদ কমে, খরচ ওঠে); মজুরি আর ডায়াগনসিস ফি সেবা পণ্য (`is_service`) —
 *   মজুদ নেই, আয় আর ভ্যাট স্বাভাবিক। ⛔ ছাড় দিলে বিক্রয়ের সইয়ের নিয়মই খাটে (ছাড় সবসময় সই চায়)।
 * ⓘ ওয়ারেন্টির কাজে বিল নেই — খরচ ব্র্যান্ডের দাবিতে ([[RmaDesk::claim()]])।
 */
final class JobBilling
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly PosService $pos,
        private readonly JobWorkflow $workflow,
    ) {}

    /**
     * কাউন্টারে কী উঠবে — বিক্রয়ের লাইনের আকারে।
     *
     * @return list<array{product_id: int, qty: string, rate: string, narration: ?string}>
     */
    public function linesFor(JobCard $job): array
    {
        if (! $job->isChargeable()) {
            return [];
        }

        $lines = [];
        $cover = $this->covered($job);
        // ⭐ ফাঁক ১০৯ — প্যাকেজে ঢাকা সারি বিলে শূন্য দামে: মাল বিলেই বেরোয়, আয় প্যাকেজের ভাউচারে ([[PackageDesk::use()]])
        $packaged = app(PackageDesk::class)->coveredLines($job);

        // ⓘ মেরামত হয়ে থাকলে উদ্ধৃতির যন্ত্রাংশ আর মজুরি; না হলে (ফেরত বা অসাধ্য) কেবল ডায়াগনসিস ফি
        if ($job->outcome === JobCard::REPAIRED) {
            foreach ($job->lines()->orderBy('line_no')->get() as $q) {
                // ⭐ ফাঁক ১৪ — একটাও লাগেনি: বিলে ওঠে না; ⭐ ফাঁক ৬৫ — গ্রাহকের আনা যন্ত্রাংশ বিলে নয় (দাম নেই, মজুদ নেই)
                if (bccomp($q->billedQty(), '0', 4) <= 0 || $q->customer_supplied) {
                    continue;
                }
                // ⭐ S6 — চুক্তিতে ঢাকা অংশ বিলে ওঠে না
                if ($q->kind === QuoteLine::PART ? $cover['parts'] : $cover['labour']) {
                    continue;
                }
                $inPackage = in_array((int) $q->id, $packaged, true);
                $lines[] = [
                    'product_id' => $q->kind === QuoteLine::PART ? $this->partProduct($q) : $this->serviceProduct('service.labour_code')->id,
                    'qty' => $q->billedQty(),
                    'rate' => $inPackage ? '0' : (string) $q->unit_price,
                    'narration' => $inPackage ? $q->description.' · '.__('service::field.package_paid_line') : $q->description,
                ];
            }
        }

        $fee = (string) ($job->diagnosis_fee ?? '0');
        $waived = $job->outcome === JobCard::REPAIRED && (bool) $this->settings->get('service.fee_waived_on_repair', true);

        if (bccomp($fee, '0', 4) > 0 && ! $waived && ! $cover['labour']) {
            $lines[] = [
                'product_id' => $this->serviceProduct('service.diagnosis_code')->id,
                'qty' => '1',
                'rate' => $fee,
                'narration' => __('service::field.diagnosis_fee'),
            ];
        }

        // ⭐ ফাঁক ৫৫ — প্রস্তুত হয়ে বিনা খরচের দিন পেরোলে রাখার খরচ (বিলের দিনের হিসাবে)
        $storage = app(StorageFee::class)->forJob($job);
        if (bccomp($storage['amount'], '0', 4) > 0) {
            $lines[] = [
                'product_id' => $this->serviceProduct('service.storage_code')->id,
                'qty' => '1',
                'rate' => $storage['amount'],
                'narration' => __('service::field.storage_fee_line', ['days' => (string) $storage['days']]),
            ];
        }

        // ⭐ ফাঁক ১২৩ — অফিস-সময়ের বাইরে/জরুরি ভিজিটের বাড়তি চার্জ (বাতিল বা ব্যর্থ ভিজিটে নয়)
        foreach ($this->surcharged($job) as $visit) {
            $lines[] = [
                'product_id' => $this->serviceProduct('service.labour_code')->id,
                'qty' => '1',
                'rate' => (string) $visit->surcharge,
                'narration' => __('service::field.surcharge_line.'.$visit->surcharge_reason, ['date' => $visit->scheduled_at->format('d/m/Y H:i')]),
            ];
        }

        // ⭐ ফাঁক ১২৫ — গ্রাহকের কারণে ব্যর্থ/দেরিতে বাতিল ভিজিটের ফি
        foreach ($this->penalised($job) as $visit) {
            $lines[] = [
                'product_id' => $this->serviceProduct('service.labour_code')->id,
                'qty' => '1',
                'rate' => (string) $visit->penalty,
                'narration' => __('service::field.penalty_line.'.$visit->penalty_reason, ['date' => $visit->scheduled_at->format('d/m/Y H:i')]),
            ];
        }

        // ⭐ S6 — আনা-নেওয়ার খরচ (পরিকল্পিত বা হয়ে যাওয়া যাত্রা) সেবা পণ্য হয়ে
        foreach ($job->trips()->get() as $trip) {
            if ($trip->billable()) {
                $lines[] = [
                    'product_id' => $this->serviceProduct('service.trip_code')->id,
                    'qty' => '1',
                    'rate' => (string) $trip->fee,
                    'narration' => __('service::field.trip_kind_is.'.$trip->kind).' '.$trip->scheduled_on->format('d/m/Y'),
                ];
            }
        }

        return $lines;
    }

    /** ⓘ টাকা নেওয়ার কিছু আছে কি না — না থাকলে বিল ছাড়াই হাতে দেওয়া যায় */
    public function needsBill(JobCard $job): bool
    {
        if (! $job->isChargeable()) {
            return false;
        }
        if ($this->total($job) !== '0.0000') {
            return true;
        }

        // ⭐ ফাঁক ১০৯ — পুরোটা প্যাকেজে ঢাকা, কিন্তু মজুদের যন্ত্রাংশ লেগেছে: শূন্য টাকার বিল তবু লাগে, নইলে মাল তাকে থেকে যেত
        $packaged = app(PackageDesk::class)->coveredLines($job);

        return $job->outcome === JobCard::REPAIRED && $packaged !== []
            && $job->lines()->whereIn('id', $packaged)->where('kind', QuoteLine::PART)->whereNotNull('product_id')->exists();
    }

    /** @return \Illuminate\Support\Collection<int, \App\Modules\Service\Models\FieldVisit> */
    private function surcharged(JobCard $job): \Illuminate\Support\Collection
    {
        return \App\Modules\Service\Models\FieldVisit::query()->where('job_card_id', $job->id)->where('surcharge', '>', 0)
            ->whereNotIn('state', [\App\Modules\Service\Models\FieldVisit::CANCELLED, \App\Modules\Service\Models\FieldVisit::FAILED])->orderBy('id')->get();
    }

    /** @return \Illuminate\Support\Collection<int, \App\Modules\Service\Models\FieldVisit> */
    private function penalised(JobCard $job): \Illuminate\Support\Collection
    {
        return \App\Modules\Service\Models\FieldVisit::query()->where('job_card_id', $job->id)->where('penalty', '>', 0)->orderBy('id')->get();
    }

    public function total(JobCard $job): string
    {
        if (! $job->isChargeable()) {
            return '0.0000';
        }

        $sum = '0';
        $cover = $this->covered($job);
        $packaged = app(PackageDesk::class)->coveredLines($job);
        if ($job->outcome === JobCard::REPAIRED) {
            foreach ($job->lines()->get(['id', 'kind', 'qty', 'unit_price', 'amount', 'used_qty', 'customer_supplied']) as $q) {
                // ⓘ প্যাকেজে ঢাকা সারি টাকায় নয় ([[PackageDesk]])
                if (in_array((int) $q->id, $packaged, true)) {
                    continue;
                }
                if (! ($q->kind === QuoteLine::PART ? $cover['parts'] : $cover['labour'])) {
                    $sum = bcadd($sum, $q->billedAmount(), 4);
                }
            }
        }
        $fee = (string) ($job->diagnosis_fee ?? '0');
        if (bccomp($fee, '0', 4) > 0 && ! $cover['labour'] && ! ($job->outcome === JobCard::REPAIRED && (bool) $this->settings->get('service.fee_waived_on_repair', true))) {
            $sum = bcadd($sum, $fee, 4);
        }
        $sum = bcadd($sum, app(StorageFee::class)->forJob($job)['amount'], 4);
        foreach ($this->surcharged($job) as $visit) {
            $sum = bcadd($sum, (string) $visit->surcharge, 4);
        }
        foreach ($this->penalised($job) as $visit) {
            $sum = bcadd($sum, (string) $visit->penalty, 4);
        }
        foreach ($job->trips()->get() as $trip) {
            if ($trip->billable()) {
                $sum = bcadd($sum, (string) $trip->fee, 4);
            }
        }

        return bcadd($sum, '0', 4);
    }

    /** ⭐ কাউন্টারের জন্য ধরে রাখা বিল — একবারই; বাতিল হলে আবার বানানো যায় */
    public function bill(JobCard $job, int $warehouseId): SalesInvoice
    {
        return DB::transaction(function () use ($job, $warehouseId): SalesInvoice {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);

            if ($locked->status !== JobCard::READY) {
                throw ValidationException::withMessages(['bill' => __('service::validation.bill_when_ready')]);
            }

            $existing = $locked->invoice;
            if ($existing !== null && $existing->status !== DocumentStatus::CANCELLED) {
                throw ValidationException::withMessages(['bill' => __('service::validation.already_billed', ['no' => $existing->document_no])]);
            }

            // ⭐ S5 — জমার পরে গ্রাহক খোলা হয়ে থাকলে এখন বাঁধা; না মিললে হাঁটা-গ্রাহক
            app(CustomerMatch::class)->link($locked);

            $lines = $this->linesFor($locked);
            if ($lines === []) {
                throw ValidationException::withMessages(['bill' => __('service::validation.nothing_to_bill')]);
            }

            // ⓘ কাউন্টারের ধরে রাখা বিল নিজেই মাল ধরে — কাজের নামে ধরা আগে ছাড়া, নইলে একই মাল দুইবার ধরা থাকত
            app(JobParts::class)->release($locked);

            $invoice = $this->pos->park([
                'customer_id' => $locked->customer_id,
                'warehouse_id' => $warehouseId,
                // ⭐ ফাঁক ৬৫ (abos-64) — গ্রাহকের আনা যন্ত্রাংশ বিলে সারি নয়, তবে কাগজে প্রমাণ থাকে (পরে ওয়ারেন্টির দাবিতে)
                'narration' => __('service::field.bill_narration', ['no' => $locked->document_no, 'device' => $locked->deviceName()])
                    .(($own = $locked->lines()->where('customer_supplied', true)->pluck('description')->implode(', ')) !== ''
                        ? ' · '.__('service::field.own_parts_on_bill', ['parts' => $own]) : ''),
            ], $lines);

            $locked->forceFill(['sales_invoice_id' => $invoice->id, 'billed_at' => Carbon::now()])->save();

            return $invoice;
        });
    }

    /**
     * ⭐ যন্ত্র হাতে — প্রস্তুত থেকে বিতরণ; টাকার কাজে বিল আগে কাউন্টারে নিশ্চিত হতে হবে
     *
     * @param  list<string>|null  $returned  ⭐ ফাঁক ৩১ — জমার কোন জিনিস ফেরত দেওয়া হলো (টিক); null = পর্দা জিজ্ঞেস করেনি (ব্যাচ/পুরনো পথ)
     */
    public function deliver(JobCard $job, ?string $collectedBy, ?string $note, ?string $pickupCode = null, bool $override = false, ?array $returned = null, ?FieldVisit $atVisit = null, ?string $signature = null, ?array $handoverChecks = null, ?string $checksHash = null): JobCard
    {
        return DB::transaction(function () use ($job, $collectedBy, $note, $pickupCode, $override, $returned, $atVisit, $signature, $handoverChecks, $checksHash): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);

            if ($locked->status !== JobCard::READY) {
                throw ValidationException::withMessages(['deliver' => __('service::validation.deliver_when_ready')]);
            }

            // ⛔ S6 — লোনার ফেরত না এলে নিজের যন্ত্র হাতে নয় (জামানতের সাধারণ নিয়ম)
            if ($locked->openLoaner() !== null) {
                throw ValidationException::withMessages(['deliver' => __('service::validation.return_loaner_first')]);
            }

            // ⛔ ওয়ারেন্টির কাজে যন্ত্রাংশ লাগলে আগে মজুদ থেকে ওয়ারেন্টি খরচে — নাহলে মাল তাকে থেকে যেত, খাতায় খরচ উঠত না
            if ($this->partsOnUs($locked) && $locked->parts_issued_at === null && $this->warrantyParts($locked)->isNotEmpty()) {
                throw ValidationException::withMessages(['deliver' => __('service::validation.issue_parts_first')]);
            }

            if ($this->needsBill($locked)) {
                $invoice = $locked->invoice;
                if ($invoice === null || ! in_array($invoice->status, DocumentStatus::POSTED, true)) {
                    throw ValidationException::withMessages(['deliver' => __('service::validation.pay_first')]);
                }
            }

            // ⭐ ফাঁক ১৯ — নেওয়ার কোড: মিললে হাতে; না মিললে কেবল কাজ ভাগ করার চাবিওয়ালা, কারণ লিখে (পরিচয়পত্র/স্লিপ দেখে)
            $checked = null;
            // ⭐ ফাঁক ৭৭ — বাসার ভিজিটে যন্ত্র গ্রাহকের কাছেই; প্রমাণ = এই কাজের শেষ হওয়া ভিজিটে গ্রাহকের সই
            if ($atVisit !== null) {
                if ((int) $atVisit->job_card_id !== (int) $locked->id || $atVisit->state !== FieldVisit::DONE || $atVisit->getRawOriginal('signature') === null) {
                    throw ValidationException::withMessages(['deliver' => __('service::validation.visit_not_done')]);
                }
                $checked = 'visit';
            } elseif ($locked->pickup_code_hash !== null) {
                // ⛔ abos-64 (১৯ ডিসেম্বর): ৫ বার ভুলের পরে কোড আর চলে না, কেবল চাবিওয়ালার পথ খোলা
                $key = JobCard::pickupTriesKey((int) $locked->id);
                $lockedOut = RateLimiter::tooManyAttempts($key, JobCard::PICKUP_TRIES);
                if (! $lockedOut && ! $override && $pickupCode !== null && $pickupCode !== '' && ! $locked->pickupCodeMatches($pickupCode)) {
                    RateLimiter::hit($key, 86400); // ⓘ ক্যাশ লেনদেনের বাইরে — নিচের throw-এ ফেরে না
                }
                if (! $lockedOut && $locked->pickupCodeMatches($pickupCode)) {
                    RateLimiter::clear($key);
                    $checked = 'code';
                } elseif ($override && (auth()->user()?->can('service.job.assign') ?? false) && trim((string) $note) !== '') {
                    $checked = 'override';
                } else {
                    throw ValidationException::withMessages(['pickup_code' => __($override ? 'service::validation.pickup_override_needs'
                        : ($lockedOut ? 'service::validation.pickup_code_locked' : 'service::validation.pickup_code_wrong'))]);
                }
            }

            // ⛔ ফাঁক ৩১ — জমার জিনিস সব ফেরত না গেলে কারণ লিখতেই হবে (কী রইল, কেন)
            $given = array_values(array_intersect((array) ($locked->accessories ?? []), JobCard::ACCESSORIES));
            $back = null;
            if ($returned !== null) {
                $back = array_values(array_intersect($given, $returned));
                $missing = array_diff($given, $back);
                if ($missing !== [] && trim((string) $note) === '') {
                    throw ValidationException::withMessages(['accessories_returned' => __('service::validation.accessories_missing', [
                        'list' => implode(', ', array_map(fn (string $a): string => (string) __('service::field.accessory_is.'.$a), $missing)),
                    ])]);
                }
            }

            // ⭐ ফাঁক ১০১ — দোকানে হাতে দিলে সই (সেটিং চালু থাকলে বাধ্যতামূলক); বাসার ভিজিটে ভিজিটের সই-ই প্রমাণ
            if ($signature !== null && ! FieldService::isSignature($signature)) {
                $signature = null;
            }
            if ($atVisit === null && $signature === null && (bool) $this->settings->get('service.handover_signature', false)) {
                throw ValidationException::withMessages(['handover_signature' => __('service::validation.handover_signature_needed')]);
            }

            // ⭐ ফাঁক ১৭০ — হাতে দেওয়ার আগের যাচাই: কাউন্টারের পর্দা (তালিকা পাঠায়) সবগুলো টিক চায়; তালিকা পর্দা খোলার
            //   পরে বদলালে আবার দেখতে হয় (হ্যাশ)। ⓘ বাসার ভিজিটের নিজের চেকলিস্ট আছে; দলের হস্তান্তর (ব্যাচ) তালিকা পাঠায় না
            $handoverList = self::handoverChecklist();
            $ticked = null;
            if ($atVisit === null && $handoverChecks !== null && $handoverList !== []) {
                if ($checksHash !== FieldService::checklistHash($handoverList)) {
                    throw ValidationException::withMessages(['handover_checks' => __('service::validation.handover_checks_changed')]);
                }
                $given = array_map('intval', $handoverChecks);
                foreach ($handoverList as $i => $item) {
                    if (! in_array($i, $given, true)) {
                        throw ValidationException::withMessages(['handover_checks' => __('service::validation.handover_check_missing', ['item' => $item])]);
                    }
                }
                $ticked = $handoverList;
            }

            $now = Carbon::now();
            $locked->forceFill([
                'handover_checks' => $ticked,
                'handover_signature' => $atVisit === null ? $signature : null,
                'handover_signer' => $atVisit === null && $signature !== null && $collectedBy !== null ? mb_substr(trim($collectedBy), 0, 120) : null,
                'accessories_returned' => $back,
                'pickup_checked_by' => $checked,
                'delivered_at' => $now,
                'delivered_by' => Actor::userId(),
                'collected_by' => $collectedBy === null ? null : mb_substr(trim($collectedBy), 0, 120),
                'closed_at' => $now,
                // ⭐ S5 — মেরামতের ওয়ারেন্টি: দামের তালিকার কাজের দিন (সবচেয়ে বেশিটা), নাহলে সেটিংসের দিন; কেবল মেরামত হলে
                'repair_warranty_to' => $locked->outcome === JobCard::REPAIRED && ($days = $this->repairWarrantyDays($locked)) > 0
                    ? $now->copy()->addDays($days)->toDateString() : null,
            ]);
            $locked->forgetPasscode(); // ⭐ ফাঁক ২৫
            $this->workflow->enter($locked, JobCard::DELIVERED, $note);

            // ⭐ S5 — ধন্যবাদ আর মতামতের লিংক (CSAT)
            if ((bool) $this->settings->get('service.sms.feedback', true)) {
                $this->workflow->text($locked, 'service::sms.thanks');
            }

            return $locked;
        });
    }

    /**
     * ⭐ ফাঁক ৭৭ (১৯ ডিসেম্বর ২০২৬) — বাসার ভিজিটেই বিল আর টাকা, তারপর কাজ বন্ধ (মাঠ-সার্ভিসের সাধারণ নিয়ম: "collect on site")।
     *   ⓘ নতুন টাকার পথ নেই: সেই কাউন্টারের রাখা বিল ([[bill()]]) আর কাউন্টারের [[PosService::checkout()]] —
     *     নগদ যায় টেকনিশিয়ানের নিজের বাক্সে (না থাকলে প্রধান টিলে), বিকাশ/কার্ড পদ্ধতির নিজের খাতে; পরে বাক্স জমা দেওয়ার সাধারণ পথ।
     *   ⛔ পুরো টাকাই — ছাড় বা বাকি মাঠে নয় (ওগুলোর সই/সীমা কাউন্টারে); বিল পাকা না হলে কাজ খোলা থাকে।
     */
    public function collectAtVisit(FieldVisit $visit, int $warehouseId, string $paid, ?int $methodId, ?string $reference): SalesInvoice
    {
        return DB::transaction(function () use ($visit, $warehouseId, $paid, $methodId, $reference): SalesInvoice {
            /** @var FieldVisit $v */
            $v = FieldVisit::acrossBranches()->lockForUpdate()->findOrFail($visit->id);
            if ($v->state !== FieldVisit::DONE) {
                throw ValidationException::withMessages(['paid' => __('service::validation.visit_not_done')]);
            }
            // ⓘ কাজেও তালা — কাউন্টার আর মাঠ একসাথে চাপলে পুরনো হিসাবে চেকআউট নয় (CRM)
            $job = JobCard::acrossBranches()->lockForUpdate()->findOrFail($v->job_card_id);
            // ⛔ যন্ত্র তখন বাসায় ছিল: ভিজিট শেষ হয়েছে কাজ প্রস্তুত হওয়ার পরে (আগের "দেখে আসা" ভিজিটের সই চলে না — CRM)
            if ($job->status !== JobCard::READY || $job->stage_since === null || $v->finished_at === null || $v->finished_at->lt($job->stage_since->copy()->subMinutes(5))) {
                throw ValidationException::withMessages(['paid' => __('service::validation.visit_before_ready')]);
            }
            // ⓘ sv22 — আগে টাকার অঙ্ক (কম টাকায় কাজ বন্ধ নয়), তারপর কোথায় জমা
            if (! $this->needsBill($job)) {
                throw ValidationException::withMessages(['paid' => __('service::validation.nothing_to_bill')]);
            }
            $due = $this->total($job);
            if (bccomp(bcadd($paid, '0', 4), $due, 4) !== 0) {
                throw ValidationException::withMessages(['paid' => __('service::validation.visit_pay_in_full', ['amount' => Money::format($due)])]);
            }
            // ⛔ নগদ — কেবল ভিজিটের টেকনিশিয়ান নিজে, আর তাঁর নিজের চালু বাক্সে (নইলে দোকানের টিলে লেখা হত, টাকা তাঁর পকেটে — CRM)
            $own = null;
            if ($methodId === null) {
                $techUser = $v->technician?->user_id;
                $own = $techUser === null ? null : \App\Modules\Accounts\Models\CashTill::query()->withoutGlobalScope('viewed-branch')->active()->heldBy((int) $techUser)->value('account_id');
                if ($techUser === null || (int) $techUser !== (int) Actor::userId() || $own === null) {
                    throw ValidationException::withMessages(['payment_method_id' => __('service::validation.visit_cash_needs_own_till')]);
                }
            }

            $invoice = $job->invoice;
            if ($invoice === null || $invoice->status === DocumentStatus::CANCELLED) {
                $invoice = $this->bill($job, $warehouseId);
            } elseif ($invoice->status !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages(['paid' => __('service::validation.already_billed', ['no' => $invoice->document_no])]);
            }
            $lines = $this->linesFor($job->fresh());
            $done = $this->pos->checkout([
                'resumed_invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id, 'warehouse_id' => (int) $invoice->warehouse_id,
                'paid' => $paid, 'payment_method_id' => $methodId, 'reference' => $reference,
                ...($methodId === null ? ['account_id' => $own] : []),
                'narration' => $invoice->narration,
            ], $lines)['invoice'];
            // ⛔ কাউন্টারের ভ্যাট/গোলকরণে বিলের মোট বদলালে বাকি পড়ত, অথচ যন্ত্র হাতছাড়া — পুরো টাকা না মিললে সব ফেরে (CRM)
            if (bccomp((string) $done->fresh()->total, bcadd($paid, '0', 4), 4) !== 0) {
                throw ValidationException::withMessages(['paid' => __('service::validation.visit_pay_in_full', ['amount' => Money::format((string) $done->fresh()->total)])]);
            }
            if (! in_array($done->fresh()->status, DocumentStatus::POSTED, true)) {
                throw ValidationException::withMessages(['paid' => __('service::validation.pay_first')]);
            }

            $this->deliver($job->fresh(), $v->signer_name, __('service::message.paid_at_visit'), atVisit: $v);

            return $done;
        });
    }

    /**
     * ⭐ S5 — ওয়ারেন্টির কাজের যন্ত্রাংশ: মজুদ থেকে বের, খরচ ওয়ারেন্টির খাতে (কারণ-কোডের হিসাব, [[StockAdjustmentService::issue()]])।
     * ⓘ ব্র্যান্ডের কাছে টাকা চাওয়া আলাদা — দাবি ([[RmaDesk::claim()]])। ⛔ একবারই; টাকার কাজে নয় (সেখানে বিলে মাল বেরোয়)।
     */
    public function issueWarrantyParts(JobCard $job, int $warehouseId): JobCard
    {
        return DB::transaction(function () use ($job, $warehouseId): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if (! $this->partsOnUs($locked) || $locked->parts_issued_at !== null || $locked->status !== JobCard::READY) {
                throw ValidationException::withMessages(['parts' => __('service::validation.parts_not_for_this_job')]);
            }

            $parts = $this->warrantyParts($locked);
            if ($parts->isEmpty()) {
                throw ValidationException::withMessages(['parts' => __('service::validation.no_parts_to_issue')]);
            }

            $code = trim((string) $this->settings->get('service.warranty_reason', ''));
            $reason = $code === '' ? null : \App\Modules\MasterData\Models\ReasonCode::query()
                ->inContext(\App\Modules\MasterData\Models\ReasonCode::STOCK_ISSUE)->where('code', $code)->first();
            if ($reason === null) {
                throw ValidationException::withMessages(['parts' => __('service::validation.warranty_reason_missing')]);
            }

            $warehouse = \App\Modules\Inventory\Models\Warehouse::query()->findOrFail($warehouseId);
            $issuer = app(\App\Modules\Inventory\Services\StockAdjustmentService::class);
            $movementIds = [];
            foreach ($parts as $line) {
                // ⭐ ফাঁক ১৪ — সত্যিই যা লেগেছে তাই মজুদ থেকে; একটাও না লাগলে কিছু কাটে না
                if (bccomp($line->billedQty(), '0', 4) <= 0) {
                    continue;
                }
                $movement = $issuer->issue(
                    product: $line->product,
                    warehouse: $warehouse,
                    qty: $line->billedQty(),
                    reason: $reason,
                    narration: __('service::field.warranty_parts_narration', ['no' => $locked->document_no, 'device' => $locked->deviceName()]),
                );
                if ($movement !== null) {
                    $movementIds[] = (int) $movement->id;
                }
            }

            // ⭐ ফাঁক ১০৪ (abos-64) — মজুদের খরচ-স্তর যা কাটল, তা-ই এই কাজের যন্ত্রাংশের খরচ (কাজের লাভে)
            $issueCost = $movementIds === [] ? '0' : (string) \App\Modules\Inventory\Models\CostLayerUse::query()
                ->where('source_type', \App\Modules\Inventory\Services\StockService::ADJUSTMENT)->whereIn('source_id', $movementIds)
                ->get(['amount'])->reduce(fn (string $s, $u) => bcadd($s, (string) $u->amount, 4), '0');
            $locked->forceFill(['parts_issued_at' => Carbon::now(), 'parts_issue_cost' => bcadd((string) ($locked->parts_issue_cost ?? '0'), $issueCost, 4)])->save();

            return $locked;
        });
    }

    /**
     * ⭐ ফাঁক ১১৪ — বদলি যন্ত্র: ওয়ারেন্টির (টাকা-ছাড়া) খোলা কাজে মজুদ থেকে একটা যন্ত্র গ্রাহককে এখনই — ওয়ারেন্টির খাতে
     *   ([[issueWarrantyParts()]]-এর একই কারণ-কোড), খরচ-স্তরের খরচ `parts_issue_cost`-এ (কাজের লাভে)।
     *   ⓘ সিরিয়ালের পণ্যে সিরিয়াল বাধ্যতামূলক; পিসটা এই কাজের নামে বেরোয়, ওয়ারেন্টি নষ্টটার বাকি মেয়াদ পর্যন্ত।
     *   ⓘ একটা কাজে একবারই; নষ্ট যন্ত্র কাজেই থাকে (মেরামত, RMA বা পরিত্যক্ত-থেকে-মজুদ আগের মতো)।
     */
    public function exchange(JobCard $job, int $productId, int $warehouseId, ?string $serial): JobCard
    {
        return DB::transaction(function () use ($job, $productId, $warehouseId, $serial): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if (! $locked->isWarrantyLike() || ! $locked->isOpen() || $locked->exchange_at !== null) {
                throw ValidationException::withMessages(['exchange_product' => __('service::validation.exchange_not_here')]);
            }
            $product = \App\Modules\Inventory\Models\Product::query()->findOrFail($productId);
            if ($product->isService()) {
                throw ValidationException::withMessages(['exchange_product' => __('service::validation.exchange_not_here')]);
            }
            $serial = trim((string) $serial) === '' ? null : trim((string) $serial);
            if ((bool) $product->track_serial && $serial === null) {
                throw ValidationException::withMessages(['exchange_serial' => __('service::validation.exchange_serial_needed')]);
            }
            $code = trim((string) $this->settings->get('service.warranty_reason', ''));
            $reason = $code === '' ? null : \App\Modules\MasterData\Models\ReasonCode::query()
                ->inContext(\App\Modules\MasterData\Models\ReasonCode::STOCK_ISSUE)->where('code', $code)->first();
            if ($reason === null) {
                throw ValidationException::withMessages(['exchange_product' => __('service::validation.warranty_reason_missing')]);
            }
            $warehouse = \App\Modules\Inventory\Models\Warehouse::query()->findOrFail($warehouseId);

            if ($serial !== null && (bool) $product->track_serial) {
                $pieces = app(\App\Modules\Inventory\Services\SerialNumberService::class)->issue([$serial], [
                    'product_id' => $product->id, 'warehouse_id' => $warehouse->id, 'source_type' => JobCard::drillSourceType(),
                    'source_id' => $locked->id, 'sold_to' => $locked->customer_name, 'issued_on' => Carbon::today()->toDateString(), 'warranty_months' => 0,
                ]);
                if ($locked->warranty_to !== null && $locked->warranty_to->gte(Carbon::today())) {
                    foreach ($pieces as $piece) {
                        $piece->forceFill(['warranty_from' => Carbon::today(), 'warranty_to' => $locked->warranty_to])->save();
                    }
                }
            }
            $movement = app(\App\Modules\Inventory\Services\StockAdjustmentService::class)->issue(
                product: $product, warehouse: $warehouse, qty: '1', reason: $reason,
                narration: __('service::field.exchange_narration', ['no' => $locked->document_no, 'device' => $locked->deviceName()]),
            );
            $cost = $movement === null ? '0' : (string) \App\Modules\Inventory\Models\CostLayerUse::query()
                ->where('source_type', \App\Modules\Inventory\Services\StockService::ADJUSTMENT)->where('source_id', $movement->id)
                ->get(['amount'])->reduce(fn (string $s, $u) => bcadd($s, (string) $u->amount, 4), '0');

            $locked->forceFill([
                'exchange_product_id' => $product->id, 'exchange_serial' => $serial, 'exchange_at' => Carbon::now(), 'exchange_by' => \Illuminate\Support\Facades\Auth::id(),
                'parts_issue_cost' => bcadd((string) ($locked->parts_issue_cost ?? '0'), $cost, 4),
            ])->save();
            $locked->auditAction('exchanged', trim($product->name().' '.($serial ?? '')));

            return $locked;
        });
    }

    /** @return \Illuminate\Support\Collection<int, QuoteLine> মজুদের পণ্যে বাঁধা যন্ত্রাংশের সারি */
    public function warrantyParts(JobCard $job): \Illuminate\Support\Collection
    {
        return $job->lines()->with('product')->where('kind', QuoteLine::PART)->whereNotNull('product_id')->get()
            ->filter(fn (QuoteLine $l) => $l->product !== null && ! $l->product->isService())->values();
    }

    /**
     * ⭐ S6 — চুক্তি কী ঢাকে: চালু চুক্তি জমার দিনে বৈধ হলে মজুরি (আর রোগনির্ণয়ের ফি), "যন্ত্রাংশসহ" হলে যন্ত্রাংশও।
     *
     * @return array{labour: bool, parts: bool}
     */
    public function covered(JobCard $job): array
    {
        $contract = $job->contract_id === null ? null : \App\Modules\Service\Models\Contract::query()
            ->withoutGlobalScope('user-branch')->find($job->contract_id);
        if ($contract === null || ! $contract->covers(($job->received_at ?? Carbon::now())->copy()->startOfDay())) {
            return ['labour' => false, 'parts' => false];
        }

        return ['labour' => true, 'parts' => $contract->covers === \App\Modules\Service\Models\Contract::PARTS_AND_LABOUR];
    }

    /** ⓘ যন্ত্রাংশের দাম গ্রাহক দেন না — ওয়ারেন্টির কাজ, বা যন্ত্রাংশসহ চুক্তি; তখন মাল মজুদ থেকে খরচে যায় */
    public function partsOnUs(JobCard $job): bool
    {
        return ! $job->isChargeable() || ($job->outcome === JobCard::REPAIRED && $this->covered($job)['parts']);
    }

    private function repairWarrantyDays(JobCard $job): int
    {
        $fromList = (int) \App\Modules\Service\Models\PriceItem::query()
            ->whereIn('id', $job->lines()->whereNotNull('price_item_id')->pluck('price_item_id'))->max('warranty_days');

        return $fromList > 0 ? $fromList : (int) $this->settings->get('service.repair_warranty_days', 30);
    }

    private function partProduct(QuoteLine $q): int
    {
        if ($q->product_id === null) {
            throw ValidationException::withMessages(['bill' => __('service::validation.part_without_product', ['part' => $q->description])]);
        }

        return (int) $q->product_id;
    }

    /** ⓘ মজুরি / ডায়াগনসিস ফির সেবা পণ্য — সেটিংসে কোড দিয়ে বাছা; মজুদের পণ্য হলে চলবে না */
    /** ⓘ কোড ফাঁকা হলে প্রথমবারেই নিজে খোলে ([[ServiceProducts]]) */
    private function serviceProduct(string $key): Product
    {
        return app(ServiceProducts::class)->for($key);
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ১৪ (১৯ ডিসেম্বর ২০২৬) — কোটেশনের যন্ত্রাংশের কয়টা সত্যিই লাগল (RepairDesk-এর "parts used vs quoted")।
     *   ⛔ কোটেশনের চেয়ে বেশি নয় — বেশি লাগলে নতুন কোটেশন আর গ্রাহকের সম্মতি ([[JobWorkflow::quote()]]); কম হলে গ্রাহক কম দেন।
     *   ⛔ বিল হয়ে গেলে বা ওয়ারেন্টির মাল কাটা হয়ে গেলে আর বদলায় না। মেরামত চলা, পরীক্ষা বা প্রস্তুত ধাপেই।
     *
     * @param  array<int|string, string|int|float|null>  $used  কোটেশনের সারি → সংখ্যা (`null`/ফাঁকা = কোটেশনেরটাই)
     */
    public function recordUse(JobCard $job, array $used): JobCard
    {
        return DB::transaction(function () use ($job, $used): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if ($locked->sales_invoice_id !== null || $locked->parts_issued_at !== null
                || ! in_array($locked->status, [JobCard::IN_REPAIR, JobCard::QC, JobCard::READY], true)) {
                throw ValidationException::withMessages(['used' => __('service::validation.used_locked')]);
            }

            $lines = $locked->lines()->where('kind', QuoteLine::PART)->get()->keyBy('id');
            foreach ($used as $id => $value) {
                $line = $lines->get((int) $id);
                if ($line === null) {
                    continue;
                }
                $qty = $value === null || $value === '' ? null : (string) $value;
                if ($qty !== null && (! is_numeric($qty) || bccomp($qty, '0', 4) < 0 || bccomp($qty, (string) $line->qty, 4) > 0)) {
                    throw ValidationException::withMessages(['used.'.$id => __('service::validation.used_more_than_quoted', ['part' => $line->description, 'qty' => rtrim(rtrim((string) $line->qty, '0'), '.')])]);
                }
                $line->forceFill(['used_qty' => $qty])->save();
            }

            // ⭐ সার্ভিসের ফাঁক ৩৬ — কম লাগলে বাকিটা মজুদে ফেরে (কাউন্টারে আবার বিক্রয়যোগ্য); ধরা না থাকলে কিছু নয়
            // ⛔ abos-64 — ধরা আর দরকার সমান হলে কিছুই নয় (নইলে প্রতি সংরক্ষণে মজুদের খাতায় ছাড়া-ধরার দুটো অকারণ সারি)
            $parts = app(JobParts::class);
            $held = $parts->held($locked);
            if ($held !== [] && $parts->holdsMoreThanNeeded($locked, $held)) {
                $parts->reserve($locked);
            }

            return $locked;
        });
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ৪২ — বদলানো পুরনো যন্ত্রাংশের কী হলো ([[QuoteLine::OLD_PART]]); মেরামতের প্রতিবেদনে ছাপা হয়।
     *   ⓘ বিলের পরেও লেখা যায় (গ্রাহক কাউন্টারে দাঁড়িয়েই বলেন), হাতে দেওয়ার পরে নয়।
     *
     * @param  array<int|string, string|null>  $choices  কোটেশনের সারি → returned / kept_claim / scrapped
     */
    /**
     * ⭐ ফাঁক ৮৮ — বসানো যন্ত্রাংশের সিরিয়াল আর সরবরাহকারীর ওয়ারেন্টির শেষ দিন। ⓘ মেরামত থেকে প্রস্তুত পর্যন্ত লেখা যায়;
     *   খালি = মুছে দেওয়া। ⛔ হাতে দেওয়ার পরে নয় (তখন যা লেখা তা-ই থাকে)।
     *
     * @param  array<int|string, ?string>  $serials  সারি => সিরিয়াল
     * @param  array<int|string, ?string>  $warranties  সারি => তারিখ (Y-m-d)
     */
    public function recordSerials(JobCard $job, array $serials, array $warranties): void
    {
        DB::transaction(function () use ($job, $serials, $warranties): void {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if (! in_array($locked->status, [JobCard::IN_REPAIR, JobCard::QC, JobCard::READY], true)) {
                throw ValidationException::withMessages(['part_serial' => __('service::validation.used_locked')]);
            }
            foreach ($locked->lines()->where('kind', QuoteLine::PART)->get() as $line) {
                if (! array_key_exists($line->id, $serials) && ! array_key_exists($line->id, $warranties)) {
                    continue;
                }
                $serial = trim((string) ($serials[$line->id] ?? ''));
                $until = trim((string) ($warranties[$line->id] ?? ''));
                $line->forceFill(['part_serial' => $serial === '' ? null : mb_substr($serial, 0, 60), 'part_warranty_to' => $until === '' ? null : $until])->save();
            }
        });
    }

    /**
     * ⭐ ফাঁক ১৭০ — হাতে দেওয়ার আগের যাচাইয়ের তালিকা (সেটিং `service.handover.checks`, প্রতি লাইনে একটা; খালি = নেই)।
     *
     * @return list<string>
     */
    public static function handoverChecklist(): array
    {
        $raw = (string) app(SettingsService::class)->get('service.handover.checks', '');
        $items = array_values(array_filter(array_map(fn (string $s): string => mb_substr(trim($s), 0, 100), preg_split('/\R+/', $raw) ?: []), fn (string $s): bool => $s !== ''));

        return array_slice($items, 0, 20);
    }

    public function recordOldParts(JobCard $job, array $choices): void
    {
        DB::transaction(function () use ($job, $choices): void {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if (! in_array($locked->status, [JobCard::IN_REPAIR, JobCard::QC, JobCard::READY], true)) {
                throw ValidationException::withMessages(['old_part' => __('service::validation.used_locked')]);
            }
            $lines = $locked->lines()->where('kind', QuoteLine::PART)->get()->keyBy('id');
            foreach ($choices as $id => $value) {
                $line = $lines->get((int) $id);
                if ($line === null) {
                    continue;
                }
                $value = $value === '' ? null : $value;
                if ($value !== null && ! in_array($value, QuoteLine::OLD_PART, true)) {
                    continue;
                }
                $line->forceFill(['old_part' => $value])->save();
            }
        });
    }
}
