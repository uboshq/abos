<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Support\PhoneInput;
use App\Models\SsoApp;
use App\Models\User;
use App\Models\UserSsoLink;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ⭐ Google, Microsoft আর অফিসের SSO দিয়ে ঢোকা — OpenID Connect, authorization-code + PKCE (S256) + state + nonce
 * (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১, ২৪, ২৫, ২৮; মালিকের আদেশ ৮ ডিসেম্বর ২০২৬)।
 * নকশা NEXUS-এর `SingleSignOn` (main 4e15e7e74) — PHP-তে নিজের মতো; কোনো বাড়তি প্যাকেজ নয়, Laravel-এর Http।
 *
 * ── কোম্পানির নিজের অ্যাপ ───────────────────────────────────────────
 * প্রতিটা কোম্পানি Google Cloud / Microsoft Entra / নিজের IdP-তে একটা অ্যাপ বানিয়ে client id আর গোপন চাবি একবার
 * বসায় ([[SsoApp]]; সিস্টেম প্রশাসন › লগইনের উপায়)। ⛔ ABOS-এর নিজের কোনো অ্যাপ নেই — নিবন্ধন মালিকের অ্যাকাউন্ট থেকে।
 *
 * ── ⛔ খোঁজা কেবল জোড়া দিয়ে, ইমেইল দিয়ে কখনো নয় ───────────────────
 * মানুষটি নিজে, ভিতরে থেকে আবার পাসওয়ার্ড দিয়ে, নিজের অ্যাকাউন্ট জোড়েন ([[link()]]); ঢোকার সময় খোঁজা (কোম্পানি,
 * provider, issuer, subject) — provider যাকে চেনে, সেই পরিচয়। ইমেইল মেলানো জানা ফুটো ("nOAuth"): যে provider-এ
 * কেউ যাচাই-না-করা ঠিকানা বসাতে পারে, সেখানে অন্যের ABOS অ্যাকাউন্ট খুলে যেত।
 *
 * ── দুই ধাপ থাকে ─────────────────────────────────────────────────────
 * provider পাসওয়ার্ডের জায়গা নেয়, দুই ধাপের কোডের নয়: ফেরার পরে টিকিট ([[ticketFor()]]) — কোড লাগলে কার্ডে কোড, আর
 * ⛔ টিকিট খরচ হয় কোড মেলার **পরে** ([[spend()]]); ভুল কোডে টিকিট নষ্ট হয় না (NEXUS-এর শিক্ষা খ, ৮ ডিসেম্বর)।
 *
 * ── id_token কেন সই না দেখে ─────────────────────────────────────────
 * টোকেন আসে সরাসরি provider-এর token endpoint থেকে, TLS-এ, code + PKCE verifier + গোপন চাবির বদলে — OpenID Connect
 * Core 3.1.3.7 এই ক্ষেত্রে সইয়ের বদলে TLS মানতে দেয়। iss, aud (+azp), exp, iat আর nonce এখানে দেখা হয়।
 *
 * ── ⛔ প্রতিটা খোঁজায় company_id (NEXUS-এর শিক্ষা ক) ────────────────
 * state, টিকিট, জোড়া — সব কোয়েরি কোম্পানি বলে। দরজায় কোম্পানি আসে ব্রাউজারের নিজের সেশন থেকে (যাওয়ার সময় বসানো)।
 */
final class SingleSignOn
{
    public const LOGIN = 'login';

    public const LINK = 'link';

    /**
     * ⭐ আমন্ত্রণের লিংক থেকে জোড়া (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ৪; [[InviteLinks]]) — মানুষটি তখনো ভিতরে নন; প্রমাণ
     * হলো এই ব্রাউজারের সেশনে রাখা লিংকের চাবি, যা ফেরার সময় তখনো খোলা থাকতে হয়, একই কোম্পানি আর একই মানুষের।
     */
    public const INVITE = 'invite';

    /**
     * ⭐ ফোনের অ্যাপ থেকে ঢোকা (RFC 8252 — ফোনের নিজের browser, অ্যাপের নিজের PKCE; [[AuthController::sso()]])।
     * ⓘ ফেরার পরে টিকিট অ্যাপের S256 challenge আর ফোনের deviceId-তে বাঁধা; অ্যাপে যায় নিজের scheme-এ, আর টিকিট
     * খোলে কেবল সেই verifier আর সেই ফোন দিয়ে — অন্য অ্যাপ scheme দখল করে টিকিট পেলেও কাজে লাগে না।
     */
    public const APP = 'app';

