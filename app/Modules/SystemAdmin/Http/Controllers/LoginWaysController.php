<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Http\Controllers;

use App\Core\Security\IdleClock;
use App\Core\Security\IdleLogins;
use App\Core\Security\LoginLock;
use App\Core\Security\LoginWays;
use App\Core\Security\OfficeNetwork;
use App\Core\Security\SingleSignOn;
use App\Core\Support\CompanyContext;
use App\Models\SsoApp;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ লগইন নিরাপত্তা › লগইনের উপায় — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৮ ([[LoginWays]])।
 *
 * ⓘ সারিগুলো তিন রকম:
 *   ১. সত্যিকারের সুইচ — আঙুল/মুখ আর ফোনে QR (কোম্পানি ধরে), "মনে রাখুন" শুরু থেকে টিক (গোটা ব্যবস্থার; বদলাতে পারেন কেবল
 *      সব কোম্পানির মালিক, [[SettingsService::mayChange()]])।
 *   ২. Google, Microsoft, অফিসের SSO — কোম্পানির নিজের অ্যাপ, নিচের আলাদা ঘরে ([[saveSso()]], [[SingleSignOn]]); অ্যাপের PIN
 *      সত্যিকারের সুইচ (মালিকের আদেশ ৮ ডিসেম্বর ২০২৬: "গুগল মাইক্রোসফট আর এসএসও দিয়ে লগইন … করে ফেলো")।
 *   ৩. দেখানো, বদল অন্য জায়গায় — পাসওয়ার্ড (সবসময় খোলা, তালাবদ্ধ), Authenticator (কার জন্য বাধ্যতামূলক — ব্যবহারকারীর
 *      পাতায়), তালা (৫ বার · ১৫ মিনিট — সব দরজার এক দেয়াল, [[LoginLock]]), কিছু না করলে কত মিনিট (কন্ট্রোল প্যানেলে)।
 *   ⛔ একই জিনিস দুই জায়গায় বদলানো যায় না — কোনটা আসল প্রশ্ন ওঠে।
 */
final class LoginWaysController extends Controller implements HasMiddleware
{
    /** এই পাতার নিজের সুইচ — ফর্মে কেবল এগুলোই */
    private const OWN = [LoginWays::PASSKEY, LoginWays::QR, LoginWays::APP_PIN, LoginWays::REMEMBER_DEFAULT];

    private const GUID = '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/';

    public function __construct(private readonly MenuBuilder $menu, private readonly SettingsService $settings) {}

    public static function middleware(): array
    {
        return [new Middleware('can:system_admin.settings.manage')];
    }

    public function show(Request $request, IdleClock $idle, SingleSignOn $sso): View
    {
        $user = $request->user();

        // ⓘ এই কোম্পানির অ্যাপগুলো — ⛔ গোপন চাবি কখনো পর্দায় নয়, কেবল "বসানো আছে"
        $apps = SsoApp::query()->where('company_id', CompanyContext::id())->get()->keyBy('provider');

        return view('system_admin::security.ways', [
            'menu' => $this->menu->forUser($user),
            'passkey' => (bool) $this->settings->get(LoginWays::PASSKEY, true),
            'qr' => (bool) $this->settings->get(LoginWays::QR, true),
            'appPin' => (bool) $this->settings->get(LoginWays::APP_PIN, true),
            'apps' => $apps,
            'appsReady' => $apps->map(fn (SsoApp $app) => $app->enabled && $sso->complete($app))->all(),
            'backUrl' => $sso->backUrl(),
            // ⓘ SAML-এ IdP-তে বসানোর এই কোম্পানির নিজের দুই ঠিকানা ([[SamlController]]) — public_id দিয়ে, নাম দিয়ে নয়
            'samlMetadata' => route('login.saml.metadata', (string) \App\Models\Company::query()->whereKey(CompanyContext::id())->value('public_id')),
            'samlAcs' => route('login.saml.acs', (string) \App\Models\Company::query()->whereKey(CompanyContext::id())->value('public_id')),
            'rememberDefault' => (bool) $this->settings->get(LoginWays::REMEMBER_DEFAULT, false),
            'mayRemember' => $this->settings->mayChange(LoginWays::REMEMBER_DEFAULT, $user),
            'idleMinutes' => $idle->companyMax(),
            'networks' => app(OfficeNetwork::class)->here(),
            'idleLogin' => (bool) $this->settings->get(IdleLogins::ON, false) ? [
                'warn' => (int) $this->settings->get(IdleLogins::WARN_DAYS, IdleLogins::WARN_DEFAULT),
                'close' => (int) $this->settings->get(IdleLogins::CLOSE_DAYS, IdleLogins::CLOSE_DEFAULT),
                'never' => (int) $this->settings->get(IdleLogins::NEVER_DAYS, IdleLogins::NEVER_DEFAULT),
            ] : null,
            'myIp' => (string) $request->ip(),
            'lockTries' => LoginLock::TRIES,
            'lockMinutes' => LoginLock::MINUTES,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'ways' => ['nullable', 'array'],
            'ways.passkey' => ['nullable', 'boolean'],
            'ways.qr' => ['nullable', 'boolean'],
            'ways.app_pin' => ['nullable', 'boolean'],
            'ways.remember_default' => ['nullable', 'boolean'],
        ]);

        $wanted = [
            LoginWays::PASSKEY => $request->boolean('ways.passkey'),
            LoginWays::QR => $request->boolean('ways.qr'),
            LoginWays::APP_PIN => $request->boolean('ways.app_pin'),
            LoginWays::REMEMBER_DEFAULT => $request->boolean('ways.remember_default'),
        ];

        $changed = 0;

        foreach (self::OWN as $key) {
            // ⛔ গোটা ব্যবস্থার সুইচ কেবল সব কোম্পানির মালিকের — না পারলে নীরবে আগের মান থাকে (ঘরটা পাতায় বন্ধ দেখানো)
            if (! $this->settings->mayChange($key, $request->user())) {
                continue;
            }

            if ((bool) $this->settings->get($key) !== $wanted[$key]) {
                $this->settings->set($key, $wanted[$key]);
                $changed++;
            }
        }

        return redirect()->route('system_admin.login-ways')
            ->with('status', trans_choice('system_admin::security.ways_saved', $changed, ['count' => $changed]));
    }

