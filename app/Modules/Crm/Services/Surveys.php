<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Support\DocumentStatus;
use App\Modules\Crm\Models\DeskSetting;
use App\Modules\Crm\Models\Survey;
use App\Modules\Crm\Models\SurveySetting;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Support\ModulesOn;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * সন্তুষ্টির জরিপ (CRM ধাপ C3+; NEXUS CrmSurveys-এর নিয়ম, PHP-তে নতুন করে লেখা)।
 *
 * ⭐ CSAT: টিকিট সমাধানের কয়েক ঘণ্টা পরে, ১–৫ (৪ বা ৫ = খুশি)। NPS: সম্প্রতি কিনেছেন এমন গ্রাহককে মাঝে মাঝে, ০–১০
 * (৯–১০ প্রচারক, ০–৬ সমালোচক; NPS = প্রচারকের % − সমালোচকের %)।
 * ⭐ বেশি নয়: একজনকে fatigue_days-এ একটার বেশি জরিপ নয়, NPS বছরে nps_per_year-এর বেশি নয়। না পাঠালে সারিটা
 * কারণসহ থাকে (skipped)। প্রতিটা লিংক এক মানুষের, একবারই উত্তর, মেয়াদ পেরোলে বন্ধ।
 * ⭐ কম নম্বরে কাজ: টিকিট যিনি ধরেছেন (বা ডেস্কের তত্ত্বাবধায়ক) তাঁর কাছে একটা করণীয়, গ্রাহকের নিজের কথাসহ।
 * ⓘ লিংক পাঠানো (SMS/মেইল/WhatsApp) জুড়বে ইনবক্সের ধাপে (C4) — তখন ready → sent।
 * ⓘ NPS-এর "সম্প্রতি কিনেছেন" বিক্রির পাকা বিল থেকে; বিক্রি বন্ধ থাকলে NPS কাউকে বাছে না ([[ModulesOn]])।
 */
final class Surveys
{
    public function __construct(
        private readonly Activities $activities,
        private readonly ModulesOn $modules,
    ) {}

    /** সমাধান হওয়া টিকিটে CSAT। @return int কয়টা লিংক তৈরি হল */
    public function askCsat(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $set = $this->settings($companyId);
        if (! $set->csat_enabled) {
            return 0;
        }
        $made = 0;
        $tickets = Ticket::acrossDealers()->where('company_id', $companyId)->whereIn('status', ['resolved', 'closed'])
            ->whereNotNull('resolved_at')->where('resolved_at', '<=', $now->subHours((int) $set->csat_delay_hours))
            ->whereNotExists(fn ($q) => $q->from('crm_surveys')->whereColumn('crm_surveys.ticket_id', 'crm_tickets.id')->where('crm_surveys.kind', 'csat'))
            ->orderBy('id')->limit(500)->get();
        foreach ($tickets as $ticket) {
            $skip = $this->tired($companyId, $ticket->customer_id, $ticket->contact_mobile, (int) $set->fatigue_days, $now) ? 'fatigue' : null;
            $this->write($companyId, 'csat', $ticket->branch_id, $ticket->customer_id, $ticket->contact_mobile, $ticket->id,
                $ticket->assignee_user_id, $skip, (int) $set->expires_days, $now);
            $made += $skip === null ? 1 : 0;
        }

        return $made;
    }

    /** সম্প্রতি কেনা গ্রাহকদের NPS। @return int কয়টা লিংক তৈরি হল */
    public function askNps(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $set = $this->settings($companyId);
        if (! $set->nps_enabled || ! $this->modules->on('sales')) {
            return 0;
        }
        $buyers = SalesInvoice::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', DocumentStatus::POSTED)
            ->where('trx_date', '>=', $now->subDays((int) $set->nps_active_days)->toDateString())
            ->select('customer_id', DB::raw('max(branch_id) as branch_id'))->groupBy('customer_id')->get();
        $made = 0;
        foreach ($buyers as $buyer) {
            $customerId = (int) $buyer->customer_id;
            /* ⓘ ক্লান্তির জানালায় এই গ্রাহকের কোনো NPS সারি (বাদ দেওয়াটাও) থাকলে আজ আর কিছু নয় — রোজ নতুন "বাদ" সারি নয় */
            if (Survey::acrossDealers()->where('customer_id', $customerId)->where('kind', 'nps')
                ->where('created_at', '>=', $now->subDays((int) $set->fatigue_days))->exists()) {
                continue;
            }
            $thisYear = Survey::acrossDealers()->where('customer_id', $customerId)->where('kind', 'nps')
                ->where('status', '!=', 'skipped')->where('created_at', '>=', $now->subYear())->count();
            $skip = match (true) {
                $thisYear >= (int) $set->nps_per_year => 'yearly_cap',
                $this->tired($companyId, $customerId, null, (int) $set->fatigue_days, $now) => 'fatigue',
                default => null,
            };
            $this->write($companyId, 'nps', $buyer->branch_id, $customerId, null, null, null, $skip, (int) $set->expires_days, $now);
            $made += $skip === null ? 1 : 0;
        }

        return $made;
    }

