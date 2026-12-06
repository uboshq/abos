<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Core\Support\Ui;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ⛔⛔ ABOS-এর নিজের তিন রূপ (rose · navy · blue) যেমন আছে তেমনই থাকে — নকল রূপের কাজে একটা বিন্দুও নড়ে না।
 *
 * ── মালিকের কথা, ৩০ নভেম্বর ২০২৬ ─────────────────────────────────────
 * *"100% চেক করে খেয়াল করে দেবে … 3টা রূপ যেমন আছে এখন 100% এইভাবেই থাকবে, এটা যাতে কোনো কিছুতেই হাত না পড়ে কোনোভাবে।
 * এইভাবেই দেয়ালটা আগে ঠিক করে নেও।"* — একই দিনে নকল রূপগুলো (Business Central, F&O, Odoo, SAP …) আসলের হুবহু করা শুরু হলো।
 *
 * ── দেয়ালের তিন স্তর ─────────────────────────────────────────────────
 * ① এই ফাইল, পাহারা ক: তিন রূপের রেজিস্ট্রি আর রঙের চাবি হুবহু জমানো কপির সমান ([[tests/Fixtures/abos-own-looks.json]])।
 * ② এই ফাইল, পাহারা খ: নকল রূপের প্রতিটা CSS নিয়ম নিজের `:root[data-ui='…']`-এর ভিতরে — বাইরে গেলে তিন রূপেও লাগত।
 * ③ ছবি: tests/visual-এ তিন রূপের পর্দাগুলোর baseline (Mac) — রেজিস্ট্রি বা CSS ছাড়া অন্য পথে (Blade, ভাগের CSS) হাত পড়লে সেটা ধরে।
 *
 * ⚠️ তিন রূপ বদলানো যায় কেবল মালিকের ok-তে (নতুন নমুনা → ok), আর তখন জমানো কপিটা একই commit-এ নতুন হয়, কারণসহ।
 */
final class TheThreeAbosLooksStayAsTheyAreTest extends TestCase
{
    private const OWN = ['rose', 'navy', 'blue'];

    /** ⓘ নকল রূপের নিজের CSS ফাইল → রূপের চাবি। নতুন নকল রূপের ফাইল এলে এখানে নাম লেখাতে হয় (নিচের পাহারা না লিখলে লাল)। */
    private const COPIED_CSS = [
        'dynamic-look.css' => 'dynamic',
        'fiori-look.css' => 'tiles',
        // ⭐ Apple Liquid Glass আর Google Material 3 — নকল রূপ (মালিক, ২–৩ ডিসেম্বর ২০২৬: "Apple/Google-এর নিয়মে 100%"); প্রতিটা নিয়ম নিজের রূপে বাঁধা
        'glass-look.css' => 'glass',
        'material-look.css' => 'material',
    ];

    /** ⓘ ABOS-এর নিজের রূপের ফাইল — এগুলো ③ ছবির পাহারায় */
    // ⓘ navy-look.css — "ABOS" (navy) রূপের নিজের ফাইল, নেক্সাসের CRM-এর ধাঁচে (মালিক, ৬ ডিসেম্বর ২০২৬, "এইভাবেই করো")
    private const OWN_CSS = ['abos-look.css', 'blue-look.css', 'navy-look.css', 'counter-look.css'];

    public function test_the_three_abos_looks_are_exactly_as_the_owner_has_them(): void
    {
        /** @var array<string, array{registry: array<string, mixed>, tokens: array<string, mixed>}> $frozen */
        $frozen = json_decode((string) File::get(base_path('tests/Fixtures/abos-own-looks.json')), true, flags: JSON_THROW_ON_ERROR);
        $all = Ui::all();
        $drift = [];

        foreach (self::OWN as $look) {
            $now = [
                'registry' => $all[$look] ?? null,
                'tokens' => require base_path("app/Core/Support/Looks/{$look}.php"),
            ];

            foreach (['registry', 'tokens'] as $part) {
                $current = $this->flat($now[$part] ?? []);

                foreach ($this->flat($frozen[$look][$part] ?? []) as $key => $was) {
                    // ⓘ array_key_exists, `??` নয় — null মানও একটা মান (imitates: null)
                    $is = array_key_exists($key, $current) ? $current[$key] : '(নেই)';
                    if ($is !== $was) {
                        $drift[] = "{$look} · {$part} · {$key}: আগে ".var_export($was, true).' → এখন '.var_export($is, true);
                    }
                }
                foreach (array_diff_key($this->flat($now[$part] ?? []), $this->flat($frozen[$look][$part] ?? [])) as $key => $is) {
                    $drift[] = "{$look} · {$part} · {$key}: নতুন ঘর ".var_export($is, true);
                }
            }
        }

        $this->assertSame([], $drift, "⛔ ABOS-এর নিজের রূপে হাত পড়েছে (মালিক, ৩০ নভেম্বর ২০২৬: \"যাতে কোনো কিছুতেই হাত না পড়ে\"):\n"
            .implode("\n", $drift)."\nমালিকের ok ছাড়া বদলানো যাবে না; ok থাকলে tests/Fixtures/abos-own-looks.json একই commit-এ, কারণসহ।");
    }

