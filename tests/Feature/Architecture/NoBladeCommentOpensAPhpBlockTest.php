<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * ⛔ Blade-এ php-ব্লক গিলে ফেলার দুই রাস্তা বন্ধ — Blade সবার আগে `@php … @endphp` ব্লক জমায় (মন্তব্য মোছার আগেও), প্রথম
 *   "@php" থেকে পরের `@endphp` পর্যন্ত; মাঝের আসল কোড কখনো চলে না।
 *
 * ১ এক-লাইনের `@php(…)` — ফাইলে তার পরে কোথাও `@endphp` থাকলে লাল (৩ ডিসেম্বর Glass 500; ৮ ডিসেম্বর login-v2-এ
 *   layouts/app.blade.php, `$navPlacement` তৈরি হয়নি, 500)। ছাড়ের তালিকা নেই — এমন ফাইল block `@php … @endphp`-এ লেখো।
 * ২ মন্তব্যের ভেতরের "@php" — তার ব্লক মন্তব্যের বাইরে শেষ হলে লাল (৮ ডিসেম্বর, demo 451f0af45: ১৬টা বোর্ড 500,
 *   "Undefined variable $svg")।
 */
final class NoBladeCommentOpensAPhpBlockTest extends TestCase
{
    public function test_no_one_line_php_or_comment_swallows_the_code_after_it(): void
    {
        $finder = (new Finder)->files()->name('*.blade.php')->in([base_path('resources/views'), base_path('app')]);

        $wrong = [];
        $seen = 0;
        foreach ($finder as $file) {
            $seen++;
            $s = $file->getContents();
            $name = $file->getRelativePathname();
            $lastEnd = strrpos($s, '@endphp');
            if ($lastEnd === false) {
                continue;
            }

            preg_match_all('/(?<!@)@php[ \t]*\(/', $s, $inline, PREG_OFFSET_CAPTURE);
            foreach ($inline[0] as [, $at]) {
                if ($at < $lastEnd) {
                    $wrong[] = "{$name}:".(substr_count(substr($s, 0, $at), "\n") + 1).' এক-লাইনের php(…), পরে endphp আছে';
                }
            }

            preg_match_all('/\{\{--(.*?)--\}\}/s', $s, $all, PREG_OFFSET_CAPTURE);
            foreach ($all[1] as $i => [$inside]) {
                $open = preg_match('/(?<!@)@php/', $inside, $m, PREG_OFFSET_CAPTURE) === 1 ? $m[0][1] : null;
                if ($open === null || str_contains(substr($inside, $open), '@endphp')) {
                    continue;
                }
                if (str_contains(substr($s, $all[0][$i][1] + strlen($all[0][$i][0])), '@endphp')) {
                    $wrong[] = "{$name}:".(substr_count(substr($s, 0, $all[0][$i][1]), "\n") + 1).' মন্তব্যের php পরের কোড গিলে';
                }
            }
        }

        $this->assertGreaterThan(100, $seen, 'blade ফাইল প্রায় দেখাই হয়নি — দাবি অন্ধ');
        $this->assertSame([], array_values(array_unique($wrong)), "php-ব্লক গিলে ফেলে:\n".implode("\n", array_unique($wrong)));
    }
}
