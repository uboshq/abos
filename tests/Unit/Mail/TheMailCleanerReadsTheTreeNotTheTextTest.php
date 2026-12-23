<?php

declare(strict_types=1);

namespace Tests\Unit\Mail;

use App\Modules\Mail\Support\MailHtml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ⭐ মেইলের HTML-এর পরিষ্কার পার্স করা গাছ ধরে ([[MailHtml]]) — আগের regex যেগুলো পার হতে দিত, সেগুলো এখানে একটা একটা করে
 *   (২৩ ডিসেম্বর ২০২৬, JS-এর XSS খোঁজ: টেমপ্লেটের HTML টেমপ্লেটের পাতায় `{!! !!}` আর লেখার বাক্সে `innerHTML` হয়ে বসে)।
 */
final class TheMailCleanerReadsTheTreeNotTheTextTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function holes(): array
    {
        return [
            'script' => ['<p>ok</p><script>alert(1)</script>'],
            'svg slash onload' => ['<svg/onload=alert(1)>x'],
            'img slash onerror' => ['<img/src=x/onerror=alert(1)>'],
            'unquoted javascript href' => ['<a href=javascript:alert(1)>a</a>'],
            'entity javascript href' => ['<a href="&#106;avascript:alert(1)">b</a>'],
            'tab inside the scheme' => ["<a href=\"java\tscript:alert(1)\">c</a>"],
            'vbscript' => ['<a href="vbscript:msgbox(1)">d</a>'],
            'data html link' => ['<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">e</a>'],
            'iframe srcdoc' => ['<iframe srcdoc="<script>alert(1)</script>"></iframe>'],
            'form and button' => ['<form action="https://evil.example"><input name="p"></form><button formaction="https://evil.example">b</button>'],
            'base and meta refresh' => ['<base href="https://evil.example/"><meta http-equiv="refresh" content="0;url=javascript:alert(1)">'],
            'math' => ['<math><mtext><a href="javascript:alert(1)">m</a></mtext></math>'],
            'style expression' => ['<p style="width:expression(alert(1))">s</p>'],
            'upper case handler' => ['<p ONMOUSEOVER="alert(1)">u</p>'],
            'srcset' => ['<img srcset="javascript:alert(1) 1x">'],
        ];
    }

    #[DataProvider('holes')]
    public function test_no_way_to_run_code_survives(string $html): void
    {
        $out = strtolower(MailHtml::clean($html, true));

        foreach (['<script', '<svg', '<iframe', '<form', '<input', '<button', '<base', '<meta', '<math', 'javascript:', 'vbscript:', 'data:text', 'srcdoc', 'expression(', 'formaction'] as $bad) {
            $this->assertStringNotContainsString($bad, $out, "⛔ {$bad} থেকে গেল: {$out}");
        }

        $this->assertDoesNotMatchRegularExpression('/<[^>]*\son[a-z]+\s*=/i', $out, "⛔ on…= থেকে গেল: {$out}");
    }

    public function test_an_ordinary_designed_mail_comes_through_as_it_was(): void
    {
        $html = '<style>p{color:#24324a}</style><table><tr><td style="color:red">১২০০ টাকা</td></tr></table>'
            .'<p>প্রিয় {গ্রাহকের নাম}, <a href="{লিংক}">বিল দেখুন</a> · <a href="https://ubosbd.com/?a=1&amp;b=2">সাইট</a> · <a href="mailto:a@b.co">মেইল</a></p>';

        $out = MailHtml::clean($html, true);

        $this->assertStringContainsString('<style>p{color:#24324a}</style>', $out, 'নকশার CSS হারাল');
        $this->assertStringContainsString('<td style="color:red">১২০০ টাকা</td>', $out);
        // ⓘ ঘরের নাম %-কোডে নয় — পরে মান বসে
        $this->assertStringContainsString('<a href="{লিংক}">বিল দেখুন</a>', $out);
        $this->assertStringContainsString('href="https://ubosbd.com/?a=1&amp;b=2"', $out);
        $this->assertStringContainsString('href="mailto:a@b.co"', $out);
    }

    public function test_outside_pictures_wait_until_asked_and_an_inline_picture_stays(): void
    {
        $html = '<img src="https://tracker.example/p.gif"><img src="data:image/png;base64,AAAA"><a href="data:image/png;base64,AAAA">x</a>';

        $shut = MailHtml::clean($html, false);
        $this->assertStringContainsString('data-blocked-src="https://tracker.example/p.gif"', $shut);
        // ⓘ `data-blocked-src="…"`-এর ভেতরেও `src="…"` লেখা থাকে — তাই শব্দের শুরু ধরে খোঁজা (sx1-এর লাল ছিল এই পরীক্ষারই ভুল)
        $this->assertDoesNotMatchRegularExpression('/(?<![\w-])src="https:\/\/tracker\.example/', $shut);
        $this->assertStringContainsString('<img src="data:image/png;base64,AAAA">', $shut, 'লেখার ভেতরের ছবি (মেইলে cid হয়) থাকে');
        $this->assertStringContainsString('<a>x</a>', $shut, '⛔ data: কেবল ছবির src-এ, লিংকে নয়');

        $this->assertStringContainsString('<img src="https://tracker.example/p.gif">', MailHtml::clean($html, true));
    }

    public function test_an_empty_mail_stays_empty(): void
    {
        $this->assertSame('', MailHtml::clean('   ', true));
    }
}
