<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * ⛔ Blade মন্তব্যের ভেতরের "@php" শব্দও php-ব্লক খোলে (৮ ডিসেম্বর ২০২৬, demo 451f0af45: ১৬টা বোর্ড 500, "Undefined variable $svg")।
 *
 * Blade মন্তব্য মোছার আগে `@php … @endphp` ব্লক জমায়। তাই মন্তব্যে লেখা "@php" থেকে মন্তব্যের বাইরের পরের `@endphp`
 * পর্যন্ত সব এক ব্লক হয়ে যায়, আর মাঝের আসল কোড কখনো চলে না।
 *
 * দাবি: কোনো blade-এর মন্তব্যে এমন "@php" নেই, যার ব্লক মন্তব্যের ভেতরে শেষ হয় না অথচ পরে কোথাও `@endphp` আছে।
 */
final class NoBladeCommentOpensAPhpBlockTest extends TestCase
{
    public function test_no_blade_comment_swallows_the_code_after_it(): void
    {
        $finder = (new Finder)->files()->name('*.blade.php')->in([base_path('resources/views'), base_path('app')]);

        $wrong = [];
        $seen = 0;
        foreach ($finder as $file) {
            $seen++;
            $s = $file->getContents();
            preg_match_all('/\{\{--(.*?)--\}\}/s', $s, $all, PREG_OFFSET_CAPTURE);
            foreach ($all[1] as $i => [$inside]) {
                $open = preg_match('/(?<!@)@php/', $inside, $m, PREG_OFFSET_CAPTURE) === 1 ? $m[0][1] : null;
                if ($open === null || str_contains(substr($inside, $open), '@endphp')) {
                    continue;
                }
                $after = substr($s, $all[0][$i][1] + strlen($all[0][$i][0]));
                if (str_contains($after, '@endphp')) {
                    $line = substr_count(substr($s, 0, $all[0][$i][1]), "\n") + 1;
                    $wrong[] = $file->getRelativePathname().":{$line}";
                }
            }
        }

        $this->assertGreaterThan(100, $seen, 'blade ফাইল প্রায় দেখাই হয়নি — দাবি অন্ধ');
        $this->assertSame([], $wrong, "মন্তব্যের \"@php\" পরের কোড গিলে ফেলে:\n".implode("\n", $wrong));
    }
}