    public function test_every_copied_look_rule_stays_inside_its_own_look(): void
    {
        $leaks = [];

        foreach (self::COPIED_CSS as $file => $look) {
            $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) File::get(resource_path('css/'.$file)));

            foreach ($this->selectorsOf($css) as $selector) {
                if (! str_starts_with($selector, ":root[data-ui='{$look}']")) {
                    $leaks[] = "{$file} ({$look}): {$selector}";
                }
            }
        }

        $this->assertSame([], $leaks, "⛔ নকল রূপের CSS নিয়ম নিজের রূপের বাইরে — ABOS-এর তিন রূপেও লাগবে:\n".implode("\n", $leaks));
    }

    public function test_every_look_stylesheet_is_known_as_own_or_copied(): void
    {
        $unknown = [];

        foreach (File::files(resource_path('css')) as $file) {
            $name = $file->getFilename();
            if (str_ends_with($name, '-look.css') && ! isset(self::COPIED_CSS[$name]) && ! in_array($name, self::OWN_CSS, true)) {
                $unknown[] = $name;
            }
        }

        $this->assertSame([], $unknown, "⛔ নতুন রূপের CSS ফাইল — নকল হলে COPIED_CSS-এ রূপের চাবিসহ লিখুন, তাহলে ② পাহারা ওটাকেও মাপবে:\n".implode("\n", $unknown));
    }

    /**
     * প্রতিটা নিয়মের বাছাইকারী, একটা একটা করে — `@media`/`@supports`-এর ভিতরেরগুলোও; `@keyframes`/`@font-face` বাদ (ওরা নিয়ম নয়)।
     *
     * @return list<string>
     */
    private function selectorsOf(string $css): array
    {
        $out = [];
        $depth = 0;
        $prelude = '';
        $skipUntil = null;
        $len = strlen($css);

        for ($i = 0; $i < $len; $i++) {
            $c = $css[$i];

            if ($c === '{') {
                $head = trim($prelude);
                $prelude = '';
                $depth++;

                if ($skipUntil !== null) {
                    continue;
                }
                if (str_starts_with($head, '@')) {
                    // ⓘ @media/@supports/@container/@layer-এর ভিতরে নিয়ম থাকে; বাকি @-গুলো (keyframes, font-face, property) পুরোটা বাদ
                    if (preg_match('/^@(media|supports|container|layer)\b/', $head) !== 1) {
                        $skipUntil = $depth - 1;
                    }

                    continue;
                }
                foreach ($this->topLevelSplit($head) as $one) {
                    $out[] = $one;
                }

                continue;
            }

            if ($c === '}') {
                $depth--;
                $prelude = '';
                if ($skipUntil !== null && $depth === $skipUntil) {
                    $skipUntil = null;
                }

                continue;
            }

            if ($c === ';') {
                $prelude = '';

                continue;
            }

            $prelude .= $c;
        }

        return $out;
    }

    /** @return list<string> বন্ধনীর বাইরের কমায় ভাগ — `:is(a, b)`-এর ভিতরের কমা নয় */
    private function topLevelSplit(string $list): array
    {
        $parts = [];
        $paren = 0;
        $bracket = 0;
        $cur = '';

        foreach (str_split($list) as $c) {
            $paren += $c === '(' ? 1 : ($c === ')' ? -1 : 0);
            $bracket += $c === '[' ? 1 : ($c === ']' ? -1 : 0);
            if ($c === ',' && $paren === 0 && $bracket === 0) {
                $parts[] = trim($cur);
                $cur = '';

                continue;
            }
            $cur .= $c;
        }
        $parts[] = trim($cur);

        return array_values(array_filter($parts, fn (string $p): bool => $p !== ''));
    }

    /**
     * @param  array<mixed>  $a
     * @return array<string, mixed>
     */
    private function flat(array $a, string $prefix = ''): array
    {
        $out = [];
        foreach ($a as $k => $v) {
            $key = $prefix === '' ? (string) $k : $prefix.'.'.$k;
            if (is_array($v)) {
                $out += $this->flat($v, $key);
            } else {
                $out[$key] = $v;
            }
        }

        return $out;
    }
}
