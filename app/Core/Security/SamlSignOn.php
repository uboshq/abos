<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Models\Company;
use App\Models\SsoApp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use OneLogin\Saml2\Auth;
use OneLogin\Saml2\Constants;
use OneLogin\Saml2\Response;
use OneLogin\Saml2\Settings;

/**
 * ⭐ অফিসের SSO, SAML 2.0-তে (সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬) — ADFS, Shibboleth, Okta/Entra-র SAML অ্যাপ।
 * ⓘ লাইব্রেরি onelogin/php-saml (SAML-Toolkits, 4.6.0 পিন করা) — সই, সনদ আর XML-এর ফাঁদ নিজে লেখা নয়।
 *
 * ── পথ ──────────────────────────────────────────────────────────────
 * বোতাম আর যাত্রা অফিসের SSO-র একই ([[SingleSignOn::start()]]): state টেবিলে আর সেশনে, তবে PKCE/nonce-এর বদলে AuthnRequest-এর
 * ID (`nonce`-এর ঘরে) আর RelayState = state। IdP উত্তর POST করে ACS-এ ([[acs()]]) — অন্য সাইট থেকে POST, তাই ব্রাউজারের সেশন
 * সেখানে আসে না (SameSite=Lax): ACS কেবল উত্তর যাচাই করে state-এর সারিতে রাখে, তারপর ব্রাউজারকে নিজের ফেরার পাতায় GET-এ
 * পাঠায় — সেখানে সেশন, state-এর মিল, জোড়া, দুই ধাপ আর "স্বাগতম" আগের মতোই ([[SingleSignOn::back()]])।
 *
 * ── ⛔ যা না মিললে ফেরে ──────────────────────────────────────────────
 *   সই       assertion-এ IdP-র সই বাধ্যতামূলক, কোম্পানির বসানো সনদে (`wantAssertionsSigned`); সইহীন উত্তর ফেরে
 *   audience কেবল এই কোম্পানির SP (মেটাডেটার ঠিকানা) — অন্য কোম্পানির বা অন্য সাইটের উত্তর নয়
 *   recipient/destination  এই কোম্পানির ACS-ই
 *   সময়      NotBefore / NotOnOrAfter (Conditions আর SubjectConfirmation), লাইব্রেরির ৩ মিনিটের ঘড়ি-ছাড় সহ
 *   InResponseTo  এই কোম্পানিতে আমাদেরই পাঠানো, এখনো খোলা অনুরোধ; IdP-র নিজে থেকে পাঠানো উত্তর নয়
 *   replay   assertion-এর ID একবারই ([[remember()]]) — একই উত্তর দ্বিতীয়বার এলে ফেরে
 *   SHA-1    সই বা ডাইজেস্ট SHA-1 হলে ফেরে ([[usesSha1()]]); Destination ঘর না থাকলেও ফেরে (`requireDestination`)
 *   খোঁজা    জোড়া দিয়েই, কোম্পানি ধরে (issuer = IdP-র entity ID, subject = NameID) — ⛔ ইমেইলে নয়, আর জোড়া না থাকলে "জোড়া নেই"
 */
final class SamlSignOn
{
    /** ⓘ IdP-র কাছে চাওয়া NameID — স্থায়ী পরিচয়; IdP অন্যটা পাঠালে সেটাই subject (জোড়া তার সাথেই) */
    private const NAME_ID = Constants::NAMEID_PERSISTENT;

    /** IdP-র ঠিকানা আর সনদ বসানো কি না — তবেই অফিসের SSO SAML-এ "আছে" */
    public function complete(SsoApp $app): bool
    {
        return trim((string) $app->issuer) !== ''
            && str_starts_with((string) $app->saml_sso_url, 'https://')
            && self::certBody((string) $app->saml_cert) !== '';
    }

