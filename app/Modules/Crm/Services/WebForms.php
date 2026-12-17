<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Models\WebFormEntry;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ConsentSource;
use App\Modules\Crm\Support\ConsentState;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * CRM C5 — ওয়েবসাইটের ফর্ম থেকে লিড (NEXUS CrmWebForms থেকে, nexus-kit/crm):
 *
 * - প্রতিটা জমা খাতায় থাকে (crm_web_form_entries): lead · duplicate · spam · limited · invalid।
 * - ফাঁদের ঘর ("website") ভরা থাকলে স্প্যাম — লিড হয় না। একই ঠিকানা (IP-এর hash, IP নিজে রাখা হয় না)
 *   এক ঘণ্টায় per_hour_limit-এর বেশি জমা দিলে "limited"।
 * - একই মোবাইলের খোলা লিড গত ৩০ দিনে থাকলে নতুন লিড নয় — আগেরটায় জোড়ে ("duplicate")।
 * - লিড খোলে Sales-এর LeadService দিয়েই (ইঞ্জিন একটাই) — বণ্টনের নিয়মও সেখানেই চলে; লেখক = ফর্মের মালিক।
 * - সম্মতির বাক্স টিক থাকলে, ফর্মের সম্মতির লেখা প্রমাণ হিসেবে, ConsentRegister-এ "হ্যাঁ" লেখা হয় — ফর্মের শাখায়।
 */
final class WebForms
{
    public const DUPLICATE_DAYS = 30;

    public function __construct(
        private readonly LeadService $leads,
        private readonly ConsentRegister $consent,
    ) {}