    /**
     * ⭐ The office network ([[OfficeNetwork]]) - its own form, so saving a switch above never empties the list.
     *
     * ⛔ A list that would shut out the very person saving it is refused: they would lose this page, and with it the way back.
     */
    public function saveNetworks(Request $request): RedirectResponse
    {
        $data = $request->validate(['networks' => ['nullable', 'string', 'max:5000']]);

        ['good' => $good, 'bad' => $bad] = OfficeNetwork::read((string) ($data['networks'] ?? ''));

        if ($bad !== []) {
            throw ValidationException::withMessages(['networks' => __('system_admin::security.networks_bad', ['list' => implode(', ', array_slice($bad, 0, 5))])]);
        }

        if (count($good) > OfficeNetwork::MOST) {
            throw ValidationException::withMessages(['networks' => __('system_admin::security.networks_many', ['most' => OfficeNetwork::MOST])]);
        }

        if ($good !== [] && ! OfficeNetwork::holds($good, $request->ip()) && ! $request->user()->can(OfficeNetwork::KEY)) {
            throw ValidationException::withMessages(['networks' => __('system_admin::security.networks_shuts_you', ['ip' => (string) $request->ip()])]);
        }

        $this->settings->set(OfficeNetwork::NETWORKS, implode("\n", $good));

        return redirect()->route('system_admin.login-ways')
            ->with('status', $good === [] ? __('system_admin::security.networks_off_saved') : trans_choice('system_admin::security.networks_saved', count($good), ['count' => count($good)]));
    }

    /**
     * ⭐ কোম্পানির নিজের Google / Microsoft / অফিসের SSO অ্যাপ (নমুনা, পর্দা ২৮; [[SingleSignOn]])।
     *
     * ⛔ গোপন চাবি এনক্রিপ্ট করে রাখা, আর কখনো পর্দায় ফেরে না — খালি রাখলে আগেরটাই থাকে। Microsoft-এ প্রতিষ্ঠানের GUID
     * (tenant) বাধ্যতামূলক — কেবল সেই প্রতিষ্ঠানের অ্যাকাউন্ট ঢোকে; অফিসের SSO-তে issuer https-এ। ⓘ SAML এখন নেই — পাতায় লেখা।
     */
    public function saveSso(Request $request, string $provider): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $app = SsoApp::query()->where('company_id', $companyId)->where('provider', $provider)->first();

        // ⭐ অফিসের ঘর SAML-এ (সমন্বয়কের আদেশ, ৯ ডিসেম্বর ২০২৬; [[SamlSignOn]]) — তখন চাবি নয়, IdP-র entity ID, SSO ঠিকানা আর সনদ
        $saml = $provider === SsoApp::OIDC && $request->input($provider.'.protocol') === SsoApp::PROTOCOL_SAML;
        $oidcKeys = ! $saml;