    /**
     * IdP-র পাতার ঠিকানা (HTTP-Redirect) আর অনুরোধের ID — ID যায় state-এর সারিতে, উত্তরের InResponseTo তার সাথে মেলে।
     *
     * @return array{url: string, request: string}|null
     */
    public function start(SsoApp $app, string $relayState): ?array
    {
        $company = Company::query()->whereKey((int) $app->company_id)->value('public_id');

        if (! is_string($company) || ! $this->complete($app)) {
            return null;
        }

        try {
            $auth = new Auth($this->settings($app, $company));
            $url = $auth->login($relayState, [], false, false, true);
        } catch (\Throwable $e) {
            Log::warning('saml start failed', ['company' => $app->company_id, 'why' => $e->getMessage()]);

            return null;
        }

        $request = (string) $auth->getLastRequestID();

        return $url !== '' && $request !== '' ?['url' => $url, 'request' => $request] : null;
    }

    /** SP মেটাডেটা — IdP-তে বসানোর জন্য (entity ID, ACS, NameID) */
    public function metadata(SsoApp $app, string $companyPublicId): ?string
    {
        try {
            $settings = new Settings($this->settings($app, $companyPublicId), true);
            $xml = $settings->getSPMetadata();
        } catch (\Throwable) {
            return null;
        }

        return $settings->validateMetadata($xml) === [] ? $xml : null;
    }

    /**
     * ⭐ IdP-র উত্তর (ACS) — যাচাই, তারপর state-এর সারিতে উত্তর। ফল: ফেরার পাতায় পাঠানোর state (যাচাই না হলেও — তখন সারিতে উত্তর
     * থাকে না, আর ফেরার পাতা "মানা হয়নি" বলে); state-ই চেনা না গেলে null।
     */
    public function acs(SsoApp $app, string $companyPublicId, string $samlResponse, string $relayState): ?string
    {
        $companyId = (int) $app->company_id;

        if (preg_match('/^[0-9a-f]{48}$/', $relayState) !== 1) {
            return null;
        }

        $waiting = DB::table('sso_states')
            ->where('state', $relayState)
            ->where('company_id', $companyId)
            ->where('provider', SsoApp::OIDC)
            ->whereNull('answer')
            ->where('created_at', '>', now()->subMinutes(SingleSignOn::STATE_MINUTES))
            ->first(['id', 'nonce']);

        if ($waiting === null) {
            Log::warning('saml answer without an open request', ['company' => $companyId]);

            return $relayState;
        }

        $who = $this->verify($app, $companyPublicId, $samlResponse, (string) $waiting->nonce);

        if ($who !== null) {
            // ⓘ উত্তর একবারই বসে — দুই উত্তর একসাথে এলে প্রথমটাই
            DB::table('sso_states')->where('id', $waiting->id)->where('company_id', $companyId)->whereNull('answer')
                ->update(['answer' => json_encode($who, JSON_THROW_ON_ERROR)]);
        }

        return $relayState;
    }