    /** ব্রাউজারের সেশনে — অ্যাপের challenge আর ফোন, provider থেকে ফেরা পর্যন্ত */
    public const APP_SESSION = 'login.app_trip';

    /**
     * ⓘ অ্যাপের নিজের scheme — RFC 8252 §7.1-এর উল্টো-ডোমেইন ধাঁচ (applicationId `com.abos.abos_mobile`; scheme-এ `_`
     * চলে না, RFC 3986 §3.1)। ⛔ অ্যাপের AndroidManifest-এর intent-filter-এ ঠিক এটাই।
     */
    public const APP_SCHEME = 'com.abos.abosmobile';

    /**
     * ⓘ এক কোডের দুই অ্যাপ (মালিক, ২০ ডিসেম্বর ২০২৬) — প্রতিটার নিজের scheme, যাতে দুটোই ফোনে থাকলে বাছার জানালা না আসে।
     * অ্যাপ শুরুতে `app=` বলে; অচেনা বা না বললে ABOS।
     */
    public const APP_SCHEMES = ['abos' => self::APP_SCHEME, 'managio' => 'com.ubosbd.managio'];

    /** ব্রাউজারের সেশনে — আমন্ত্রণের চাবি, provider-এর পাতা থেকে ফেরা পর্যন্ত */
    public const INVITE_SESSION = 'login.invite_trip';

    public function __construct(private readonly InviteLinks $invites, private readonly SamlSignOn $saml) {}

    /** ব্রাউজারের সেশনে — এই যাওয়া-আসা কোন কোম্পানির, কোন state-এর (অন্য ব্রাউজারে ফেরা চলে না) */
    public const SESSION = 'login.sso_trip';

    /** ফেরা প্রমাণিত — টিকিট, কোম্পানি, provider; কোড বাকি থাকলে কার্ড এটা দেখে */
    public const TICKET = 'login.sso_ticket';

    public const STATE_MINUTES = 10;

    public const TICKET_MINUTES = 5;

    public const GOOGLE_AUTHORIZE = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const GOOGLE_TOKEN = 'https://oauth2.googleapis.com/token';

    public const GOOGLE_ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    public const MICROSOFT_LOGIN = 'https://login.microsoftonline.com';

    private const SCOPES = 'openid email profile';

    private const GUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    // ── কোম্পানির অ্যাপ ───────────────────────────────────────────────

    /**
     * চালু, চাবি খোলা যায়, আর নিজের ধরনের সব ঘর ভরা — তবেই অ্যাপ "আছে"।
     */
    public function app(int $companyId, string $provider): ?SsoApp
    {
        $app = SsoApp::query()
            ->where('company_id', $companyId)
            ->where('provider', $provider)
            ->where('enabled', true)
            ->first();

        return $app !== null && $this->complete($app) ? $app : null;
    }

    public function complete(SsoApp $app): bool
    {
        // ⓘ অফিসের SSO SAML-এ — চাবি নয়, IdP-র entity ID, SSO ঠিকানা আর সনদ ([[SamlSignOn]])
        if ($app->speaksSaml()) {
            return $this->saml->complete($app);
        }

        if ($app->secret() === null || trim((string) $app->client_id) === '') {
            return false;
        }

        return match ($app->provider) {
            SsoApp::MICROSOFT => preg_match(self::GUID, (string) $app->tenant) === 1,
            SsoApp::OIDC => str_starts_with((string) $app->issuer, 'https://'),
            default => true,
        };
    }

