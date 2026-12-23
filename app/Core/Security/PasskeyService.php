<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Engines\Audit\AuditEngine;
use App\Models\Passkey;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Cose\Algorithm\Manager;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\RSA\RS256;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AttestationStatement\PackedAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * ⭐ আঙুল বা মুখ দিয়ে ঢোকা (passkey, WebAuthn Level 3) — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ৩, ১৪–২০, ২৭)।
 *
 * ── কে কী মেলায় ─────────────────────────────────────────────────────────
 * ⛔ নিজের হাতে লেখা ক্রিপ্টো নয় — যাচাইয়ের সব ধাপ (চ্যালেঞ্জ, origin, RP-আইডির হ্যাশ, সই, গণনা, UV) `web-auth/webauthn-lib`
 * (5.3.18, সংস্করণ বাঁধা)-এর W3C-র ক্রমে। এখানে কেবল: প্রশ্ন বানানো, সেশনে রাখা, উত্তর মেলাতে লাইব্রেরিকে দেওয়া, আর খাতা।
 *
 * ── প্রশ্নটা (challenge) একবারের, দুই মিনিটের ──────────────────────────
 * ৩২ বাইট এলোমেলো, সেশনে (সার্ভারের ভিতরে; ব্রাউজারে কেবল প্রশ্নটা যায়)। ⛔ মেলানোর সময় **`pull`** — ভুল হোক বা ঠিক, প্রশ্নটা
 * আর থাকে না, তাই একই উত্তর দ্বিতীয়বার চলে না; দুই মিনিট পেরোলে মেলানোর আগেই বাতিল।
 *
 * ── খাতায় কী থাকে ───────────────────────────────────────────────────────
 * কেবল **সর্বজনীন চাবি** আর গণনা (`passkeys.source`)। মুখ বা আঙুলের ছবি কম্পিউটারের বাইরে কখনো আসে না — সেটাই WebAuthn-এর
 * নকশা। ডাটাবেজ ফাঁসে কোনো চাবি নকল করা যায় না: গোপন অংশটা কম্পিউটারের চিপে।
 *
 * ── ⓘ কেন এক ধাপেই পুরো লগইন ──────────────────────────────────────────
 * passkey নিজেই দুই প্রমাণ: যন্ত্রটা হাতে আছে (চাবি), আর মানুষটা নিজে (আঙুল/মুখ/PIN — `userVerification: required`)।
 * NIST SP 800-63B এটাকে বহু-ধাপের প্রমাণ (AAL2) ধরে, তাই দুই ধাপ চালু থাকলেও আলাদা ছয় অঙ্ক চাওয়া হয় না।
 */
final class PasskeyService
{
    /** সেশনের ঘর — বসানোর প্রশ্ন (মানুষটার) আর ঢোকার প্রশ্ন (নাম জানার আগে) */
    public const REGISTER = 'passkey.register';

    public const LOGIN = 'passkey.login';

    /** প্রশ্নের আয়ু — দুই মিনিট; কম্পিউটারের জানালাকে বলা হয় এক মিনিট */
    public const TTL_SECONDS = 120;

    public const TIMEOUT_MS = 60000;

    /** একজনের কয়টা চাবি — অফিসের, বাসার, ফোনের … বিশটা যথেষ্ট; সীমা না থাকলে খাতা ভরানো যেত */
    public const MAX_PER_USER = 20;

    /**
     * ⭐ ফোনের অ্যাপের প্রশ্ন — session নেই, তাই প্রশ্নটা এককালীন cache-চাবিতে (১২০ সেকেন্ড, একবারই `pull`); চাবির নাম
     * কেবল প্রশ্ন-আইডির sha256 (ফোনের Android passkey, ৯ ডিসেম্বর ২০২৬; সমন্বয়কের অনুমোদিত নকশা)।
     */
    public const APP_CACHE = 'passkey.app.';

    private ?SerializerInterface $serializer = null;

    public function __construct(private readonly AuditEngine $audit, private readonly LoginWays $ways) {}