    /**
     * উত্তর যাচাই — মিললে জোড়ার পরিচয়, নইলে null (কারণ লগে, পর্দায় নয়)। ⓘ public কেবল পরীক্ষার জন্য।
     *
     * @return array{issuer: string, subject: string, email: string|null}|null
     */
    public function verify(SsoApp $app, string $companyPublicId, string $samlResponse, string $requestId): ?array
    {
        $companyId = (int) $app->company_id;

        if ($samlResponse === '' || strlen($samlResponse) > 262144) {
            return null;
        }

        $uri = $_SERVER['REQUEST_URI'] ?? null;
        $query = $_SERVER['QUERY_STRING'] ?? null;

        try {
            self::standAt(route('login.saml.acs', $companyPublicId));
            $response = new Response(new Settings($this->settings($app, $companyPublicId)), $samlResponse);
            $valid = $response->isValid($requestId);
        } catch (\Throwable $e) {
            Log::warning('saml answer refused', ['company' => $companyId, 'why' => $e->getMessage()]);

            return null;
        } finally {
            $_SERVER['REQUEST_URI'] = $uri;
            $_SERVER['QUERY_STRING'] = $query;
        }

        if (! $valid) {
            Log::warning('saml answer refused', ['company' => $companyId, 'why' => $response->getError()]);

            return null;
        }

        if (self::usesSha1($response->getXMLDocument())) {
            Log::warning('saml answer refused', ['company' => $companyId, 'why' => 'sha1 signature or digest']);

            return null;
        }

        $subject = trim((string) $response->getNameId());
        $assertion = (string) $response->getAssertionId();
        $until = $response->getAssertionNotOnOrAfter();

        if ($subject === '' || strlen($subject) > 255 || $assertion === '' || strlen($assertion) > 191) {
            Log::warning('saml answer refused', ['company' => $companyId, 'why' => 'subject or assertion id']);

            return null;
        }

        // ⓘ php-saml লেখে int, কিন্তু SubjectConfirmationData-য় NotOnOrAfter না থাকলে আসলে null — `> 0` দুটোই সামলায় (null > 0 মিথ্যা)
        if (! $this->remember($companyId, $assertion, $until > 0 ? $until : null)) {
            Log::warning('saml answer refused', ['company' => $companyId, 'why' => 'replay']);

            return null;
        }

        return ['issuer' => trim((string) $app->issuer), 'subject' => $subject, 'email' => $this->email($app, $response, $subject)];
    }

