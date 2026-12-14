<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformViewGrant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ⭐ সাপোর্টের "কোম্পানির চোখে দেখা" (১৬ ডিসেম্বর ২০২৬) — আন্তর্জাতিক নিয়ম: সম্মতি, মেয়াদ, কেবল পড়া, ব্যানার, খাতায় লেখা।
 *
 * ⓘ দেখা হয় **যিনি সম্মতি দিয়েছেন তাঁর চোখে** — অন্য কারো নয়, তাই তিনি জানেন কতটুকু দেখানো হচ্ছে।
 * ⛔ লেখা আটকায় [[\App\Http\Middleware\ViewAsIsReadOnly]]; শুরু-শেষ দুটোই প্ল্যাটফর্মের খাতায় (বড় ঘটনা)।
 */
final class ViewAs
{
    public const SESSION = 'platform_view_as';

    public static function active(Request $request): bool
    {
        return $request->hasSession() && is_array($request->session()->get(self::SESSION));
    }

    /** @return array{grant: int, back: int, company: int, until: string}|null */
    public static function state(Request $request): ?array
    {
        $state = $request->hasSession() ? $request->session()->get(self::SESSION) : null;

        return is_array($state) ? $state : null;
    }

    public static function stillAllowed(Request $request): bool
    {
        $state = self::state($request);
        $grant = $state === null ? null : PlatformViewGrant::query()->find($state['grant']);

        return $grant !== null && $grant->usable() && (int) Auth::id() === (int) $grant->decided_by;
    }

    public static function start(Request $request, PlatformViewGrant $grant, User $staff): bool
    {
        $target = $grant->decided_by === null ? null : User::query()->find($grant->decided_by);

        if (! $grant->usable() || $target === null || ! (bool) $target->is_active || ! $target->canAccessCompany($grant->company_id)) {
            return false;
        }

        PlatformEvent::write($staff, $grant->company_id, 'view_as', 'start', null, $target->name, $grant->reason);

        $grant->forceFill(['started_at' => $grant->started_at ?? now()])->save();

        Auth::guard('web')->login($target);
        $request->session()->put(self::SESSION, [
            'grant' => $grant->id,
            'back' => $staff->id,
            'company' => $grant->company_id,
            'until' => $grant->expires_at?->toIso8601String() ?? '',
        ]);

        if ((int) $target->current_company_id !== $grant->company_id) {
            $target->switchCompany($grant->company_id);
        }

        return true;
    }

    public static function end(Request $request, string $why = 'stopped'): void
    {
        $state = self::state($request);

        if ($state === null) {
            return;
        }

        $request->session()->forget(self::SESSION);
        $staff = User::query()->find($state['back']);

        PlatformViewGrant::query()->whereKey($state['grant'])->update(['ended_at' => now()]);
        PlatformEvent::write($staff, $state['company'], 'view_as', 'end', null, $why);

        if ($staff !== null && PlatformRole::of($staff) !== null) {
            Auth::guard('web')->login($staff);
        } else {
            Auth::guard('web')->logout();
        }
    }
}
