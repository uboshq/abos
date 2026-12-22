<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\NotificationService;
use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Models\Technician;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ জব কার্ডের কাজের ধারা — সার্ভিস ম্যানেজমেন্ট S3 (পরিকল্পনার অংশ ৩, ৪, ৫)।
 *
 *     জমা → রোগনির্ণয় → (প্রস্তাব) সম্মতির অপেক্ষা → যন্ত্রাংশের অপেক্ষা → মেরামত চলছে → মান যাচাই → প্রস্তুত
 *
 * ⛔ ধাপের নিয়ম এক জায়গায় ([[self::NEXT]]) — পর্দা কেবল জিজ্ঞেস করে "এখান থেকে কোথায় যাওয়া যায়"।
 * ⛔ টাকার কাজে (`isChargeable`) মেরামত শুরু হয় না এখনকার প্রস্তাবে গ্রাহকের "হ্যাঁ" ছাড়া; খরচ বাড়লে আবার সম্মতি
 *   (RepairShopr/ServiceM8-এর "re-approval")। ওয়ারেন্টির কাজে গ্রাহক টাকা দেন না, তাই সম্মতির ধাপ লাগে না।
 * ⓘ প্রতিটা ধাপ বদল [[JobEvent]]-এ — আগের ধাপে কত মিনিট, কে, কোন টেকনিশিয়ান; SLA ঘড়ি নতুন ধাপে আবার শুরু।
 * ⛔ "প্রস্তুত" থেকে হস্তান্তর এখানে নেই — বিল আর টাকা S4-এ বিক্রয় আর কাউন্টার দিয়ে।
 */