    /** গ্রাহকের উত্তর — একবারই, মেয়াদের ভেতরে। কম নম্বরে করণীয়। */
    public function answer(string $token, int $score, ?string $comment = null, ?CarbonImmutable $now = null): Survey
    {
        $now ??= CarbonImmutable::now();

        /* ⓘ মেয়াদ পেরোনো লিংক: "expired" লেখা থাকে — তাই ভুলটা লেনদেনের বাইরে ছোড়া হয়, নইলে লেখাটাও ফিরে যেত */
        $survey = DB::transaction(function () use ($token, $score, $comment, $now) {
            $survey = Survey::acrossDealers()->withoutGlobalScopes()->where('token', $token)->lockForUpdate()->first();
            if ($survey === null || in_array($survey->status, ['skipped'], true)) {
                throw new InvalidArgumentException('No such survey.');
            }
            if ($survey->status === 'answered') {
                throw new LogicException('This survey was already answered.');
            }
            if ($survey->status === 'expired' || ($survey->expires_at !== null && $now->greaterThan($survey->expires_at))) {
                $survey->forceFill(['status' => 'expired'])->save();

                return null;
            }
            [$min, $max] = $survey->kind === 'csat' ? [1, 5] : [0, 10];
            if ($score < $min || $score > $max) {
                throw new InvalidArgumentException("The score is {$min} to {$max}.");
            }
            $survey->forceFill(['status' => 'answered', 'answered_at' => $now, 'score' => $score, 'comment' => $comment !== null ? trim($comment) : null])->save();

            if ($survey->kind === 'csat' && $survey->ticket_id !== null) {
                $ticket = Ticket::acrossDealers()->withoutGlobalScopes()->whereKey($survey->ticket_id)->first();
                $ticket?->forceFill(['csat_score' => $score])->save();
            }

            $set = $this->settings((int) $survey->company_id);
            $low = $survey->kind === 'csat' ? $score <= (int) $set->csat_low_score : $score <= (int) $set->nps_low_score;
            $owner = $survey->owner_user_id
                ?? DeskSetting::query()->withoutGlobalScopes()->where('company_id', $survey->company_id)->value('supervisor_user_id');
            if ($low && $survey->customer_id !== null && $owner !== null) {
                $todo = $this->activities->schedule([
                    'kind' => 'todo',
                    'subject' => strtoupper($survey->kind).' '.$score.' — call the customer back',
                    'due_at' => $now->addDay(),
                    'owner_user_id' => (int) $owner,
                    'customer_id' => (int) $survey->customer_id,
                    'description' => $survey->comment,
                ], (int) $owner);
                $survey->forceFill(['followup_activity_id' => $todo->id])->save();
            }

            return $survey;
        });

        if ($survey === null) {
            throw new LogicException('This survey link has expired.');
        }

        /* ⓘ নিয়মে চলা কাজ — কম নম্বরে চিহ্ন, SMS ইত্যাদি কোম্পানি নিজে লেখে ([[Workflows]]) */
        app(Workflows::class)->fire('survey.answered', $survey, $now);

        return $survey;
    }

