<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Contracts\OpensByToken;
use App\Core\Licence\LicensedModules;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use Closure;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ টোকেন-লিংকের দরজা, এক জায়গায় (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — `->middleware(TokenDoor::for(QuoteLinkDoor::class))`।
 *
 * ⓘ আগে প্রতিটা নিয়ন্ত্রক নিজে টোকেন খুঁজত, আর রুট-পরীক্ষার কাছে প্রতিটা পথ "সবার জন্য খোলা" — একই কারণ রুটপ্রতি একটা
 *   ছাড়ের সারি। এখন ক্রমটা এখানে, প্রতিটা দরজায় একই:
 *   ১. টোকেনের আকার (না মিললে খাতা খোঁজাই নয়) ২. ধরন নিজে খোঁজে, মেয়াদ-বাতিল-বন্ধ দেখে ([[OpensByToken::open()]])
 *   ৩. কোম্পানি চালু আর প্ল্যাটফর্মে স্থগিত/বন্ধ নয় ৪. শাখা থাকলে চালু ৫. প্রসঙ্গ বসে (অতিথির পাহারাসহ, [[CompanyContext::set()]])
 *   ৬. ধরনের মডিউল সুইচে চালু আর লাইসেন্সে আছে।
 * ⛔ সব না-উত্তর ৪০৪ — কোন টোকেন আছে, কোনটা মেয়াদ-পেরোনো, কোন কোম্পানি বন্ধ, বাইরে থেকে জানা যায় না।
 * ⓘ নিয়ন্ত্রকের নিজের খোঁজ থাকছে — দুই স্তর; খোলা জিনিস `token_door` নামে অনুরোধে।
 */
final class TokenDoor
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    /** @param class-string<OpensByToken> $kind */
    public static function for(string $kind): string
    {
        return self::class.':'.$kind;
    }

    public function handle(Request $request, Closure $next, string $kind): Response
    {
        $door = app($kind);
        if (! $door instanceof OpensByToken) {
            throw new LogicException("{$kind} is not a token door (OpensByToken).");
        }

        $token = $request->route($door->tokenParameter());
        abort_unless(is_string($token) && preg_match($door->shape(), $token) === 1, 404);

        $key = $door->open($token);
        abort_if($key === null, 404);

        // ⓘ স্থগিত কোম্পানিতে দরজা বন্ধ — কেবল যে দরজা বাইরের মানুষের নিজের অধিকারের (সম্মতি তুলে নেওয়া) সে খোলে ([[StaysOpenForAClosedCompany]])
        abort_unless($door instanceof \App\Core\Contracts\StaysOpenForAClosedCompany || RefuseSwitchedOffScreens::companyIsOpen($key->companyId), 404);
        abort_if($key->branchId !== null && ! Branch::query()->withoutGlobalScopes()
            ->where('company_id', $key->companyId)->whereKey($key->branchId)->where('is_active', true)->exists(), 404);

        CompanyContext::set($key->companyId, $key->branchId);

        $module = $this->modules->get($door->module());
        abort_if($module === null || ! $this->switches->moduleIsOn($this->settings, $module), 404);
        abort_unless(app(LicensedModules::class)->covers($door->module()), 404);

        $request->attributes->set('token_door', $key);

        return $next($request);
    }
}