        $data = $request->validate([
            $provider => ['required', 'array'],
            $provider.'.protocol' => [$provider === SsoApp::OIDC ? 'required' : 'prohibited', 'string', 'in:'.SsoApp::PROTOCOL_OIDC.','.SsoApp::PROTOCOL_SAML],
            $provider.'.client_id' => [$oidcKeys ? 'required' : 'nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9._@:\/-]+$/'],
            $provider.'.client_secret' => [$oidcKeys && ($app === null || $app->secret() === null) ? 'required' : 'nullable', 'string', 'max:500'],
            $provider.'.tenant' => [$provider === SsoApp::MICROSOFT ? 'required' : 'nullable', 'string', 'regex:'.self::GUID],
            $provider.'.issuer' => [$provider === SsoApp::OIDC && ! $saml ? 'required' : 'nullable', 'string', 'max:255', 'url:https', 'starts_with:https://'],
            $provider.'.saml_entity' => [$saml ? 'required' : 'nullable', 'string', 'max:255', 'regex:/^\S+$/'],
            $provider.'.saml_sso_url' => [$saml ? 'required' : 'nullable', 'string', 'max:500', 'url:https', 'starts_with:https://'],
            $provider.'.saml_cert' => [$saml ? 'required' : 'nullable', 'string', 'max:20000',
                // ⛔ `@` — ভুল সনদে openssl_x509_read সতর্কবার্তা দেয়, Laravel সেটাকে ErrorException বানায়: ঘরে ভুল লেখা দিলে ফর্মের
                //   ভুল-বার্তার বদলে পাতা 500 দিত (Mac-এর ছবি তোলার পরীক্ষা, ১০ ডিসেম্বর ২০২৬)। false-টাই আমাদের উত্তর।
                fn (string $attr, mixed $v, \Closure $fail) => $v === null || $v === '' || @openssl_x509_read("-----BEGIN CERTIFICATE-----\n"
                    .chunk_split(\App\Core\Security\SamlSignOn::certBody((string) $v), 64, "\n").'-----END CERTIFICATE-----') !== false
                    ? null : $fail(__('system_admin::security.saml_cert_hint'))],
            $provider.'.saml_email_attr' => ['nullable', 'string', 'max:191', 'regex:/^\S+$/'],
            $provider.'.domain' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+$/'],
            $provider.'.enabled' => ['nullable', 'boolean'],
        ], [], [
            $provider.'.client_id' => __('system_admin::security.sso_client_id'),
            $provider.'.client_secret' => __('system_admin::security.sso_client_secret'),
            $provider.'.tenant' => __('system_admin::security.sso_tenant'),
            $provider.'.issuer' => __('system_admin::security.sso_issuer'),
            $provider.'.domain' => __('system_admin::security.sso_domain'),
            $provider.'.saml_entity' => __('system_admin::security.saml_entity'),
            $provider.'.saml_sso_url' => __('system_admin::security.saml_sso_url'),
            $provider.'.saml_cert' => __('system_admin::security.saml_cert'),
            $provider.'.saml_email_attr' => __('system_admin::security.saml_email_attr'),
        ])[$provider];

        $values = [
            'client_id' => blank($data['client_id'] ?? null) ? null : trim((string) $data['client_id']),
            'tenant' => $provider === SsoApp::MICROSOFT ? strtolower(trim((string) $data['tenant'])) : null,
            // ⓘ SAML-এ issuer = IdP-র entity ID — জোড়ার issuer-ও সেটাই ([[SamlSignOn::verify()]])
            'issuer' => $provider !== SsoApp::OIDC ? null : ($saml ? trim((string) $data['saml_entity']) : rtrim(trim((string) $data['issuer']), '/')),
            'protocol' => $saml ? SsoApp::PROTOCOL_SAML : SsoApp::PROTOCOL_OIDC,
            'saml_sso_url' => $saml ? trim((string) $data['saml_sso_url']) : null,
            'saml_cert' => $saml ? trim((string) $data['saml_cert']) : null,
            'saml_email_attr' => $saml && filled($data['saml_email_attr'] ?? null) ? trim((string) $data['saml_email_attr']) : null,
            'domain' => blank($data['domain'] ?? null) ? null : strtolower(trim((string) $data['domain'])),
            'enabled' => (bool) ($data['enabled'] ?? false),
            'updated_by' => $request->user()?->getKey(),
        ];

        if (filled($data['client_secret'] ?? null)) {
            $values['client_secret'] = trim((string) $data['client_secret']);
        }

        // ⓘ মডেল ধরে — বসানো আর বদল দুটোই খাতায় ([[IsAudited]]); গোপন চাবি খাতায় ঢাকা (`encrypted`)
        if ($app === null) {
            SsoApp::query()->create(['company_id' => $companyId, 'provider' => $provider] + $values);
        } else {
            $app->fill($values)->save();
        }

        return redirect()->route('system_admin.login-ways')
            ->with('status', __('system_admin::security.sso_saved', ['provider' => __('auth.sso.name.'.$provider)]));
    }
}
