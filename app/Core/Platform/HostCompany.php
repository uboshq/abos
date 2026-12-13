<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Models\Company;
use Illuminate\Http\Request;

/**
 * ⭐ এক দোকানের নিজের ঠিকানা — মালিক, ১৪ ডিসেম্বর ২০২৬: "https://mgc.ubosbd.com এই লিংকে শুধুমাত্র মিস্টার গ্যাজেট সিটির
 * বিজনেসটাই করবে, অন্য কোনো বিজনেস যাতে না করে।"
 *
 * ⓘ `.env`-এ ABOS_HOST_COMPANIES = "ঠিকানা=কোম্পানির কোড", কমা দিয়ে একাধিক (যেমন `mgc.ubosbd.com=MRG`)।
 * এমন ঠিকানায় ঢুকলে কেবল সেই কোম্পানির মানুষ ঢোকেন, চলতি কোম্পানি সবসময় সেটাই ([[ResolveCompanyContext]]),
 * আর প্ল্যাটফর্মের পাতা খোলে না ([[PlatformIsOn]])। ⓘ তালিকায় না থাকা ঠিকানা (managio.ubosbd.com) আগের মতোই।
 */
final class HostCompany
{
    /** @return array<string, string> ঠিকানা (ছোট হাতে) → কোম্পানির কোড */
    public static function map(): array
    {
        $map = [];

        foreach (explode(',', (string) config('abos.host_companies', '')) as $pair) {
            [$host, $code] = array_map('trim', explode('=', $pair, 2) + [1 => '']);

            if ($host !== '' && $code !== '') {
                $map[mb_strtolower($host)] = $code;
            }
        }

        return $map;
    }

    /** ⓘ এই অনুরোধের ঠিকানা কোনো এক কোম্পানির নিজের হলে সেই কোম্পানির id; নইলে null। অচেনা কোডে 0 — কেউ ঢুকতে পারবেন না। */
    public static function for(Request $request): ?int
    {
        $code = self::map()[mb_strtolower($request->getHost())] ?? null;

        if ($code === null) {
            return null;
        }

        return (int) (Company::query()->where('code', $code)->value('id') ?? 0);
    }
}
