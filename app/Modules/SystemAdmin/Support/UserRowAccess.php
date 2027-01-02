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

        if ($company === null || ! self::belongsHere($target)) {
            return false;
        }

        /*
         * ⓘ মানুষটা অন্য কোম্পানিরও সদস্য — সার্ভার সেখানেও দেখে ([[UserPolicy::update()]]: প্রতিটা কোম্পানিতে তাঁকে ঢাকতে হবে)।
         *   সেখানে আমি মালিক নই আর সেখানে তাঁর কোনো ক্ষমতা আছে (ভূমিকা, নিজের নামের অনুমতি বা ব্যতিক্রম) — বোতাম নেই
         *   (TCL-এর ফর্ম-হাঁটা, ২৩ ডিসেম্বর ২০২৬: দুই ধাপের বোতাম চেপে ৪০৩)। ক্ষমতা না থাকলে সার্ভারও রাজি — বোতাম থাকে।
         *   ⓘ সাবধানের দিকে: সেখানে তাঁর প্রতিটা ক্ষমতা আমারও থাকলে সার্ভার রাজি হত — সেটা জানতে সারি-প্রতি ক্ষমতা মেলাতে হয়;
         *   সম্পাদনার পাতা থেকে বদল তখনো খোলা। ⓘ কোয়েরি কোম্পানি-প্রতি একবার, সারি-প্রতি নয়।
         */
        $owns = self::viewerOwns();
        foreach ($target->companies as $other) {
            $id = (int) $other->id;
            if ($id !== $company && ! in_array($id, $owns, true) && self::holdsPowerIn($id, (int) $target->id)) {
                return false;
            }
        }

        if (in_array($company, $owns, true)) {
            return true;
        }

        return ! $target->roles->contains('name', PermissionSyncer::SUPER_ADMIN_ROLE);
    }

    /**
     * মানুষটা চলতি কোম্পানির কি না — লগইন এখানে বন্ধ করা থাকলেও (চাকরি ছেড়েছেন, অচল লগইন)।
     *
     * ⛔ কেবল খোলা সদস্যপদ দেখলে বন্ধ মানুষের সারিতে "অন্য কোম্পানিতে যান" লেখা আসত, কোম্পানির নাম ছাড়া, আর আবার খোলার পথ
     *   থাকত না (২ জানুয়ারি ২০২৭) — সম্পাদনার দরজা ([[UserController]]) কিন্তু তাঁকে খুলতে দেয়।
     */
    public static function belongsHere(User $target): bool
    {
        $company = CompanyContext::id();

        return $company !== null
            && ($target->companies->contains('id', $company) || $target->closedCompanies->contains('id', $company));
    }

    /** এই কোম্পানিতে মানুষটার কোনো ক্ষমতা আছে কি — ভূমিকা, নিজের নামের অনুমতি, বা দেওয়া ব্যতিক্রম; কোম্পানি-প্রতি অনুরোধে একবার */
    private static function holdsPowerIn(int $companyId, int $userId): bool
    {
        $attributes = request()->attributes;
        $key = 'user-row-access.powers.'.$companyId;

        if (! $attributes->has($key)) {
            $morph = (new User)->getMorphClass();
            $ids = DB::table('model_has_roles')->where('model_type', $morph)->where('company_id', $companyId)->pluck('model_id')
                ->merge(DB::table('model_has_permissions')->where('model_type', $morph)->where('company_id', $companyId)->pluck('model_id'))
                ->merge(DB::table('user_permission_overrides')->where('company_id', $companyId)->where('granted', true)->pluck('user_id'))
                ->map(fn ($id): int => (int) $id)->unique()->flip()->all();
            $attributes->set($key, $ids);
        }

        return isset($attributes->get($key)[$userId]);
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
