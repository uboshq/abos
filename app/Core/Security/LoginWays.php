<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\User;

/**
 * ⭐ লগইনের উপায় — কোম্পানির নীতি (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৮: "প্রতিটা কোম্পানি নিজে ঠিক
 * করে — কোডে নয়")।
 *
 * ⓘ নতুন টেবিল নয় — কোম্পানির সেটিং-সারি ([[SettingsService]]), বদলায় সিস্টেম প্রশাসন › লগইন নিরাপত্তা › লগইনের উপায়
 * ([[LoginWaysController]])। ⛔ ABOS-এ আলাদা `SecurityPolicy` মডেল নেই — কোম্পানির নীতি মানেই কোম্পানির সেটিং।
 *
 * ── লগইনের দরজায় কোন কোম্পানি ─────────────────────────────────────
 * দরজায় এখনো কোম্পানি বসেনি; মানুষটা যে কোম্পানিতে নামবেন, তার নীতি — [[ResolveCompanyContext]]-এর একই নিয়ম:
 * চলতি কোম্পানি, সেটায় ঢোকার অধিকার না থাকলে প্রথম চালু কোম্পানি।
 *
 * ── Google, Microsoft, অফিসের SSO, অ্যাপের PIN (মালিকের আদেশ, ৮ ডিসেম্বর ২০২৬) ───────────
 * প্রথম তিনটা সেটিং-সারি নয় — কোম্পানির নিজের অ্যাপ ([[SsoApp]], [[SingleSignOn]]); চালু মানে অ্যাপ বসানো আর চালু।
 * অ্যাপের PIN সাধারণ সুইচ ([[APP_PIN]], [[AppPin]])। ⓘ আগের "শীঘ্রই আসছে" (`SOON`) আর নেই — সব বানানো।
 * পাসওয়ার্ড সবসময় খোলা — বন্ধ করা যায় না, যাতে ফোন হারালেও কেউ আটকে না থাকেন।
 */
final class LoginWays
{
    /** আঙুল বা মুখ (passkey) — কোম্পানি ধরে; বন্ধ হলে ঢোকা, প্রস্তাব, নতুন চাবি — তিনটাই বন্ধ */
    public const PASSKEY = 'security.login.passkey';

    /**
     * লগইন পাতায় "মনে রাখুন" শুরু থেকে টিক কি না — ⓘ গোটা ব্যবস্থার (`scope => product`): ঘরটা দেখা যায় নাম লেখার আগেই,
     * তখন কোনো কোম্পানি জানা নেই।
     */
    public const REMEMBER_DEFAULT = 'security.login.remember_default';

    /**
     * ফোনে QR দিয়ে কম্পিউটারে ঢোকা (পর্দা ২১–২২, [[QrSignIn]]) — কোম্পানি ধরে; ফোনে মানুষটা যে কোম্পানিতে, তার নীতি।
     * বন্ধ হলে ফোনের অনুমোদনের পাতা "এই কোম্পানিতে বন্ধ" বলে, কম্পিউটার ঢোকে না।
     */
    public const QR = 'security.login.qr';

    /**
     * ⭐ ফোনের অ্যাপ PIN দিয়ে খোলে (নমুনা, পর্দা ২৩; [[AppPin]]) — কোম্পানি ধরে; বন্ধ হলে নতুন PIN বসে না আর পুরনো PIN-এ
     * খোলে না (পাসওয়ার্ড লাগে)।
     */
    public const APP_PIN = 'security.login.app_pin';

    public function __construct(private readonly SettingsService $settings) {}

    /** এই মানুষ আঙুল/মুখ দিয়ে ঢুকতে পারেন কি না — যে কোম্পানিতে নামবেন তার নীতি */
    public function passkeyFor(User $user): bool
    {
        $company = $this->companyOf($user);

        if ($company === null) {
            return (bool) $this->settings->get(self::PASSKEY, true);
        }

        return (bool) CompanyContext::forCompany($company, fn () => $this->settings->get(self::PASSKEY, true));
    }

    /** চলতি কোম্পানির নীতি — পাতার ভিতরে (প্রস্তাব, আমার ডিভাইস) */
    public function passkeyHere(): bool
    {
        return (bool) $this->settings->get(self::PASSKEY, true);
    }

    /** এই কোম্পানিতে QR দিয়ে ঢোকা চালু কি না — ফোনের কোম্পানি ([[QrSignIn::scan()]]) */
    public function qrIn(int $companyId): bool
    {
        return (bool) CompanyContext::forCompany($companyId, fn () => $this->settings->get(self::QR, true));
    }

    /** এই কোম্পানিতে অ্যাপের PIN চালু কি না — ফোনের কোম্পানি ([[AppPin]]) */
    public function appPinIn(int $companyId): bool
    {
        return (bool) CompanyContext::forCompany($companyId, fn () => $this->settings->get(self::APP_PIN, true));
    }

    public function rememberByDefault(): bool
    {
        return (bool) $this->settings->get(self::REMEMBER_DEFAULT, false);
    }

    /** [[ResolveCompanyContext]]-এর একই বাছাই — লগইনের আগে, কিছু না বদলে */
    private function companyOf(User $user): ?int
    {
        $current = $user->current_company_id;

        if ($current !== null && $user->canAccessCompany((int) $current)) {
            return (int) $current;
        }

        $first = $user->companies()->where('companies.is_active', true)->orderBy('companies.id')->value('companies.id');

        return $first === null ? null : (int) $first;
    }
}
