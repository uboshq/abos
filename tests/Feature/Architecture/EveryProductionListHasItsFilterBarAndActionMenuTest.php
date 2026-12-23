<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * ⭐ উৎপাদনের প্রতিটা তালিকা ঘরের ছাঁচে (প্রোডাকশন স্যুট ধাপ ২, ২২ ডিসেম্বর ২০২৬; মালিক, ১৯ ডিসেম্বর: "প্রতিটা তালিকায় অ্যাকশন + ⋮"):
 *   x-ui.table থাকলে :row-menu, x-ui.filter-layout আর x-ui.toolbar — আর কাঁচা <table> নয়। ⓘ পাতা ভাগ (pager) কেবল খাতার তালিকায় —
 *   MRP-র দুই তালিকা আজকের হিসাবের ছবি, পাতা ভাগ হয় না।
 *
 * ⓘ `print/` ফোল্ডার ছাপার কাগজ (PrintEngine আঁকে, PDF) — সেখানে কাগজের টেবিলই ঠিক; পাতার সারি-সম্পাদক আর তথ্যের ছক
 *   (BOM-এর সারি, লাগবে বনাম দেওয়া) role=table ঘরে আঁকা, তালিকা নয়।
 */
final class EveryProductionListHasItsFilterBarAndActionMenuTest extends TestCase
{
    public function test_every_production_list_has_its_filter_bar_and_its_action_menu(): void
    {
        $root = dirname(__DIR__, 3).'/app/Modules/Production/Resources/views';
        $this->assertDirectoryExists($root);

        $red = [];
        $lists = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = str_replace('\\', '/', (string) $file);

            if (! str_ends_with($path, '.blade.php')) {
                continue;
            }

            $name = substr($path, strlen($root) + 1, -strlen('.blade.php'));

            if (str_starts_with($name, 'print/')) {
                continue;
            }

            $text = (string) preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($path));

            if (preg_match('/<table\b/i', $text) === 1) {
                $red[] = $name.': a raw <table> - draw the list with x-ui.table (with :row-menu) inside x-ui.filter-layout';
            }

            $tags = $this->tableTags($text);
            $lists += count($tags);

            foreach ($tags as $tag) {
                if (preg_match('/\s:(row-menu|view-url)\s*=/', $tag) !== 1) {
                    $red[] = $name.': x-ui.table without :row-menu - no "Action" column';
                }
            }

            if ($tags !== []) {
                foreach (['<x-ui.filter-layout', '<x-ui.toolbar'] as $frame) {
                    if (! str_contains($text, $frame)) {
                        $red[] = $name.': x-ui.table without '.ltrim($frame, '<');
                    }
                }
            }
        }

        $this->assertGreaterThanOrEqual(2, $lists, '⛔ BOM আর আদেশের তালিকা পাওয়া যায়নি — পথ বদলেছে?');
        $this->assertSame([], $red, "Production lists without the house list frame or the row menu:\n".implode("\n", $red));
    }

    /**
     * Every <x-ui.table ...> opening tag, whole: it ends at the first '>' outside a double-quoted attribute value.
     *
     * @return list<string>
     */
    private function tableTags(string $text): array
    {
        $tags = [];
        $offset = 0;

        while (($start = strpos($text, '<x-ui.table', $offset)) !== false) {
            $next = $text[$start + strlen('<x-ui.table')] ?? '';

            if ($next !== '' && preg_match('/[\s\/>]/', $next) !== 1) {
                $offset = $start + 1;

                continue;
            }

            $quoted = false;
            $end = strlen($text);

            for ($i = $start; $i < strlen($text); $i++) {
                if ($text[$i] === '"') {
                    $quoted = ! $quoted;
                } elseif ($text[$i] === '>' && ! $quoted) {
                    $end = $i;

                    break;
                }
            }

            $tags[] = substr($text, $start, $end - $start + 1);
            $offset = $end;
        }

        return $tags;
    }
}