final class JobWorkflow
{
    /** ⓘ কোন ধাপ থেকে কোথায় — সম্মতির ধাপে যাওয়া কেবল প্রস্তাব দিয়ে, সম্মতি থেকে বেরোনো কেবল গ্রাহকের উত্তরে */
    public const NEXT = [
        JobCard::RECEIVED => [JobCard::DIAGNOSING, JobCard::CANCELLED],
        JobCard::DIAGNOSING => [JobCard::AWAITING_PARTS, JobCard::IN_REPAIR, JobCard::READY, JobCard::CANCELLED],
        JobCard::AWAITING_CONSENT => [JobCard::CANCELLED],
        JobCard::AWAITING_PARTS => [JobCard::IN_REPAIR],
        JobCard::IN_REPAIR => [JobCard::AWAITING_PARTS, JobCard::QC, JobCard::READY],
        JobCard::QC => [JobCard::READY, JobCard::IN_REPAIR],
        JobCard::READY => [],
    ];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly SmsOutboxService $sms,
        private readonly JobParts $parts,
        private readonly NotificationService $notify,
    ) {}

    /** @return list<string> এই কার্ড এখন যেখানে যেতে পারে */
    public function nextFor(JobCard $job): array
    {
        $next = self::NEXT[$job->status] ?? [];

        // ⛔ টাকার কাজে সম্মতি ছাড়া মেরামত বা যন্ত্রাংশের দিকে নয়
        if ($job->isChargeable() && ! $job->consented()) {
            $next = array_values(array_diff($next, [JobCard::IN_REPAIR, JobCard::AWAITING_PARTS]));
        }

        return array_values($next);
    }

    /** @param  array<string, string>|null  $checks  মেরামতের পরের পরীক্ষা — "প্রস্তুত (মেরামত হয়েছে)"-তে লাগে (ফাঁক ৪) */
    public function move(JobCard $job, string $to, ?string $note = null, ?string $outcome = null, ?array $checks = null, bool $forCustomer = false): JobCard
    {
        return DB::transaction(function () use ($job, $to, $note, $outcome, $checks, $forCustomer): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);

            if (! in_array($to, $this->nextFor($locked), true)) {
                throw ValidationException::withMessages(['to' => __('service::validation.move_not_allowed', [
                    'from' => __('service::field.state_is.'.$locked->status), 'to' => __('service::field.state_is.'.$to),
                ])]);
            }

            // ⭐ ফাঁক ৪৯ (Service Mgt) — লোনার বাইরে থাকতে কাজ বন্ধ নয়: আগে লোনার ফেরত, জামানতের নিষ্পত্তি
            if (in_array($to, [JobCard::CANCELLED, JobCard::DECLINED, JobCard::UNREPAIRABLE], true) && $locked->openLoaner() !== null) {
                throw ValidationException::withMessages(['to' => __('service::validation.close_with_loaner_out')]);
            }

            // ⭐ ফাঁক ৭৪ — আমাদের মেরামতের পরে ফেরত আসা কাজ: কারণ না লিখে শেষ নয় (রিপোর্টে কোথায় ভুল হচ্ছে)
            if ($to === JobCard::READY && $locked->rework_of_id !== null && ! in_array($locked->comeback_reason, JobCard::COMEBACK_REASONS, true)) {
                throw ValidationException::withMessages(['comeback_reason' => __('service::validation.comeback_reason_needed')]);
            }

            if ($to === JobCard::READY) {
                $outcome ??= JobCard::REPAIRED;
                if (! in_array($outcome, JobCard::OUTCOMES, true)) {
                    throw ValidationException::withMessages(['outcome' => __('service::validation.outcome_needed')]);
                }
                $locked->outcome = $outcome;
                if ($outcome === JobCard::REPAIRED) {
                    // ⭐ ফাঁক ১৭১ — কাজের ধাপ খোলা থাকলে "মেরামত হয়েছে" নয়
                    if (($open = JobSteps::openCount((int) $locked->id)) > 0) {
                        throw ValidationException::withMessages(['to' => __('service::validation.steps_open', ['count' => $open])]);
                    }
                    $this->afterRepairTest($locked, $checks);
                }
            }

            if ($to === JobCard::CANCELLED && trim((string) $note) === '') {
                throw ValidationException::withMessages(['note' => __('service::validation.reason_needed')]);
            }
            // ⭐ ফাঁক ৮১ (abos-64) — চাওয়া অগ্রিম না এলে মেরামতের পথে এগোনো নয় (ধাপ বদলে আটকানো মুছে যেত); বাতিল খোলা
            if ($locked->consent_state === 'approved' && in_array($to, [JobCard::IN_REPAIR, JobCard::QC, JobCard::READY], true)
                && bccomp(self::deposit($locked)['short'], '0', 4) > 0) {
                throw ValidationException::withMessages(['to' => __('service::validation.deposit_short', ['amount' => Money::format(self::deposit($locked)['short'])])]);
            }

            // ⭐ যন্ত্রাংশ এল (অপেক্ষা → মেরামত): আবার ধরা; বাতিল হলে ধরা মাল ছেড়ে দেওয়া (ফাঁক ৩, ১৮ ডিসেম্বর ২০২৬)
            if ($to === JobCard::IN_REPAIR && $locked->status === JobCard::AWAITING_PARTS) {
                $this->parts->reserve($locked);
            }
            // ⛔ যন্ত্রাংশ আর লাগবে না — বাতিল, বা সারাই ছাড়াই প্রস্তুত (মেরামত সম্ভব নয় / গ্রাহক না বললেন): ধরা মাল ছেড়ে দেওয়া।
            //   ⓘ সারাই হলে মাল ছাড়ে কাউন্টারের বিল ([[JobBilling::bill()]])। (ম্যাক ts19: মেরামত চলার পরে বাতিলের পথই নেই, তাই
            //   আটকে থাকা মাল কখনো ফিরত না)
            if ($to === JobCard::CANCELLED || ($to === JobCard::READY && $locked->outcome !== JobCard::REPAIRED)) {
                $this->parts->release($locked);
            }
            if ($to === JobCard::CANCELLED) {
                $locked->forgetPasscode(); // ⭐ ফাঁক ২৫
            }

            $this->stopClock($locked);
            $this->record($locked, $to, $note, $forCustomer);
            $locked->hold_reason = null;
            $locked->hold_since = null; // ⭐ ৫৩ — ধাপ বদলালে আটকে থাকা শেষ (নতুন ধাপের ঘড়ি record()-এ নতুন করে)
            if ($to === JobCard::CANCELLED) {
                $locked->closed_at = Carbon::now();
            }
            $locked->save();

            if ($to === JobCard::READY) {
                $this->readyText($locked);
            }

            return $locked;
        });
    }

    /** ⓘ টেকনিশিয়ান দেওয়া — জমা ধাপে থাকলে কাজটা রোগনির্ণয়ে যায় (কারও হাতে গেলেই কাজ শুরু) */
    public function assign(JobCard $job, Technician $technician, bool $auto = false): JobCard
    {
        if (! $technician->is_active) {
            throw ValidationException::withMessages(['technician_id' => __('service::validation.technician_inactive')]);
        }
        // ⭐ ফাঁক ৬০ — ছুটিতে থাকলে নতুন কাজ নয়
        if ($technician->onLeave() && (int) $job->technician_id !== (int) $technician->id) {
            throw ValidationException::withMessages(['technician_id' => __('service::validation.technician_on_leave', ['date' => $technician->off_until?->format('d/m/Y')])]);
        }

        return DB::transaction(function () use ($job, $technician, $auto): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['technician_id' => __('service::validation.job_closed')]);
            }
            // ⓘ abos-64 (১০৭) — হাতবদলে কেবল মূলের ঘড়ি থামে; সহকারীরা কাজ চালিয়ে যান
            $this->stopLead($locked);
            $changed = (int) $locked->technician_id !== (int) $technician->id;
            // ⭐ abos-64 (১০৭) — নতুন মূল আগে সহকারী থাকলে তাঁর সারি থামিয়ে মোছা (নইলে দুই ঘড়ি, দুবার গোনা)
            $wasHelper = \App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $locked->id)->where('technician_id', $technician->id)->first();
            if ($wasHelper !== null) {
                $this->stopHelper($locked, $wasHelper);
                $wasHelper->delete();
            }
            $locked->technician_id = $technician->id;
            if ($locked->status === JobCard::RECEIVED) {
                $this->record($locked, JobCard::DIAGNOSING, __($auto ? 'service::message.assigned_auto' : 'service::message.assigned', ['name' => $technician->name()]));
            }
            $locked->save();
            if ($changed) {
                $this->tellTechnician($locked, 'service::notify.job_assigned', 'normal');
            }

            return $locked;
        });
    }

    /**
     * ⭐ রোগনির্ণয় আর খরচের প্রস্তাব। ⓘ টাকার কাজে কার্ড "সম্মতির অপেক্ষা"-য় যায়, আর গ্রাহককে SMS-এ মোট খরচ;
     *   ⓘ আগে সম্মতি থাকলেও মোট বাড়লে আবার সম্মতি লাগে (সংস্করণ বাড়ে)। ওয়ারেন্টির কাজে কেবল লেখা থাকে।
     *
     * @param  list<array{kind: string, product_code?: ?string, description: string, qty: string|float, unit_price: string|float}>  $lines
     */
    public function quote(JobCard $job, string $diagnosis, ?string $fee, array $lines, ?string $faultCode = null): JobCard
    {
        return DB::transaction(function () use ($job, $diagnosis, $fee, $lines, $faultCode): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if (! in_array($locked->status, [JobCard::DIAGNOSING, JobCard::AWAITING_CONSENT, JobCard::AWAITING_PARTS, JobCard::IN_REPAIR], true)) {
                throw ValidationException::withMessages(['diagnosis' => __('service::validation.quote_wrong_stage')]);
            }
            // ⭐ ফাঁক ১৪৩ — গুডউইল চাওয়া বা সই হওয়ার পরে কোটেশন বদলায় না (সইয়ের টাকা চাওয়ার দিনের)
            if (Goodwill::locksQuote($locked)) {
                throw ValidationException::withMessages(['diagnosis' => __('service::validation.goodwill_locks_quote')]);
            }

            // ⓘ সারি বদলাবে — আগের ধরা যন্ত্রাংশ আগে ছাড়া (নতুন "হ্যাঁ"-তে বা নিচে আবার ধরা হয়)
            $this->parts->release($locked);
            $locked->lines()->delete();
            $total = '0';
            foreach (array_values($lines) as $i => $line) {
                $productId = null;
                $own = $line['kind'] === QuoteLine::PART && (bool) ($line['customer_supplied'] ?? false);
                if ($own) {
                    $line = [...$line, 'unit_price' => '0', 'product_code' => null];
                }
                $code = trim((string) ($line['product_code'] ?? ''));
                if ($line['kind'] === QuoteLine::PART && $code !== '') {
                    $productId = Product::query()->where('code', $code)->orWhere('barcode', $code)->value('id');
                    if ($productId === null) {
                        throw ValidationException::withMessages(["lines.$i.product_code" => __('service::validation.part_unknown', ['code' => $code])]);
                    }
                }
                $amount = Money::round(bcmul((string) $line['qty'], (string) $line['unit_price'], 6));
                $total = bcadd($total, $amount, 4);
                QuoteLine::query()->create([
                    'job_card_id' => $locked->id, 'kind' => $line['kind'], 'product_id' => $productId,
                    'price_item_id' => isset($line['price_item_id']) ? (int) $line['price_item_id'] : null,
                    // ⭐ ফাঁক ৮৪ (abos-64) — নির্দিষ্ট প্রণোদনা বসার দিনের দামে ধরা; কেবল মজুরির সারিতে
                    'commission' => $line['kind'] === QuoteLine::LABOUR && isset($line['price_item_id'])
                        ? \App\Modules\Service\Models\PriceItem::query()->whereKey((int) $line['price_item_id'])->value('commission') : null,
                    // ⭐ ফাঁক ৯০ — নির্দিষ্ট সময়ও বসার দিনের
                    'std_minutes' => $line['kind'] === QuoteLine::LABOUR && isset($line['price_item_id'])
                        ? \App\Modules\Service\Models\PriceItem::query()->whereKey((int) $line['price_item_id'])->value('minutes') : null,
                    'description' => $line['description'], 'qty' => $line['qty'], 'unit_price' => $line['unit_price'],
                    'amount' => $amount, 'line_no' => $i + 1, 'customer_supplied' => $own,
                    'option_no' => in_array((int) ($line['option_no'] ?? 0), QuoteLine::OPTIONS, true) ? (int) $line['option_no'] : null,
                ]);
            }
            // ⭐ ফাঁক ৬২ — একটাই বিকল্প নম্বর থাকলে বাছার কিছু নেই: সাধারণ সারি
            $used = QuoteLine::query()->where('job_card_id', $locked->id)->whereNotNull('option_no')->distinct()->pluck('option_no');
            if ($used->count() === 1) {
                QuoteLine::query()->where('job_card_id', $locked->id)->update(['option_no' => null]);
            }
            $options = self::options($locked, (string) ($fee ?? '0'));
            // ⓘ বিকল্প থাকলে মোট = সবচেয়ে কম দামের বিকল্পসহ ("থেকে শুরু"); বাছার পরে বাছাটার মোট
            $total = $options === [] ? $total : (string) min($options);
            $total = $options === [] ? bcadd($total, (string) ($fee ?? '0'), 4) : $total;

            $before = $locked->quote_total;
            $locked->diagnosis = $diagnosis;
            if ($faultCode !== null) {
                $locked->fault_code = $faultCode; // ⭐ ফাঁক ৮০
            }
            $locked->diagnosis_fee = $fee;
            $locked->quote_total = $total;

            $needsConsent = $locked->isChargeable()
                && ($options !== [] || $locked->quote_version === 0 || $before === null || bccomp($total, (string) $before, 4) > 0 || ! $locked->consented());
            // ⭐ ফাঁক ৬৬ — জমার সময় দেওয়া সীমার ভেতরে: ফোন না করেই "হ্যাঁ"। ⛔ কেবল জমার সই থাকলে (সই-ই সম্মতির প্রমাণ; abos-64);
            //   বিকল্প থাকলে নয় (গ্রাহককেই বাছতে হয়); ওয়ারেন্টির কাজে সম্মতিই লাগে না
            $limit = $locked->preapproved_limit === null ? null : (string) $locked->preapproved_limit;
            $auto = $needsConsent && $options === [] && $limit !== null && filled($locked->intake_signature)
                && bccomp($total, '0', 4) > 0 && bccomp($total, $limit, 4) <= 0;
            if ($needsConsent) {
                $locked->quote_version = $locked->quote_version + 1;
                $locked->consent_state = 'pending';
                $locked->quote_sent_at = Carbon::now(); // ⭐ ফাঁক ২৯ — মেয়াদ এখান থেকে গোনা
                $this->stopClock($locked);
                if ($locked->status !== JobCard::AWAITING_CONSENT) {
                    // ⓘ সীমার ভেতরে হলে ইতিহাসে "পাঠানো হলো" নয় — সীমার কথা (abos-64)
                    $this->record($locked, JobCard::AWAITING_CONSENT, $auto
                        ? __('service::message.quote_within_limit', ['total' => Money::format($total), 'limit' => Money::format((string) $limit)])
                        : __('service::message.quote_sent', ['total' => Money::format($total)]));
                }
            }
            $locked->save();
            $this->snapshotQuote($locked); // ⭐ ফাঁক ১১৩

            // ⓘ সম্মতি আগেই আছে আর খরচ বাড়েনি — নতুন সারির যন্ত্রাংশ এখনই ধরা
            if (! $needsConsent && $locked->consented() && in_array($locked->status, [JobCard::AWAITING_PARTS, JobCard::IN_REPAIR], true)) {
                $this->parts->reserve($locked);
            }

            // ⭐ ফাঁক ৬৬ — সীমার ভেতরে: নিজে থেকে "হ্যাঁ" (ইতিহাসে আর অডিটে লেখা)
            if ($auto) {
                $locked->auditAction('quote_preapproved', Money::format($total).' / '.Money::format($limit));
                $this->text($locked, 'service::sms.quote_preapproved', ['total' => Money::format($total), 'limit' => Money::format($limit)]);

                return $this->decide($locked, true, JobCard::PREAPPROVED, null, null);
            }

            if ($needsConsent) {
                $options === []
                    ? $this->text($locked, 'service::sms.quote', ['total' => Money::format($total)])
                    : $this->text($locked, 'service::sms.quote_options', ['total' => Money::format($total), 'count' => (string) count($options)]);
            }

            return $locked;
        });
    }

    /**
     * ⭐ গ্রাহকের সম্মতি — ফোনে (কে নিলেন লেখা থাকে) বা দোকানে সই। ⓘ "না" হলে কেবল রোগনির্ণয়ের ফি; যন্ত্র "প্রস্তুত"
     *   ধাপে যায় ফল "গ্রাহক না বললেন" নিয়ে, ফেরতের অপেক্ষায়।
     */
    /**
     * @param  array{name?: ?string, png?: ?string, ip?: ?string}|null  $sign  ⭐ দোকানে বা লিংকে "হ্যাঁ"-র সই (১৮ ডিসেম্বর ২০২৬)
     */
    public function consent(JobCard $job, bool $approved, string $via, ?string $note, ?array $sign = null, ?int $option = null): JobCard
    {
        if (! in_array($via, JobCard::CONSENT_VIAS, true)) {
            throw ValidationException::withMessages(['via' => __('service::validation.consent_via')]);
        }

        return $this->decide($job, $approved, $via, $note, $sign, $option);
    }

    /**
     * ⭐ ফাঁক ৬২ — বিকল্প নম্বর => সেই বিকল্পসহ কোটেশনের মোট (রোগনির্ণয়ের ফিসহ); বিকল্প না থাকলে খালি
     *
     * @return array<int, string>
     */
    public static function options(JobCard $job, ?string $fee = null): array
    {
        $lines = QuoteLine::query()->where('job_card_id', $job->id)->get(['amount', 'option_no']);
        if ($lines->whereNotNull('option_no')->isEmpty()) {
            return [];
        }
        $base = bcadd((string) ($fee ?? $job->diagnosis_fee ?? '0'), '0', 4);
        foreach ($lines->whereNull('option_no') as $l) {
            $base = bcadd($base, (string) $l->amount, 4);
        }
        $out = [];
        foreach ($lines->whereNotNull('option_no')->groupBy('option_no') as $no => $group) {
            $sum = $base;
            foreach ($group as $l) {
                $sum = bcadd($sum, (string) $l->amount, 4);
            }
            $out[(int) $no] = $sum;
        }
        ksort($out);

        return $out;
    }

    /** @param  array{name?: ?string, png?: ?string, ip?: ?string}|null  $sign */
    private function decide(JobCard $job, bool $approved, string $via, ?string $note, ?array $sign, ?int $option = null): JobCard
    {
        // ⛔ ফোনে সই হয় না (কে নিলেন লেখা থাকে); দোকানে বা লিংকে "হ্যাঁ" — সেটিং চালু থাকলে পর্দায় আঁকা সই আর নাম লাগবেই
        $png = trim((string) ($sign['png'] ?? ''));
        $signer = trim((string) ($sign['name'] ?? ''));
        $needSign = $approved && ! in_array($via, ['phone', JobCard::PREAPPROVED], true) && (bool) $this->settings->get('service.quote_signature', true);
        // ⭐ ফাঁক ১২০ — ঝুঁকির মেরামতে "হ্যাঁ" মানে দায়মুক্তিতে সই: ফোনে বা আগাম-অনুমতিতে নয়, আর সেটিং যা-ই হোক সই লাগে
        $risky = $approved && ! empty(JobCard::query()->find($job->id)?->risk_kinds);
        if ($risky && in_array($via, ['phone', JobCard::PREAPPROVED], true)) {
            throw ValidationException::withMessages(['via' => __('service::validation.risk_needs_signature')]);
        }
        $needSign = $needSign || $risky;
        if ($png !== '' && ! FieldService::isSignature($png)) {
            throw ValidationException::withMessages(['signature' => __('service::validation.signature_needed')]);
        }
        if ($needSign && ($png === '' || $signer === '')) {
            throw ValidationException::withMessages([$png === '' ? 'signature' : 'signer_name' => __($png === '' ? 'service::validation.signature_needed' : 'service::validation.signer_needed')]);
        }

        return DB::transaction(function () use ($job, $approved, $via, $note, $png, $signer, $sign, $option): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if ($locked->status !== JobCard::AWAITING_CONSENT) {
                throw ValidationException::withMessages(['via' => __('service::validation.not_awaiting_consent')]);
            }
            // ⛔ ফাঁক ২৯ — মেয়াদ পেরোনো কোটেশনে "হ্যাঁ" নয় (দাম ততদিনে বদলাতে পারে); "না" নেওয়া যায়
            $until = $this->quoteValidUntil($locked);
            if ($approved && $until !== null && Carbon::now()->greaterThan($until)) {
                throw ValidationException::withMessages(['via' => __('service::validation.quote_expired', ['date' => $until->format('d/m/Y')])]);
            }

            // ⭐ ফাঁক ৬২ — "হ্যাঁ"-র সাথে একটা বিকল্প বাছা বাধ্যতামূলক; বাকি বিকল্পের সারি মুছে মোট বাছাটার
            $options = self::options($locked);
            $picked = null;
            if ($approved && $options !== []) {
                if ($option === null || ! array_key_exists($option, $options)) {
                    throw ValidationException::withMessages(['option' => __('service::validation.option_needed')]);
                }
                QuoteLine::query()->where('job_card_id', $locked->id)->whereNotNull('option_no')->where('option_no', '!=', $option)->delete();
                $locked->quote_total = $options[$option];
                $picked = __('service::field.option_n', ['n' => $option]).' — ৳'.Money::format($options[$option]);
            }

            $locked->fill([
                'consent_state' => $approved ? 'approved' : 'declined', 'consent_version' => $locked->quote_version,
                'consent_via' => $via, 'consent_note' => $note, 'consent_at' => Carbon::now(), 'consent_by' => Actor::userId(),
                'consent_signature' => $png === '' ? null : $png, 'consent_signer' => $signer === '' ? null : mb_substr($signer, 0, 120),
                'consent_ip' => isset($sign['ip']) ? mb_substr((string) $sign['ip'], 0, 45) : null,
                'consent_hash' => self::quoteHash($locked),
            ]);
            // ⭐ ফাঁক ১১৩ — সিদ্ধান্ত সেই সংস্করণের শেষ ছবিতে
            \App\Modules\Service\Models\QuoteVersion::query()->where('job_card_id', $locked->id)->where('version', (int) $locked->quote_version)
                ->latest('id')->first()?->update(['consent_state' => $approved ? 'approved' : 'declined', 'consent_at' => Carbon::now()]);

            if ($approved) {
                // ⭐ "হ্যাঁ"-র সাথে যন্ত্রাংশ ধরা; কিছু কম পড়লে মেরামতে নয়, "যন্ত্রাংশের অপেক্ষা"-য় — কী কত কম, লেখা থাকে
                $short = $this->parts->reserve($locked);
                $note = __('service::message.consent_yes', ['via' => __('service::field.via_is.'.$via)]).($picked === null ? '' : ' · '.$picked);
                if ($short !== []) {
                    $note .= ' — '.__('service::message.parts_short', ['list' => implode(', ', array_map(fn (array $p): string => $p['name'].' × '.$p['short'], $short))]);
                }
                $this->record($locked, $short === [] ? JobCard::IN_REPAIR : JobCard::AWAITING_PARTS, $note);
                // ⭐ ফাঁক ৮১ — চাওয়া অগ্রিম গ্রাহকের খাতায় না থাকলে কাজ আটকে (কারণসহ, ঘড়ি থামে); টাকা এলে ডেস্ক ছাড়ে
                $deposit = self::deposit($locked);
                if (bccomp($deposit['short'], '0', 4) > 0) {
                    $locked->hold_reason = mb_substr(__('service::message.deposit_wait', ['amount' => Money::format($deposit['short'])]), 0, 200);
                    $locked->hold_since = Carbon::now();
                }
                $this->tellTechnician($locked, 'service::notify.job_go_ahead', 'high');
            } else {
                $locked->outcome = JobCard::DECLINED;
                $this->record($locked, JobCard::READY, __('service::message.consent_no', ['via' => __('service::field.via_is.'.$via)]));
            }
            $locked->save();

            if (! $approved) {
                $this->readyText($locked);
            }

            return $locked;
        });
    }

    /** ⓘ ফাঁক ২৯ — কোটেশন কবে পর্যন্ত চলে; সেটিং ০ বা পাঠানোর দিন অজানা (পুরনো কার্ড) হলে null = মেয়াদ নেই */
    public function quoteValidUntil(JobCard $job): ?Carbon
    {
        $days = (int) $this->settings->get('service.quote_valid_days', 7);
        if ($days <= 0 || $job->quote_sent_at === null) {
            return null;
        }

        return $job->quote_sent_at->copy()->addDays($days)->endOfDay();
    }

    /**
     * ⭐ ফাঁক ১৪৬ — এই কাজে যাঁদের হাত লেগেছে, তাঁদের ব্যবহারকারী-আইডি: কাজের টেকনিশিয়ান, সহকারীরা, আর যাঁরা ঘড়ি চালিয়েছেন।
     *
     * @return list<int>
     */
    public static function repairers(JobCard $job): array
    {
        $techIds = array_merge(
            $job->technician_id === null ? [] : [(int) $job->technician_id],
            \App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $job->id)->pluck('technician_id')->map(fn ($v) => (int) $v)->all(),
            \App\Modules\Service\Models\WorkSession::query()->where('job_card_id', $job->id)->pluck('technician_id')->map(fn ($v) => (int) $v)->all(),
        );

        return \App\Modules\Service\Models\Technician::query()->withoutGlobalScopes()->whereKey(array_values(array_unique($techIds)))
            ->pluck('user_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    /**
     * ⭐ মেরামতের পরের পরীক্ষা (ফাঁক ৪, ১৮ ডিসেম্বর ২০২৬; ServiceTitan/Zoho FSM-এর checklist) — জমার সময়ের একই তালিকা।
     * ⛔ সেটিং চালু থাকলে প্রতিটা ঘর লাগে; কোনোটা "সমস্যা" হলে যন্ত্র "মেরামত হয়েছে" বলে ফেরত যায় না — আবার মেরামতে,
     *   বা "মেরামত সম্ভব নয়"। ⓘ বন্ধ থাকলে দেওয়া পরীক্ষাটা কেবল লেখা থাকে।
     *
     * @param  array<string, string>|null  $checks
     */
    private function afterRepairTest(JobCard $locked, ?array $checks): void
    {
        // ⭐ সার্ভিসের ফাঁক ১৪৬ — চার-চোখের QC (Zoho FSM / ServiceTitan-এর "independent QC"): সেটিং চালু থাকলে যিনি মেরামত করেছেন
        //   (কাজের টেকনিশিয়ান, সহকারী, বা ঘড়ি চালিয়েছেন এমন কেউ) তিনি নিজে পাস দেন না
        if ((bool) $this->settings->get('service.qc.second_person', false) && in_array(Actor::userId(), self::repairers($locked), true)) {
            throw ValidationException::withMessages(['qc_checks' => __('service::validation.qc_same_hands')]);
        }
        $wanted = $locked->checksFor(); // ⭐ ফাঁক ৪৪ — যন্ত্রের ধরন ধরে
        $checks = array_intersect_key((array) $checks, array_flip($wanted));
        $on = (bool) $this->settings->get('service.qc.checklist', true);
        if ($on) {
            foreach ($wanted as $check) {
                if (! in_array($checks[$check] ?? null, JobCard::CHECK_RESULTS, true)) {
                    throw ValidationException::withMessages(["qc_checks.$check" => __('service::validation.qc_needed')]);
                }
            }
            $failed = array_keys(array_filter($checks, fn ($r): bool => $r === 'fault'));
            if ($failed !== []) {
                throw ValidationException::withMessages(['qc_checks' => __('service::validation.qc_failed', [
                    'list' => implode(', ', array_map(fn (string $c): string => __('service::field.check_is.'.$c), $failed)),
                ])]);
            }
        }
        if ($checks !== []) {
            $locked->qc_checks = $checks;
            $locked->qc_by = Actor::userId();
            $locked->qc_at = Carbon::now();
        }
    }

    /** ⓘ কেন আটকে আছে — ধাপ বদলায় না, কারণটা বোর্ডে দেখা যায়; খালি দিলে মুছে যায় */
    public function hold(JobCard $job, ?string $reason, ?string $until = null): JobCard
    {
        // ⭐ ফাঁক ১৯৫ — আটকের শেষ দিন: আজের পরে, ৯০ দিনের মধ্যে; কারণ ছাড়া (আটক ছাড়া) দিনের মানে নেই
        if ($until !== null && trim($until) !== '') {
            $day = Carbon::parse($until)->startOfDay();
            if (trim((string) $reason) === '' || $day->lte(Carbon::today()) || $day->gt(Carbon::today()->addDays(90))) {
                throw ValidationException::withMessages(['hold_until' => __('service::validation.hold_until_bad')]);
            }
        }

        // ⓘ তালার ভেতরে — দুজন একসাথে ছাড়লে ঘড়ি দুইবার সরত (abos-64)
        return DB::transaction(function () use ($job, $reason, $until): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            $wasHeld = $locked->hold_since;
            $locked->hold_reason = trim((string) $reason) === '' ? null : trim((string) $reason);
            // ⭐ ফাঁক ৫৩ — ছাড়া পেলে আটকে থাকার সময়টা SLA-র ঘড়িতে যোগ হয় না: ধাপের শুরুকে ততটা পিছিয়ে দিই
            // ⭐ ফাঁক ৭৩ — চুক্তির ঘড়ি জমা থেকে গোনে, তাই আটকে থাকার মোট সময়ও জমিয়ে রাখি
            // ⭐ ফাঁক ৯১ রিভিউ — আটকে থাকার সময় গোনা হয় খোলা ঘণ্টায় (রাত/বন্ধের দিন নয়), আর ধাপের শুরু সরে খোলা মিনিটে
            $heldOpen = $wasHeld === null ? 0 : \App\Modules\Service\Support\OpenHours::secondsBetween($wasHeld, Carbon::now());
            if ($locked->hold_reason === null && $wasHeld !== null) {
                $locked->held_seconds = (int) ($locked->held_seconds ?? 0) + $heldOpen;
            }
            if ($locked->hold_reason === null && $wasHeld !== null && $locked->stage_since !== null && $wasHeld->gte($locked->stage_since)) {
                $locked->stage_since = \App\Modules\Service\Support\OpenHours::addMinutes($locked->stage_since, intdiv($heldOpen, 60));
            }
            // ⭐ ফাঁক ৫২ — কবে থেকে আটকে (কারণ বদলালে তারিখ থাকে; খালি হলে মোছে)
            $locked->hold_since = $locked->hold_reason === null ? null : ($locked->hold_since ?? Carbon::now());
            $locked->hold_until = $locked->hold_reason === null || $until === null || trim($until) === '' ? null : Carbon::parse($until)->toDateString(); // ⭐ ফাঁক ১৯৫
            $locked->save();
            // ⭐ ফাঁক ১২৮ — অলস বলে মাল তাকে ফিরেছিল; আটক ছাড়ায় কাজ আবার চলে, তাই আবার ধরা (যন্ত্রাংশের অপেক্ষায় থাকলে মেরামতে গেলে ধরে)
            if ($locked->hold_reason === null && $wasHeld !== null && $locked->parts_released_at !== null && $locked->status !== JobCard::AWAITING_PARTS) {
                $this->parts->reserve($locked);
            }

            return $locked;
        });
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ১৯৫ — আটকের শেষ দিন এসেছে এমন কাজ ছাড়া পায় ([[hold()]] কারণ খালি করে — SLA-র ঘড়ির হিসাব একই পথে),
     *   ইতিহাসে লেখা, আর টেকনিশিয়ান খবর পান। কনসোল থেকে ([[ServiceHoldResume]])।
     */
    public function resumeHolds(): int
    {
        $ids = JobCard::query()->withoutGlobalScope('user-branch')->whereNotNull('hold_since')->whereNotNull('hold_until')
            ->whereDate('hold_until', '<=', Carbon::today()->toDateString())->whereIn('status', JobCard::OPEN_STATES)
            ->orderBy('id')->limit(500)->pluck('id');
        $n = 0;
        foreach ($ids as $id) {
            // ⓘ abos-64 — লকের ভেতরে আবার দেখা: মাঝে কেউ নতুন দিন দিয়ে আবার আটকালে বা অন্য রান আগেই ছেড়ে দিলে বাদ (দুবার খবর নয়)
            $job = DB::transaction(function () use ($id): ?JobCard {
                $locked = JobCard::acrossBranches()->lockForUpdate()->find($id);
                if ($locked === null || $locked->hold_since === null || $locked->hold_until === null
                    || $locked->hold_until->gt(Carbon::today()) || ! in_array($locked->status, JobCard::OPEN_STATES, true)) {
                    return null;
                }
                $reason = (string) $locked->hold_reason;
                $job = $this->hold($locked, null);
                JobEvent::query()->create([
                    'job_card_id' => $job->id, 'from_state' => $job->status, 'to_state' => $job->status,
                    'note' => mb_substr(__('service::message.hold_resumed', ['reason' => $reason]), 0, 300),
                    'technician_id' => $job->technician_id, 'user_id' => null, 'happened_at' => Carbon::now(),
                ]);

                return $job;
            });
            if ($job === null) {
                continue;
            }
            $this->tellTechnician($job, 'service::notify.hold_resumed', 'normal');
            $n++;
        }

        return $n;
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ২৬ — দেওয়ার তারিখ বদল: কারণ বাধ্যতামূলক, অডিটে থাকে, গ্রাহক নতুন তারিখ SMS-এ পান।
     * ⓘ কেবল চলতি কাজে (প্রস্তুত হয়ে গেলে তারিখের মানে নেই)।
     */
    public function promise(JobCard $job, string $date, string $reason): JobCard
    {
        return DB::transaction(function () use ($job, $date, $reason): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if (! $locked->isOpen() || $locked->status === JobCard::READY) {
                throw ValidationException::withMessages(['promised_on' => __('service::validation.promise_closed')]);
            }
            $new = Carbon::parse($date)->startOfDay();
            if ($locked->promised_on !== null && $locked->promised_on->isSameDay($new)) {
                return $locked;
            }
            $old = $locked->promised_on?->format('d/m/Y') ?? '—';
            $locked->promised_on = $new;
            $locked->save();
            $locked->auditAction('promise_moved', mb_substr($old.' → '.$new->format('d/m/Y').': '.trim($reason), 0, 300));
            $this->text($locked, 'service::sms.promise_moved', ['date' => $new->format('d/m/Y')]);

            return $locked;
        });
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ২৮ — টেকনিশিয়ানকে ঘণ্টি: কাজ হাতে এলে, আর গ্রাহক "হ্যাঁ" বললে (এখন মেরামত শুরু করা যায়)।
     *   ⓘ নিজে নিজেকে দিলে ঘণ্টি নয়; ব্যবহারকারী-হীন টেকনিশিয়ানে নয়।
     */
    private function tellTechnician(JobCard $locked, string $key, string $priority): void
    {
        $user = $locked->technician?->user;
        if ($user === null || ! $user->is_active || (int) $user->id === (int) Actor::userId()) {
            return;
        }
        $url = \Illuminate\Support\Facades\Route::has('service.my.index') ? route('service.my.index') : route('service.job.show', ['job' => $locked->id]);
        $this->notify->send($user, 'service.technician', __($key, ['no' => $locked->document_no, 'device' => $locked->deviceName()]),
            $locked->problem, $url, priority: $priority, key: 'svc-tech:'.$locked->id.':'.md5($key.':'.$locked->technician_id), about: $locked);
    }

    /** ⭐ কাজের ঘড়ি — মজুরির ঘণ্টা (অংশ ৫)। ⓘ কেবল মেরামত চলার সময়; ধাপ বদলালে নিজে থামে */
    public function clock(JobCard $job, bool $start, ?string $reason = null): JobCard
    {
        // ⭐ ফাঁক ১৮৮ — থামানোর কারণ (না দিলে খালি); অচেনা কারণ নয়
        if ($reason !== null && ! in_array($reason, \App\Modules\Service\Models\WorkSession::STOP_REASONS, true)) {
            throw ValidationException::withMessages(['stop_reason' => __('service::validation.stop_reason_unknown')]);
        }

        return DB::transaction(function () use ($job, $start, $reason): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if ($start) {
                if (! in_array($locked->status, [JobCard::DIAGNOSING, JobCard::IN_REPAIR], true)) {
                    throw ValidationException::withMessages(['clock' => __('service::validation.clock_wrong_stage')]);
                }
                if ($locked->work_started_at === null && $locked->technician_id !== null) {
                    $this->mustBeFree((int) $locked->technician_id);
                }
                $locked->work_started_at ??= Carbon::now();
            } else {
                // ⭐ abos-64 (১০৭) — মূলের নিজের থামায় সহকারীর ঘড়ি চলে (থামে কেবল ধাপ বদলালে বা কাজ বন্ধ হলে)
                $this->stopLead($locked, $reason);
            }
            $locked->save();

            return $locked;
        });
    }

    /**
     * ⭐ ফাঁক ১০৭ — সহকারী যোগ বা বাদ (কাজ ভাগ করার চাবি, নিয়ন্ত্রকে যাচাই)। মূল টেকনিশিয়ান সহকারী নন; সর্বোচ্চ ৫ জন;
     *   বাদ দিলে চলা ঘড়ি আগে থামে (মিনিট থাকে)।
     */
    public function helper(JobCard $job, int $technicianId, bool $add): JobCard
    {
        return DB::transaction(function () use ($job, $technicianId, $add): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            $row = \App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $locked->id)->where('technician_id', $technicianId)->first();
            if ($add) {
                // ⭐ abos-64 (১০৭) — কেবল এই কাজের শাখার (বা সব শাখার) টেকনিশিয়ান
                $tech = \App\Modules\Service\Models\Technician::query()->where('is_active', true)
                    ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', (int) $locked->branch_id))->find($technicianId);
                if ($tech === null || (int) $locked->technician_id === $technicianId || ! $locked->isOpen()
                    || \App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $locked->id)->count() >= 5) {
                    throw ValidationException::withMessages(['helper' => __('service::validation.helper_not_allowed')]);
                }
                $row ??= \App\Modules\Service\Models\JobHelper::query()->create(['company_id' => $locked->company_id, 'job_card_id' => $locked->id, 'technician_id' => $technicianId]);
            } elseif ($row !== null) {
                $this->stopHelper($locked, $row);
                $row->delete();
            }
            $locked->save();

            return $locked;
        });
    }

    /** ⭐ ফাঁক ১০৭ — সহকারীর নিজের ঘড়ি; চালু কেবল রোগনির্ণয়/মেরামতের ধাপে, মূলের ঘড়ির মতো */
    public function helperClock(JobCard $job, \App\Modules\Service\Models\JobHelper $helper, bool $start): JobCard
    {
        return DB::transaction(function () use ($job, $helper, $start): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            /** @var \App\Modules\Service\Models\JobHelper $row */
            $row = \App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $locked->id)->findOrFail($helper->id);
            if ($start) {
                if (! in_array($locked->status, [JobCard::DIAGNOSING, JobCard::IN_REPAIR], true)) {
                    throw ValidationException::withMessages(['clock' => __('service::validation.clock_wrong_stage')]);
                }
                if ($row->work_started_at === null) {
                    $this->mustBeFree((int) $row->technician_id);
                }
                $row->work_started_at ??= Carbon::now();
                $row->save();
            } else {
                $this->stopHelper($locked, $row);
            }
            $locked->save();

            return $locked;
        });
    }

    /** ⓘ সহকারীর চলা ঘড়ি থামা — মিনিট কাজের মোটে (লাভের মজুরি) আর তাঁর নামের পালায় (টাইমশিট) */
    private function stopHelper(JobCard $locked, \App\Modules\Service\Models\JobHelper $row, ?Carbon $at = null): void
    {
        if ($row->work_started_at === null) {
            return;
        }
        $now = $at ?? Carbon::now();
        $minutes = max(0, (int) $row->work_started_at->diffInMinutes($now));
        \App\Modules\Service\Models\WorkSession::query()->create(['company_id' => $locked->company_id, 'job_card_id' => $locked->id,
            'technician_id' => $row->technician_id, 'started_at' => $row->work_started_at, 'ended_at' => $now, 'minutes' => $minutes]);
        $locked->work_minutes = (int) $locked->work_minutes + $minutes;
        $row->work_started_at = null;
        $row->save();
    }

    /**
     * ⭐ abos-64 (১০৭) — একজনের একসাথে একটাই চলা ঘড়ি, মূল আর সহকারী মিলিয়ে, সব কাজ জুড়ে (নইলে এক ঘণ্টা তিন কাজে তিন ঘণ্টা)।
     *   টেকনিশিয়ানের সারি লক করে দেখা, যাতে দুই কাজে প্রায় একসাথে চালু দুটোই না পেরোয়। ⛔ লেনদেনের ভেতরে ডাকতে হবে।
     */
    private function mustBeFree(int $technicianId): void
    {
        Technician::acrossBranches()->lockForUpdate()->find($technicianId);
        $busy = JobCard::query()->where('technician_id', $technicianId)->whereNotNull('work_started_at')->exists()
            || \App\Modules\Service\Models\JobHelper::query()->where('technician_id', $technicianId)->whereNotNull('work_started_at')->exists();
        if ($busy) {
            throw ValidationException::withMessages(['clock' => __('service::validation.clock_elsewhere')]);
        }
    }

    /** ⓘ ধাপ বদল, কাজ বন্ধ বা শাখা বদল — সহকারীদের ঘড়ি আর মূলের ঘড়ি দুটোই থামে */
    private function stopClock(JobCard $job): void
    {
        // ⭐ ফাঁক ১০৭ — ধাপ বদলালে সহকারীদের ঘড়িও থামে
        foreach (\App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $job->id)->whereNotNull('work_started_at')->get() as $row) {
            $this->stopHelper($job, $row);
        }
        $this->stopLead($job);
    }

    /** ⓘ কেবল মূল টেকনিশিয়ানের ঘড়ি থামা (নিজের থামা বা হাতবদল) */
    private function stopLead(JobCard $job, ?string $reason = null, ?Carbon $at = null): void
    {
        if ($job->work_started_at !== null) {
            $now = $at ?? Carbon::now(); // ⓘ ফাঁক ২০০ (abos-64) — দিনের শেষে থামলে মিনিট গোনা থামার সময় পর্যন্ত, দেরিতে চলা রানের সময় পর্যন্ত নয়
            $minutes = max(0, (int) $job->work_started_at->diffInMinutes($now));
            $job->work_minutes = (int) $job->work_minutes + $minutes;
            // ⭐ ফাঁক ৭৬ (CRM রিভিউ) — এই চালু-থামা কার নামে আর কখন, তা আলাদা লেখা (হাতবদলের আগেই থামে)
            \App\Modules\Service\Models\WorkSession::query()->create(['company_id' => $job->company_id, 'job_card_id' => $job->id,
                'technician_id' => $job->technician_id, 'started_at' => $job->work_started_at, 'ended_at' => $now, 'minutes' => $minutes, 'stop_reason' => $reason]);
            $job->work_started_at = null;
        }
    }

    /**
     * ⓘ অন্য কাজের ধারার ধাপ বদল (ব্র্যান্ডে পাঠানো — [[RmaDesk]]) — নিয়ম সেখানে যাচাই হয়, এখানে কেবল ঘড়ি থামা আর লেখা।
     * ⛔ লক করা কার্ড নিয়েই ডাকতে হবে (লেনদেনের ভেতরে)।
     */
    public function enter(JobCard $locked, string $to, ?string $note = null, ?string $outcome = null): void
    {
        // ⭐ ফাঁক ১৭১ (abos-64-এর রিভিউ) — সব পথে একই নিয়ম: ব্র্যান্ড থেকে ফেরা (RmaDesk) বা অন্য যে পথই "মেরামত হয়েছে, প্রস্তুত" করুক,
        //   খোলা ধাপ থাকলে নয় — নইলে প্রস্তুত কাজে ধাপ আর বদলানো যায় না, খোলাই থেকে যেত
        if ($to === JobCard::READY && ($outcome ?? $locked->outcome) === JobCard::REPAIRED && ($open = JobSteps::openCount((int) $locked->id)) > 0) {
            throw ValidationException::withMessages(['to' => __('service::validation.steps_open', ['count' => $open])]);
        }
        $this->stopClock($locked);
        $this->record($locked, $to, $note);
        $locked->hold_reason = null;
        $locked->hold_since = null; // ⭐ ৫৩
        if ($outcome !== null) {
            $locked->outcome = $outcome;
        }
        $locked->save();
        if ($to === JobCard::READY) {
            $this->readyText($locked);
        }
    }

    /** ⓘ ধাপ বদল লেখা — আগের ধাপে কত মিনিট, তারপর নতুন ধাপের ঘড়ি (SLA) শুরু */
    /** ⭐ ফাঁক ১২ — `$forCustomer`: টীকাটা গ্রাহকের অবস্থা-পাতায় দেখানো যায় (কর্মী বাছলে) */
    private function record(JobCard $job, string $to, ?string $note, bool $forCustomer = false): void
    {
        // ⭐ ফাঁক ৭৪ (CRM রিভিউ) — ফেরত আসা কাজ যে পথেই READY হোক (ধাপ বদল, ব্র্যান্ড থেকে ফেরত, গ্রাহকের "না"), কারণ ছাড়া নয়
        if ($to === JobCard::READY && $job->rework_of_id !== null && ! in_array($job->comeback_reason, JobCard::COMEBACK_REASONS, true)) {
            throw ValidationException::withMessages(['comeback_reason' => __('service::validation.comeback_reason_needed')]);
        }
        // ⭐ ফাঁক ৮১ — বাতিলে গ্রাহকের জমা আগাম থাকলে ইতিহাসেই মনে করানো: ফেরত দিন (বিক্রয়ের ফেরতের পথে)
        if ($to === JobCard::CANCELLED && $job->customer !== null && (int) app(SettingsService::class)->get('service.deposit_percent', 0) > 0) {
            $held = app(\App\Modules\Sales\Services\OrderStanding::class)->for($job->customer)['advance'];
            if (bccomp((string) $held, '0', 4) > 0) {
                $note = trim(($note ?? '').' · '.__('service::message.deposit_refund', ['amount' => Money::format((string) $held)]), ' ·');
            }
        }
        $now = Carbon::now();
        JobEvent::query()->create([
            'job_card_id' => $job->id, 'from_state' => $job->status, 'to_state' => $to, 'note' => $note === null ? null : mb_substr($note, 0, 300),
            'minutes_in_stage' => $job->stage_since === null ? null : max(0, (int) $job->stage_since->diffInMinutes($now)),
            'technician_id' => $job->technician_id, 'user_id' => Actor::userId(), 'happened_at' => $now,
            'for_customer' => $forCustomer && $note !== null && trim($note) !== '',
        ]);
        $job->status = $to;
        $job->stage_since = $now;
        $job->sla_alert = 0; // ⓘ নতুন ধাপ, নতুন SLA — খবর আবার শূন্য থেকে ([[SlaWatch]])

        // ⭐ ধাপে ঢুকলেই গ্রাহককে খবর — সেটিংয়ে যে ধাপগুলো (১৮ ডিসেম্বর ২০২৬)। ⓘ জমা, কোটেশন আর প্রস্তুত নিজের আলাদা SMS পাঠায়
        if (! in_array($to, [JobCard::RECEIVED, JobCard::AWAITING_CONSENT, JobCard::READY], true) && in_array($to, $this->smsStages(), true)) {
            $this->text($job, 'service::sms.stage', ['stage' => __('service::field.state_is.'.$to)]);
        }
    }

    /**
     * ⭐ ফাঁক ৮১ (১৯ ডিসেম্বর ২০২৬) — সম্মতির সময় অগ্রিম (RepairDesk deposit): কোটেশনের সেটিংয়ের % (পূর্ণ টাকায় ওপরে),
     *   গ্রাহকের খাতায় জমা আগাম (বিক্রয়ের আদায় — বিলে কাউন্টারে মেলে, বাতিলে ফেরতের পথ বিক্রয়ের)।
     *   ⓘ হাঁটা-গ্রাহকে চাওয়া হয় না (খাতা নেই, টাকা নেওয়ার পথও নেই — abos-64)।
     *   ⚠️ জানা সীমা: আগাম গ্রাহকের খাতার মোট — একই গ্রাহকের কয়েকটা কাজ বা অন্য অর্ডার একই আগামে পার পায়।
     *
     * @return array{need: string, held: string, short: string}
     */
    public static function deposit(JobCard $job): array
    {
        $pct = (int) app(SettingsService::class)->get('service.deposit_percent', 0);
        $total = (string) ($job->quote_total ?? '0');
        if ($pct <= 0 || bccomp($total, '0', 4) <= 0 || $job->customer_id === null || $job->customer === null) {
            return ['need' => '0.0000', 'held' => '0.0000', 'short' => '0.0000'];
        }
        $exact = bcdiv(bcmul($total, (string) min($pct, 100), 4), '100', 4);
        $whole = bcadd($exact, '0', 0);
        $need = bcadd(bccomp($exact, $whole, 4) > 0 ? bcadd($whole, '1', 0) : $whole, '0', 4); // ⓘ পূর্ণ টাকায় ওপরে, bc-তে
        $held = $job->customer === null ? '0.0000' : app(\App\Modules\Sales\Services\OrderStanding::class)->for($job->customer)['advance'];
        $short = bcsub($need, (string) $held, 4);

        return ['need' => $need, 'held' => bcadd((string) $held, '0', 4), 'short' => bccomp($short, '0', 4) > 0 ? $short : '0.0000'];
    }

    /**
     * ⭐ ফাঁক ৮৭ (১৯ ডিসেম্বর ২০২৬) — কাজের ভেতরের নোট আর @উল্লেখ (ServiceTitan job notes): কাউন্টার আর টেকনিশিয়ানের নিজেদের কথা,
     *   ধাপ বদলায় না, গ্রাহক দেখেন না; উল্লেখ করা জন (কাজ দেখার চাবি থাকলে) একটা খবর পান, কাজের পাতার লিংকসহ।
     *
     * @param  list<int>  $mentionIds
     */
    public function note(JobCard $job, string $text, array $mentionIds = []): JobEvent
    {
        $text = trim($text);
        if ($text === '') {
            throw ValidationException::withMessages(['note' => __('service::validation.reason_needed')]);
        }
        $people = self::mentionable($job)->whereIn('id', array_map('intval', $mentionIds))->values();
        $tail = $people->isEmpty() ? '' : ' → '.$people->map(fn (User $u): string => '@'.$u->name)->implode(', ');
        $event = JobEvent::query()->create([
            'job_card_id' => $job->id, 'from_state' => $job->status, 'to_state' => $job->status,
            'note' => mb_substr($text, 0, max(50, 300 - mb_strlen($tail))).$tail,
            'technician_id' => $job->technician_id, 'user_id' => Actor::userId(), 'happened_at' => Carbon::now(),
        ]);
        $url = \Illuminate\Support\Facades\Route::has('service.job.show') ? route('service.job.show', ['job' => $job->id]) : null;
        foreach ($people as $user) {
            app(\App\Core\Services\NotificationService::class)->send($user, 'service.job_note',
                __('service::notify.job_note', ['no' => $job->document_no, 'who' => (string) (auth()->user()?->name ?? '—')]),
                mb_substr($text, 0, 300), $url, key: 'svc-note:'.$event->id.':'.$user->id, about: $job);
        }

        return $event;
    }

    /**
     * ⓘ কাকে উল্লেখ করা যায় — এই কোম্পানির চালু ব্যবহারকারী, যাঁর কাজ দেখার চাবি আছে
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function mentionable(?JobCard $job = null): \Illuminate\Support\Collection
    {
        // ⓘ যিনি কাজটা খুলতে পারেন কেবল তিনি — অন্য শাখায় আটকানো কর্মী নোটের লেখা পান না (abos-64)
        return User::query()->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey(\App\Core\Support\CompanyContext::id()))
            ->orderBy('name')->get()
            ->filter(fn (User $u): bool => $u->can('service.job.view') && ($job === null || $u->can('view', $job)))->take(300)->values();
    }

    /** @return list<string> */
    private function smsStages(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->settings->get('service.sms.stages', '')))));
    }

    /**
     * ⭐ কোটেশনের ছাপ — সংস্করণ, রোগনির্ণয়, মোট আর প্রতিটা সারি। ⓘ সইয়ের পরে কোটেশন বদলালে ছাপ মেলে না ([[quoteMatches()]])।
     */
    public static function quoteHash(JobCard $job): string
    {
        $lines = QuoteLine::query()->where('job_card_id', $job->id)->orderBy('line_no')->orderBy('id')->get()
            ->map(fn (QuoteLine $l): array => [$l->kind, (int) $l->product_id, (string) $l->description, Money::quantity((string) $l->qty), bcadd((string) $l->amount, '0', 2)])
            ->all();

        return hash('sha256', (string) json_encode([(int) $job->quote_version, (string) $job->diagnosis, bcadd((string) $job->quote_total, '0', 2), $lines], JSON_UNESCAPED_UNICODE));
    }

    /** ⓘ সই করা কোটেশন আর এখনকার কোটেশন এক কি না */
    /** ⭐ ফাঁক ১১৩ — প্রস্তাবের ছবি: সারি, রোগনির্ণয়, ফি, মোট; আগের ছবি কখনো মোছে না */
    private function snapshotQuote(JobCard $job): void
    {
        $lines = QuoteLine::query()->where('job_card_id', $job->id)->orderBy('line_no')->get()
            ->map(fn (QuoteLine $l): array => ['kind' => (string) $l->kind, 'description' => (string) $l->description, 'qty' => (string) $l->qty,
                'unit_price' => (string) $l->unit_price, 'amount' => (string) $l->amount, 'option_no' => $l->option_no === null ? null : (int) $l->option_no,
                'customer_supplied' => (bool) $l->customer_supplied])->all();
        \App\Modules\Service\Models\QuoteVersion::query()->create([
            'company_id' => $job->company_id, 'job_card_id' => $job->id, 'version' => max(1, (int) $job->quote_version),
            'diagnosis' => $job->diagnosis, 'fee' => (string) ($job->diagnosis_fee ?? '0'), 'total' => (string) ($job->quote_total ?? '0'),
            'lines' => $lines, 'made_by' => Actor::userId(),
        ]);
    }

    public static function quoteMatches(JobCard $job): bool
    {
        return $job->consent_hash !== null && hash_equals((string) $job->consent_hash, self::quoteHash($job));
    }

    /** @param  array<string, string>  $extra */
    public function text(JobCard $job, string $key, array $extra = []): void
    {
        $phone = PartyMessages::phone($job->customer_phone);
        if ($phone === null || ! (bool) $this->settings->get('service.sms.on_progress', true) || ! $this->sms->hasPhone()) {
            return;
        }

        $company = CompanyContext::id() === null ? '' : (string) Company::query()->find(CompanyContext::id())?->name();
        // ⓘ :branch — কোন শাখা থেকে নেবেন (ফাঁক ৩৮-এর পরে কাজ অন্য শাখায় যেতে পারে, abos-64)
        $branch = (string) (\App\Models\Branch::query()->withoutGlobalScopes()->find($job->branch_id)?->name() ?? '');
        $replace = ['company' => $company, 'no' => $job->document_no, 'device' => $job->deviceName(), 'link' => $job->trackUrl(), 'branch' => $branch, ...$extra];
        // ⓘ ফাঁক ৫৪ — গ্রাহকের ভাষায়; ⭐ ফাঁক ৫৯ — কোম্পানির নিজের লেখা থাকলে সেটা
        $text = str_starts_with($key, 'service::sms.')
            ? app(SmsTemplates::class)->render(substr($key, strlen('service::sms.')), $replace, $job->smsLocale())
            : (string) __($key, $replace, $job->smsLocale());
        $this->sms->queue($phone, $text, SmsOutbox::PARTY);
    }

    /** ⭐ ফাঁক ৫৫ — রাখার খরচ চালু থাকলে "প্রস্তুত"-এর সাথে আগাম জানানো: কত দিন বিনা খরচে, তারপর দিনে কত */
    private function storageText(JobCard $locked): void
    {
        $notice = app(StorageFee::class)->notice($locked->smsLocale());
        if ($notice !== null) {
            app(StorageFee::class)->noted($locked);
            $this->text($locked, 'service::sms.storage_notice', ['notice' => $notice]);
        }
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ১৯ — "প্রস্তুত" SMS; সেটিং `service.pickup_code` চালু হলে সাথে ৬ অঙ্কের নেওয়ার কোড
     *   (কেবল hash রাখা — [[JobCard::pickupCodeMatches()]])। হাতে দেওয়ার সময় মেলে ([[JobBilling::deliver()]])।
     */
    private function readyText(JobCard $locked): void
    {
        if (! (bool) $this->settings->get('service.pickup_code', false)) {
            $this->text($locked, 'service::sms.ready');
            $this->storageText($locked);

            return;
        }

        $code = (string) random_int(100000, 999999);
        $locked->forceFill(['pickup_code_hash' => JobCard::pickupHash((int) $locked->id, $code)])->save();
        $this->text($locked, 'service::sms.ready_code', ['code' => $code]);
        $this->storageText($locked);
    }

    /** ⭐ ফাঁক ১৯৮ — "প্রস্তুত" খবর আবার পাঠানোর মাঝে অন্তত এত ঘণ্টা (গ্রাহককে বারবার SMS নয়) */
    public const READY_RESEND_HOURS = 6;

    /**
     * ⭐ সার্ভিসের ফাঁক ১৯৮ — গ্রাহক বলেন "SMS পাইনি": কাউন্টার এক চাপে "প্রস্তুত" খবর আবার পাঠায়। কেবল প্রস্তুত কাজে, ফোন থাকলে,
     *   আর আগের বারের অন্তত [[READY_RESEND_HOURS]] ঘণ্টা পরে। নেওয়ার কোড চালু থাকলে নতুন কোড যায় (পুরোনোটা আর মেলে না)।
     *   যোগাযোগের খাতায় লেখা থাকে (কে, কখন)।
     */
    public function resendReady(JobCard $job): JobCard
    {
        return DB::transaction(function () use ($job): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if ($locked->status !== JobCard::READY) {
                throw ValidationException::withMessages(['resend' => __('service::validation.resend_not_ready')]);
            }
            if (PartyMessages::phone($locked->customer_phone) === null || ! $this->sms->hasPhone()) {
                throw ValidationException::withMessages(['resend' => __('service::validation.resend_no_phone')]);
            }
            if ($locked->ready_resent_at !== null && $locked->ready_resent_at->gt(Carbon::now()->subHours(self::READY_RESEND_HOURS))) {
                throw ValidationException::withMessages(['resend' => __('service::validation.resend_too_soon', ['hours' => self::READY_RESEND_HOURS])]);
            }
            $this->readyText($locked);
            $locked->forceFill(['ready_resent_at' => Carbon::now()])->save();
            \App\Modules\Service\Models\JobContact::query()->create([
                'job_card_id' => $locked->id, 'channel' => 'sms', 'outcome' => 'informed',
                'note' => mb_substr((string) __('service::message.ready_resent_note'), 0, 300), 'created_by' => Actor::userId(),
            ]);

            return $locked;
        });
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ২০০ — দিনের শেষে ভুলে চলা ঘড়ি থামে: সেটিং `service.clock.auto_stop_at` (যেমন 20:00) পেরোলে,
     *   সেই সময়ের আগে চালু হওয়া সব ঘড়ি (মূল আর সহকারী) থামে, কারণ "দিনের শেষ"। খালি বা ভুল লেখা = বন্ধ।
     *   ⓘ সময়ের পরে কেউ ইচ্ছে করে চালু করলে সেটা থামে না (রাতের কাজ)। কনসোল থেকে ([[ServiceClockStop]])।
     */
    public function autoStopClocks(): int
    {
        $at = trim((string) $this->settings->get('service.clock.auto_stop_at', ''));
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $at) !== 1) {
            return 0;
        }
        $cut = Carbon::today()->setTimeFromTimeString($at);
        if (Carbon::now()->lt($cut)) {
            return 0;
        }
        $ids = JobCard::query()->withoutGlobalScope('user-branch')->whereNotNull('work_started_at')->where('work_started_at', '<', $cut)
            ->orderBy('id')->limit(500)->pluck('id');
        $helperJobs = \App\Modules\Service\Models\JobHelper::query()->whereNotNull('work_started_at')->where('work_started_at', '<', $cut)
            ->pluck('job_card_id');
        $n = 0;
        foreach ($ids->merge($helperJobs)->unique()->values() as $id) {
            DB::transaction(function () use ($id, $cut, &$n): void {
                $locked = JobCard::acrossBranches()->lockForUpdate()->find($id);
                if ($locked === null) {
                    return;
                }
                foreach (\App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $locked->id)->whereNotNull('work_started_at')
                    ->where('work_started_at', '<', $cut)->get() as $row) {
                    $this->stopHelper($locked, $row, $cut->copy());
                    $n++;
                }
                if ($locked->work_started_at !== null && $locked->work_started_at->lt($cut)) {
                    $this->stopLead($locked, 'end_of_day', $cut->copy());
                    $locked->save();
                    $n++;
                }
            });
        }

        return $n;
    }

    /** ⓘ অন্য শাখায় পাঠানো যায় কেবল দাম বলার আগে — তারপর কোটেশন, ধরা মাল আর গ্রাহকের খাতা এই শাখার */
    public const TRANSFER_STATES = [JobCard::RECEIVED, JobCard::DIAGNOSING];

    /**
     * ⓘ যে শাখাগুলোয় পাঠানো যায়: এই কোম্পানির, চালু, এই কাজের শাখা নয়, আর এই মানুষের নাগালের ভেতরে।
     *
     * @return array<int, string>
     */
    public function transferTargets(JobCard $job): array
    {
        $user = auth()->user();
        $scope = app(\App\Core\Services\DataScope::class);

        return \App\Models\Branch::query()->where('company_id', CompanyContext::id())->where('is_active', true)
            ->whereKeyNot((int) $job->branch_id)->orderBy('sort_order')->get()
            ->filter(fn ($b): bool => $user === null || $scope->allows($user, \App\Models\UserDataScope::BRANCH, (int) $b->id))
            ->mapWithKeys(fn ($b): array => [(int) $b->id => $b->name()])->all();
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ৩৮ — কাজ অন্য শাখার ওয়ার্কশপে পাঠানো (ছোট শাখায় জমা, বড় শাখায় মেরামত)।
     *   ⓘ টেকনিশিয়ান খোলা হয় (তিনি এই শাখার); ধরা মাল ছাড়ে; খাতার গ্রাহক খোলা হয় — বিলের সময় নতুন শাখায় আবার মেলে
     *   ([[CustomerMatch::link()]]), কারণ একই গ্রাহক শাখা ধরে আলাদা (মালিকের ১২ ডিসেম্বরের নিয়ম)। ইতিহাসে আর অডিটে লেখা।
     */
    public function transfer(JobCard $job, int $branchId, string $reason): JobCard
    {
        if (! array_key_exists($branchId, $this->transferTargets($job))) {
            throw ValidationException::withMessages(['branch_id' => __('service::validation.transfer_branch')]);
        }

        return DB::transaction(function () use ($job, $branchId, $reason): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            if (! in_array($locked->status, self::TRANSFER_STATES, true)) {
                throw ValidationException::withMessages(['branch_id' => __('service::validation.transfer_stage')]);
            }
            // ⛔ abos-64 — লোনার এই শাখার; খোলা থাকলে আগে ফেরত
            if ($locked->openLoaner() !== null) {
                throw ValidationException::withMessages(['branch_id' => __('service::validation.transfer_loaner')]);
            }
            $from = \App\Models\Branch::query()->find($locked->branch_id)?->name() ?? '—';
            $to = \App\Models\Branch::query()->find($branchId)?->name() ?? '—';
            $note = mb_substr(__('service::message.transferred', ['from' => $from, 'to' => $to]).' — '.trim($reason), 0, 300);

            $this->stopClock($locked);
            // ⭐ abos-64 (১০৭) — সহকারীরা পুরোনো শাখার; নতুন শাখায় যান না (ঘড়ি আগেই থেমেছে, মিনিট থাকে)
            \App\Modules\Service\Models\JobHelper::query()->where('job_card_id', $locked->id)->delete();
            $this->parts->release($locked);
            JobEvent::query()->create([
                'job_card_id' => $locked->id, 'from_state' => $locked->status, 'to_state' => $locked->status, 'note' => $note,
                'technician_id' => $locked->technician_id, 'user_id' => Actor::userId(), 'happened_at' => Carbon::now(),
            ]);
            $locked->forceFill(['branch_id' => $branchId, 'technician_id' => null, 'customer_id' => null])->save();
            $locked->auditAction('branch_moved', $note);
            $this->text($locked, 'service::sms.transferred'); // ⓘ abos-64 — গ্রাহক জানুন কোন শাখা থেকে নেবেন

            return $locked;
        });
    }
}
