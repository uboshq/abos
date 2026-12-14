<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Core\Panels\FactRegistry;
use App\Core\Services\Ownership;
use App\Models\User;

/**
 * ⭐ নামের সাথে পদবি — মালিক, ১৩ সেপ্টেম্বর ২০২৬: *"namer sate podobi rakbe roll noy"* (একজনের একাধিক রোল থাকতে পারে, পদবি একটা)।
 *
 * ⭐ কোথা থেকে আসে, এই ক্রমে (মালিক, ১৩ ডিসেম্বর ২০২৬: *"টেম্পোরারি পদবি বসানোর ব্যবস্থা … যাদের এইচআর থাকবে তাদেরটা এইচআরে
 *   কানেক্ট হবে, যাদের এইচআর থাকবে না … এইখান থেকেই পদবিটা বসায় নেবে"*; *"না দিতে পারলে … কী রুলে আছে … নামের নিচে"*):
 *   ১. গ্রুপের মালিকের এক পদবি, সব কোম্পানিতে ([[Ownership::groupOwnerTitle()]], ২ অক্টোবর ২০২৬)
 *   ২. HR-এর কর্মী-সারির পদবি — কোর HR-কে চেনে না, তাই [[FactRegistry]]-কে জিজ্ঞেস করা হয়
 *   ৩. ব্যবহারকারীর নিজের পদবি (`users.designation` / `designation_bn`) — প্রোফাইলে নিজে বা ব্যবহারকারী-ফর্মে মালিক বসান;
 *      HR-এ সারি থাকলে এটা আর বদলানো যায় না ([[self::lockedBy()]])
 *   ৪. কিছুই না থাকলে প্রথম রোলের নাম — নাম-এর নিচের ঘর ফাঁকা থাকে না
 */
final class UserDesignation
{
    public static function of(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        return self::fixed($user) ?? self::own($user) ?? self::role($user);
    }

    /**
     * ⓘ যে পদবি ব্যবহারকারী নিজে বদলাতে পারেন না — গ্রুপ-মালিকের সেটিং বা HR। `null` = নিজের পদবি বসানো যায়।
     *
     * @return 'group'|'hr'|null
     */
    public static function lockedBy(User $user): ?string
    {
        if (app(Ownership::class)->isGroupOwner($user) && app(Ownership::class)->groupOwnerTitle() !== null) {
            return 'group';
        }

        return self::hr($user) !== null ? 'hr' : null;
    }

    /** ⓘ গ্রুপ-মালিকের সেটিং, নাহলে HR — যেটা নিজে বদলানো যায় না। */
    public static function fixed(User $user): ?string
    {
        if (app(Ownership::class)->isGroupOwner($user) && ($title = app(Ownership::class)->groupOwnerTitle()) !== null) {
            return $title;
        }

        return self::hr($user);
    }

    public static function hr(User $user): ?string
    {
        $value = app(FactRegistry::class)->forRecord('user', (int) $user->id)[0]->value ?? null;

        return filled($value) ? (string) $value : null;
    }

    /** ⓘ নিজের পদবি, পর্দার ভাষায় — বাংলায় বাংলাটা, না থাকলে ইংরেজি (আর উল্টোটা)। */
    public static function own(User $user): ?string
    {
        $bn = trim((string) $user->designation_bn);
        $en = trim((string) $user->designation);
        $own = app()->getLocale() === 'bn' ? ($bn !== '' ? $bn : $en) : ($en !== '' ? $en : $bn);

        return $own !== '' ? $own : null;
    }

    public static function role(User $user): ?string
    {
        // ⭐ মালিক, ১৫ ডিসেম্বর ২০২৬: "আমার রোল প্ল্যাটফর্ম অ্যাডমিন, সুপার অ্যাডমিন নয়" — প্ল্যাটফর্মের ভূমিকা আগে
        if (\App\Core\Platform\PlatformRole::enabled() && filled($user->platform_role)) {
            $key = 'platform.roles.'.$user->platform_role;
            $label = __($key);
            if (is_string($label) && $label !== $key) {
                return $label;
            }
        }

        try {
            $role = $user->getRoleNames()->first();
        } catch (\Throwable) {
            return null;
        }

        return filled($role) ? RoleLabel::for((string) $role) : null;
    }
}
