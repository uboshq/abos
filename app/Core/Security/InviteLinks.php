<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Models\User;
use App\Models\UserInvite;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ লগইনের আমন্ত্রণ — একবারের লিংক (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ১ক–৫)।
 *
 * অ্যাডমিন লিংক বানান ([[make()]]) আর নিজে পাঠান; মানুষটি খুলে নিজের Google / Microsoft / অফিসের অ্যাকাউন্ট জোড়েন
 * ([[SingleSignOn::INVITE]]) বা নিজের পাসওয়ার্ড বসান ([[InviteController::password()]])। ⓘ অ্যাডমিনকে কারও
 * পাসওয়ার্ড জানতে বা বলতে হয় না।
 *
 * ── চাবি ─────────────────────────────────────────────────────────────
 * ৩২ বাইট এলোমেলো, base64url (৪৩ অক্ষর) — আন্দাজের প্রশ্ন নেই। ⛔ টেবিলে কেবল sha256 ([[PasswordResetCodes]]-এর একই নিয়ম);
 * আসলটা কেবল একবার, অ্যাডমিনের পর্দায়।
 *
 * ── একবারই ─────────────────────────────────────────────────────────
 * খরচ ([[spend()]]) একটা শর্তওয়ালা UPDATE — খোলা থাকলে তবেই, আর ঠিক একটা সারি বদলালে তবেই সত্যি; দুই ট্যাবে একসাথে
 * চাপলে একটাই জেতে। ⓘ নতুন লিংক আগের খোলাটা বাতিল করে — একজনের একসাথে একটাই খোলা লিংক।
 *
 * ── ⛔ কোম্পানি ─────────────────────────────────────────────────────
 * লিংক একটা কোম্পানির নামে; বানানো, বাতিল আর শেষ লিংক দেখা — সব কোয়েরি কোম্পানি বলে। চাবি দিয়ে খোঁজা একমাত্র
 * জায়গা যেখানে কোম্পানি আগে জানা নেই — চাবিটাই তখন কোম্পানি বলে (ছাপটা unique)।
 */
final class InviteLinks
{
    public const HOURS = 72;

    private const TOKEN = '/^[A-Za-z0-9_-]{43}$/';

    /**
     * নতুন লিংক — আগের খোলাগুলো বাতিল। ফেরে আসল চাবি (একবারই) আর সারিটা।
     *
     * @return array{token: string, invite: UserInvite}
     */
    public function make(User $user, int $companyId, User $by): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        $invite = DB::transaction(function () use ($user, $companyId, $by, $token): UserInvite {
            $this->openOf($user, $companyId)->each(fn (UserInvite $old) => $old->forceFill([
                'revoked_at' => now(), 'revoked_by' => $by->getKey(),
            ])->save());

            return UserInvite::query()->create([
                'company_id' => $companyId,
                'user_id' => $user->getKey(),
                'token_hash' => hash('sha256', $token),
                'created_by' => $by->getKey(),
                'expires_at' => now()->addHours(self::HOURS),
            ]);
        });

        return ['token' => $token, 'invite' => $invite];
    }

    /** খোলা লিংক বাতিল — কয়টা বাতিল হলো */
    public function revoke(User $user, int $companyId, User $by): int
    {
        $open = $this->openOf($user, $companyId);

        $open->each(fn (UserInvite $old) => $old->forceFill(['revoked_at' => now(), 'revoked_by' => $by->getKey()])->save());

        return $open->count();
    }

    /** পর্দার "শেষ লিংক" — এই কোম্পানিতে এই মানুষের সবচেয়ে নতুনটা */
    public function last(User $user, int $companyId): ?UserInvite
    {
        return UserInvite::query()
            ->where('company_id', $companyId)
            ->where('user_id', $user->getKey())
            ->latest('id')
            ->first();
    }

    /**
     * চাবি দিয়ে খোলা লিংক — ভুল গড়ন, নেই, খরচ, বাতিল বা মেয়াদ শেষ: সব null (কোনটা, তা বলা হয় না)।
     */
    public function open(string $token): ?UserInvite
    {
        if (preg_match(self::TOKEN, $token) !== 1) {
            return null;
        }

        return $this->openByHash(hash('sha256', $token));
    }

    public function openByHash(string $hash): ?UserInvite
    {
        if (preg_match('/^[0-9a-f]{64}$/', $hash) !== 1) {
            return null;
        }

        $invite = UserInvite::query()->where('token_hash', $hash)->first();

        return $invite !== null && $invite->isOpen() ? $invite : null;
    }

    /**
     * ⭐ লিংকের মানুষটি — চালু, আর এখনো এই কোম্পানির সদস্য; নইলে null (লিংক তখন "আর চলে না", পর্দা ৫)।
     * ⛔ খোঁজা কেবল কোম্পানির সদস্যদের মধ্যে ([[EveryUserListAsksWhichCompanyTest]])।
     */
    public function personOf(UserInvite $invite): ?User
    {
        $company = (int) $invite->company_id;
        $user = User::query()->whereHas('companies', fn ($q) => $q->whereKey($company))->find((int) $invite->user_id);

        return $user !== null && $user->is_active && $user->canAccessCompany($company) ? $user : null;
    }

    /**
     * ⭐ একবারই — খোলা থাকলে তবেই, ঠিক একটা সারি বদলালে তবেই সত্যি।
     */
    public function spend(UserInvite $invite, string $how): bool
    {
        $spent = UserInvite::query()
            ->where('company_id', $invite->company_id)
            ->whereKey($invite->getKey())
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->update(['used_at' => now(), 'used_how' => $how, 'updated_at' => now()]) === 1;

        if ($spent) {
            // ⓘ শর্তওয়ালা UPDATE মডেলের ঘটনা চালায় না — খাতায় নিজে লেখা
            $invite->refresh()->auditAction('invite_used', $how);
        }

        return $spent;
    }

    /** @return \Illuminate\Support\Collection<int, UserInvite> */
    private function openOf(User $user, int $companyId): \Illuminate\Support\Collection
    {
        return UserInvite::query()
            ->where('company_id', $companyId)
            ->where('user_id', $user->getKey())
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->get();
    }
}
