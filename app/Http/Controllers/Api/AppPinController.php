<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Security\AppPin;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⭐ ফোনের অ্যাপ PIN — বসানো, মেলানো, সরানো (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৩; [[AppPin]])।
 *
 * ⛔ কোন ফোন — ডাকা টোকেনের নিজের নাম থেকে (`sync:<deviceId>`), শরীরের ঘর থেকে কখনো নয় ([[AuthController::logout()]]-এর
 * একই নিয়ম): অন্য ফোনের নাম পাঠিয়ে তার PIN আন্দাজ বা মোছা যায় না। কেবল কর্মীর টোকেন।
 */
final class AppPinController extends Controller
{
    public function __construct(private readonly AppPin $pins) {}

    /** বসানো বা বদল — ⛔ আবার পাসওয়ার্ড, আর কেবল দুই ধাপ পেরোনো ফোনে */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pin' => ['required', 'string', 'size:'.AppPin::DIGITS],
            'password' => ['required', 'string'],
        ]);

        [$user, $device] = $this->who($request);

        $result = $this->pins->set($user, $device, (int) CompanyContext::id(), $data['pin'], $data['password']);

        return match ($result) {
            'set' => response()->json(['ok' => true, 'digits' => AppPin::DIGITS, 'tries' => AppPin::TRIES]),
            'password' => response()->json(['message' => __('auth.sso.password_wrong'), 'reason' => $result], 422),
            'weak' => response()->json(['message' => __('auth.pin.weak'), 'reason' => $result], 422),
            'unverified' => response()->json(['message' => __('auth.pin.unverified'), 'reason' => $result], 403),
            default => response()->json(['message' => __('auth.pin.off'), 'reason' => $result], 403),
        };
    }

    /** অ্যাপ খুলতে — ৫ বার ভুলে এই ফোনের টোকেন বাতিল, আবার পাসওয়ার্ড (৪২৩) */
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate(['pin' => ['required', 'string', 'max:16']]);

        [$user, $device] = $this->who($request);

        $result = $this->pins->check($user, $device, (int) CompanyContext::id(), $data['pin']);

        return match ($result[0]) {
            'ok' => response()->json(['ok' => true]),
            'wrong' => response()->json(['message' => trans_choice('auth.pin.wrong', (int) $result[1], ['count' => (int) $result[1]]), 'reason' => 'wrong', 'triesLeft' => (int) $result[1]], 422),
            'locked' => response()->json(['message' => __('auth.pin.locked', ['tries' => AppPin::TRIES]), 'reason' => 'locked'], 423),
            'not_set' => response()->json(['message' => __('auth.pin.not_set'), 'reason' => 'not_set'], 404),
            default => response()->json(['message' => __('auth.pin.off'), 'reason' => 'off'], 403),
        };
    }

    /** নিজের ফোনের PIN সরানো */
    public function destroy(Request $request): JsonResponse
    {
        [$user, $device] = $this->who($request);

        $this->pins->remove($user, $device, (int) CompanyContext::id());

        return response()->json(['ok' => true]);
    }

    /** @return array{0: User, 1: string} */
    private function who(Request $request): array
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403, 'staff-token-only');

        // ⓘ কুকি/সেশনের ডাকে TransientToken — নাম নেই, তাই '' আর নিচে 403 (কেবল ফোনের টোকেন)
        $token = $user->currentAccessToken();
        $name = $token instanceof \Laravel\Sanctum\PersonalAccessToken ? (string) $token->name : '';
        abort_unless(str_starts_with($name, AuthController::ACCESS.':') && strlen($name) > strlen(AuthController::ACCESS.':'), 403, 'device-token-only');

        return [$user, substr($name, strlen(AuthController::ACCESS.':'))];
    }
}
