<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ জব কার্ডে জমা নেওয়া (পরিকল্পনার অংশ ১) — নম্বর, ওয়ারেন্টির রায়, আর গ্রাহককে SMS।
 *
 * ⛔ ধরন মানুষ ঠিক করেন না, সার্ভার করে ([[WarrantyCheck]]): ফর্মে "নিজেরা সারাই বিনা টাকায়" পাঠালেও খাতায় ওয়ারেন্টি না
 *   থাকলে কার্ডটা হয় না — নইলে বিনা টাকার কাজ ফর্মের একটা ঘর দিয়েই খোলা যেত।
 * ⓘ নম্বর কাগজ সংরক্ষণের একই লেনদেনে ([[NumberSeriesEngine::next()]]-এর শর্ত) — ব্যর্থ হলে নম্বর খরচ হয় না।
 */
final class JobCardService
{
    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly WarrantyCheck $warranty,
        private readonly SmsOutboxService $sms,
        private readonly SettingsService $settings,
    ) {}

    /** @param  array<string, mixed>  $data  যাচাই করা ফর্ম ([[JobCardRequest]]) */
    /** ⭐ সার্ভিসের ফাঁক ১৪০ — ঠিক-করা দেওয়ার দিন (ShopMonkey / RepairShopr-এর "default turnaround"); ০ হলে null */
    public static function defaultPromise(string $deviceType, bool $express = false): ?string
    {
        $days = (int) app(\App\Core\Services\SettingsService::class)->get('service.promise_days.'.$deviceType, 0);
        if ($days <= 0) {
            return null;
        }
        $days = $express ? max(1, intdiv($days, 2)) : min($days, 60);

        return Carbon::today()->addDays($days)->toDateString();
    }

    public function receive(array $data): JobCard
    {
        $conditions = array_values($data['conditions'] ?? []);
        $verdict = $this->warranty->check($data['imei1'] ?? $data['serial_no'] ?? null, $conditions);
        if ($verdict['piece'] === null && ($data['serial_no'] ?? null) !== null && ($data['imei1'] ?? null) !== null) {
            $verdict = $this->warranty->check($data['serial_no'], $conditions);
        }

        $kind = (string) ($data['intake_kind'] ?? $verdict['kind']);
        // ⭐ ফাঁক ১৩৬ — আগের মেরামতে সিল ছিল আর তা ভাঙা: দোকানের ওয়ারেন্টি নেই (আগের কাজের সাথে বাঁধা থাকে, দেখার জন্য)
        $sealBroken = ($verdict['rework_of'] ?? null) !== null && ($verdict['rework_of']->seal_no ?? null) !== null
            ? (bool) ($data['seal_broken'] ?? false) : null;
        if (! in_array($kind, $verdict['kinds'], true)) {
            throw ValidationException::withMessages(['intake_kind' => __('service::validation.kind_not_allowed', [
                'kind' => __('service::field.kind_is.'.$kind),
            ])]);
        }

        $job = DB::transaction(function () use ($data, $verdict, $kind, $sealBroken): JobCard {
            $now = Carbon::now();

            $made = JobCard::query()->create([
                'branch_id' => CompanyContext::branchId(),
                'document_no' => $this->numbers->next(JobCard::DOC_TYPE, CompanyContext::branchId(), $now),
                'received_at' => $now,
                // ⭐ ফাঁক ১৪০ — কাউন্টার তারিখ না দিলে যন্ত্রের ধরনের ঠিক-করা দিন (০ = দেওয়া হয় না); জরুরি কাজে অর্ধেক, কম করে ১ দিন
                'promised_on' => ($data['promised_on'] ?? null) ?: self::defaultPromise((string) $data['device_type'], (bool) ($data['express'] ?? false)),
                'intake_kind' => $kind,
                // ⭐ S6 ধাপ ৪ — CRM-এর টিকিট থেকে এলে
                // ⭐ ফাঁক ২০ — জমার সই
                'intake_signature' => ($data['intake_signature'] ?? '') === '' ? null : $data['intake_signature'],
                'intake_signer' => ($data['intake_signature'] ?? '') === '' ? null : mb_substr((string) ($data['intake_signer'] ?? $data['customer_name']), 0, 120),
                'source' => $data['source'] ?? null,
                'heard_from' => $data['heard_from'] ?? null, // ⭐ ফাঁক ১৩৭
                'source_ref' => isset($data['source']) ? ($data['source_ref'] ?? null) : null,
                'status' => JobCard::RECEIVED,
                'express' => (bool) ($data['express'] ?? false),
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'device_type' => $data['device_type'],
                'brand' => $data['brand'] ?? null,
                'model' => $data['model'] ?? null,
                'imei1' => $data['imei1'] ?? null,
                'imei2' => $data['imei2'] ?? null,
                'serial_no' => $data['serial_no'] ?? null,
                'color' => $data['color'] ?? null,
                'serial_number_id' => $verdict['piece']?->id,
                'sold_on' => $verdict['sold_on'],
                // ⭐ ফাঁক ৭ — আমাদের মেরামতের ওয়ারেন্টিতে ফেরত: আগের কাজের সাথে বাঁধা, দোকানের ওয়ারেন্টি সেই কাজের দিন পর্যন্ত
                'rework_of_id' => $kind === JobCard::OWN_REPAIR ? $verdict['rework_of']?->id : null,
                'warranty_kind' => $kind === JobCard::OWN_REPAIR && ! $verdict['under_warranty'] && $verdict['rework_of'] !== null
                    ? JobCard::SHOP_WARRANTY : $verdict['warranty_kind'],
                'warranty_to' => $kind === JobCard::OWN_REPAIR && ! $verdict['under_warranty'] && $verdict['rework_of'] !== null
                    ? $verdict['rework_of']->repair_warranty_to : $verdict['warranty_to'],
                'under_warranty' => $verdict['under_warranty'] || ($kind === JobCard::OWN_REPAIR && $verdict['rework_of'] !== null && $sealBroken !== true),
                'warranty_void' => $verdict['void'] || ($kind === JobCard::OWN_REPAIR && $sealBroken === true),
                'seal_broken' => $sealBroken,
                'accessories' => array_values($data['accessories'] ?? []),
                'conditions' => array_values($data['conditions'] ?? []),
                'condition_zones' => JobCard::cleanZones($data['condition_zones'] ?? null), // ⭐ ফাঁক ১৬২
                'pre_checks' => $data['pre_checks'] ?? [],
                'condition_note' => $data['condition_note'] ?? null,
                'data_backup' => $data['data_backup'] ?? null, // ⭐ ফাঁক ৪৩
                'activation_lock' => $data['activation_lock'] ?? null, // ⭐ ফাঁক ১১২
                'battery_in' => isset($data['battery_in']) && $data['battery_in'] !== '' ? (int) $data['battery_in'] : null, // ⭐ ফাঁক ১৩৮
                'cycles_in' => isset($data['cycles_in']) && $data['cycles_in'] !== '' ? (int) $data['cycles_in'] : null,
                // ⭐ ফাঁক ৫৫ — রাখার খরচের কথা স্লিপের শর্তে আছে, তাই জমার দিনই "জানানো হলো"
                ...(app(StorageFee::class)->on() ? ['storage_noticed_at' => Carbon::now(), 'storage_rate' => app(StorageFee::class)->perDay(), 'storage_free_days' => app(StorageFee::class)->freeDays()] : []),
                // ⭐ ফাঁক ৫৪ — বাছা ভাষা; না থাকলে বুকিং থেকে এলে বুকিংয়ের ভাষা (abos-64)
                'sms_locale' => $data['sms_locale'] ?? (($data['source'] ?? null) === JobCard::FROM_BOOKING && ($data['source_ref'] ?? null) !== null
                    ? \App\Modules\Service\Models\Booking::query()->where('public_id', $data['source_ref'])->value('sms_locale') : null),
                'problem' => $data['problem'],
                'passcode' => ($data['passcode'] ?? '') === '' ? null : $data['passcode'],
                'passcode_kind' => ($data['passcode'] ?? '') === '' ? null : ($data['passcode_kind'] ?? 'pin'),
                'estimate_amount' => $data['estimate_amount'] ?? null,
                'preapproved_limit' => ($data['preapproved_limit'] ?? null) === null || (string) $data['preapproved_limit'] === '' ? null : $data['preapproved_limit'], // ⭐ ফাঁক ৬৬
                'terms_accepted' => true,
                'received_by' => Actor::userId(),
                'created_by' => Actor::userId(),
                'stage_since' => $now,
            ]);
            // ⭐ ফাঁক ৬৭ — যন্ত্রের ধরনের নিজস্ব ঘর; দরকারি ঘর খালি বা ভুল হলে পুরো জমা ফেরে
            app(JobFields::class)->save($made, (array) ($data['custom'][$made->device_type] ?? []));

            return $made;
        });

        \App\Modules\Service\Models\JobEvent::query()->create([
            'job_card_id' => $job->id, 'from_state' => null, 'to_state' => JobCard::RECEIVED,
            'user_id' => Actor::userId(), 'happened_at' => $job->received_at,
        ]);

        // ⭐ S5 — খাতার গ্রাহকের সাথে ফোনে মেলানো (একই শাখা, একজনই মিললে)
        app(CustomerMatch::class)->link($job);
        // ⭐ S6 — চালু চুক্তিতে ঢাকা যন্ত্র হলে কার্ডে বাঁধা
        app(ContractService::class)->cover($job);
        // ⭐ ১৮ ডিসেম্বর — অনলাইনের অনুরোধ থেকে খোলা হলে অনুরোধটা "নেওয়া", এই জবে বাঁধা
        if ($job->source === JobCard::FROM_BOOKING && $job->source_ref !== null) {
            app(BookingDesk::class)->attach((string) $job->source_ref, $job);
        }
        // ⭐ ফাঁক ৮৬ — এস্টিমেট থেকে খোলা হলে এস্টিমেটটা এই কাজে বাঁধা (একবারই)
        if ($job->source === JobCard::FROM_ESTIMATE && $job->source_ref !== null) {
            \App\Modules\Service\Models\Estimate::query()->where('public_id', $job->source_ref)->whereNull('job_card_id')->update(['job_card_id' => $job->id]);
        }

        $this->tellTheCustomer($job);
        // ⓘ বাইরের লেনদেন (দলের জমা) শেষ হওয়ার পরে — deadlock-এ পুরো লেনদেন ফিরলে চুপচাপ এগোনো নয় (CRM-এর রিভিউ)
        DB::afterCommit(fn () => $this->autoAssign($job));

        return $job;
    }

    /** ⭐ ফাঁক ৬৪ — সেটিং চালু থাকলে জমার সাথে সাথে উপযুক্তজনকে কাজ ([[Technician::best()]]); কেউ না থাকলে ডেস্কের হাতে থাকে */
    private function autoAssign(JobCard $job): void
    {
        if (! (bool) $this->settings->get('service.auto_assign', false) || $job->technician_id !== null) {
            return;
        }
        // ⛔ জমা কখনো আটকায় না — বসানো ব্যর্থ হলে চুপচাপ ডেস্কের হাতে (খবর লগে; abos-64)
        try {
            $best = \App\Modules\Service\Models\Technician::best($job, max(0, (int) $this->settings->get('service.auto_assign_max', 0)),
                (bool) $this->settings->get('service.auto_assign_skilled_only', true));
            if ($best !== null) {
                DB::transaction(fn () => app(JobWorkflow::class)->assign($job, $best, auto: true));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * ⓘ জমার SMS — কোম্পানির SMS ফোন চালু থাকলে আর সেটিং বন্ধ না হলে। ⓘ না গেলে কার্ড ঠিকই হয়; SMS ঐচ্ছিক খবর।
     */
    private function tellTheCustomer(JobCard $job): void
    {
        // ⭐ ফাঁক ১৫ — দলে জমা: যন্ত্র-প্রতি SMS নয়, দলের একটাই ([[tellTheBatch()]])
        if ($job->source === JobCard::FROM_BATCH) {
            return;
        }
        $phone = PartyMessages::phone($job->customer_phone);
        if ($phone === null || ! (bool) $this->settings->get('service.sms.on_intake', true) || ! $this->sms->hasPhone()) {
            return;
        }

        $this->sms->queue($phone, app(SmsTemplates::class)->render('received', [
            'company' => (string) (CompanyContext::id() !== null ? \App\Models\Company::query()->find(CompanyContext::id())?->name() : ''),
            'no' => $job->document_no,
            'device' => $job->deviceName(),
            'date' => $job->promised_on?->format('d/m/Y') ?? '—',
            'link' => $job->trackUrl(),
        ], $job->smsLocale()).$this->limitTold($job), SmsOutbox::PARTY); // ⭐ ফাঁক ৫৯
    }

    /** ⭐ ফাঁক ৬৬ — জমার SMS-এই আগাম সম্মতির সীমা, যাতে গ্রাহক তখনই আপত্তি করতে পারেন (abos-64) */
    private function limitTold(JobCard $job, bool $each = false): string
    {
        if ($job->preapproved_limit === null || ! filled($job->intake_signature)) {
            return '';
        }

        // ⓘ দলে: সীমা প্রতিটা যন্ত্রে আলাদা (CRM-এর রিভিউ)
        return ' '.app(SmsTemplates::class)->render($each ? 'preapproved_told_each' : 'preapproved_told', ['limit' => \App\Core\Support\Money::format((string) $job->preapproved_limit)], $job->smsLocale());
    }

    /** ⭐ ফাঁক ১৫ — দলে জমার একটাই SMS: কয়টা যন্ত্র, প্রথম আর শেষ জব নম্বর */
    /** @param  JobCard|null  $first  ⭐ ফাঁক ৬৬গ — দলের প্রথম কাজ: আগাম সীমা থাকলে SMS-এ সেটাও */
    public function tellTheBatch(string $customerPhone, int $count, string $firstNo, string $lastNo, ?string $locale = null, ?JobCard $first = null): void
    {
        $phone = PartyMessages::phone($customerPhone);
        if ($phone === null || ! (bool) $this->settings->get('service.sms.on_intake', true) || ! $this->sms->hasPhone()) {
            return;
        }

        $this->sms->queue($phone, app(\App\Modules\Service\Services\SmsTemplates::class)->render('batch_received', [
            'company' => (string) (CompanyContext::id() !== null ? \App\Models\Company::query()->find(CompanyContext::id())?->name() : ''),
            'count' => $count, 'first' => $firstNo, 'last' => $lastNo,
        ], $locale).($first === null ? '' : $this->limitTold($first, each: true)), SmsOutbox::PARTY); // ⓘ দলের বাছা ভাষায় (abos-64)
    }
}
