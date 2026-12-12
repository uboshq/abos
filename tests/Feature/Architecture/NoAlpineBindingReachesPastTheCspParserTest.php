<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Support\Facades\File;
use Tests\Support\AlpineBindings;
use Tests\TestCase;

/**
 * ⛔ লাইভ চলে `@alpinejs/csp`-এ — তার পার্সার যা পড়তে পারে না, সেই বাঁধন চুপচাপ ফেলে দেয় (ঘর থাকে, কাজ করে না)।
 * ফিচার টেস্ট জাভাস্ক্রিপ্ট চালায় না, তাই পাতা ২০০ দেয় আর সব সবুজ থাকে।
 *
 * ── ⛔ যা ধরা পড়েছে (১২ ডিসেম্বর ২০২৬) ─────────────────────────────────
 *   • ক্রয় কাউন্টারে (ট্যাব ২) `=>`, `?.`, `;`-জোড়া কাজ আর `Number(…)`/`Math.…`/`window.…` — বিলের লাইনের input নাম ছাড়া যেত;
 *   • গ্যাজেট কাউন্টারে `??` আর `;` — "দিন" ঘর ফাঁকা, বাতিলের জানালা খুলত না।
 *   আগের পাহারা প্রতি ট্যাগের কেবল প্রথম বাঁধন দেখত, আর বৈশ্বিক নাম দেখতই না।
 *
 * ⭐ এমন কিছু লাগলে কম্পোনেন্টে একটা method লিখুন; সংখ্যা/গণিত লাগলে `$num(x)`, `$abs(x)`, `$round(x)` ([[components/index.js]] magics)।
 * ⓘ PHP অংশ ({{ }}, @js(…), @json(…)), উদ্ধৃতির লেখা আর মন্তব্য বাদ দিয়ে পড়া — [[AlpineBindings::javascriptOnly()]]।
 */
final class NoAlpineBindingReachesPastTheCspParserTest extends TestCase
{
    /** কী, আর কেন পার্সার পড়ে না */
    private const KINDS = [
        '=>' => '/=>/',
        '??' => '/\?\?/',
        '?.' => '/\?\.(?!\d)/',
        ';' => '/;\s*\S/',
        // ⓘ উদ্ধৃতির বাইরে `\` — "Unexpected token: \"; ক্রয় কাউন্টারের ৯টা input-এর নাম `field(i, 'qty')\"` হয়ে বিলের লাইন জমা হত না
        //   (১৩ ডিসেম্বর ২০২৬, প্রার্থী r156n-এর vitest csp-expressions)
        '\\' => '/\\\\/',
        // ⓘ বৈশ্বিক নাম — CSP-Alpine কম্পোনেন্টের বাইরের নাম দেখে না ("Undefined variable" / "Accessing global variables is prohibited")
        'global' => '/(?<![\w.$])(?:Number|String|Math|JSON|window|document|parseInt|parseFloat|console|Object|Array|Boolean|Date|localStorage|sessionStorage|navigator|location)\s*[.(]/',
    ];

    public function test_no_alpine_binding_reaches_past_the_csp_parser(): void
    {
        $offences = [];

        foreach ($this->bladeFiles() as $path) {
            foreach ($this->offencesIn(File::get($path)) as $attribute) {
                $offences[] = $this->shortPath($path).'  →  '.$attribute;
            }
        }

        sort($offences);

        $this->assertSame([], $offences, implode("\n", array_merge(
            ['⛔ এই বাঁধনগুলো লাইভের CSP-সংস্করণের Alpine পড়তে পারে না (`=>`, `??`, `?.`, `;`-জোড়া কাজ, বা বৈশ্বিক নাম):', ''],
            $offences,
            ['', '⭐ কম্পোনেন্টে একটা method লিখে সেটা ডাকুন; সংখ্যা লাগলে $num(…), $abs(…)।'],
        )));
    }

    /** পাহারাটা নিজে অপরাধ চেনে, আর নিরীহকে অপরাধ বলে না */
    public function test_the_guard_sees_what_it_should(): void
    {
        foreach ([
            '<td x-text="piece.days ?? \'—\'"></td>' => '??',
            '<button @click="menuAt = null; remove(i)">x</button>' => ';',
            '<span :title="line?.name"></span>' => '?.',
            '<button @click="items.forEach(i => i.on = false)">x</button>' => '=>',
            '<span x-text="Number(line.qty) * 2"></span>' => 'global',
            '<span x-text="Math.round(total)"></span>' => 'global',
            '<a @click="window.open(url)">x</a>' => 'global',
            // ⛔ একই ট্যাগের দ্বিতীয় বাঁধন — আগের পাহারা এটা দেখত না
            '<input x-model="line.qty" :name="String(i)">' => 'global',
            // ⛔ মানের ভেতরে `>` থাকলেও পরের বাঁধন দেখা
            '<span x-show="qty > 0" :title="line?.name"></span>' => '?.',
            // ⛔ বাঁধনের শেষে ঝুলে থাকা `\`
            '<input type="hidden" :name="field(i, \'qty\')\\" :value="r.c.qty">' => '\\',
        ] as $html => $kind) {
            $this->assertNotSame([], $this->offencesIn($html), "⛔ পাহারা {$kind} চেনে না: {$html}");
        }

        foreach ([
            '<td x-text="pieceDays(piece)"></td>',
            '<span x-text="$num(line.qty) * 2"></span>',
            '<span x-text="row.Number"></span>',
            '<div x-data="box({ url: @js($a ?? \'\'), b: @js(trim($c ?? \'\')) })"></div>',
            '<span :title="ok ? \'a; b => c\' : \'Math.x ?? d\'"></span>',
            '<span :class="{{ $x ?? 1 }} ? \'a\' : \'b\'"></span>',
            '<x-ui.field :value="$row->name ?? \'\'" />',
            '<span :style="\'width:\' + w + \'px; height:2px\'"></span>',
            "{{-- <b x-text=\"Number(x)\"></b> --}}<span x-text=\"a\"></span>",
            "<div x-data=\"form({\n  // ⓘ Number(x) নয়; a ?? b\n  a: 1 })\"></div>",
        ] as $html) {
            $this->assertSame([], $this->offencesIn($html), "⛔ পাহারা ঠিক লেখাকেও অপরাধ বলছে: {$html}");
        }

        $this->assertGreaterThan(100, count($this->bladeFiles()), '⛔ ব্লেডই পাওয়া যায়নি — খোঁজাটা ভেঙেছে');
    }

    /** @return list<string> */
    private function offencesIn(string $body): array
    {
        $offences = [];

        foreach (AlpineBindings::in($body) as $binding) {
            if (! AlpineBindings::isJavascript($binding)) {
                continue;
            }

            $code = AlpineBindings::javascriptOnly($binding['value']);
            $kinds = array_keys(array_filter(self::KINDS, fn (string $pattern): bool => preg_match($pattern, $code) === 1));

            if ($kinds !== []) {
                $offences[] = $binding['attribute'].'="'.trim((string) strtok($binding['value'], "\n")).'"  ('.implode(' ', $kinds).')';
            }
        }

        return $offences;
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