    /**
     * লগইন পাতায় কোন বোতাম — কোনো একটা কোম্পানিতে চালু আর পূর্ণ থাকলেই।
     * ⓘ কোম্পানির নাম পাতায় আসে না (Zero Trust, প্ল্যান ১৬.৩) — বোতামে কেবল provider-এর নাম।
     *
     * @return list<string>
     */
    public function offeredAnywhere(): array
    {
        return SsoApp::query()
            ->where('enabled', true)
            ->get()
            ->filter(fn (SsoApp $app) => $this->complete($app))
            ->pluck('provider')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * ⭐ কোন কোম্পানির অ্যাপে যাবেন — লগইনের ঘরে লেখা ইমেইলের ডোমেইন সেই কোম্পানির অ্যাপের ডোমেইন হলে সেটা (পর্দা ২৮:
     * "ডোমেইন: univer.com.bd"); না হলে, provider-টা মাত্র একটা কোম্পানিতে চালু থাকলে সেটা। দুইয়ের বেশি আর ডোমেইন
     * মেলেনি — null, কার্ড অফিসের ইমেইল লিখতে বলে।
     */
    public function companyFor(string $provider, string $typed): ?int
    {
        $apps = SsoApp::query()
            ->where('provider', $provider)
            ->where('enabled', true)
            ->get()
            ->filter(fn (SsoApp $app) => $this->complete($app));

        $domain = str_contains($typed, '@') ? mb_strtolower(trim(substr($typed, (int) strrpos($typed, '@') + 1))) : '';

        if ($domain !== '') {
            $match = $apps->first(fn (SsoApp $app) => mb_strtolower(trim((string) $app->domain)) === $domain);

            if ($match !== null) {
                return (int) $match->company_id;
            }
        }

        return $apps->count() === 1 ? (int) $apps->first()->company_id : null;
    }

    // ── provider-এর পাতায় যাওয়া ──────────────────────────────────────

    /**
     * provider-এর পাতার ঠিকানা — state, PKCE verifier আর nonce টেবিলে, state ব্রাউজারের সেশনেও।
     */
    public function start(Request $request, string $purpose, int $companyId, ?int $userId, string $provider): ?string
    {
        $app = $this->app($companyId, $provider);
        $saml = $app?->speaksSaml() === true;
        $endpoints = $app === null || $saml ? null : $this->endpoints($app);

        if ($app === null || (! $saml && $endpoints === null)) {
            return null;
        }

        $state = bin2hex(random_bytes(24));
        $verifier = self::b64(random_bytes(32));
        $nonce = bin2hex(random_bytes(16));

        // ⭐ SAML — IdP-র পাতা AuthnRequest-এ, RelayState = state; nonce-এর ঘরে অনুরোধের ID (উত্তরের InResponseTo সেটাই হতে হবে)
        $samlTrip = $saml ? $this->saml->start($app, $state) : null;

        if ($saml && $samlTrip === null) {
            return null;
        }

        if ($samlTrip !== null) {
            $nonce = $samlTrip['request'];
        }

        // ⓘ পুরনো অর্ধেক-যাত্রা এই কোম্পানির — দশ মিনিটের বেশি পুরনো সারি মোছা, টেবিল বাড়ে না
        DB::table('sso_states')
            ->where('company_id', $companyId)
            ->where('created_at', '<', now()->subMinutes(self::STATE_MINUTES))
            ->delete();

        DB::table('sso_states')->insert([
            'public_id' => (string) \Illuminate\Support\Str::uuid7(),
            'state' => $state,
            'purpose' => $purpose,
            'company_id' => $companyId,
            'user_id' => $userId,
            'provider' => $provider,
            'code_verifier' => $verifier,
            'nonce' => $nonce,
            'created_at' => now(),
        ]);

        $request->session()->put(self::SESSION, ['state' => $state, 'company' => $companyId, 'provider' => $provider]);

        if ($samlTrip !== null) {
            return $samlTrip['url'];
        }

        return $endpoints['authorize'].'?'.http_build_query([
            'client_id' => $app->client_id,
            'response_type' => 'code',
            'redirect_uri' => $this->backUrl(),
            'scope' => self::SCOPES,
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => self::b64(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * ⭐ provider ব্রাউজার ফেরত পাঠাল। ফল একটা ছোট বিবরণ — কেন, কী; ⛔ provider-এর নিজের কোনো কথা পর্দায় যায় না।
     *
     * @return array{purpose: string, provider: string, company: int, error?: string, subject?: string, user?: int, link?: int, ticket?: string, email?: string|null}
     */
    public function back(Request $request): array
    {
        $trip = (array) $request->session()->pull(self::SESSION, []);
        $state = PhoneInput::text($request, 'state', '');
        $companyId = (int) ($trip['company'] ?? 0);
        // ⓘ কেবল বার্তায় নাম দেখাতে — এই ব্রাউজারের নিজের যাত্রা থেকে; না থাকলে "SSO"
        $tripProvider = in_array($trip['provider'] ?? null, SsoApp::PROVIDERS, true) ? (string) $trip['provider'] : '';

        // ⛔ state এই ব্রাউজারের সেশনের সাথে মিলতে হবে — অন্যের শুরু করা যাত্রা এখানে শেষ হয় না (login CSRF)
        if ($companyId < 1 || preg_match('/^[0-9a-f]{48}$/', $state) !== 1 || ! hash_equals((string) ($trip['state'] ?? ''), $state)) {
            return ['purpose' => self::LOGIN, 'provider' => $tripProvider, 'company' => $companyId, 'error' => 'expired'];
        }

        $waiting = $this->take($state, $companyId);

        if ($waiting === null) {
            return ['purpose' => self::LOGIN, 'provider' => $tripProvider, 'company' => $companyId, 'error' => 'expired'];
        }

        $base = ['purpose' => (string) $waiting->purpose, 'provider' => (string) $waiting->provider, 'company' => $companyId];

        $app = $this->app($companyId, (string) $waiting->provider);

        if ($app?->speaksSaml() === true) {
            // ⭐ SAML — ACS আগেই উত্তর যাচাই করে এই সারিতে রেখেছে ([[SamlSignOn::acs()]]); না থাকলে IdP মানা হয়নি
            $who = self::samlAnswer($waiting->answer ?? null);
        } else {
            $code = PhoneInput::text($request, 'code', '');

            if ($request->query('error') !== null || $code === '' || strlen($code) > 2048) {
                return $base + ['error' => 'cancelled'];
            }

            if ($app === null) {
                return $base + ['error' => 'off'];
            }

            $who = $this->exchange($app, $waiting, $code);
        }

        if ($who === null) {
            return $base + ['error' => 'refused'];
        }

        if ($waiting->purpose === self::LINK) {
            // ⛔ জোড়া কেবল যিনি শুরু করেছিলেন তাঁর, আর তিনি এখনো এই ব্রাউজারে ভিতরে
            if ((int) $request->user()?->getKey() !== (int) $waiting->user_id) {
                return $base + ['error' => 'expired'];
            }

            return $base + $this->link($companyId, (int) $waiting->user_id, (string) $waiting->provider, $who);
        }

        if ($waiting->purpose === self::INVITE) {
            return $base + $this->linkByInvite($request, $companyId, (int) $waiting->user_id, (string) $waiting->provider, $who);
        }

        $link = UserSsoLink::query()
            ->where('company_id', $companyId)
            ->where('provider', $waiting->provider)
            ->where('issuer', $who['issuer'])
            ->where('subject', $who['subject'])
            ->first();

        if ($link === null) {
            return $base + ['error' => 'not_linked', 'subject' => substr(hash('sha256', $who['issuer'].'|'.$who['subject']), 0, 12)];
        }

        // ⛔ অ্যাপের যাত্রা — টিকিট অ্যাপের challenge আর ফোনে বাঁধা; সেশনে না থাকলে (অন্য ব্রাউজার) টিকিটই নয়
        $app = null;

        if ($waiting->purpose === self::APP) {
            $app = (array) $request->session()->pull(self::APP_SESSION, []);

            if (! self::validChallenge((string) ($app['challenge'] ?? '')) || ! self::validDevice((string) ($app['device'] ?? ''))) {
                return $base + ['error' => 'expired'];
            }
        }

        return $base + [
            'user' => (int) $link->user_id,
            'link' => (int) $link->getKey(),
            'ticket' => $this->ticketFor($companyId, (int) $link->user_id, (int) $link->getKey(), $app),
            'email' => $who['email'],
        ];
    }

    /**
     * ACS-এর রেখে যাওয়া উত্তর — কেবল নিজের গড়নে হলে।
     *
     * @return array{issuer: string, subject: string, email: string|null}|null
     */
    private static function samlAnswer(mixed $answer): ?array
    {
        $who = is_string($answer) ? json_decode($answer, true) : null;

        if (! is_array($who) || ! is_string($who['issuer'] ?? null) || $who['issuer'] === ''
            || ! is_string($who['subject'] ?? null) || $who['subject'] === '') {
            return null;
        }

        return ['issuer' => $who['issuer'], 'subject' => $who['subject'], 'email' => is_string($who['email'] ?? null) ? $who['email'] : null];
    }

    // ── টিকিট ────────────────────────────────────────────────────────

    /** @param array{challenge?: string, device?: string}|null $app */
    private function ticketFor(int $companyId, int $userId, int $linkId, ?array $app = null): string
    {
        $ticket = self::b64(random_bytes(32));

        DB::table('sso_tickets')->insert([
            'public_id' => (string) \Illuminate\Support\Str::uuid7(),
            'ticket_hash' => hash('sha256', $ticket),
            'company_id' => $companyId,
            'user_id' => $userId,
            'link_id' => $linkId,
            'app_challenge' => $app['challenge'] ?? null,
            'device_id' => $app['device'] ?? null,
            'created_at' => now(),
        ]);

        return $ticket;
    }

    public static function validChallenge(string $challenge): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge) === 1;
    }

    /** ⓘ ফোনের deviceId base64url (`_` আর `-` সহ, [[TokenStorage.deviceId]]) — সেই অক্ষরগুলো ছাড়া আর কিছু নয় */
    public static function validDevice(string $device): bool
    {
        return preg_match('/^[A-Za-z0-9_.:-]{1,64}$/', $device) === 1;
    }

    /** কোন অ্যাপ — APP_SCHEMES-এর চাবি; অচেনা হলে 'abos' */
    public static function flavor(mixed $flavor): string
    {
        return is_string($flavor) && isset(self::APP_SCHEMES[$flavor]) ? $flavor : 'abos';
    }

    /** অ্যাপে ফেরার ঠিকানা — `com.abos.abosmobile:/sso?code=…` বা `?error=…` */
    public static function appReturn(array $query, string $flavor = 'abos'): string
    {
        return self::APP_SCHEMES[self::flavor($flavor)].':/sso?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * ⭐ অ্যাপের টিকিট — অ্যাপ ফেরত দেয় টিকিট, নিজের verifier আর ফোন। ⛔ খরচ হয় না, কেবল দেখা (দুই ধাপের কোড বাকি থাকতে
     * পারে); S256(verifier) challenge-এর সমান আর ফোন একই হলে তবেই। ⓘ এখানে কোম্পানি আগে জানা নেই — টিকিটের ছাপটাই
     * (unique) কোম্পানি বলে; পরের প্রতিটা খোঁজা সেই কোম্পানি দিয়ে।
     *
     * @return array{company: int, user: int, link: int}|null
     */
    public function peekForApp(string $ticket, string $verifier, string $device): ?array
    {
        if ($ticket === '' || strlen($ticket) > 64 || preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) !== 1 || ! self::validDevice($device)) {
            return null;
        }

        $row = DB::table('sso_tickets')
            ->where('ticket_hash', hash('sha256', $ticket))
            ->whereNotNull('app_challenge')
            ->whereNull('used_at')
            ->where('created_at', '>', now()->subMinutes(self::TICKET_MINUTES))
            ->first(['company_id', 'user_id', 'link_id', 'app_challenge', 'device_id']);

        if ($row === null
            || ! hash_equals((string) $row->app_challenge, self::b64(hash('sha256', $verifier, true)))
            || ! hash_equals((string) $row->device_id, $device)) {
            return null;
        }

        return ['company' => (int) $row->company_id, 'user' => (int) $row->user_id, 'link' => (int) $row->link_id];
    }

    /**
     * টিকিটটা কার — বেঁচে থাকলে; ⛔ খরচ হয় না, কেবল দেখা (কোডের অপেক্ষায় থাকে)।
     *
     * @return array{user: int, link: int}|null
     */
    public function peek(string $ticket, int $companyId): ?array
    {
        if ($ticket === '' || strlen($ticket) > 64) {
            return null;
        }

        $row = DB::table('sso_tickets')
            ->where('ticket_hash', hash('sha256', $ticket))
            ->where('company_id', $companyId)
            // ⛔ অ্যাপের টিকিট ব্রাউজারের দরজায় খোলে না
            ->whereNull('app_challenge')
            ->whereNull('used_at')
            ->where('created_at', '>', now()->subMinutes(self::TICKET_MINUTES))
            ->first(['user_id', 'link_id']);

        return $row === null ? null : ['user' => (int) $row->user_id, 'link' => (int) $row->link_id];
    }

    /**
     * ⭐ একবারই — প্রথম ডাকেই সত্যি, পাঁচ মিনিটের মধ্যে, আর জোড়াটা তখনো থাকলে। ⛔ ডাকা হয় দুই ধাপ পেরোনোর পরে।
     */
    public function spend(string $ticket, int $companyId, bool $forApp = false): bool
    {
        $hash = hash('sha256', $ticket);

        // ⛔ ব্রাউজারের টিকিট ব্রাউজারে, অ্যাপের টিকিট অ্যাপে — একটা অন্যটার দরজায় খরচ হয় না
        $row = DB::table('sso_tickets')
            ->where('ticket_hash', $hash)
            ->where('company_id', $companyId)
            ->when($forApp, fn ($q) => $q->whereNotNull('app_challenge'), fn ($q) => $q->whereNull('app_challenge'))
            ->first(['link_id']);

        if ($row === null) {
            return false;
        }

        $linkStands = UserSsoLink::query()->where('company_id', $companyId)->whereKey((int) $row->link_id)->exists();

        $spent = $linkStands && DB::table('sso_tickets')
            ->where('ticket_hash', $hash)
            ->where('company_id', $companyId)
            ->whereNull('used_at')
            ->where('created_at', '>', now()->subMinutes(self::TICKET_MINUTES))
            ->update(['used_at' => now()]) === 1;

        if ($spent) {
            UserSsoLink::query()->where('company_id', $companyId)->whereKey((int) $row->link_id)
                ->update(['last_used_at' => now()]);
        }

        return $spent;
    }

    /** জোড়াটার provider এই কোম্পানিতে এখনো চালু কি না */
    public function stillOffered(int $companyId, int $linkId): bool
    {
        $provider = UserSsoLink::query()->where('company_id', $companyId)->whereKey($linkId)->value('provider');

        return is_string($provider) && $this->app($companyId, $provider) !== null;
    }

    // ── নিজের জোড়া (আমার ডিভাইস) ─────────────────────────────────────

    /** @return Collection<int, UserSsoLink> */
    public function linksOf(User $user, int $companyId): Collection
    {
        return UserSsoLink::query()
            ->where('company_id', $companyId)
            ->where('user_id', $user->getKey())
            ->orderBy('provider')
            ->get();
    }

    public function unlink(User $user, int $companyId, string $publicId): bool
    {
        $link = UserSsoLink::query()
            ->where('company_id', $companyId)
            ->where('user_id', $user->getKey())
            ->where('public_id', $publicId)
            ->first();

        if ($link === null) {
            return false;
        }

        // ⓘ মডেল ধরে মোছা — খাতায় ওঠে ([[IsAudited]])
        $link->delete();

        return true;
    }

    /**
     * ⭐ জোড়া — মানুষটি নিজে, ভিতরে থেকে, আবার পাসওয়ার্ড দিয়ে শুরু করেছিলেন ([[SingleSignOnController::link()]])।
     * ⓘ এক provider-এ একজনের একটাই জোড়া: নতুনটা পুরনোটা সরিয়ে বসে। ⛔ অন্য কারও সাথে জোড়া পরিচয় — "অন্যের সাথে জোড়া"।
     *
     * @param  array{issuer: string, subject: string, email: string|null}  $who
     * @return array{error?: string, user?: int, email?: string|null}
     */
    private function link(int $companyId, int $userId, string $provider, array $who): array
    {
        $taken = UserSsoLink::query()
            ->where('company_id', $companyId)
            ->where('provider', $provider)
            ->where('issuer', $who['issuer'])
            ->where('subject', $who['subject'])
            ->first();

        if ($taken !== null && (int) $taken->user_id !== $userId) {
            return ['error' => 'taken'];
        }

        try {
            DB::transaction(function () use ($companyId, $userId, $provider, $who): void {
                UserSsoLink::query()
                    ->where('company_id', $companyId)
                    ->where('user_id', $userId)
                    ->where('provider', $provider)
                    ->get()
                    ->each(fn (UserSsoLink $old) => $old->delete());

                UserSsoLink::query()->create([
                    'company_id' => $companyId,
                    'user_id' => $userId,
                    'provider' => $provider,
                    'issuer' => $who['issuer'],
                    'subject' => $who['subject'],
                    'email' => $who['email'],
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return ['error' => 'taken'];
        }

        return ['user' => $userId, 'email' => $who['email']];
    }

    /**
     * ⭐ আমন্ত্রণ থেকে জোড়া — জোড়া আর লিংক খরচ একসাথে: লিংক আর খোলা না থাকলে জোড়াও বসে না।
     * ⛔ লিংক এই ব্রাউজারের সেশনে, একই কোম্পানির, একই মানুষের; মানুষটি চালু আর এখনো কোম্পানির সদস্য।
     *
     * @param  array{issuer: string, subject: string, email: string|null}  $who
     * @return array{error?: string, user?: int, email?: string|null}
     */
    private function linkByInvite(Request $request, int $companyId, int $userId, string $provider, array $who): array
    {
        $trip = (array) $request->session()->get(self::INVITE_SESSION, []);
        $invite = $this->invites->open((string) ($trip['token'] ?? ''));

        if ($invite === null || (int) $invite->company_id !== $companyId || (int) $invite->user_id !== $userId
            || $this->invites->personOf($invite) === null) {
            return ['error' => 'invite_dead'];
        }

        try {
            return DB::transaction(function () use ($invite, $companyId, $userId, $provider, $who): array {
                $out = $this->link($companyId, $userId, $provider, $who);

                if (isset($out['error'])) {
                    return $out;
                }

                // ⛔ দুই ট্যাবে একসাথে — যেটা হারল, তার জোড়াও ফিরে যায়
                if (! $this->invites->spend($invite, $provider)) {
                    throw new \RuntimeException('invite_dead');
                }

                return $out;
            });
        } catch (\RuntimeException $e) {
            if ($e->getMessage() !== 'invite_dead') {
                throw $e;
            }

            return ['error' => 'invite_dead'];
        }
    }

    // ── ভিতরের ───────────────────────────────────────────────────────

    /**
     * state একবারই — খুঁজে **মুছে** ফেলা (সমন্বয়কের শর্ত, ৮ ডিসেম্বর ২০২৬); দশ মিনিটের বেশি পুরনো হলে নেই।
     */
    private function take(string $state, int $companyId): ?object
    {
        return DB::transaction(function () use ($state, $companyId): ?object {
            $row = DB::table('sso_states')
                ->where('state', $state)
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return null;
            }

            DB::table('sso_states')->where('id', $row->id)->where('company_id', $companyId)->delete();

            $fresh = \Illuminate\Support\Carbon::parse((string) $row->created_at)->gt(now()->subMinutes(self::STATE_MINUTES));

            return $fresh ? $row : null;
        });
    }

    /**
     * code → id_token, তারপর দাবিগুলো যাচাই। কিছু না মিললে null (কারণ লগে, পর্দায় নয়)।
     *
     * @return array{issuer: string, subject: string, email: string|null}|null
     */
    private function exchange(SsoApp $app, object $waiting, string $code): ?array
    {
        $endpoints = $this->endpoints($app);

        // ⛔ অফিসের নিজের IdP-র token ঠিকানা আবার দেখা — মনে রাখা ঘণ্টার মাঝে নামের IP ভেতরে সরলে (DNS rebinding) নয়
        if ($endpoints === null || ($app->provider === SsoApp::OIDC && ! PublicAddress::ok($endpoints['token']))) {
            return null;
        }

        try {
            $answer = Http::asForm()->acceptJson()->timeout(20)->withOptions(['allow_redirects' => false])->post($endpoints['token'], [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->backUrl(),
                'client_id' => $app->client_id,
                'client_secret' => $app->secret(),
                'code_verifier' => (string) $waiting->code_verifier,
            ]);
        } catch (\Throwable $unreachable) {
            Log::warning('sso token endpoint unreachable', ['provider' => $app->provider, 'company' => $app->company_id, 'why' => $unreachable->getMessage()]);

            return null;
        }

        $idToken = $answer->successful() ? $answer->json('id_token') : null;

        if (! is_string($idToken) || substr_count($idToken, '.') !== 2) {
            Log::warning('sso code refused', ['provider' => $app->provider, 'company' => $app->company_id, 'status' => $answer->status(), 'error' => $answer->json('error')]);

            return null;
        }

        $claims = json_decode((string) base64_decode(strtr(explode('.', $idToken)[1], '-_', '+/'), true), true);

        if (! is_array($claims)) {
            return null;
        }

        $why = $this->refusal($claims, $app, (string) $waiting->nonce);

        if ($why !== null) {
            Log::warning('sso id_token refused', ['provider' => $app->provider, 'company' => $app->company_id, 'why' => $why]);

            return null;
        }

        $email = $claims['email'] ?? $claims['preferred_username'] ?? null;
        $email = is_string($email) && str_contains($email, '@') && strlen($email) <= 191 ? mb_strtolower(trim($email)) : null;

        return ['issuer' => (string) $claims['iss'], 'subject' => (string) $claims['sub'], 'email' => $email];
    }

    /**
     * দাবিগুলো কেন মানা গেল না — না মানার কারণ, নইলে null। ⓘ public কেবল পরীক্ষার জন্য।
     *
     * @param  array<string, mixed>  $c
     */
    public function refusal(array $c, SsoApp $app, string $nonce): ?string
    {
        $sub = $c['sub'] ?? null;

        if (! is_string($sub) || $sub === '' || strlen($sub) > 255) {
            return 'subject';
        }

        $aud = $c['aud'] ?? null;
        $audiences = is_array($aud) ? array_map('strval', $aud) : [(string) $aud];

        if (! in_array((string) $app->client_id, $audiences, true)) {
            return 'audience';
        }

        // ⓘ একাধিক audience-এ azp আমাদেরই হতে হবে (OIDC Core 3.1.3.7, ধাপ ৪–৫)
        if (count($audiences) > 1 && ($c['azp'] ?? null) !== (string) $app->client_id) {
            return 'azp';
        }

        $now = now()->getTimestamp();

        if (! is_numeric($c['exp'] ?? null) || (int) $c['exp'] < $now - 60) {
            return 'expired';
        }

        if (is_numeric($c['iat'] ?? null) && (int) $c['iat'] > $now + 300) {
            return 'issued_in_future';
        }

        if (! is_string($c['nonce'] ?? null) || ! hash_equals($nonce, $c['nonce'])) {
            return 'nonce';
        }

        $iss = (string) ($c['iss'] ?? '');

        return match ($app->provider) {
            SsoApp::GOOGLE => in_array($iss, self::GOOGLE_ISSUERS, true) ? null : 'issuer',
            SsoApp::MICROSOFT => $this->microsoftRefusal($c, $iss, (string) $app->tenant),
            SsoApp::OIDC => $iss === rtrim((string) $app->issuer, '/') ? null : 'issuer',
            default => 'provider',
        };
    }

    /**
     * ⛔ Microsoft-এ issuer-এ tenant-এর GUID, আর সেটা কোম্পানির সেটিংয়ের অনুমোদিত tenant-ই হতে হবে — অন্য প্রতিষ্ঠানের
     * অ্যাকাউন্ট ঢোকে না।
     *
     * @param  array<string, mixed>  $c
     */
    private function microsoftRefusal(array $c, string $iss, string $tenant): ?string
    {
        $tid = (string) ($c['tid'] ?? '');

        if (preg_match(self::GUID, $tid) !== 1 || $iss !== self::MICROSOFT_LOGIN.'/'.$tid.'/v2.0') {
            return 'issuer';
        }

        return strcasecmp($tid, $tenant) === 0 ? null : 'tenant';
    }

    /**
     * @return array{authorize: string, token: string}|null
     */
    private function endpoints(SsoApp $app): ?array
    {
        return match ($app->provider) {
            SsoApp::GOOGLE => ['authorize' => self::GOOGLE_AUTHORIZE, 'token' => self::GOOGLE_TOKEN],
            SsoApp::MICROSOFT => [
                'authorize' => self::MICROSOFT_LOGIN.'/'.$app->tenant.'/oauth2/v2.0/authorize',
                'token' => self::MICROSOFT_LOGIN.'/'.$app->tenant.'/oauth2/v2.0/token',
            ],
            SsoApp::OIDC => $this->discover(rtrim((string) $app->issuer, '/')),
            default => null,
        };
    }

    /**
     * অফিসের IdP-র ঠিকানা — `/.well-known/openid-configuration` থেকে, এক ঘণ্টা মনে রাখা।
     * ⛔ issuer হুবহু মিলতে হবে আর দুই ঠিকানাই https — অন্য কারও ঠিকানায় চাবি পাঠানো যায় না।
     *
     * @return array{authorize: string, token: string}|null
     */
    private function discover(string $issuer): ?array
    {
        // ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ (SSRF): issuer অফিসের প্রশাসকের লেখা — https://127.0.0.1, 10.x, 169.254.169.254 দিলে
        //    আমাদের সার্ভার নিজের ভেতরের ঠিকানা ডাকত। কেবল সাধারণ ইন্টারনেটের ঠিকানা, আর অন্য ঠিকানায় ঘুরে যাওয়া নয়।
        if (! PublicAddress::ok($issuer)) {
            return null;
        }

        $key = 'sso:discovery:'.hash('sha256', $issuer);
        $kept = Cache::get($key);

        if (is_array($kept) && isset($kept['authorize'], $kept['token'])) {
            return ['authorize' => (string) $kept['authorize'], 'token' => (string) $kept['token']];
        }

        try {
            $doc = Http::acceptJson()->timeout(10)->withOptions(['allow_redirects' => false])->get($issuer.'/.well-known/openid-configuration');
        } catch (\Throwable) {
            return null;
        }

        $authorize = (string) $doc->json('authorization_endpoint', '');
        $token = (string) $doc->json('token_endpoint', '');

        if (! $doc->successful() || rtrim((string) $doc->json('issuer', ''), '/') !== $issuer
            || ! str_starts_with($authorize, 'https://') || ! str_starts_with($token, 'https://') || ! PublicAddress::ok($token)) {
            return null;
        }

        // ⓘ কেবল সফলটা মনে রাখা — ভুল ঠিক করলে প্রশাসককে এক ঘণ্টা অপেক্ষা করতে হয় না
        Cache::put($key, ['authorize' => $authorize, 'token' => $token], now()->addHour());

        return ['authorize' => $authorize, 'token' => $token];
    }

    /** ফেরার ঠিকানা — provider-এর অ্যাপে এটাই বসাতে হয় (চাবির নির্দেশিকায় লেখা) */
    public function backUrl(): string
    {
        return route('login.sso.back');
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