    /**
     * ⭐ তৈরি লিংক পাঠানো — SMS-এর সারিতে ([[SmsOutboxService]], ABOS-এর এক পথ)। ready → sent।
     * ⛔ গ্রাহক SMS-এ "না" বলে থাকলে পাঠানো নয় — সারিটা কারণসহ বাদ (opted_out)। নম্বর না থাকলে বাদ (no_phone)।
     * ⓘ SMS পাঠানোর ফোন চালু না থাকলে কিছুই নয় — লিংক ready থাকে, ফোন এলে যায় (মেয়াদের ভেতরে)।
     *
     * @return int কয়টা গেল
     */
    public function send(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $sms = app(\App\Core\Services\SmsOutboxService::class);
        if (! $sms->hasPhone()) {
            return 0;
        }
        $register = app(ConsentRegister::class);
        $n = 0;
        foreach (Survey::acrossDealers()->withoutGlobalScopes()->where('company_id', $companyId)->where('status', 'ready')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))->orderBy('id')->limit(200)->get() as $survey) {
            $customer = $survey->customer_id !== null ? \App\Modules\Customer\Models\Customer::query()->withoutGlobalScopes()->find($survey->customer_id) : null;
            $phone = $customer?->phone ?: $survey->mobile;
            if ($customer !== null && $register->standing($customer, \App\Modules\Crm\Support\ConsentChannel::SMS)?->state === \App\Modules\Crm\Support\ConsentState::OPT_OUT) {
                $survey->forceFill(['status' => 'skipped', 'skip_reason' => 'opted_out'])->save();

                continue;
            }
            if (blank($phone)) {
                $survey->forceFill(['status' => 'skipped', 'skip_reason' => 'no_phone'])->save();

                continue;
            }
            $sms->queue((string) $phone, __('crm::survey.sms_'.$survey->kind, ['url' => route('crm.survey.public', $survey->token)]), 'crm_survey', (int) $survey->id);
            $survey->forceFill(['status' => 'sent', 'sent_at' => $now])->save();
            $n++;
        }

        return $n;
    }

    /** মেয়াদ পেরোনো লিংক বন্ধ। @return int কয়টা */
    public function expire(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $n = 0;
        foreach (Survey::acrossDealers()->where('company_id', $companyId)->whereIn('status', ['ready', 'sent'])
            ->where('expires_at', '<', $now)->get() as $survey) {
            $survey->forceFill(['status' => 'expired'])->save();
            $n++;
        }

        return $n;
    }

    /** @return array{nps:?int, answers:int, promoters:int, passives:int, detractors:int} */
    public function nps(int $companyId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $scores = Survey::acrossDealers()->where('company_id', $companyId)->where('kind', 'nps')->where('status', 'answered')
            ->whereBetween('answered_at', [$from->startOfDay(), $to->endOfDay()])->pluck('score')->map(fn ($s) => (int) $s);
        $n = $scores->count();
        $p = $scores->filter(fn ($s) => $s >= 9)->count();
        $d = $scores->filter(fn ($s) => $s <= 6)->count();

        return ['nps' => $n === 0 ? null : (int) round(100 * $p / $n) - (int) round(100 * $d / $n),
            'answers' => $n, 'promoters' => $p, 'passives' => $n - $p - $d, 'detractors' => $d];
    }

    /** @return array{satisfied_pct:?int, answers:int} CSAT — ৪ বা ৫ খুশি */
    public function csat(int $companyId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $scores = Survey::acrossDealers()->where('company_id', $companyId)->where('kind', 'csat')->where('status', 'answered')
            ->whereBetween('answered_at', [$from->startOfDay(), $to->endOfDay()])->pluck('score')->map(fn ($s) => (int) $s);
        $n = $scores->count();

        return ['satisfied_pct' => $n === 0 ? null : (int) round(100 * $scores->filter(fn ($s) => $s >= 4)->count() / $n), 'answers' => $n];
    }

    /** ⛔ নিয়ম না রাখা কোম্পানিতে CSAT আর NPS দুটোই বন্ধ — মালিক নিজে চালু করেন (১৮ ডিসেম্বর ২০২৬) */
    public function settings(int $companyId): SurveySetting
    {
        return SurveySetting::query()->withoutGlobalScopes()->where('company_id', $companyId)->first()
            ?? new SurveySetting(['company_id' => $companyId, 'csat_enabled' => false, 'csat_delay_hours' => 2, 'csat_low_score' => 2,
                'nps_enabled' => false, 'nps_active_days' => 90, 'nps_per_year' => 2, 'nps_low_score' => 6, 'fatigue_days' => 30, 'expires_days' => 7]);
    }

    private function tired(int $companyId, ?int $customerId, ?string $mobile, int $days, CarbonImmutable $now): bool
    {
        if ($customerId === null && blank($mobile)) {
            return false;
        }

        return Survey::acrossDealers()->where('company_id', $companyId)->where('status', '!=', 'skipped')
            ->where('created_at', '>=', $now->subDays($days))
            ->where(fn ($q) => $customerId !== null ? $q->where('customer_id', $customerId) : $q->where('mobile', $mobile))
            ->exists();
    }

    private function write(int $companyId, string $kind, mixed $branchId, mixed $customerId, ?string $mobile, ?int $ticketId,
        mixed $ownerId, ?string $skip, int $expiresDays, CarbonImmutable $now): Survey
    {
        return Survey::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'kind' => $kind,
            'customer_id' => $customerId,
            'mobile' => $mobile,
            'ticket_id' => $ticketId,
            'owner_user_id' => $ownerId,
            'token' => $skip === null ? Str::random(40) : null,
            'status' => $skip === null ? 'ready' : 'skipped',
            'expires_at' => $skip === null ? $now->addDays($expiresDays) : null,
            'skip_reason' => $skip,
        ]);
    }
}
