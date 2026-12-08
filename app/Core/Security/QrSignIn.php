<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Services\LoginPlace;
use App\Models\Company;
use App\Models\User;
use App\Modules\Assistant\Support\Device;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * ⭐ ফোন দিয়ে কম্পিউটারে ঢোকা — QR আর সংখ্যা মেলানো (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২১–২২;
 * WhatsApp Web-এর মতো, Microsoft Authenticator-এর number matching)।
 *
 * ── পথ ───────────────────────────────────────────────────────────────
 *   ১. কম্পিউটার ([[start()]]): এককালীন চাবি, QR-এ ঠিকানা `/qr/{token}`; চাবির হ্যাশ এই কম্পিউটারের সেশনে — অন্য কেউ
 *      একই চাবি দিয়ে ঢুকতে পারে না। ৬০ সেকেন্ডে বদলায়।
 *   ২. ফোন ([[scan()]]): আগে থেকে ঢোকা মানুষ স্ক্যান করেন — কোন ব্রাউজার, কোথা থেকে, কোন কোম্পানি দেখেন; কম্পিউটারের
 *      পর্দায় তখন দুই অঙ্কের সংখ্যা ওঠে।
 *   ৩. ফোন ([[approve()]]): তিনটা সংখ্যার মধ্যে কম্পিউটারেরটা বেছে "অনুমোদন"। ⛔ ভুল সংখ্যা = বাতিল, দ্বিতীয় চেষ্টা নেই —
 *      নকল সাইটে আসল QR দেখানো আক্রমণকারী সংখ্যাটা জানে না।
 *   ৪. কম্পিউটার ([[finish()]]): অনুমোদিত চাবি একবারই ভাঙানো যায় (`Cache::add` — দুই ডাক একসাথে এলেও একটাই জেতে)।
 *
 * ⓘ নতুন টেবিল নয় — চাবি এক-দুই মিনিটের, তাই ক্যাশে; ⛔ চাবি নিজে কোথাও জমা থাকে না, কেবল sha256। অনুমোদন আর
 * প্রত্যাখ্যান মানুষটার অডিটে ([[AuditEngine]]), আর ঢোকাটা `login_history`-তে (নিয়ামক)।
 * ⓘ কোম্পানি: ফোনে মানুষটা যে কোম্পানিতে, কম্পিউটারও সেখানে নামে; সেই কোম্পানির নীতি বন্ধ হলে ([[LoginWays::QR]]) ফোনে না।
 */
final class QrSignIn
{
    /** QR কতক্ষণ চলে — তারপর কম্পিউটার নতুনটা চায় (নমুনা: "৬০ সেকেন্ডে নতুন কোড") */
    public const SECONDS = 60;

    /** স্ক্যানের পরে অনুমোদনের সময় — সংখ্যা খুঁজে বাছতে */
    public const DECIDE_SECONDS = 120;

    /** কম্পিউটারের সেশনে চাবির হ্যাশ */
    public const SESSION = 'login.qr';

    /** চাবির দৈর্ঘ্য — ৩২ বাইট, base64url (web-handoff-এর একই মাপ) */
    public const TOKEN_PATTERN = '[A-Za-z0-9_-]{43}';

    public function __construct(
        private readonly AuditEngine $audit,
        private readonly LoginWays $ways,
        private readonly LoginPlace $place,
    ) {}

    /**
     * নতুন QR — আগের অপেক্ষা থাকলে মুছে।
     *
     * @return array{token: string, seconds: int}
     */
    public function start(Request $request): array
    {
        $this->dropWaiting($request);

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $hash = hash('sha256', $token);
        $number = random_int(10, 99);

        $this->put($hash, [
            'state' => 'waiting',
            'number' => $number,
            'choices' => $this->choices($number),
            'browser' => Device::name($request->userAgent()),
            'geo' => $this->place->fromRequest($request),
            'until' => now()->getTimestamp() + self::SECONDS,
        ], self::SECONDS + 5);

        $request->session()->put(self::SESSION, $hash);

        return ['token' => $token, 'seconds' => self::SECONDS];
    }

