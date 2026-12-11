<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ⛔ ১২ ডিসেম্বর ২০২৬, গ্যাজেট কাউন্টারের Playwright গেট (fe/pos-gadget-ui 6f30ba09d): কনসোলে
 * "CSP Parser Error: Unexpected token: PUNCTUATION "?"" আর "Unexpected token: remove"।
 *   - পিস-তালিকার "দিন" ঘরে `x-text="piece.days ?? '—'"` — `??` পার্সার চেনে না, ঘরটা ফাঁকা থাকত;
 *   - ⋮ মেনুর বাতিল-বোতামে `@click="menuAt = null; remove(i)"` — `;` দিয়ে দুই কাজ পার্সার চেনে না,
 *     তাই বাতিলের কারণ-জানালা কোনোদিন খুলত না (গেটে VOID-ASK FAILED)।
 *   ফিচার টেস্ট জাভাস্ক্রিপ্ট চালায় না, তাই সব সবুজ ছিল।
 *
 * ⓘ লাইভ চলে `@alpinejs/csp`-এ। তার পার্সারে `??`, `?.` আর `;`-জোড়া কাজ নেই।
 * ⭐ এমন কিছু লাগলে কম্পোনেন্টে একটা method লিখুন (যেমন pos.js-এ `pieceDays()`, `voidFromMenu()`)।
 *
 * ⓘ PHP অংশ ({{ … }}, {!! … !!}, @js(…), @json(…)) আর উদ্ধৃতির ভেতরের লেখা বাদ দিয়ে পড়া হয় —
 *   সেখানের `??` PHP-র, জাভাস্ক্রিপ্টের নয়।
 */
final class NoAlpineBindingUsesWhatTheCspParserCannotReadTest extends TestCase
{
    /** যে অ্যাট্রিবিউটগুলো Alpine জাভাস্ক্রিপ্ট হিসেবে পড়ে — `:x`, `x-…`, `@…`, আর আমাদের কম্পোনেন্টের `bind-…` */
    private const EVALUATED = '(?::[\w.-]+|x-[\w.:-]+|@[\w.:-]+|bind-[\w-]+)';

    public function test_no_alpine_binding_uses_what_the_csp_parser_cannot_read(): void
    {
        $offences = [];

        foreach ($this->bladeFiles() as $path) {
            foreach ($this->offencesIn(File::get($path)) as $attribute) {
                $offences[] = $this->shortPath($path).'  →  '.$attribute;
            }
        }

        sort($offences);

        $this->assertSame([], $offences, implode("\n", array_merge(
            ['⛔ এই বাঁধনগুলোতে `??`, `?.` বা `;`-জোড়া কাজ — লাইভের CSP-সংস্করণের Alpine এগুলো পড়তে পারে না:', ''],
            $offences,
            ['', '⭐ কম্পোনেন্টে একটা method লিখে সেটা ডাকুন।'],
        )));
    }

    /** পাহারাটা নিজে অপরাধ চেনে, আর নিরীহকে অপরাধ বলে না */
    public function test_the_guard_sees_what_it_should(): void
    {
        $this->assertNotSame([], $this->offencesIn('<td x-text="piece.days ?? \'—\'"></td>'),
            '⛔ পাহারা কাউন্টারের সেই `??`-টাই চেনে না');
        $this->assertNotSame([], $this->offencesIn('<button @click="menuAt = null; remove(i)">x</button>'),
            '⛔ পাহারা `;`-জোড়া কাজ চেনে না');
        $this->assertNotSame([], $this->offencesIn('<span :title="line?.name"></span>'),
            '⛔ পাহারা `?.` চেনে না');

        $this->assertSame([], $this->offencesIn('<td x-text="pieceDays(piece)"></td>'),
            '⛔ পাহারা ঠিক লেখাকেও অপরাধ বলছে');
        $this->assertSame([], $this->offencesIn('<div x-data="box({ url: @js($a ?? \'\'), b: @js(trim($c ?? \'\')) })"></div>'),
            '⛔ পাহারা @js(…)-এর ভেতরের PHP `??`-কেও অপরাধ বলছে');
        $this->assertSame([], $this->offencesIn('<span :title="ok ? \'a; b\' : \'c ?? d\'"></span>'),
            '⛔ পাহারা উদ্ধৃতির ভেতরের লেখাকেও অপরাধ বলছে');
        $this->assertSame([], $this->offencesIn('<span :class="{{ $x ?? 1 }} ? \'a\' : \'b\'"></span>'),
            '⛔ পাহারা {{ … }}-এর ভেতরের PHP-কেও অপরাধ বলছে');
        $this->assertSame([], $this->offencesIn('<x-ui.field :value="$row->name ?? \'\'" />'),
            '⛔ পাহারা ব্লেড কম্পোনেন্টের `:prop` (PHP)-কেও অপরাধ বলছে');
        $this->assertSame([], $this->offencesIn('<span :style="\'width:\' + w + \'px; height:2px\'"></span>'),
            '⛔ পাহারা style-লেখার `;`-কেও অপরাধ বলছে');

        $this->assertGreaterThan(100, count($this->bladeFiles()), '⛔ ব্লেডই পাওয়া যায়নি — খোঁজাটা ভেঙেছে');
    }

    /** @return list<string> */
    private function offencesIn(string $body): array
    {
        $body = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $body);
        preg_match_all('/<(x-[\w.:-]+)?[^<>]*?\s('.self::EVALUATED.')="([^"]*)"/', $body, $m, PREG_SET_ORDER);

        $offences = [];

        foreach ($m as [, $tag, $attribute, $value]) {
            // ⓘ ব্লেড কম্পোনেন্টের `:prop` PHP, জাভাস্ক্রিপ্ট নয়
            if ($tag !== '' && str_starts_with($attribute, ':')) {
                continue;
            }

            $code = $this->javascriptOnly($value);
            $kinds = [];

            foreach (['??' => '/\?\?/', '?.' => '/\?\.(?!\d)/', ';' => '/;\s*\S/'] as $kind => $pattern) {
                if (preg_match($pattern, $code) === 1) {
                    $kinds[] = $kind;
                }
            }

            if ($kinds !== []) {
                $offences[] = $attribute.'="'.trim((string) strtok($value, "\n")).'"  ('.implode(' ', $kinds).')';
            }
        }

        return $offences;
    }

    /** PHP অংশ, উদ্ধৃতির লেখা আর মন্তব্য বাদ — বাকিটা পার্সার যা পড়ে */
    private function javascriptOnly(string $value): string
    {
        $value = (string) preg_replace(['/\{\{.*?\}\}/s', '/\{!!.*?!!\}/s'], '', $value);
        $value = $this->withoutDirective($value, '@js(');
        $value = $this->withoutDirective($value, '@json(');
        $value = (string) preg_replace(["/'(?:[^'\\\\]|\\\\.)*'/s", '#/\*.*?\*/#s'], ["''", ''], $value);

        return $value;
    }

    /** `@js( … )` — বন্ধনী গুনে পুরোটা বাদ (ভেতরে আরও বন্ধনী থাকতে পারে) */
    private function withoutDirective(string $value, string $open): string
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

    /** @return list<string> */
    private function bladeFiles(): array
    {
        $files = [];

        foreach ([resource_path('views'), app_path('Modules')] as $root) {
            foreach (File::allFiles($root) as $file) {
                if (str_ends_with($file->getFilename(), '.blade.php')) {
                    $files[] = $file->getPathname();
                }
            }
        }

        return $files;
    }

    private function shortPath(string $path): string
    {
        return str_replace('\\', '/', substr($path, strlen(base_path()) + 1));
    }
}
