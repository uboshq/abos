<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Support;

use App\Core\Services\PermissionSyncer;
use App\Core\Support\CompanyContext;
use App\Models\User;

/**
 * ⭐ ব্যবহারকারীর তালিকার সারিতে বদলের বোতাম (সম্পাদনা, পাসওয়ার্ড, দুই ধাপ) দেখানো হবে কি না — চাপলে ৪০৩/৪০৪ দেয় এমন বোতাম
 *   পর্দার মিথ্যা (ডেমোর ফর্ম-হাঁটা, ২৩ ডিসেম্বর ২০২৬: অন্য কোম্পানির মানুষে ৪০৪, মালিকের সারিতে অ্যাডমিনের চাপে ৪০৩)।
 *
 * ⓘ কেবল তালিকায় আগে-তোলা সারি পড়ে (`companies`, `roles`) — সারি-প্রতি কোয়েরি নেই। পুরো নিয়ম ([[UserPolicy::update()]]: প্রতিটা
 *   কোম্পানিতে তাঁর প্রতিটা ক্ষমতা আমারও) সম্পাদনার দরজাতেই থাকে; এখানে কেবল দুইটা নিশ্চিত "না": এই কোম্পানির নন, আর
 *   আমি মালিক না হলে মালিকের সারি।
 */
final class UserRowAccess
{
    public static function canChange(User $target): bool
    {
        $company = CompanyContext::id();

        if ($company === null || ! $target->companies->contains('id', $company)) {
            return false;
        }

        if (self::viewerOwnsHere()) {
            return true;
        }

        return ! $target->roles->contains('name', PermissionSyncer::SUPER_ADMIN_ROLE);
    }

    /** আমি এই কোম্পানির মালিক কি না — অনুরোধে একবার */
    private static function viewerOwnsHere(): bool
    {
        $attributes = request()->attributes;
        $key = 'user-row-access.owner.'.CompanyContext::id();

        if (! $attributes->has($key)) {
            $viewer = auth()->user();
            $attributes->set($key, $viewer instanceof User && $viewer->hasRole(PermissionSyncer::SUPER_ADMIN_ROLE));
        }

        return (bool) $attributes->get($key);
    }
}