    /**
     * ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ — php-saml SHA-1 সই/ডাইজেস্ট এখনো মানে, বন্ধের সুইচ নেই। SHA-1 ভাঙা হ্যাশ;
     *    উত্তরের যেকোনো সই বা ডাইজেস্ট SHA-1 হলে উত্তরটাই ফেরে (Google, Microsoft Entra, Okta — সবাই আগে থেকেই SHA-256)।
     */
    private static function usesSha1(?\DOMDocument $document): bool
    {
        if ($document === null) {
            return true;
        }

        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');

        foreach ($xpath->query('//ds:SignatureMethod/@Algorithm | //ds:DigestMethod/@Algorithm') ?: [] as $algorithm) {
            if (preg_match('/sha1$/i', trim((string) $algorithm->nodeValue)) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * ⛔ assertion-এর ID একবারই — প্রথমবার সত্যি, পরের বার মিথ্যা (unique সূচি; দুই অনুরোধ একসাথে এলেও একটাই জেতে)।
     * ⓘ মেয়াদ পেরোনো পুরনো সারি এই কোম্পানির — মোছা, টেবিল বাড়ে না।
     */
    private function remember(int $companyId, string $assertionId, ?int $notOnOrAfter): bool
    {
        DB::table('saml_assertions')->where('company_id', $companyId)->where('expires_at', '<', now()->subMinutes(5))->delete();

        try {
            DB::table('saml_assertions')->insert([
                'public_id' => (string) \Illuminate\Support\Str::uuid7(),
                'company_id' => $companyId,
                'assertion_id' => $assertionId,
                // ⛔ app-এর সময় অঞ্চলে — createFromTimestamp একা UTC দেয়, ঘরে UTC-র ঘড়ি লেখা হত, আর নিচের মোছা (now(), ঢাকা +৬)
                //   সদ্য-লেখা সারিকে ৬ ঘণ্টা পুরনো ভেবে পরের ডাকেই মুছত — একই উত্তর দ্বিতীয়বার চলত (Mac, ১০ ডিসেম্বর ২০২৬; replay-র দাবি লাল)
                'expires_at' => $notOnOrAfter !== null
                    ? \Illuminate\Support\Carbon::createFromTimestamp($notOnOrAfter, (string) config('app.timezone'))
                    : now()->addHours(8),
                'created_at' => now(),
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /** ইমেইল কেবল দেখানোর জন্য — কোম্পানির বলা attribute থেকে, না থাকলে ইমেইলের মতো NameID; ⛔ খোঁজায় কখনো নয় */
    private function email(SsoApp $app, Response $response, string $subject): ?string
    {
        $attribute = trim((string) $app->saml_email_attr);
        $value = $attribute !== '' ? ($response->getAttributes()[$attribute][0] ?? null) : $subject;
        $value = is_string($value) ? mb_strtolower(trim($value)) : '';

        return str_contains($value, '@') && strlen($value) <= 191 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? $value : null;
    }

    /**
     * ⓘ php-saml "এখনকার ঠিকানা" পড়ে `$_SERVER` থেকে (Destination আর Recipient মেলাতে) — Cloudflare/প্রক্সির পিছনে সেটা http বা
     *   ভিতরের নাম হতে পারে। তাই ঠিকানা বসে অ্যাপের নিজের ACS (APP_URL) থেকে: Laravel আমাদের এখানেই এনেছে, আর উত্তরের
     *   Destination/Recipient ঠিক এটাই হতে হবে।
     */
    private static function standAt(string $acs): void
    {
        $parts = parse_url($acs);
        $https = ($parts['scheme'] ?? 'https') === 'https';
        \OneLogin\Saml2\Utils::setSelfProtocol($https ? 'https' : 'http');
        \OneLogin\Saml2\Utils::setSelfHost((string) ($parts['host'] ?? ''));
        \OneLogin\Saml2\Utils::setSelfPort(isset($parts['port']) ? (int) $parts['port'] : ($https ? 443 : 80));
        $_SERVER['REQUEST_URI'] = (string) ($parts['path'] ?? '/');
        unset($_SERVER['QUERY_STRING']);
    }

    /** SP-র entity ID = মেটাডেটার ঠিকানা (কোম্পানির public_id দিয়ে) — audience এটাই */
    public static function entityId(string $companyPublicId): string
    {
        return route('login.saml.metadata', $companyPublicId);
    }

    /**
     * ⓘ php-saml-এর সেটিং — strict, সইসহ assertion বাধ্যতামূলক, sha256। ⛔ `strict` বন্ধ মানে কোনো যাচাই নয়, তাই সবসময় চালু।
     *
     * @return array<string, mixed>
     */
    private function settings(SsoApp $app, string $companyPublicId): array
    {
        return [
            'strict' => true,
            'debug' => false,
            'baseurl' => null,
            'sp' => [
                'entityId' => self::entityId($companyPublicId),
                'assertionConsumerService' => ['url' => route('login.saml.acs', $companyPublicId), 'binding' => Constants::BINDING_HTTP_POST],
                'NameIDFormat' => self::NAME_ID,
                'x509cert' => '',
                'privateKey' => '',
            ],
            'idp' => [
                'entityId' => trim((string) $app->issuer),
                'singleSignOnService' => ['url' => (string) $app->saml_sso_url, 'binding' => Constants::BINDING_HTTP_REDIRECT],
                'x509cert' => self::certBody((string) $app->saml_cert),
            ],
            'security' => [
                'authnRequestsSigned' => false,
                'wantAssertionsSigned' => true,
                'wantMessagesSigned' => false,
                'wantNameId' => true,
                'wantXMLValidation' => true,
                'rejectUnsolicitedResponsesWithInResponseTo' => true,
                // ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬: লাইব্রেরির নিজের মান false — Destination ছাড়া উত্তরও মানত
                'requireDestination' => true,
                'destinationStrictlyMatches' => true,
                'relaxDestinationValidation' => false,
                'requestedAuthnContext' => false,
                'signatureAlgorithm' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
                'digestAlgorithm' => 'http://www.w3.org/2001/04/xmlenc#sha256',
            ],
        ];
    }

    /** সনদের ভিতরটা — PEM-এর মাথা-লেজ আর ফাঁকা বাদে; base64 না হলে খালি */
    public static function certBody(string $cert): string
    {
        $body = preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $cert) ?? '';

        return $body !== '' && preg_match('/^[A-Za-z0-9+\/]+={0,2}$/', $body) === 1 && base64_decode($body, true) !== false ? $body : '';
    }
}
