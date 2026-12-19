<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Routing\Route;
use Tests\TestCase;

/**
 * ⭐ প্রতিটা throttle নিজের নামে গোনে — `throttle:N,M` তৃতীয় নাম ছাড়া নয় (CO, ২০ ডিসেম্বর ২০২৬; Retail-এর ছাড়-খোঁজায় ধরা)।
 *
 * ── কেন ─────────────────────────────────────────────────────────────
 * নামহীন throttle-এর চাবি কেবল লোকটা (লগইন থাকলে তার id, নইলে ডোমেইন|IP) — রুট বা সংখ্যা চাবিতে নেই। তাই যত রুটে নামহীন
 * throttle, সবার আঘাত এক গোনায় জমে, আর প্রতিটা রুট নিজের সীমায় সেই মোট মাপে। ⛔ যা হত: নোটিফিকেশনের গোনা (মিনিটে ৩০, পাতা
 * খোলা থাকলে নিজে থেকে ডাকে) একই লোকের Copilot, কাউন্টারের নতুন গ্রাহক, গিফট কার্ড খোঁজা — সব আটকে দিত (429); দোকানের
 * এক IP-র পেছনে কয়েকটা কাউন্টার একে অপরকে আটকাত। সারানো: ৬৩টা রুট, ১১টা ফাইল (Retail a172e8fbb-এর পরের দফা)।
 * ⓘ কমার্সের নিজের একই পাহারা আছে ([[CommerceThrottlesCountAloneTest]]); এটা গোটা রিপোর।
 *
 * ── নিয়ম ────────────────────────────────────────────────────────────
 *   - `throttle:N` আর `throttle:N,M` — লাল; `throttle:N,M,নাম` — ঠিক। নাম রুটের নাম বা দলের নাম (দলের সব রুট এক গোনা চাইলে)।
 *   - নাম-দেওয়া সীমা (`throttle:login`, RateLimiter::for) — ঠিক, সেটার নিজের চাবি আছে।
 *   - রুটের আর কন্ট্রোলারের middleware() দুটোই দেখা ([[Route::gatherMiddleware()]])।
 */
final class EveryThrottleCountsUnderItsOwnNameTest extends TestCase
{
    public function test_no_route_throttles_without_a_name_of_its_own(): void
    {
        $bare = [];
        $seen = 0;

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! str_starts_with($middleware, 'throttle:')) {
                    continue;
                }
                $seen++;
                if (preg_match('/^throttle:\d+(,\d+)?$/', $middleware) === 1) {
                    $bare[] = ($route->getName() ?? $route->uri()).' → '.$middleware;
                }
            }
        }

        // ⚠️ শূন্য খুঁজে সবুজ থাকা ঠেকাতে — ২০ ডিসেম্বর ২০২৬ গোনা: কয়েকশো throttle
        $this->assertGreaterThan(150, $seen, 'মাত্র '.$seen.'টা throttle পাওয়া গেল — রুট পড়া ভেঙেছে কি না দেখুন।');
        sort($bare);
        $this->assertSame([], $bare, "⛔ নামহীন throttle — অন্য সব নামহীন রুটের সাথে এক গোনা ভাগ করে; তৃতীয় নাম দিন (throttle:N,M,নাম):\n  ".implode("\n  ", $bare));
    }
}
