<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * পাতা-বদলের ফেড বাদ পড়লে কনসোলে ভুল ওঠে না (abos-82, ৬ ডিসেম্বর ২০২৬)।
 *
 * ── কী ঘটছিল ───────────────────────────────────────────────────────────
 * app.css-এর `@view-transition { navigation: auto }` প্রতিটা পাতা-বদলে ফেড চায়। ক্যাশ মোছার পর
 * প্রথম পাতা দেরিতে এলে Chromium ফেডটা বাদ দেয়, আর তার নিজের `ready` প্রতিশ্রুতি
 * "Transition was skipped" বলে প্রত্যাখ্যাত হয় — কেউ ধরত না। গেটে প্রতিটা চেহারার প্রথম পাতায়
 * `pageerror` ১টা (sisgate6, ৬ ডিসেম্বর); ঠান্ডা চালু ছাড়া ধরা পড়ত না।
 *
 * ⭐ ধরাটা public/view-transition-quiet.js-এ, `<x-view-transition-quiet />` দিয়ে <head>-এ। এই পরীক্ষা
 * দেখে, app.css নামায় এমন প্রতিটা পাতা ওটা বসায় — নতুন একটা লগইন-ধরনের পাতা ভুলে গেলে লাল।
 */
final class ASkippedPageFadeNeverReachesTheConsoleTest extends TestCase
{
    public function test_every_page_that_loads_the_fade_also_catches_a_skipped_fade(): void
    {
        $loads = 0;
        $missing = [];

        foreach ([resource_path('views'), app_path('Modules')] as $root) {
            foreach (File::allFiles($root) as $file) {
                if (! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $text = $file->getContents();
                // ⓘ শেল app.css সরাসরি লেখে না — PageCss::BODY দিয়ে নামায়
                if (! str_contains($text, "'resources/css/app.css'") && ! str_contains($text, 'PageCss::BODY')) {
                    continue;
                }
                $loads++;
                if (! str_contains($text, '<x-view-transition-quiet />')) {
                    $missing[] = str_replace('\\', '/', $file->getRelativePathname());
                }
            }
        }

        // ⚠️ শূন্য খুঁজে সবুজ থাকা ঠেকাতে — ৬ ডিসেম্বর গোনা: শেল + ৭টা আলাদা পাতা;
        //   ৭ ডিসেম্বর ওয়েলকাম পাতা (auth/login.blade.php) মোছা (মালিকের আদেশ) → শেল + ৬টা = ৭
        $this->assertGreaterThanOrEqual(7, $loads, 'app.css নামায় এমন পাতা '.$loads.'টা পাওয়া গেল — খোঁজাটা কি ভেঙেছে?');
        $this->assertSame([], $missing, "এই পাতাগুলো app.css-এর ফেড নামায়, কিন্তু বাদ-পড়া ফেড ধরে না (<x-view-transition-quiet />):\n".implode("\n", $missing));
    }

    public function test_the_guard_catches_every_promise_of_both_sides(): void
    {
        $js = File::get(public_path('view-transition-quiet.js'));

        foreach (["addEventListener('pagereveal'", "addEventListener('pageswap'", 't.ready.catch(', 't.finished.catch('] as $needle) {
            $this->assertStringContainsString($needle, $js, 'view-transition-quiet.js-এ নেই: '.$needle);
        }
        // ⛔ কেবল ধরা — আঁকা বা ফেড বদলানো নয়
        $this->assertStringNotContainsString('skipTransition', $js);
        $this->assertStringNotContainsString('.style', $js);
    }

    public function test_the_shell_head_carries_it_before_any_stylesheet(): void
    {
        $shell = File::get(resource_path('views/components/layouts/app.blade.php'));
        $at = strpos($shell, '<x-view-transition-quiet />');

        $this->assertNotFalse($at);
        $this->assertLessThan(strpos($shell, '@vite('), $at, 'ধরাটা স্টাইলশিটের আগে বসতে হবে — প্রথম আঁকার আগে');
    }
}
