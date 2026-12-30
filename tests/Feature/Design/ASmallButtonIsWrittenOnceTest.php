<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use App\Core\Support\SmallButtons;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ⭐ ছোট বোতাম এক জায়গায় লেখা — ৩০ ডিসেম্বর ২০২৬ (অডিট ২৭ সেপ্টেম্বর, A-01)।
 *
 * ⓘ পাতায় হাতে লেখা `<button>`-এর ঘরগুলো যদি `x-ui.button`-এর কোনো ধরনের সাথে মেলে, সেটা কম্পোনেন্টেরই বোতাম — আবার হাতে লেখা মানে
 *   একদিন একটা বদলাবে, অন্যটা নয়। ⓘ `:class` জাতীয় Alpine-বাঁধা বোতাম কম্পোনেন্টে যায় না (Blade ওটাকে PHP ভাবে), তাই বাদ।
 */
final class ASmallButtonIsWrittenOnceTest extends TestCase
{
    public function test_no_page_writes_a_small_button_by_hand(): void
    {
        $found = [];
        $read = 0;

        foreach ([resource_path('views'), app_path('Modules')] as $root) {
            foreach (File::allFiles($root) as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                $page = str_contains($path, '/views/') ? substr($path, strrpos($path, '/views/') + 7) : '';

                if (! str_ends_with($path, '.blade.php') || preg_match('#^(components/|mail|print|errors|auth/)|/print|/pdf#', $page) === 1) {
                    continue;
                }

                $source = (string) preg_replace('/\{\{--.*?--\}\}|<script\b.*?<\/script>|@php.*?@endphp/s', '', $file->getContents());
                preg_match_all('/<button\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/', $source, $buttons);

                foreach ($buttons[1] as $attributes) {
                    $read++;
                    $names = (string) preg_replace('/"[^"]*"|\'[^\']*\'/', '""', $attributes);

                    if (preg_match('/(?<![:\w-])class="([^"{]*)"/', $attributes, $class) !== 1 || preg_match('/(?<!:):[\w.-]+=/', $names) === 1) {
                        continue;
                    }

                    foreach (SmallButtons::CLASSES as $size => $tones) {
                        foreach ($tones as $tone => $classes) {
                            if (array_diff(explode(' ', $classes), preg_split('/\s+/', trim($class[1])) ?: []) === []) {
                                $found[$path.' → '.$class[1]] = "{$size}/{$tone}";
                            }
                        }
                    }
                }
            }
        }

        $this->assertGreaterThan(500, $read, '⛔ বোতামই পাওয়া যায়নি — খোঁজটা অন্ধ।');
        $this->assertSame([], $found, '⛔ হাতে লেখা ছোট বোতাম — <x-ui.button size="…"> বসান।');
    }

    public function test_the_component_draws_exactly_those_classes_and_no_page_anchor(): void
    {
        foreach (SmallButtons::CLASSES as $size => $tones) {
            foreach ($tones as $tone => $classes) {
                $html = Blade::render("<x-ui.button size=\"{$size}\" tone=\"{$tone}\" type=\"submit\" class=\"mt-2\" data-x>A</x-ui.button>");
                $this->assertStringContainsString('class="'.$classes.' mt-2"', $html);
                $this->assertStringContainsString('type="submit"', $html);
                $this->assertStringNotContainsString('data-page-primary', $html, '⛔ ছোট বোতাম পাতার প্রধান কাজ নয়।');
            }
        }
    }
}
