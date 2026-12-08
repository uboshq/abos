<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Http\Controllers;

use App\Core\Security\IdleClock;
use App\Core\Security\LoginLock;
use App\Core\Security\LoginWays;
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
 *   ২. "শীঘ্রই আসছে" — Google, Microsoft, অ্যাপের PIN: বন্ধ সুইচ, কখনো চালু-যোগ্য নয় (সমন্বয়ক, ৮ ডিসেম্বর ২০২৬)।
 *   ৩. দেখানো, বদল অন্য জায়গায় — পাসওয়ার্ড (সবসময় খোলা, তালাবদ্ধ), Authenticator (কার জন্য বাধ্যতামূলক — ব্যবহারকারীর
 *      পাতায়), তালা (৫ বার · ১৫ মিনিট — সব দরজার এক দেয়াল, [[LoginLock]]), কিছু না করলে কত মিনিট (কন্ট্রোল প্যানেলে)।
 *   ⛔ একই জিনিস দুই জায়গায় বদলানো যায় না — কোনটা আসল প্রশ্ন ওঠে।
 */
final class LoginWaysController extends Controller implements HasMiddleware
{
    /** এই পাতার নিজের সুইচ — ফর্মে কেবল এগুলোই */
    private const OWN = [LoginWays::PASSKEY, LoginWays::QR, LoginWays::REMEMBER_DEFAULT];

    public function __construct(private readonly MenuBuilder $menu, private readonly SettingsService $settings) {}

    public static function middleware(): array
    {
        return [new Middleware('can:system_admin.settings.manage')];
    }

    public function show(Request $request, IdleClock $idle): View
    {
        $user = $request->user();

        return view('system_admin::security.ways', [
            'menu' => $this->menu->forUser($user),
            'passkey' => (bool) $this->settings->get(LoginWays::PASSKEY, true),
            'qr' => (bool) $this->settings->get(LoginWays::QR, true),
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
            'ways.remember_default' => ['nullable', 'boolean'],
        ]);

        $wanted = [
            LoginWays::PASSKEY => $request->boolean('ways.passkey'),
            LoginWays::QR => $request->boolean('ways.qr'),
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
}
