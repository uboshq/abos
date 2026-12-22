<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use Illuminate\Support\Facades\File;
use Illuminate\View\Compilers\BladeCompiler;
use Tests\TestCase;

/**
 * ⛔ কোনো টেমপ্লেটে উদ্ধৃতির ভিতরে Blade-নির্দেশের নাম ('@context', "@if" …) নয় — Blade `{!! !!}`-এর ভিতরেও নির্দেশ ধরে PHP বানায়।
 *
 * ⓘ কারণ (rt22b, ২২ ডিসেম্বর ২০২৬): দোকানের JSON-LD-এ `'@context' => 'https://schema.org'` Laravel 12-এর @context নির্দেশ হয়ে
 *   `context()->has(…)` হয়ে গিয়েছিল — দোকানের প্রতিটা পাতার সার্চের তথ্য ভাঙা ছিল। ঠিক লেখা: `'@'.'context'`, বা Blade-এর `@@`।
 *   CO চেয়েছেন পাহারা, যাতে আর কোনো টেমপ্লেটে এমন না বসে।
 * ⓘ বাদ: `@verbatim…@endverbatim`, `@php…@endphp` আর `{{-- --}}` — ওখানে Blade নির্দেশ ধরে না; `@@নাম` Blade নিজেই ছেড়ে দেয়।
 */
final class NoTemplateQuotesABladeDirectiveNameTest extends TestCase
{
    public function test_no_template_puts_a_blade_directive_name_inside_quotes(): void
    {
        $compiler = app('blade.compiler');
        $this->assertInstanceOf(BladeCompiler::class, $compiler);

        $names = array_keys($compiler->getCustomDirectives());
        // ⓘ নির্দেশের কম্পাইলার বেশিরভাগ protected — তাই প্রতিফলন দিয়ে সব পদ্ধতি
        foreach ((new \ReflectionClass($compiler))->getMethods() as $method) {
            if (preg_match('/^compile([A-Z]\w*)$/', $method->getName(), $m) === 1) {
                $names[] = lcfirst($m[1]);
            }
        }
        $names = array_values(array_unique(array_filter($names, fn (string $n): bool => preg_match('/^\w+$/', $n) === 1)));
        $this->assertContains('context', $names, '⛔ নির্দেশের তালিকা পড়া যায়নি — @context-ও নেই');

        $pattern = '/(?<!@)([\'"])@('.implode('|', array_map(fn (string $n): string => preg_quote($n, '/'), $names)).')\1/';
        $found = [];
        $files = 0;

        foreach ([resource_path('views'), app_path()] as $root) {
            foreach (File::allFiles($root) as $file) {
                if (! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $files++;
                $text = (string) file_get_contents($file->getPathname());
                // ⓘ Blade যেখানে নির্দেশ ধরে না, সেটুকু বাদ — লাইন নম্বর ঠিক রাখতে নতুন লাইনগুলো রেখে
                $text = (string) preg_replace_callback('/\{\{--.*?--\}\}|@verbatim.*?@endverbatim|@php(?!\s*\().*?@endphp/s',
                    fn (array $m): string => str_repeat("\n", substr_count($m[0], "\n")), $text);

                if (preg_match_all($pattern, $text, $hits, PREG_OFFSET_CAPTURE) > 0) {
                    foreach ($hits[0] as [$hit, $at]) {
                        $line = substr_count(substr($text, 0, $at), "\n") + 1;
                        $found[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()).':'.$line.' '.$hit;
                    }
                }
            }
        }

        $this->assertGreaterThan(100, $files, '⛔ টেমপ্লেট পড়া যায়নি');
        $this->assertSame([], $found, "⛔ উদ্ধৃতির ভিতরে Blade-নির্দেশের নাম — Blade এটাকে PHP বানাবে; '@'.'নাম' বা @@নাম লিখুন:\n".implode("\n", $found));
    }
}
