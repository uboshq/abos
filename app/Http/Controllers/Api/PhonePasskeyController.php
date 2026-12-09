<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Security\LoginWays;
use App\Core\Security\PasskeyRefused;
use App\Core\Security\PasskeyService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * ⭐ ফোনে আঙুলের ছাপ চালু করা — Android passkey বসানো (ফোনের লগইনের নমুনা, ৯ ডিসেম্বর ২০২৬; মালিকের OK: আঙুল ·
 * Authenticator · Google · Microsoft)। ওয়েবের [[PasskeyService]]-এর একই চাবি-খাতা, একই যাচাই; origin কেবল অ্যাপের সইয়ের ছাপ।
 *
 * ⛔ কেবল এই ফোনের প্রবেশ-টোকেনে (`abilities:app`), আর চাবি বসাতে আবার পাসওয়ার্ড — অ্যাপ PIN-এর একই নিয়ম ([[AppPinController]]):
 * খোলা পড়ে থাকা ফোনে অন্য কেউ নিজের আঙুল বসাতে পারে না। কোম্পানি passkey বন্ধ রাখলে বসে না ([[LoginWays]])।
 */
final class PhonePasskeyController extends Controller
{
    public function __construct(private readonly PasskeyService $passkeys, private readonly LoginWays $ways) {}

    /** প্রশ্ন — আগে পাসওয়ার্ড; মিললে এককালীন প্রশ্ন-আইডি আর ফোনের Credential Manager-এর JSON */
    public function options(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:255']]);
        $user = $this->who($request);

        if (! $this->ways->passkeyFor($user)) {
            return response()->json(['reason' => 'off', 'message' => __('auth.card.passkey_off')], 403);
        }

        if (! Hash::check($data['password'], (string) $user->getAuthPassword())) {
            return response()->json(['reason' => 'password', 'message' => __('auth.sso.password_wrong')], 422);
        }

        return response()->json($this->passkeys->appRegistrationOptions($user, $request));
    }

    /** উত্তর — মিললে চাবি খাতায়, নাম "Android ফোন" + অ্যাপের সংস্করণ */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challengeId' => ['required', 'string', 'max:64'],
            'credential' => ['required', 'array'],
            'label' => ['nullable', 'string', 'max:120'],
        ]);
        $user = $this->who($request);

        try {
            $key = $this->passkeys->appRegister($user, $request, $data['challengeId'], (array) $data['credential'], (string) ($data['label'] ?? 'Android'));
        } catch (PasskeyRefused $refused) {
            return response()->json(['reason' => $refused->reason, 'message' => __('auth.card.passkey_add_failed')], 422);
        }

        return response()->json(['ok' => true, 'id' => $key->public_id]);
    }

    private function who(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403, 'staff-token-only');

        return $user;
    }
}
