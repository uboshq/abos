<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ত্রুটির পাতার প্রতিটা লেখা তার জমিনে পড়া যায় — WCAG 2.2 AA (abos-82, ৬ ডিসেম্বর ২০২৬)।
 *
 * ── কী ধরা পড়েছিল ──────────────────────────────────────────────────────
 * বড় সংখ্যাটা ("404") #bce3ea রঙে #f5fafb জমিনে — ১.৩:১। বড় লেখার মেঝে ৩:১, তাই axe serious;
 * ছয়টা ত্রুটির পাতাতেই (vtgate, ৬ ডিসেম্বর)। রং এখন #4f8c99, ৩.৬:১ (সমন্বয়কের ok)।
 *
 * ⓘ ত্রুটির পাতা ইচ্ছা করে কোনো CSS টানে না — সব রং `style=""`-এ হেক্স (EveryScreenObeysTheThemeTest-এর
 * ছাড়)। তাই টোকেনের পাহারা এখানে পৌঁছায় না; এই পরীক্ষাই পৌঁছায়: পাতাটা বানিয়ে, প্রতিটা রঙিন উপাদানের
 * রং আর তার জমিন নিয়ে WCAG-এর সূত্রে অনুপাত মাপে — বড় লেখা (≥ ১.৫rem) ৩:১, বাকি ৪.৫:১।
 */
final class ErrorPagesKeepTheirContrastTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return ['403' => ['403'], '404' => ['404'], '419' => ['419'], '429' => ['429'], '500' => ['500'], '503' => ['503']];
    }

    #[DataProvider('pages')]
    public function test_every_coloured_text_reads_on_its_ground(string $code): void
    {
        $html = view('errors.'.$code)->render();

        $this->assertSame(1, preg_match('/<body\b[^>]*style="([^"]*)"/i', $html, $body), 'ত্রুটির পাতার <body>-তে style নেই');
        $ground = $this->hex('background', $body[1]);
        $this->assertNotNull($ground, '<body>-এর জমিনের রং পাওয়া গেল না');

        $checked = 0;
        $low = [];
        preg_match_all('/<(body|p|h1|a|span|main)\b[^>]*style="([^"]*)"/i', $html, $all, PREG_SET_ORDER);
        foreach ($all as [, $tag, $style]) {
            $ink = $this->hex('color', $style);
            if ($ink === null) {
                continue;
            }
            $bg = $this->hex('background', $style) ?? $ground;
            $large = preg_match('/font-size:\s*([\d.]+)rem/', $style, $fs) === 1 && (float) $fs[1] >= 1.5;
            $floor = $large ? 3.0 : 4.5;
            $ratio = $this->ratio($ink, $bg);
            $checked++;
            if ($ratio < $floor) {
                $low[] = sprintf('<%s> %s on %s = %.2f:1 (floor %.1f:1)', $tag, $ink, $bg, $ratio, $floor);
            }
        }

        // ⚠️ শূন্য মেপে সবুজ থাকা ঠেকাতে — body, বড় সংখ্যা, ব্যাখ্যা, বোতাম
        $this->assertGreaterThanOrEqual(4, $checked, 'মাপার মতো রঙিন লেখা '.$checked.'টা — খোঁজাটা কি ভেঙেছে?');
        $this->assertSame([], $low, "ত্রুটির পাতা {$code}: এই লেখাগুলো জমিনে পড়া যায় না —\n".implode("\n", $low));
    }

    public function test_the_ratio_itself_is_the_wcag_formula(): void
    {
        // ⓘ জানা মান দিয়ে সূত্রটা নিজেই যাচাই — নাহলে ভুল সূত্র সব পাশ করাত
        $this->assertEqualsWithDelta(21.0, $this->ratio('#000000', '#ffffff'), 0.01);
        $this->assertEqualsWithDelta(1.0, $this->ratio('#777777', '#777777'), 0.001);
        $this->assertLessThan(3.0, $this->ratio('#bce3ea', '#f5fafb'), 'পুরনো রং (১.৩:১) এই পরীক্ষায় লাল হতে হবে');
    }

    private function hex(string $prop, string $style): ?string
    {
        if (preg_match('/(?<![-\w])'.$prop.':\s*#([0-9a-f]{6}|[0-9a-f]{3})\b/i', $style, $m) !== 1) {
            return null;
        }
        $h = strtolower($m[1]);

        // ⓘ বোতামের লেখা `#fff` — তিন অঙ্কের রূপও পড়তে হয়, নাহলে বোতামটা মাপের বাইরে থেকে যেত
        return '#'.(strlen($h) === 3 ? $h[0].$h[0].$h[1].$h[1].$h[2].$h[2] : $h);
    }

    private function ratio(string $a, string $b): float
    {
        $la = $this->luminance($a);
        $lb = $this->luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private function luminance(string $hex): float
    {
        $c = array_map(static function (string $pair): float {
            $v = hexdec($pair) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }
}
