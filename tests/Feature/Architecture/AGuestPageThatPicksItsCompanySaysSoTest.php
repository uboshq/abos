<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Http\Middleware\RefuseSwitchedOffScreens;
use Illuminate\Support\Facades\Route as Router;
use ReflectionClass;
use Tests\TestCase;

/**
 * ⭐ লগইন ছাড়া যে পাতা নিজের কোম্পানি নিজে চেনে (`CompanyContext::set()` / `forCompany()`), তার রুট-গোষ্ঠী সেটা বলে —
 *   `RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true`।
 *
 * ⛔ কেন: স্থগিত বা বন্ধ কোম্পানির অতিথি পাতা ৪০৪ দেয় কেবল এই চাবি থাকলে ([[RefuseSwitchedOffScreens::companyIsOpen()]],
 *   [[CompanyContext::gateGuestCompany()]])। চাবি ভুললে কোনো ভুল দেখা যায় না — পাতাটা শুধু চুপচাপ খোলা থেকে যায়, প্ল্যাটফর্ম
 *   যে কোম্পানি বন্ধ করেছে তারও। তাই নিয়ম কোডে, মনে রাখার উপর নয়।
 *
 * ⓘ মেলানো হয় কন্ট্রোলারের উৎস-কোড দেখে: ক্লাসের যেকোনো জায়গায় (সাহায্যকারী private পদ্ধতিসহ — কোম্পানি চেনা সাধারণত
 *   সেখানেই) `CompanyContext::set(` বা `CompanyContext::forCompany(` থাকলে সেই ক্লাসের প্রতিটা অতিথি রুটে চাবি লাগে।
 *   চাবিটা ক্ষতিহীন: যে রুট কোম্পানি বসায় না, তাতে পাহারা কখনো ডাকা হয় না।
 * ⓘ "অতিথি" = `auth`/`auth:<গার্ড>` নেই, আর মেশিনের চাবির দরজাও (`…\Authenticates…` মিডলওয়্যার) নেই — ওগুলোয় কোম্পানি
 *   আসে চাবি থেকে, আর সেই দরজা নিজেই কোম্পানির অবস্থা দেখে ([[AuthenticatesCompanyKey]])।
 */
final class AGuestPageThatPicksItsCompanySaysSoTest extends TestCase
{
    /**
     * ⓘ যে কন্ট্রোলার কোম্পানি বসায় অথচ অতিথির খোলা পাতা নয় — আর কেন। প্রতিটা সারি একটা সিদ্ধান্ত।
     *
     * @var array<class-string, string>
     */
    private const NOT_A_GUEST_PAGE = [
        \App\Http\Controllers\Api\AuthController::class => 'অ্যাপের কর্মী-লগইন (login/refresh/sso/passkey) — অতিথির পাতা নয়; '
            .'কোম্পানি আসে লগইন করা মানুষের সারি থেকে, আর বন্ধ কোম্পানি লগইনের নিয়মে ধরা ([[ResolveCompanyContext]] কেবল চালু কোম্পানি নেয়)',
        \App\Modules\Notification\Http\Controllers\WhatsAppWebhookController::class => 'Meta-র যন্ত্র ডাকে, মানুষ নয় — সই না মিললে 403; '
            .'ঢোকা বার্তা হারানো চলে না, তাই ৪০৪ নয় (স্থগিত কোম্পানির বার্তাও খাতায় থাকে)',
        \App\Modules\Sales\Http\Controllers\PortalController::class => 'গ্রাহক পোর্টালের লগইন (guest:portal) — নিজের গার্ড আর নিজের দরজা: স্থগিত/বন্ধ কোম্পানি '
            .'লগইনে আর খোলা সেশনে ([[EnsurePortalStillOpen]]) companyIsOpen() দিয়েই আটকায়, এই চাবি দিয়ে নয় (চাবি দিলে মডিউল-সুইচের দেখা বাদ পড়ত)',
        \App\Modules\SalesIntel\Http\Controllers\Connect\ConsentController::class => 'ডিপোর মালিকের সম্মতি — চাবি ৪৮ অক্ষরের টোকেন; '
            .'"বন্ধ করুন" (সম্মতি তুলে নেওয়া) বন্ধ কোম্পানিতেও চলতে হবে — আন্তর্জাতিক নিয়ম; নতুন "হ্যাঁ" কন্ট্রোলার নিজেই '
            .'companyIsOpen() দেখে ফেরায় (CO, ১৯ ডিসেম্বর)',
        \App\Modules\Commerce\Http\Controllers\Api\CourierHookController::class => 'কুরিয়ারের যন্ত্র ডাকে, মানুষ নয় — চাবি ৪০ অক্ষরের টোকেন; '
            .'পার্সেলের খবর (পৌঁছানো, COD আদায়) হারানো চলে না, তাই স্থগিত কোম্পানিতেও ৪০৪ নয় (CO, ২৯ ডিসেম্বর)',
        \App\Modules\Commerce\Http\Controllers\Api\MarketplaceHookController::class => 'মার্কেটপ্লেসের যন্ত্র ডাকে, মানুষ নয় — চাবি ৪০ অক্ষরের টোকেন; '
            .'বাজারের অর্ডার আর বাতিলের খবর হারানো চলে না, তাই ৪০৪ নয় (CO, ২৯ ডিসেম্বর)',
        \App\Modules\Commerce\Http\Controllers\Api\PaymentReturnController::class => 'গেটওয়ের IPN আর টাকা দেওয়ার পরে ফেরার পথ — গেটওয়ে নিজে যাচাই করে (validation API); '
            .'ক্রেতার টাকা কাটা হয়ে গেছে, স্থগিত কোম্পানিতেও তা খাতায় উঠতে হবে, তাই ৪০৪ নয় (CO, ২৯ ডিসেম্বর)',
    ];