    /**
     * কম্পিউটারের প্রশ্ন — "কী হলো?" ⓘ সংখ্যাটা কেবল স্ক্যানের পরে, আর কেবল এই সেশনকে।
     *
     * @return array{state: string, number?: int}
     */
    public function status(Request $request): array
    {
        $record = $this->mine($request);

        if ($record === null) {
            return ['state' => 'expired'];
        }

        return match ($record['state']) {
            'scanned' => ['state' => 'scanned', 'number' => (int) $record['number']],
            'approved' => ['state' => 'approved'],
            'denied' => ['state' => 'denied'],
            default => ['state' => 'waiting'],
        };
    }

    /**
     * ফোনে স্ক্যান — যা দেখাতে হবে, নাহলে কারণ।
     *
     * ⛔ একজন স্ক্যান করলে আর কেউ নয়; একই মানুষ আবার খুললে (পাতা নতুন করলে) একই পর্দা।
     *
     * @return array{ok: bool, reason?: string, browser?: string, place?: string|null, company?: string, choices?: list<int>}
     */
    public function scan(string $token, User $user, ?int $companyId): array
    {
        $hash = hash('sha256', $token);
        $record = $this->get($hash);

        if ($record === null || $this->late($record)) {
            return ['ok' => false, 'reason' => 'expired'];
        }

        if ($companyId === null || ! $this->ways->qrIn($companyId)) {
            return ['ok' => false, 'reason' => 'off'];
        }

        if ($record['state'] === 'waiting') {
            $record['state'] = 'scanned';
            $record['user'] = (int) $user->getKey();
            $record['company'] = $companyId;
            $record['until'] = now()->getTimestamp() + self::DECIDE_SECONDS;
            $this->put($hash, $record, self::DECIDE_SECONDS + 5);
        } elseif ((int) ($record['user'] ?? 0) !== (int) $user->getKey()) {
            return ['ok' => false, 'reason' => 'taken'];
        } elseif ($record['state'] !== 'scanned') {
            // ⓘ নিজের সিদ্ধান্তের পরে পাতা আবার খুললে — যা হয়েছিল তা-ই (approved | denied)
            return ['ok' => false, 'reason' => (string) $record['state']];
        }

        $geo = $record['geo'] ?? [];

        return [
            'ok' => true,
            'browser' => (string) $record['browser'],
            'place' => isset($geo['latitude'], $geo['longitude']) ? $this->place->nameOf((string) $geo['latitude'], (string) $geo['longitude']) : null,
            'company' => (string) (Company::query()->whereKey((int) $record['company'])->value('name_'.(app()->getLocale() === 'bn' ? 'bn' : 'en')) ?? ''),
            'choices' => array_map('intval', (array) $record['choices']),
        ];
    }

    /**
     * ফোনে "অনুমোদন" — বাছা সংখ্যা মিললে কম্পিউটার ঢুকতে পারে। ফেরে: 'approved' | 'wrong' | 'expired'।
     */
    public function approve(string $token, User $user, int $chosen): string
    {
        $hash = hash('sha256', $token);
        $record = $this->scannedBy($hash, $user);

        if ($record === null) {
            return 'expired';
        }

        if ($chosen !== (int) $record['number']) {
            $record['state'] = 'denied';
            $this->put($hash, $record, self::DECIDE_SECONDS);
            $this->audit->recordAction($user, 'qr_sign_in_refused', 'wrong number · '.$record['browser']);

            return 'wrong';
        }

        $record['state'] = 'approved';
        $this->put($hash, $record, self::DECIDE_SECONDS);
        $this->audit->recordAction($user, 'qr_sign_in_approved', (string) $record['browser']);

        return 'approved';
    }

