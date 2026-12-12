<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * ⭐ ব্লেডের প্রতিটা ট্যাগের **প্রতিটা** Alpine বাঁধন — পাহারাগুলোর জন্য এক পড়ুয়া (১২ ডিসেম্বর ২০২৬)।
 *
 * ── ⛔ কেন ────────────────────────────────────────────────────────────
 * আগের পাহারাগুলো `<…[^<>]*?\s(attr)="…"` দিয়ে পড়ত — প্রথম মিলেই থামত, তারপর পরের মিল খুঁজত পরের `<` থেকে।
 * ফলে একই ট্যাগের **দ্বিতীয়** বাঁধনটা কখনো দেখা হত না: `<input x-model="a" :name="`x${i}`">`-এর ছাঁচটা পাহারা
 * পেরিয়ে যেত। ধরা পড়ল ক্রয় কাউন্টারের কাজে (ট্যাব ২), যেখানে লাইনের input নাম ছাড়াই জমা হচ্ছিল।
 * ⓘ `[^<>]` মানটার ভেতরের `>` (যেমন `x-show="a > 0"`)-এও ভাঙত।
 *
 * ⭐ এখানে ট্যাগ খুলে বৈশিষ্ট্যগুলো একটা একটা করে পড়া হয়, উদ্ধৃতির ভেতরের `>` বা `<` ট্যাগ শেষ করে না।
 */
final class AlpineBindings
{
    /** যে অ্যাট্রিবিউটগুলো Alpine জাভাস্ক্রিপ্ট হিসেবে পড়ে — `:x`, `x-…`, `@…`, আর আমাদের কম্পোনেন্টের `bind-…` */
    public const EVALUATED = '/^(?::[\w.-]+|x-[\w.:-]+|@[\w.:-]+|bind-[\w-]+)$/';

    /**
     * @return list<array{tag: string, attribute: string, value: string}>
     */
    public static function in(string $body): array
    {
        $body = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $body);
        $out = [];
        $length = strlen($body);
        $at = 0;

        while (preg_match('/<([a-zA-Z][\w.:-]*)/', $body, $open, PREG_OFFSET_CAPTURE, $at) === 1) {
            $tag = $open[1][0];
            $at = $open[0][1] + strlen($open[0][0]);

            // ⓘ বৈশিষ্ট্য একটা একটা — নাম, তারপর ঐচ্ছিক ="…" বা ='…'; `>` বা `/>` এলে ট্যাগ শেষ
            while ($at < $length) {
                if (preg_match('/\G\s*(\/?>)/', $body, $end, 0, $at) === 1) {
                    $at += strlen($end[0]);
                    break;
                }

                if (preg_match('/\G\s+([^\s=>\/"\']+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+)))?/', $body, $attr, 0, $at) !== 1) {
                    // ⓘ চেনা আকার নয় (ভাঙা HTML বা ব্লেডের @if ট্যাগের ভিতরে) — এক অক্ষর এগিয়ে আবার চেষ্টা
                    $at++;

                    continue;
                }

                $at += strlen($attr[0]);
                $name = $attr[1];

                if (preg_match(self::EVALUATED, $name) === 1) {
                    $out[] = ['tag' => $tag, 'attribute' => $name, 'value' => $attr[2] ?? '' ?: ($attr[3] ?? '' ?: ($attr[4] ?? ''))];
                }
            }
        }

        return $out;
    }

    /** ⓘ ব্লেড কম্পোনেন্টের (`<x-…>`) `:prop` PHP, জাভাস্ক্রিপ্ট নয় */
    public static function isJavascript(array $binding): bool
    {
        return ! (str_starts_with($binding['tag'], 'x-') && str_starts_with($binding['attribute'], ':'));
    }

    /** PHP অংশ ({{ }}, {!! !!}, @js(…), @json(…)), উদ্ধৃতির লেখা আর মন্তব্য বাদ — বাকিটা পার্সার যা পড়ে */
    public static function javascriptOnly(string $value): string
    {
        $value = (string) preg_replace(['/\{\{.*?\}\}/s', '/\{!!.*?!!\}/s'], 'null', $value);
        $value = self::withoutDirective($value, '@js(');
        $value = self::withoutDirective($value, '@json(');

        $value = (string) preg_replace(["/'(?:[^'\\\\]|\\\\.)*'/s", '#/\*.*?\*/#s'], ["''", ''], $value);

        // ⓘ `//` মন্তব্য (লাইনের শুরুতে বা ফাঁকের পরে — `https://` নয়, সেটা উদ্ধৃতির ভিতরে আগেই মুছেছে)
        return (string) preg_replace('#(^|\s)//[^\n]*#', '$1', $value);
    }

    /** `@js( … )` — বন্ধনী গুনে পুরোটা বাদ (ভেতরে আরও বন্ধনী থাকতে পারে) */
    private static function withoutDirective(string $value, string $open): string
    {
        while (($start = strpos($value, $open)) !== false) {
            $depth = 0;
            $end = strlen($value) - 1;

            for ($i = $start + strlen($open) - 1, $n = strlen($value); $i < $n; $i++) {
                $depth += $value[$i] === '(' ? 1 : ($value[$i] === ')' ? -1 : 0);

                if ($depth === 0) {
                    $end = $i;
                    break;
                }
            }

            $value = substr($value, 0, $start).'null'.substr($value, $end + 1);
        }

        return $value;
    }
}
