<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Services\PermissionSyncer;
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
use Illuminate\Support\Facades\DB;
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
    use ReadsTheRowUnderLock;

    public const DUPLICATE_DAYS = 30;

    /** ⓘ sal_leads-এর ঘরের মাপ */
    public const NAME_MAX = 191;

    public const PHONE_MAX = 32;

    public const EMAIL_MAX = 200;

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
        if ($form === null || ! $form->is_active || ! CompanyContext::forCompany((int) $form->company_id, function () use ($form): bool {
            CompanyContext::set((int) $form->company_id, $form->branch_id === null ? null : (int) $form->branch_id);

            return app(\App\Modules\Crm\Support\ModulesOn::class)->guestDoorOpen();
        })) {
            // ⛔ কোম্পানি স্থগিত বা বন্ধ, শাখা বন্ধ, বা CRM বন্ধ — ফর্ম উত্তর নেয় না ([[ModulesOn::guestDoorOpen()]])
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

        /* ⛔ লিডের ঘরের মাপে (sal_leads: name/contact_person 191, phone 32, email 200) — বড় লেখায় ৫০০ নয় */
        $name = Str::limit(trim((string) ($keep['name'] ?? '')), self::NAME_MAX, '');
        $company = Str::limit(trim((string) ($keep['company'] ?? '')), self::NAME_MAX, '');
        $phone = ConsentRegister::phone($keep['phone'] ?? null);
        $email = ConsentRegister::email($keep['email'] ?? null);
        if ($phone !== null && strlen($phone) > self::PHONE_MAX) {
            $phone = null;
        }
        if ($email !== null && (strlen($email) > self::EMAIL_MAX || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $email = null;
        }
        if ($name === '' || ($phone === null && $email === null)) {
            return $entry('invalid');
        }

        /* ⛔ লিডের মালিক আগে — না পেলে ফর্ম বন্ধের মতো (৪০৪), আর তখন সম্মতিও লেখা হয় না */
        $owner = $this->leadOwner($form);
        if ($owner === null) {
            throw new LogicException('This form is not taking answers.');
        }

        /* ⛔ সম্মতি, লিড আর খাতার সারি — সব একসাথে, নয়তো কিছুই নয় */
        return DB::transaction(function () use ($form, $keep, $phone, $email, $now, $entry, $owner, $name, $company, $utm): WebFormEntry {
            $this->recordConsent($form, $keep, $phone, $email, $now);

            /* ⛔ ফর্মের শাখা, না থাকলে কোম্পানির মূল শাখা — মিল খোঁজা আর নতুন লিড একই শাখায় (abos-64, ১৯ ডিসেম্বর ২০২৬) */
            $branchId = $form->branch_id !== null ? (int) $form->branch_id
                : (int) (\App\Models\Company::query()->find((int) $form->company_id)?->defaultBranch()?->id ?? 0);
            $existing = $this->openLeadFor((int) $form->company_id, $phone, $email, $now, $branchId ?: null);
            if ($existing !== null) {
                return $entry('duplicate', (int) $existing->id);
            }

            $message = trim((string) ($keep['message'] ?? ''));
            $lead = $this->leads->create([
                'name' => $company !== '' ? $company : $name,
                'contact_person' => $name,
                'phone' => $phone,
                'email' => $email,
                'source' => 'web_form',
                /* ⛔ লিড বসে ফর্মের শাখায় (ফর্মে শাখা না থাকলে কোম্পানির মূল শাখা) */
                'branch_id' => $branchId ?: null,
                'notes' => Str::limit(trim($form->name.($message !== '' ? ': '.$message : '')
                    .($utm !== [] ? ' ['.implode(', ', array_map(fn ($k, $v) => $k.'='.$v, array_keys($utm), $utm)).']' : '')), 1000, ''),
            ], $owner, true);

            return $entry('lead', (int) $lead->id);
        });
    }

    /**
     * ফর্মের মালিক যদি এখনো এই কোম্পানিতে চালু থাকেন — তিনি; নইলে কোম্পানির চালু Super Admin; কেউ না থাকলে null।
     * ⓘ teams চালু — model_has_roles.company_id ধরে, কারণ বাইরের জমায় লগইন নেই।
     */
    private function leadOwner(WebForm $form): ?User
    {
        $companyId = (int) $form->company_id;
        $active = fn ($q) => $q->where('users.is_active', true)
            ->whereExists(fn ($m) => $m->selectRaw('1')->from('company_user')->whereColumn('company_user.user_id', 'users.id')
                ->where('company_user.company_id', $companyId)->where('company_user.is_active', true));

        if ($form->owner_user_id !== null) {
            $user = User::query()->whereKey($form->owner_user_id)->where($active)->first();
            if ($user !== null) {
                return $user;
            }
        }

        return User::query()->where($active)
            ->whereExists(fn ($m) => $m->selectRaw('1')->from('model_has_roles as mr')->join('roles as r', 'r.id', '=', 'mr.role_id')
                ->whereColumn('mr.model_id', 'users.id')->where('mr.model_type', (new User)->getMorphClass())
                ->where('mr.company_id', $companyId)->where('r.name', PermissionSyncer::SUPER_ADMIN_ROLE))
            ->orderBy('users.id')->first();
    }

    public function close(WebForm $form): void
    {
        DB::transaction(function () use ($form): void {
            $this->lockFresh($form);
            $form->is_active = false;
            $form->save();
        });
    }

    /**
     * একই মোবাইল বা ইমেইলের খোলা লিড, গত ৩০ দিনে — ওয়েব-ফর্ম, বুকিং, ইভেন্ট সবাই এটাই ডাকে (এক নিয়ম)।
     * ⛔ শাখা দিলে সেই শাখারই লিড — একই মানুষ প্রতি শাখায় আলাদা খাতা, অন্য শাখার লিডে জোড়া হয় না।
     */
    public function openLeadFor(int $companyId, ?string $phone, ?string $email, ?CarbonImmutable $now = null, ?int $branchId = null): ?Lead
    {
        $digits = $phone !== null ? (string) preg_replace('/\D+/', '', $phone) : '';
        $tail = strlen($digits) >= 10 ? substr($digits, -10) : null;

        return Lead::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])
            ->where('created_at', '>=', ($now ?? CarbonImmutable::now())->subDays(self::DUPLICATE_DAYS))
            ->where(function ($q) use ($phone, $email, $tail) {
                if ($phone !== null) {
                    $q->orWhere('phone', $phone);
                    /* ⭐ ৪৭ — নকলের একই চাবি ([[LeadDuplicates]]): মোবাইলের শেষ ১০ অঙ্ক, তাই "+880…" আর "0…" একই মানুষ */
                    if ($tail !== null) {
                        $q->orWhere('phone', 'like', '%'.implode('%', str_split($tail))); // ⛔ ফাঁক-ড্যাশসহ লেখা নম্বরও (rt21v2)
                    }
                }
                if ($email !== null) {
                    $q->orWhere('email', $email);
                }
            })
            ->orderBy('id')->limit(50)->get()
            /* ⓘ ঢিলা খোঁজার পরে পাকা মেলানো — একই শেষ দশ অঙ্ক, বা একই নম্বর, বা একই ইমেইল */
            ->first(fn (Lead $lead): bool => ($phone !== null && ((string) $lead->phone === $phone
                    || ($tail !== null && substr((string) preg_replace('/\D+/', '', (string) $lead->phone), -10) === $tail)))
                || ($email !== null && (string) $lead->email === $email));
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
                // ⓘ নামসহ — এটা সম্মতির খাতা, অডিটের কাজ নয় (অডিটের নাম-পাহারা এখানে খাটে না)
                channel: $channel, state: ConsentState::OPT_IN, source: ConsentSource::FORM,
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
