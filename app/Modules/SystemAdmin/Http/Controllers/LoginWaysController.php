<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Http\Controllers;

use App\Core\Security\IdleClock;
use App\Core\Security\LoginLock;
use App\Core\Security\LoginWays;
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
            'rememberDefault' => (bool) $this->settings->get(LoginWays::REMEMBER_DEFAULT, false),
            'mayRemember' => $this->settings->mayChange(LoginWays::REMEMBER_DEFAULT, $user),
            'idleMinutes' => $idle->companyMax(),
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
     * ⭐ কোম্পানির নিজের Google / Microsoft / অফিসের SSO অ্যাপ (নমুনা, পর্দা ২৮; [[SingleSignOn]])।
     *
     * ⛔ গোপন চাবি এনক্রিপ্ট করে রাখা, আর কখনো পর্দায় ফেরে না — খালি রাখলে আগেরটাই থাকে। Microsoft-এ প্রতিষ্ঠানের GUID
     * (tenant) বাধ্যতামূলক — কেবল সেই প্রতিষ্ঠানের অ্যাকাউন্ট ঢোকে; অফিসের SSO-তে issuer https-এ। ⓘ SAML এখন নেই — পাতায় লেখা।
     */
    public function saveSso(Request $request, string $provider): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $app = SsoApp::query()->where('company_id', $companyId)->where('provider', $provider)->first();

        $data = $request->validate([
            $provider => ['required', 'array'],
            $provider.'.client_id' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9._@:\/-]+$/'],
            $provider.'.client_secret' => [$app === null ? 'required' : 'nullable', 'string', 'max:500'],
            $provider.'.tenant' => [$provider === SsoApp::MICROSOFT ? 'required' : 'nullable', 'string', 'regex:'.self::GUID],
            $provider.'.issuer' => [$provider === SsoApp::OIDC ? 'required' : 'nullable', 'string', 'max:255', 'url:https', 'starts_with:https://'],
            $provider.'.domain' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+$/'],
            $provider.'.enabled' => ['nullable', 'boolean'],
        ], [], [
            $provider.'.client_id' => __('system_admin::security.sso_client_id'),
            $provider.'.client_secret' => __('system_admin::security.sso_client_secret'),
            $provider.'.tenant' => __('system_admin::security.sso_tenant'),
            $provider.'.issuer' => __('system_admin::security.sso_issuer'),
            $provider.'.domain' => __('system_admin::security.sso_domain'),
        ])[$provider];

        $values = [
            'client_id' => trim((string) $data['client_id']),
            'tenant' => $provider === SsoApp::MICROSOFT ? strtolower(trim((string) $data['tenant'])) : null,
            'issuer' => $provider === SsoApp::OIDC ? rtrim(trim((string) $data['issuer']), '/') : null,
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
