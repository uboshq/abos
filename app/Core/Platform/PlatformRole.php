<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Models\User;

/**
 * ⭐ প্ল্যাটফর্মের কর্মী ও তাঁদের কাজ — মালিক, ১৩ ডিসেম্বর ২০২৬: *"প্ল্যাটফর্মের কর্মী আমি ছাড়া আরও কয়েকজন থাকবে, সেটা যাতে ক্রিয়েট
 *   করে নেওয়া যায়"*।
 *
 * ⛔ এগুলো কোনো কোম্পানির রোল বা Spatie-অনুমতি **নয়**, আর সেটাই মূল কথা: কোম্পানির super_admin সব মডিউল-অনুমতি পান — প্ল্যাটফর্মের
 *   চাবি অনুমতি হলে প্রতিটা গ্রাহক-মালিক সব কোম্পানির প্ল্যাটফর্মে ঢুকে যেতেন। তাই ভূমিকাটা `users.platform_role`-এ, আর উত্তর এখান
 *   থেকে ([[PlatformGate]])। সীমানার নিয়ম (Nexus, ১১ নভেম্বর): যা কোম্পানির ভেতরের — সিস্টেম প্রশাসন; যা উপরের — প্ল্যাটফর্ম।
 * ⛔ `ABOS_PLATFORM` বন্ধ থাকলে (erp.adi.com.bd) কেউই প্ল্যাটফর্মের কর্মী নন — কলামে যা-ই লেখা থাকুক।
 */
final class PlatformRole
{
    public const OWNER = 'owner';

    public const SUPPORT = 'support';

    public const BILLING = 'billing';

    public const VIEWER = 'viewer';

    public const ROLES = [self::OWNER, self::SUPPORT, self::BILLING, self::VIEWER];

    /**
     * কাজ → কোন ভূমিকা পারে। নমুনার "ভূমিকা — কে কী পারেন" ছকের হুবহু।
     *
     * @var array<string, list<string>>
     */
    public const ABILITIES = [
        'view' => [self::OWNER, self::SUPPORT, self::BILLING, self::VIEWER],
        'open' => [self::OWNER, self::SUPPORT],          // কোম্পানি খোলা, অনুরোধ অনুমোদন/ফেরত
        'lifecycle' => [self::OWNER, self::BILLING],     // স্থগিত, আবার চালু, বন্ধ
        'shape' => [self::OWNER, self::SUPPORT],         // মডিউল, সীমা, সম্পাদনা
        'plans' => [self::OWNER, self::BILLING],         // প্ল্যান ও দাম
        'catalog' => [self::OWNER, self::SUPPORT],       // ⭐ রেডিমেড ক্যাটালগ রাখা ও প্রকাশ (১৩ ডিসেম্বর ২০২৬)
        'staff' => [self::OWNER],                        // কর্মী যোগ ও ভূমিকা
    ];

    public static function enabled(): bool
    {
        return (bool) config('abos.platform.enabled', false);
    }

    public static function of(?User $user): ?string
    {
        if ($user === null || ! self::enabled() || ! (bool) ($user->is_active ?? false)) {
            return null;
        }

        $role = (string) $user->platform_role;

        return in_array($role, self::ROLES, true) ? $role : null;
    }

    public static function allows(?User $user, string $ability): bool
    {
        $role = self::of($user);

        return $role !== null && in_array($role, self::ABILITIES[$ability] ?? [], true);
    }
}
