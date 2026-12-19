<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Core\Platform\PlatformLimits;
use App\Models\Branch;
use App\Models\Company;
use Illuminate\Support\Str;

/**
 * ⭐ এক কোম্পানি + এক শাখা — তখন শাখার কথা পর্দায় নেই (মালিক, ২০ ডিসেম্বর ২০২৬)।
 *
 * যখন চলতি কোম্পানির চালু শাখা ঠিক একটা, আর মানুষটা কেবল একটা কোম্পানি দেখেন:
 *  - বারে শাখার নাম/পিল নেই, বদলানোর মেনু নেই ([[x-shell.company-switcher]]);
 *  - শাখার তালিকা ও ব্যবস্থাপনা, শাখা থেকে শাখায় মাল, শাখা পাশাপাশির রিপোর্ট, শাখার দেনা-পাওনা — মেনুতে নেই, ঠিকানায় ৪০৪
 *    ([[config/single_branch.php]], [[hides()]]);
 *  - তালিকা আর রিপোর্টে "শাখা" কলাম নেই ([[dropsColumn()]]; ছাঁকনিটা আগে থেকেই একাধিক শাখায় কেবল — [[Facets::branch()]])।
 * ⓘ দ্বিতীয় শাখা খুললেই সব নিজে ফেরে — কিছু মোছা হয় না, কেবল দেখানো।
 * ⓘ উত্তর অনুরোধপ্রতি একবার গোনা (অনুরোধের attributes-এ রাখা) — প্রতিটা সারি আর কলাম আবার গোনে না, পরের অনুরোধে আবার তাজা।
 * ⛔ প্ল্যাটফর্মের কর্মী (অনেক কোম্পানি দেখেন) বা লগইন ছাড়া — সবসময় না; কনসোলে কোম্পানি না থাকলেও না।
 */
final class Tenancy
{
    public static function singleBranch(): bool
    {
        $companyId = CompanyContext::id();
        $user = auth()->user();
        if ($companyId === null || $user === null) {
            return false;
        }

        $request = request();
        $key = 'tenancy.single_branch.'.$companyId.'.'.$user->getAuthIdentifier();
        if ($request->attributes->has($key)) {
            return (bool) $request->attributes->get($key);
        }

        $answer = ($user->platform_role ?? null) === null
            && $user->companies()->count() <= 1
            && Branch::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', true)->count() === 1;

        $request->attributes->set($key, $answer);

        return $answer;
    }

    /**
     * এই ঠিকানা এখন বন্ধ কি না — মেনু, দরজা আর খোঁজা একই উত্তর পড়ে।
     *
     * @param  array<string, mixed>  $params
     */
    public static function hides(string $route, array $params = []): bool
    {
        if ($route === '' || ! self::matches($route, $params) || ! self::singleBranch()) {
            return false;
        }

        // ⓘ নতুন শাখার দরজা — প্ল্যানে আরো শাখার জায়গা থাকলে খোলা (নাহলে দ্বিতীয় শাখা খোলার পথই থাকত না)
        if (in_array($route, (array) config('single_branch.opens_with_room', []), true) && self::roomForAnotherBranch()) {
            return false;
        }

        return true;
    }

    /** তালিকা বা রিপোর্টের কলামটা কেবল শাখার নাম কি না — তখন আঁকা হয় না */
    public static function dropsColumn(string $key): bool
    {
        return in_array($key, (array) config('single_branch.columns', []), true) && self::singleBranch();
    }

    /** ⓘ কোম্পানির প্ল্যানে আরো একটা শাখা ধরে কি না — প্ল্যাটফর্ম বন্ধ ইনস্টলে সীমা নেই, তাই ধরে */
    public static function roomForAnotherBranch(): bool
    {
        $company = Company::query()->with('platformPlan')->find(CompanyContext::id());
        if ($company === null) {
            return false;
        }

        $limit = app(PlatformLimits::class)->of($company, 'branches');

        return ! app(PlatformLimits::class)->applies($company) || $limit['max'] === null || $limit['max'] > $limit['used'];
    }

    /** @param  array<string, mixed>  $params */
    private static function matches(string $route, array $params): bool
    {
        $reports = (array) config('single_branch.reports', []);
        if (isset($reports[$route])) {
            return in_array((string) ($params['slug'] ?? ''), (array) $reports[$route], true);
        }

        foreach ((array) config('single_branch.routes', []) as $pattern) {
            if (Str::is($pattern, $route)) {
                return true;
            }
        }

        return false;
    }
}