    /**
     * চালু করার প্রশ্ন — ব্রাউজারের `navigator.credentials.create()`-এর জন্য JSON (বাইটগুলো base64url)।
     *
     * ⓘ `residentKey: required` — চাবিটা কম্পিউটারেই নাম মনে রাখে, তাই পরের বার নাম না লিখেই ঢোকা যায় (পর্দা ৩, ১৭)।
     * ⓘ একই কম্পিউটারে দ্বিতীয়বার নয় — আগের চাবিগুলো `excludeCredentials`-এ।
     *
     * @return array<string, mixed>
     */
    public function registrationOptions(User $user, Request $request): array
    {
        $json = $this->serializer()->serialize($this->creationOptions($user, $request), 'json', $this->context());
        $request->session()->put(self::REGISTER, ['json' => $json, 'user' => $user->getKey(), 'at' => now()->getTimestamp()]);

        return (array) json_decode($json, true, 32, JSON_THROW_ON_ERROR);
    }

    /**
     * ⭐ ফোনের অ্যাপে চাবি বসানোর প্রশ্ন — ওয়েবের একই প্রশ্ন, কেবল session-এর বদলে এককালীন প্রশ্ন-আইডি।
     *
     * @return array{challengeId: string, options: array<string, mixed>}
     */
    public function appRegistrationOptions(User $user, Request $request): array
    {
        return $this->hold($this->creationOptions($user, $request), $user);
    }

    /**
     * ফোনের অ্যাপে চাবি বসানো — উত্তর মিলতে হবে অ্যাপের সইয়ের ছাপে (`android:apk-key-hash:…`), ওয়েবের পাতার নয়।
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws PasskeyRefused
     */
    public function appRegister(User $user, Request $request, string $challengeId, array $payload, string $label): Passkey
    {
        $options = $this->taken($this->pullApp($challengeId), PublicKeyCredentialCreationOptions::class, $user);

        return $this->finishRegister($user, $request, $options, $payload, $label, true);
    }

    /**
     * ⭐ ফোনের অ্যাপের ঢোকার প্রশ্ন — নাম ছাড়া, ওয়েবের মতো।
     *
     * @return array{challengeId: string, options: array<string, mixed>}
     */
    public function appLoginOptions(Request $request): array
    {
        return $this->hold($this->requestOptions($request), null);
    }

    /**
     * ফোনের অ্যাপে ঢোকা — একই সব যাচাই, origin কেবল অ্যাপের সইয়ের ছাপ।
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws PasskeyRefused
     */
    public function appLogin(Request $request, string $challengeId, array $payload): User
    {
        $options = $this->taken($this->pullApp($challengeId), PublicKeyCredentialRequestOptions::class, null);

        return $this->finishLogin($request, $options, $payload, true);
    }