    /** ফোনে "না, আমি নই" */
    public function deny(string $token, User $user): bool
    {
        $hash = hash('sha256', $token);
        $record = $this->scannedBy($hash, $user);

        if ($record === null) {
            return false;
        }

        $record['state'] = 'denied';
        $this->put($hash, $record, self::DECIDE_SECONDS);
        $this->audit->recordAction($user, 'qr_sign_in_refused', 'not me · '.$record['browser']);

        return true;
    }

    /**
     * কম্পিউটারের শেষ ধাপ — অনুমোদিত হলে মানুষটা আর কোম্পানি, একবারই।
     *
     * @return array{user: User, company: int}|null
     */
    public function finish(Request $request): ?array
    {
        $hash = $request->session()->get(self::SESSION);
        $record = $this->mine($request);

        if (! is_string($hash) || $record === null || $record['state'] !== 'approved') {
            return null;
        }

        // ⛔ একবারই — দুই ট্যাব বা দুই ডাক একসাথে এলে একটাই জেতে
        if (! Cache::add('login-qr-used:'.$hash, 1, self::DECIDE_SECONDS + 5)) {
            return null;
        }

        Cache::forget($this->key($hash));
        $request->session()->forget(self::SESSION);

        $user = User::query()->whereKey((int) ($record['user'] ?? 0))->first();

        if (! $user instanceof User || ! $user->is_active || ! $user->canAccessCompany((int) $record['company'])) {
            return null;
        }

        return ['user' => $user, 'company' => (int) $record['company']];
    }

    /** এই কম্পিউটারের অপেক্ষা মোছা — "✕" বা নতুন QR */
    public function dropWaiting(Request $request): void
    {
        $hash = $request->session()->pull(self::SESSION);

        if (is_string($hash)) {
            Cache::forget($this->key($hash));
        }
    }

    /** @return array<string, mixed>|null এই সেশনের চলতি চাবি */
    private function mine(Request $request): ?array
    {
        $hash = $request->session()->get(self::SESSION);

        if (! is_string($hash)) {
            return null;
        }

        $record = $this->get($hash);

        return $record === null || $this->late($record) ? null : $record;
    }

    /** @return array<string, mixed>|null স্ক্যান করা, এই মানুষের, সময়ের ভিতরে */
    private function scannedBy(string $hash, User $user): ?array
    {
        $record = $this->get($hash);

        if ($record === null || $this->late($record) || $record['state'] !== 'scanned' || (int) ($record['user'] ?? 0) !== (int) $user->getKey()) {
            return null;
        }

        return $record;
    }

    /** @param array<string, mixed> $record */
    private function late(array $record): bool
    {
        return (int) ($record['until'] ?? 0) < now()->getTimestamp();
    }

    /**
     * তিনটা আলাদা দুই-অঙ্কের সংখ্যা, এলোমেলো ক্রমে — একটা আসল।
     *
     * @return list<int>
     */
    private function choices(int $number): array
    {
        $all = [$number];

        while (count($all) < 3) {
            $other = random_int(10, 99);

            if (! in_array($other, $all, true)) {
                $all[] = $other;
            }
        }

        // ⓘ ক্রমটাও নিরাপদ এলোমেলো (Randomizer-এর শুরুর ইঞ্জিন CSPRNG) — আসলটা কোন ঘরে, আন্দাজ করা যায় না
        return array_values((new \Random\Randomizer())->shuffleArray($all));
    }

    /** @return array<string, mixed>|null */
    private function get(string $hash): ?array
    {
        $record = Cache::get($this->key($hash));

        return is_array($record) && isset($record['state']) ? $record : null;
    }

    /** @param array<string, mixed> $record */
    private function put(string $hash, array $record, int $seconds): void
    {
        Cache::put($this->key($hash), $record, $seconds);
    }

    private function key(string $hash): string
    {
        return 'login-qr:'.$hash;
    }
}
