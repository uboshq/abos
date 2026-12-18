<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use Illuminate\Routing\Route;
use Tests\TestCase;

/**
 * ⛔ rel-19 লাল (ABusinessBuyerGetsTradePricesAndOrdersOnAccountTest): নাম ছাড়া `throttle:N,M` Laravel-এ একই IP/ব্যবহারকারীর
 *    সব রুটে একই গোনা — দোকানের দলের `throttle:120,1`-এর প্রতিটা পাতা লগইন-কোডের `throttle:5,1`-ও খেত, তাই পাঁচটা পাতা
 *    ঘোরার পর ক্রেতার কোডের অনুরোধ 429, SMS যেত না। এখন কমার্সের প্রতিটা throttle-এর তৃতীয় ঘরে নিজের নাম।
 */
final class CommerceThrottlesCountAloneTest extends TestCase
{
    public function test_every_commerce_throttle_counts_under_its_own_name(): void
    {
        $bare = [];
        $seen = 0;
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (! str_starts_with((string) $route->getActionName(), 'App\\Modules\\Commerce\\')) {
                continue;
            }
            foreach ($route->gatherMiddleware() as $m) {
                if (is_string($m) && preg_match('/^throttle:\d+,\d+$/', $m) === 1) {
                    $bare[] = ($route->getName() ?? $route->uri()).' → '.$m;
                }
                if (is_string($m) && str_starts_with($m, 'throttle:')) {
                    $seen++;
                }
            }
        }

        $this->assertGreaterThan(40, $seen, 'কমার্সের রুটগুলো পাওয়া গেছে');
        $this->assertSame([], $bare, 'নাম ছাড়া throttle অন্য রুটের সাথে গোনা ভাগ করে');
    }

    public function test_a_shopper_who_browsed_still_gets_a_login_code_slot(): void
    {
        $code = app('router')->getRoutes()->getByName('commerce.account.code');
        $this->assertNotNull($code);
        $this->assertContains('throttle:5,1,commerce.account.code', $code->gatherMiddleware());
        $this->assertContains('throttle:120,1,commerce.shop', $code->gatherMiddleware());
    }
}