    private function creationOptions(User $user, Request $request): PublicKeyCredentialCreationOptions
    {
        return PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create((string) config('app.name', 'UBOS Pro'), $this->rpId($request)),
            PublicKeyCredentialUserEntity::create(
                (string) ($user->login_id ?: ($user->email ?: $user->name)),
                $this->handle($user),
                (string) $user->name,
            ),
            random_bytes(32),
            [
                PublicKeyCredentialParameters::createPk(-7),   // ES256 — Windows Hello, Touch ID, Android
                PublicKeyCredentialParameters::createPk(-257), // RS256 — পুরনো Windows Hello
            ],
            AuthenticatorSelectionCriteria::create(
                null,
                AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
            ),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            $user->passkeys()->get()->map(fn (Passkey $key): PublicKeyCredentialDescriptor => $this->record($key)->getPublicKeyCredentialDescriptor())->all(),
            self::TIMEOUT_MS,
        );
    }

    /**
     * চালু করা — উত্তরটা মিললে চাবি খাতায়।
     *
     * @param  array<string, mixed>  $payload  ব্রাউজারের `PublicKeyCredential` (JSON)
     *
     * @throws PasskeyRefused প্রশ্ন নেই/পুরনো, উত্তর মেলেনি, বা সীমা পূর্ণ
     */
    public function register(User $user, Request $request, array $payload, string $label): Passkey
    {
        $options = $this->take($request, self::REGISTER, PublicKeyCredentialCreationOptions::class, $user);

        return $this->finishRegister($user, $request, $options, $payload, $label, false);
    }

    /** @param array<string, mixed> $payload */
    private function finishRegister(User $user, Request $request, PublicKeyCredentialCreationOptions $options, array $payload, string $label, bool $app): Passkey
    {
        if ($user->passkeys()->count() >= self::MAX_PER_USER) {
            throw new PasskeyRefused('limit');
        }

        try {
            $credential = $this->credential($payload);
            $response = $credential->response;

            if (! $response instanceof AuthenticatorAttestationResponse) {
                throw new PasskeyRefused('shape');
            }

            $record = AuthenticatorAttestationResponseValidator::create($this->ceremonies($request, $app)->creationCeremony())
                ->check($response, $options, $this->host($request));
        } catch (PasskeyRefused $refused) {
            throw $refused;
        } catch (Throwable $e) {
            throw new PasskeyRefused('verify', $e);
        }

        $id = $record->publicKeyCredentialId;

        // ⛔ একই চাবি দুইবার নয় (অন্য কারো নামেও নয়) — `credential_hash` unique
        if (Passkey::query()->where('credential_hash', hash('sha256', $id))->exists()) {
            throw new PasskeyRefused('duplicate');
        }

        $key = Passkey::query()->create([
            'user_id' => $user->getKey(),
            'credential_hash' => hash('sha256', $id),
            'credential_id' => $this->b64u($id),
            'source' => $this->sourceOf($record),
            'sign_count' => $record->counter,
            'label' => mb_substr($label, 0, 120),
            'aaguid' => $record->aaguid->toRfc4122(),
            'last_used_at' => now(),
        ]);

        $this->audit->recordAction($user, 'passkey_added', $key->label);

        return $key;
    }

    /**
     * ঢোকার প্রশ্ন — নাম ছাড়া (`allowCredentials` খালি): কম্পিউটার নিজেই দেখায় এই ঠিকানার কোন চাবি তার কাছে আছে।
     * ⓘ নাম চাইলে "এই নামের চাবি আছে কি না" বাইরে বলা হত — অচেনা মানুষের কাছে সেটাও একটা খবর।
     *
     * @return array<string, mixed>
     */
    public function loginOptions(Request $request): array
    {
        $json = $this->serializer()->serialize($this->requestOptions($request), 'json', $this->context());
        $request->session()->put(self::LOGIN, ['json' => $json, 'user' => null, 'at' => now()->getTimestamp()]);

        return (array) json_decode($json, true, 32, JSON_THROW_ON_ERROR);
    }

    /**
     * ঢোকা — উত্তর মিললে মানুষটা; গণনা আর শেষ ব্যবহার বসে।
     *
     * ⛔ বন্ধ অ্যাকাউন্ট ঢোকে না — চাবি থাকলেও। ⛔ গণনা পেছালে (নকল করা চাবির চিহ্ন) লাইব্রেরি ফেরায় ([[CheckCounter]])।
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws PasskeyRefused
     */
    public function login(Request $request, array $payload): User
    {
        $options = $this->take($request, self::LOGIN, PublicKeyCredentialRequestOptions::class, null);

        return $this->finishLogin($request, $options, $payload, false);
    }

    private function requestOptions(Request $request): PublicKeyCredentialRequestOptions
    {
        return PublicKeyCredentialRequestOptions::create(
            random_bytes(32),
            $this->rpId($request),
            [],
            PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            self::TIMEOUT_MS,
        );
    }

    /** @param array<string, mixed> $payload */
    private function finishLogin(Request $request, PublicKeyCredentialRequestOptions $options, array $payload, bool $app): User
    {
        try {
            $credential = $this->credential($payload);
            $response = $credential->response;

            if (! $response instanceof AuthenticatorAssertionResponse) {
                throw new PasskeyRefused('shape');
            }

            $key = Passkey::query()->where('credential_hash', hash('sha256', $credential->rawId))->first();

            if ($key === null) {
                throw new PasskeyRefused('unknown');
            }

            $record = AuthenticatorAssertionResponseValidator::create($this->ceremonies($request, $app)->requestCeremony())
                ->check($this->record($key), $response, $options, $this->host($request), $this->handle($key->user));
        } catch (PasskeyRefused $refused) {
            throw $refused;
        } catch (Throwable $e) {
            throw new PasskeyRefused('verify', $e);
        }

        $user = $key->user;

        if ($user === null || ! $user->is_active) {
            throw new PasskeyRefused('inactive');
        }

        // ⭐ কোম্পানির নীতি বন্ধ করেছে (লগইনের নমুনা, পর্দা ২৮; [[LoginWays]]) — পর্দায় একই একটাই কথা
        if (! $this->ways->passkeyFor($user)) {
            throw new PasskeyRefused('policy_off');
        }

        $key->forceFill([
            'source' => $this->sourceOf($record),
            'sign_count' => $record->counter,
            'last_used_at' => now(),
        ])->save();

        return $user;
    }

    /** @return Collection<int, Passkey> নতুন ব্যবহার আগে */
    public function liveFor(User $user): Collection
    {
        return $user->passkeys()->latest('last_used_at')->get();
    }

    public function has(User $user): bool
    {
        return $user->passkeys()->exists();
    }

    /** একটা চাবি বাতিল — "আমার ডিভাইস"-এর "বাতিল"। ⛔ কেবল নিজের; অন্যের public_id → false */
    public function forget(User $user, string $publicId): bool
    {
        $key = $user->passkeys()->where('public_id', $publicId)->first();

        if ($key === null) {
            return false;
        }

        $key->delete();
        $this->audit->recordAction($user, 'passkey_removed', $key->label);

        return true;
    }

    /**
     * ⛔ প্রশ্নটা তুলে নেওয়া (`pull`) — একবারই; পুরনো বা অন্য মানুষের হলে বাতিল।
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function take(Request $request, string $key, string $class, ?User $user): object
    {
        return $this->taken($request->session()->pull($key), $class, $user);
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function taken(mixed $held, string $class, ?User $user): object
    {
        if (! is_array($held) || ! is_string($held['json'] ?? null)) {
            throw new PasskeyRefused('no_challenge');
        }

        if ((int) ($held['at'] ?? 0) < now()->getTimestamp() - self::TTL_SECONDS) {
            throw new PasskeyRefused('expired');
        }

        if ($user !== null && (int) ($held['user'] ?? 0) !== (int) $user->getKey()) {
            throw new PasskeyRefused('no_challenge');
        }

        return $this->serializer()->deserialize($held['json'], $class, 'json');
    }

    /**
     * ফোনের প্রশ্ন রাখা — প্রশ্ন-আইডি ৩২ এলোমেলো বাইট (base64url, ৪৩ অক্ষর); cache-এ কেবল তার sha256।
     *
     * @return array{challengeId: string, options: array<string, mixed>}
     */
    private function hold(PublicKeyCredentialCreationOptions|PublicKeyCredentialRequestOptions $options, ?User $user): array
    {
        $json = $this->serializer()->serialize($options, 'json', $this->context());
        $id = $this->b64u(random_bytes(32));
        Cache::put(self::APP_CACHE.hash('sha256', $id), ['json' => $json, 'user' => $user?->getKey(), 'at' => now()->getTimestamp()], self::TTL_SECONDS);

        return ['challengeId' => $id, 'options' => (array) json_decode($json, true, 32, JSON_THROW_ON_ERROR)];
    }

    /** ⛔ একবারই — `pull`; আকার না মিললে cache ছোঁয়াই হয় না */
    private function pullApp(string $challengeId): mixed
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/', $challengeId) !== 1) {
            return null;
        }

        return Cache::pull(self::APP_CACHE.hash('sha256', $challengeId));
    }

    /**
     * ⭐ অ্যাপের origin — Android passkey-র clientDataJSON-এ `android:apk-key-hash:<APK-র সইয়ের সনদের sha256, base64url>`
     * (config `mobile.android.apk_key_hashes`)। ⓘ ফাঁকা হলে ফোনের কোনো চাবি মেলে না — ওয়েবের origin এখানে চলে না।
     *
     * @return list<string>
     */
    private function appOrigins(): array
    {
        $hashes = config('mobile.android.apk_key_hashes', []);
        $hashes = is_string($hashes) ? explode(',', $hashes) : (array) $hashes;

        return array_values(array_map(
            fn (string $hash): string => 'android:apk-key-hash:'.$hash,
            array_filter(array_map(fn ($h): string => trim((string) $h), $hashes), fn (string $h): bool => preg_match('/^[A-Za-z0-9_-]{43}$/', $h) === 1),
        ));
    }

    /** @param array<string, mixed> $payload */
    private function credential(array $payload): PublicKeyCredential
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->serializer()->deserialize($json, PublicKeyCredential::class, 'json');
    }

    /**
     * সর্বজনীন চাবির খাতা — `passkeys.source` JSON কলাম, `array` cast ([[AJsonColumnWithoutACastKillsTheInsertTest]])।
     * ⓘ লাইব্রেরির নিজের JSON লেখাটা **অক্ষরে অক্ষরে** একটা ঘরে (`record`) — অ্যারেতে ভেঙে আবার জোড়া দিলে খালি বস্তু `{}`
     *   তালিকা `[]` হয়ে যেত, আর চাবিটা আর পড়া যেত না।
     *
     * @return array{v: int, record: string}
     */
    private function sourceOf(CredentialRecord $record): array
    {
        return ['v' => 1, 'record' => $this->serializer()->serialize($record, 'json', $this->context())];
    }

    private function record(Passkey $key): CredentialRecord
    {
        // ⓘ cast-এর আগে বসা সারিতে লাইব্রেরির JSON সরাসরি ছিল — কাঁচা লেখা থেকেই পড়া
        $raw = (string) $key->getRawOriginal('source');
        $wrapped = json_decode($raw, true);
        $json = is_array($wrapped) && is_string($wrapped['record'] ?? null) ? $wrapped['record'] : $raw;

        return $this->serializer()->deserialize($json, CredentialRecord::class, 'json');
    }

    /**
     * মানুষটার চাবি-পরিচয় (user handle) — public_id, সংখ্যার আইডি নয়: কম্পিউটারে জমা থাকে, তাই ভিতরের নম্বর বাইরে যায় না।
     */
    private function handle(?User $user): string
    {
        return (string) $user?->public_id;
    }

    /**
     * RP-আইডি — পাতার নিজের ঠিকানা (demo.… বা erp.…), পোর্ট ছাড়া। ⓘ `APP_URL`-এর উপর নয়: একই কোড দুই ঠিকানায় চলে।
     */
    private function rpId(Request $request): string
    {
        return $request->getHost();
    }

    private function host(Request $request): string
    {
        return $request->getHost();
    }

    private function ceremonies(Request $request, bool $app = false): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory;

        // ⓘ কেবল এই পাতার নিজের origin (স্কিম+ঠিকানা+পোর্ট) চলে; localhost-এ http-ও (পরীক্ষা)
        // ⓘ ফোনের অ্যাপে কেবল অ্যাপের সইয়ের ছাপ — ফাঁকা হলে এমন origin যা কখনো মেলে না, যাতে খালি তালিকায় "সব চলে" না হয়
        $factory->setAllowedOrigins($app ? ($this->appOrigins() ?: ['android:apk-key-hash:none']) : [$request->getSchemeAndHttpHost()]);
        $factory->setAttestationStatementSupportManager($this->formats());

        return $factory;
    }

    private function serializer(): SerializerInterface
    {
        return $this->serializer ??= (new WebauthnSerializerFactory($this->formats()))->create();
    }

    /**
     * কোন প্রমাণ-রূপ চলে — `none` (আমরা `attestation: none` চাই, ব্রাউজার নির্মাতার পরিচয় মুছে দেয়) আর `packed` (কিছু
     * নিরাপত্তা-চাবি তবু নিজের সই পাঠায়)। ⓘ নির্মাতার তালিকা (FIDO MDS) মেলানো হয় না — কোন কোম্পানির যন্ত্র তা জানার দরকার
     * নেই, কেবল চাবিটা একই থাকা।
     */
    private function formats(): AttestationStatementSupportManager
    {
        return new AttestationStatementSupportManager([
            new NoneAttestationStatementSupport,
            PackedAttestationStatementSupport::create(Manager::create()->add(ES256::create(), RS256::create())),
        ]);
    }

    /** @return array<string, mixed> */
    private function context(): array
    {
        return [AbstractObjectNormalizer::SKIP_NULL_VALUES => true, JsonEncode::OPTIONS => JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES];
    }

    private function b64u(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
