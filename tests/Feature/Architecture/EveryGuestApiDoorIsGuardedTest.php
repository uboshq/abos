<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Http\Middleware\GuardsGuestApiRoutes;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Tests\TestCase;

/**
 * ⛔ api-র প্রতিটা অতিথি দরজা (মানুষের লগইন নেই — চাবি, সই বা ঠিকানা থেকে কোম্পানি) `picks_its_company` বলে, আর api গোষ্ঠীতে
 *   [[GuardsGuestApiRoutes]] বসে — তাই স্থগিত বা বন্ধ কোম্পানির দরজা ৪০৪, ওয়েবের অতিথি পাতার মতোই (১৯ ডিসেম্বর ২০২৬, CO-র রিভিউ:
 *   [[RefuseSwitchedOffScreens]] কেবল ওয়েবে চলত, api-র চিহ্নটা কেউ পড়ত না)।
 *
 * ⓘ ছাড় কেবল যে দরজা কোনো কোম্পানিই চেনে না — নাম ধরে, কারণসহ; তালিকাটা নিজেও সৎ থাকে (সারিটা আছে, আর চিহ্নহীন)।
 */
final class EveryGuestApiDoorIsGuardedTest extends TestCase
{
    /** @var array<string, string> রুটের নাম => কেন কোম্পানির পাহারা লাগে না */
    private const NO_COMPANY = [
        'api.auth.login' => 'লগইন — মানুষ এখনো ঢোকেননি, কোম্পানি ঢোকার পরে বাছা হয়; স্থগিত কোম্পানির মানুষ আটকায় লগইনের নিজের নিয়ম',
        'api.auth.refresh' => 'টোকেন নবায়ন — কোম্পানি নয়, টোকেন; পরের প্রতিটা ডাকে কোম্পানির প্রসঙ্গ বসে ResolveCompanyContext-এ',
        'api.auth.sso' => 'SSO লগইন — লগইনের মতোই, কোম্পানি পরে',
        'api.auth.passkey' => 'পাসকি লগইন — লগইনের মতোই',
        'api.auth.passkey.options' => 'পাসকি লগইনের প্রশ্ন — লগইনের মতোই',
        'api.app.version' => 'অ্যাপের সংস্করণ — কেবল .env-এর মান, কোনো কোম্পানির ডেটা নেই',
        'api.app.crash' => 'অ্যাপের ক্র্যাশের খবর — কেবল ভুলের খাতায়, কোনো কোম্পানির ডেটা নেই',
        'api.messaging.livekit.webhook' => 'স্থাপনার নিজের কল-সার্ভার জানায় — কোনো কোম্পানির দরজা নয়, প্রমাণ সার্ভারের চাবিতে',
    ];

    public function test_the_api_group_carries_the_guest_guard(): void
    {
        $api = app(Router::class)->getMiddlewareGroups()['api'] ?? [];

        $this->assertContains(GuardsGuestApiRoutes::class, $api, '⛔ api গোষ্ঠীতে অতিথির পাহারা নেই — চিহ্ন দেওয়া রুটও খোলা থাকবে।');
    }

    public function test_every_guest_api_door_picks_its_company_through_the_guard(): void
    {
        $missing = [];
        $seen = [];

        foreach (app(Router::class)->getRoutes()->getRoutes() as $route) {
            if (! $this->isGuestApi($route)) {
                continue;
            }
            $name = (string) $route->getName();
            if (array_key_exists($name, self::NO_COMPANY)) {
                $seen[] = $name;
                $this->assertNotTrue($route->getAction(RefuseSwitchedOffScreens::PICKS_ITS_COMPANY),
                    "⛔ {$name} ছাড়ের তালিকায়, অথচ কোম্পানি চেনে — তালিকা থেকে সরান।");

                continue;
            }
            if ($route->getAction(RefuseSwitchedOffScreens::PICKS_ITS_COMPANY) !== true) {
                $missing[] = ($name === '' ? '(নামহীন)' : $name).' '.$route->uri();
            }
        }

        $this->assertSame([], $missing, "⛔ api-র এই অতিথি দরজাগুলোতে কোম্পানির পাহারা নেই (গোষ্ঠীতে picks_its_company দিন):\n".implode("\n", $missing));
        $this->assertSame([], array_values(array_diff(array_keys(self::NO_COMPANY), $seen)), '⛔ ছাড়ের তালিকায় এমন নাম আছে যার রুট নেই, বা লগইন চায় — তালিকা থেকে সরান।');
    }

    /** api গোষ্ঠীর রুট, যেখানে মানুষের লগইন (`auth:*`) নেই */
    private function isGuestApi(Route $route): bool
    {
        $middleware = $route->gatherMiddleware();
        if (! in_array('api', $middleware, true)) {
            return false;
        }
        foreach ($middleware as $m) {
            if (is_string($m) && ($m === 'auth' || str_starts_with($m, 'auth:'))) {
                return false;
            }
        }

        return true;
    }
}