    public function test_every_guest_page_that_picks_its_company_says_so(): void
    {
        $missing = [];
        $seen = 0;

        foreach (Router::getRoutes()->getRoutes() as $route) {
            $class = $route->getControllerClass();
            if ($class === null || ! class_exists($class) || $this->signedIn($route->gatherMiddleware())) {
                continue;
            }
            if (! $this->picksItsCompany($class) || array_key_exists($class, self::NOT_A_GUEST_PAGE)) {
                continue;
            }

            $seen++;
            if ($route->getAction(RefuseSwitchedOffScreens::PICKS_ITS_COMPANY) !== true) {
                $missing[] = ($route->getName() ?? $route->uri()).'  ['.$route->methods()[0].' '.$route->uri().'] → '.$class;
            }
        }

        // ⛔ কিছুই না দেখে পাশ করা পরীক্ষা নয় — সার্ভিসের অবস্থা আর অনুরোধের পাতা অন্তত এখানে আসে
        $this->assertGreaterThanOrEqual(4, $seen, 'কোনো অতিথি পাতা দেখা হয়নি — রুট বা উৎস পড়া ভেঙেছে।');

        sort($missing);
        $this->assertSame([], $missing, implode("\n", [
            'এই অতিথি রুটগুলো নিজের কোম্পানি চেনে অথচ গোষ্ঠীতে PICKS_ITS_COMPANY নেই — স্থগিত কোম্পানিতেও খোলা থাকবে।',
            'রুট-গোষ্ঠীতে RefuseSwitchedOffScreens::PICKS_ITS_COMPANY => true দিন, অথবা অতিথির পাতা না হলে NOT_A_GUEST_PAGE-এ কারণসহ লিখুন।',
            ...$missing,
        ]));
    }

    public function test_the_exemptions_name_classes_that_still_pick_a_company(): void
    {
        foreach (array_keys(self::NOT_A_GUEST_PAGE) as $class) {
            $this->assertTrue(class_exists($class), $class.' আর নেই — NOT_A_GUEST_PAGE থেকে সরান।');
            $this->assertTrue($this->picksItsCompany($class), $class.' আর কোম্পানি বসায় না — NOT_A_GUEST_PAGE থেকে সরান।');
        }
    }

    /** @param array<int, mixed> $middleware */
    private function signedIn(array $middleware): bool
    {
        foreach ($middleware as $m) {
            if (! is_string($m)) {
                continue;
            }
            if ($m === 'auth' || str_starts_with($m, 'auth:') || str_contains($m, '\\Authenticates')) {
                return true;
            }
        }

        return false;
    }

    /** @param class-string $class */
    private function picksItsCompany(string $class): bool
    {
        $file = (new ReflectionClass($class))->getFileName();
        $source = $file === false ? '' : (string) file_get_contents($file);

        return preg_match('/CompanyContext::(set|forCompany)\(/', $source) === 1;
    }
}
