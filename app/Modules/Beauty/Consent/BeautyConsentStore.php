<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Consent;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Engines\Consent\Contracts\ConsentStore;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Beauty\Models\Consent;
use App\Modules\Beauty\Models\ConsentForm;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * ⭐ বিউটির সম্মতির ডাটা — `bw_consent_forms`, `bw_consents`, SMS-এ লিংক, অডিটে দেখার লগ ([[ConsentStore]]; module.php 'bindings')।
 * ⓘ নিয়ম (সংস্করণ, বাধ্যতামূলক উত্তর, সই, শুরুর আগের যাচাই) সব [[\App\Core\Engines\Consent\ConsentEngine]]-এ।
 */
final class BeautyConsentStore implements ConsentStore
{
    public function form(int $formId): ?array
    {
        $f = ConsentForm::query()->find($formId);

        return $f === null ? null : [
            'id' => (int) $f->id, 'name' => (string) $f->name, 'version' => (int) $f->version, 'questions' => (array) $f->questions,
            'photo_question' => (bool) $f->photo_question, 'is_active' => (bool) $f->is_active,
        ];
    }

    public function saveForm(?int $formId, array $attrs): int
    {
        if ($formId === null) {
            return (int) ConsentForm::query()->create([...$attrs, 'company_id' => CompanyContext::id(), 'created_by' => $attrs['created_by'] ?? auth()->id()])->id;
        }
        unset($attrs['created_by']);
        ConsentForm::query()->findOrFail($formId)->update($attrs);

        return $formId;
    }

    public function createConsent(array $row): int
    {
        return (int) Consent::query()->create([
            'company_id' => CompanyContext::id(), 'branch_id' => $row['branch_id'], 'form_id' => $row['form_id'], 'version' => $row['version'],
            'questions' => $row['questions'], 'customer_id' => $row['customer_id'] ?? null, 'appointment_id' => $row['booking_id'] ?? null,
            'queue_ticket_id' => $row['ticket_id'] ?? null,
            'signer_name' => filled($row['signer_name'] ?? null) ? mb_substr(trim((string) $row['signer_name']), 0, 80) : null,
            'phone' => $row['phone'], 'token_hash' => $row['token_hash'], 'expires_at' => $row['expires_at'], 'created_by' => $row['created_by'] ?? auth()->id(),
        ])->id;
    }

    public function lockedConsent(int $consentId): ?array
    {
        $c = Consent::query()->withoutGlobalScope('user-branch')->lockForUpdate()->find($consentId);

        return $c === null ? null : [
            'id' => (int) $c->id, 'form_id' => (int) $c->form_id, 'version' => (int) $c->version, 'questions' => (array) $c->questions,
            'signed_at' => $c->signed_at === null ? null : CarbonImmutable::instance($c->signed_at), 'phone' => $c->phone,
        ];
    }

    public function writeSigned(int $consentId, array $answers, string $signature, string $signerName, bool $photoConsent): void
    {
        Consent::query()->withoutGlobalScope('user-branch')->findOrFail($consentId)->forceFill([
            'answers' => $answers, 'signature' => $signature, 'signer_name' => $signerName, 'photo_consent' => $photoConsent, 'signed_at' => Carbon::now(),
        ])->save();
    }

    public function signedFormIds(int $bookingId): array
    {
        return Consent::query()->withoutGlobalScope('user-branch')->where('appointment_id', $bookingId)->whereNotNull('signed_at')
            ->pluck('form_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function sendLink(int $consentId, string $url): void
    {
        $c = Consent::query()->withoutGlobalScope('user-branch')->with('form')->findOrFail($consentId);
        if ($c->phone === null) {
            return;
        }
        app(SmsOutboxService::class)->queue($c->phone, __('beauty::foh.consent.sms', ['form' => (string) $c->form?->name, 'link' => $url]),
            'beauty.consent', (int) $c->id);
        $c->forceFill(['sent_at' => Carbon::now()])->save();
    }

    public function logSensitiveView(int $consentId, ?int $userId): void
    {
        app(AuditEngine::class)->recordAction(Consent::query()->withoutGlobalScope('user-branch')->findOrFail($consentId), 'viewed');
    }

    public function renewToken(int $consentId, string $tokenHash, \DateTimeInterface $expiresAt): void
    {
        Consent::query()->withoutGlobalScope('user-branch')->findOrFail($consentId)->forceFill(['token_hash' => $tokenHash, 'expires_at' => $expiresAt])->save();
    }

    /** গ্রাহকের পূরণের ঠিকানা — কোম্পানির কোড + অনুমানযোগ্য নয় এমন চাবি (খোলা চাবি কেবল এখানে, লেখায় নয়) */
    public function fillUrl(int $consentId, string $token): string
    {
        $companyId = Consent::query()->withoutGlobalScope('user-branch')->whereKey($consentId)->value('company_id');
        $code = strtolower((string) Company::query()->find($companyId)?->code);

        return route('beauty.consent.fill', ['company' => $code, 'token' => $token]);
    }
}