    /** @param array{branch_id:int, name:string, owner_user_id:int, consent_text?:?string, thank_you?:?string, per_hour_limit?:?int} $data */
    public function create(int $companyId, array $data): WebForm
    {
        $this->mustBe(trim((string) ($data['name'] ?? '')) !== '', 'A form needs a name.');
        $this->mustBe((int) ($data['branch_id'] ?? 0) > 0, 'A form brings leads to one branch.');
        $owner = User::query()->whereKey((int) ($data['owner_user_id'] ?? 0))->first();
        $this->mustBe($owner !== null && (bool) $owner->is_active, 'A form needs an active owner.');

        return WebForm::query()->create([
            'company_id' => $companyId,
            'branch_id' => (int) $data['branch_id'],
            'name' => trim((string) $data['name']),
            'token' => Str::random(40),
            'consent_text' => ($data['consent_text'] ?? '') !== '' ? (string) $data['consent_text'] : null,
            'thank_you' => ($data['thank_you'] ?? '') !== '' ? (string) $data['thank_you'] : null,
            'per_hour_limit' => max(1, (int) ($data['per_hour_limit'] ?? 5)),
            'is_active' => true,
            'owner_user_id' => $owner->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $utm  utm_source/medium/campaign/term/content — কোন বিজ্ঞাপন বা লিংক থেকে (ল্যান্ডিং পেজ)
     */
    public function submit(string $token, array $payload, ?string $ip = null, ?CarbonImmutable $now = null, ?int $landingPageId = null, array $utm = []): WebFormEntry
    {
        $now ??= CarbonImmutable::now();
        $form = WebForm::query()->withoutGlobalScopes()->where('token', $token)->first();
        if ($form === null || ! $form->is_active) {
            throw new LogicException('This form is not taking answers.');
        }

        // ⓘ ফর্ম বাইরের মানুষ জমা দেন — কোনো লগইন নেই, তাই কোম্পানি ফর্ম থেকে
        return CompanyContext::forCompany((int) $form->company_id, fn () => $this->take($form, $payload, $ip, $now, $landingPageId, $utm));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $utm
     */
    private function take(WebForm $form, array $payload, ?string $ip, CarbonImmutable $now, ?int $landingPageId = null, array $utm = []): WebFormEntry
    {
        $utm = array_filter(array_map(fn ($v) => is_scalar($v) ? Str::limit(trim((string) $v), 100, '') : null,
            array_intersect_key($utm, array_flip(['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content']))), fn ($v) => $v !== null && $v !== '');
        $keep = array_intersect_key($payload, array_flip(['name', 'phone', 'email', 'company', 'message', 'consent', 'website']));
        $keep = array_map(fn ($v) => is_scalar($v) ? Str::limit((string) $v, 1000, '') : null, $keep);
        $ipHash = $ip !== null && $ip !== '' ? hash('sha256', $form->id.'|'.$ip) : null;
        $entry = fn (string $status, ?int $leadId = null) => WebFormEntry::query()->create([
            'company_id' => $form->company_id, 'form_id' => $form->id, 'landing_page_id' => $landingPageId,
            'payload' => $keep, 'utm' => $utm === [] ? null : $utm, 'ip_hash' => $ipHash,
            'status' => $status, 'lead_id' => $leadId, 'at' => $now,
        ]);

        if (trim((string) ($keep['website'] ?? '')) !== '') {
            return $entry('spam');
        }
        if ($ipHash !== null) {
            $recent = WebFormEntry::query()->withoutGlobalScopes()->where('form_id', $form->id)->where('ip_hash', $ipHash)
                ->where('at', '>', $now->subHour())->count();
            if ($recent >= (int) $form->per_hour_limit) {
                return $entry('limited');
            }
        }

        $name = trim((string) ($keep['name'] ?? ''));
        $phone = ConsentRegister::phone($keep['phone'] ?? null);
        $email = ConsentRegister::email($keep['email'] ?? null);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $email = null;
        }
        if ($name === '' || ($phone === null && $email === null)) {
            return $entry('invalid');
        }

        $this->recordConsent($form, $keep, $phone, $email, $now);

        $existing = $this->openLeadFor((int) $form->company_id, $phone, $email, $now);
        if ($existing !== null) {
            return $entry('duplicate', (int) $existing->id);
        }

        $owner = User::query()->findOrFail($form->owner_user_id);
        $message = trim((string) ($keep['message'] ?? ''));
        $lead = $this->leads->create([
            'name' => trim((string) ($keep['company'] ?? '')) !== '' ? trim((string) $keep['company']) : $name,
            'contact_person' => $name,
            'phone' => $phone,
            'email' => $email,
            'source' => 'web_form',
            'notes' => Str::limit(trim($form->name.($message !== '' ? ': '.$message : '')
                .($utm !== [] ? ' ['.implode(', ', array_map(fn ($k, $v) => $k.'='.$v, array_keys($utm), $utm)).']' : '')), 1000, ''),
        ], $owner);

        return $entry('lead', (int) $lead->id);
    }

    public function close(WebForm $form): void
    {
        $form->is_active = false;
        $form->save();
    }

    /** একই মোবাইল বা ইমেইলের খোলা লিড, গত ৩০ দিনে — ওয়েব-ফর্ম, বুকিং, ইভেন্ট সবাই এটাই ডাকে (এক নিয়ম) */
    public function openLeadFor(int $companyId, ?string $phone, ?string $email, ?CarbonImmutable $now = null): ?Lead
    {
        return Lead::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])
            ->where('created_at', '>=', ($now ?? CarbonImmutable::now())->subDays(self::DUPLICATE_DAYS))
            ->where(function ($q) use ($phone, $email) {
                if ($phone !== null) {
                    $q->orWhere('phone', $phone);
                }
                if ($email !== null) {
                    $q->orWhere('email', $email);
                }
            })
            ->orderBy('id')->first();
    }

    /** @param array<string, ?string> $keep */
    private function recordConsent(WebForm $form, array $keep, ?string $phone, ?string $email, CarbonImmutable $now): void
    {
        if ($form->consent_text === null || ! in_array(strtolower(trim((string) ($keep['consent'] ?? ''))), ['1', 'yes', 'on', 'true'], true)) {
            return;
        }
        foreach ([[ConsentChannel::SMS, $phone], [ConsentChannel::EMAIL, $email]] as [$channel, $address]) {
            if ($address === null) {
                continue;
            }
            $this->consent->record(
                $channel, ConsentState::OPT_IN, ConsentSource::FORM,
                branchId: (int) $form->branch_id,
                phone: $channel === ConsentChannel::SMS ? $address : null,
                email: $channel === ConsentChannel::EMAIL ? $address : null,
                proof: Str::limit($form->name.': '.$form->consent_text, 250, ''),
                saidAt: $now,
            );
        }
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
