<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Support;

use App\Core\Services\PermissionSyncer;
use App\Core\Support\CompanyContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;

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

        /*
         * ⓘ মানুষটা অন্য কোম্পানিরও সদস্য — সার্ভার সেখানেও দেখে ([[UserPolicy::update()]]: প্রতিটা কোম্পানিতে তাঁকে ঢাকতে হবে)।
         *   সেখানে আমি মালিক না হলে বোতাম নেই (TCL-এর ফর্ম-হাঁটা, ২৩ ডিসেম্বর ২০২৬: দুই ধাপের বোতাম চেপে ৪০৩)।
         *   ⓘ সাবধানের দিকে: সেখানে তাঁর প্রতিটা ক্ষমতা আমারও থাকলে সার্ভার রাজি হত — তবু সারি-প্রতি সব কোম্পানির ভূমিকা পড়া
         *   তালিকার no-lazy-load নিয়ম ভাঙে; সম্পাদনার পাতা থেকে বদল তখনো খোলা।
         */
        $owns = self::viewerOwns();
        foreach ($target->companies as $other) {
            if ((int) $other->id !== $company && ! in_array((int) $other->id, $owns, true)) {
                return false;
            }
        }

        if (in_array($company, $owns, true)) {
            return true;
        }

        return ! $target->roles->contains('name', PermissionSyncer::SUPER_ADMIN_ROLE);
    }

    /**
     * যে কোম্পানিগুলোয় আমি মালিক (super_admin) — অনুরোধে একবার, এক কোয়েরিতে
     *
     * @return list<int>
     */
    private static function viewerOwns(): array
    {
        $attributes = request()->attributes;
        $key = 'user-row-access.owns';

        if (! $attributes->has($key)) {
            $viewer = auth()->user();
            $attributes->set($key, $viewer instanceof User
                ? DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->where('model_has_roles.model_type', $viewer->getMorphClass())->where('model_has_roles.model_id', $viewer->id)
                    ->where('roles.name', PermissionSyncer::SUPER_ADMIN_ROLE)
                    ->pluck('model_has_roles.company_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all()
                : []);
        }

        return $attributes->get($key);
    }
}
