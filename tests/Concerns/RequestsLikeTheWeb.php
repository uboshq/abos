<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Core\Support\CompanyContext;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use ReflectionProperty;

/**
 * ⛔ ২৪ ডিসেম্বর ২০২৬ (Managio লাইভ, পাসকি দিয়ে ঢোকা 500): কোম্পানির পাহারা ([[BelongsToCompany]]) কেবল ওয়েবের অনুরোধে
 *   "No company in context" ছোঁড়ে — কনসোলে চুপ থাকে। PHPUnit-ও কনসোল (PHP_SAPI = cli), তাই কোনো পরীক্ষা এই ভুল কখনো
 *   দেখেনি: সবুজ পরীক্ষা, লাইভে 500।
 * ⭐ এই trait পরীক্ষার প্রতিটা HTTP অনুরোধ লাইভের মতো "ওয়েব" হিসেবে চালায় — অনুরোধের সময়টুকু `runningInConsole()` = false,
 *   শেষে আগের মান ফেরত (বীজ, প্রস্তুতি আর দাবিগুলো কনসোলেই থাকে)। আর অনুরোধের আগে প্রসঙ্গ মোছা, যেমন লাইভে নতুন
 *   অনুরোধ শূন্য থেকে শুরু হয় — পরীক্ষার প্রস্তুতিতে বসানো কোম্পানি অনুরোধে ঢুকে ভুল ঢাকতে পারে না।
 * ⓘ চালু হয় দুইভাবে: পরীক্ষার ক্লাসে `protected bool $requestsLikeTheWeb = true;`, অথবা গোটা রানে `ABOS_TEST_AS_WEB=1`।
 */
trait RequestsLikeTheWeb
{
    /**
     * @param  array<mixed>  $parameters
     * @param  array<mixed>  $cookies
     * @param  array<mixed>  $files
     * @param  array<mixed>  $server
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if (! $this->requestsAsTheWeb()) {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        }

        /*
         * ⓘ CSRF নিজেই "কনসোল + পরীক্ষা" দেখে চুপ থাকে ([[PreventRequestForgery::runningUnitTests()]]) — ওয়েব হলে সব পোস্ট
         *   419 দিত। সাধারণ পরীক্ষার মতোই বন্ধ রাখা; পরীক্ষা করা হচ্ছে কেবল কোম্পানির পাহারা।
         */
        $this->withoutMiddleware([PreventRequestForgery::class, ValidateCsrfToken::class, VerifyCsrfToken::class]);

        $flag = new ReflectionProperty($this->app, 'isRunningInConsole');
        $was = $flag->getValue($this->app);
        $flag->setValue($this->app, false);
        $before = [CompanyContext::id(), CompanyContext::branchId(), CompanyContext::financialYearId()];
        CompanyContext::clear();

        try {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        } finally {
            $flag->setValue($this->app, $was);
            // ⓘ অনুরোধ কিছু না বসিয়ে ফিরলে পরীক্ষার নিজের প্রসঙ্গ ফেরে — পরের দাবিগুলো আগের মতোই পড়ে
            if (CompanyContext::id() === null && $before[0] !== null) {
                CompanyContext::set($before[0], $before[1], $before[2]);
            }
        }
    }

    /**
     * ⓘ HTTP ছাড়া কাজের জন্য (যেমন লগইনের দরজায় মানুষের সারি save) — কাজটুকু ওয়েবের মতো, শেষে আগের মান ফেরত।
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    protected function asTheWeb(callable $work): mixed
    {
        $flag = new ReflectionProperty($this->app, 'isRunningInConsole');
        $was = $flag->getValue($this->app);
        $flag->setValue($this->app, false);

        try {
            return $work();
        } finally {
            $flag->setValue($this->app, $was);
        }
    }

    protected function requestsAsTheWeb(): bool
    {
        return (property_exists($this, 'requestsLikeTheWeb') && $this->requestsLikeTheWeb === true)
            || getenv('ABOS_TEST_AS_WEB') === '1';
    }
}
