<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Owner order 19 Dec 2026 (twice): "no list has it" - every Beauty list ends with the "Action" column and a row menu
 * (x-ui.table :row-menu, or :view-url when the whole row opens), and sits in the house list frame: the filter panel
 * (x-ui.filter-layout fed by [[\App\Core\ListFilter\Panel::of()]]) and the toolbar (title, count, search, sort, columns, facets).
 *
 * This guard reads the Blade text under app/Modules/Beauty/Resources/views only (no database, no app):
 *   1. a raw <table> is red - lists are drawn by x-ui.table;
 *   2. an <x-ui.table ...> tag without :row-menu or :view-url is red;
 *   3. a view that draws an x-ui.table but has no x-ui.filter-layout or no x-ui.toolbar is red.
 *
 * The only way out is a named paper below, each with its reason: a printed or signed paper (or its body shared with the
 * screen copy of the same paper) is a document, not a list - it has no row actions and no filter bar on paper.
 * The exemption list only shrinks: a name whose file is gone, or which no longer draws a table, is red too.
 */
final class EveryBeautyListHasItsFilterBarAndActionMenuTest extends TestCase
{
    /** view path (relative, without .blade.php) => why it is not a list */
    private const PAPERS = [
        'commission/print' => 'the commission statement on paper, with both signatures - a printed document',
        'foh/quote/create' => 'the form that writes one quotation: its rows are the installment inputs being typed (due day, amount), not records to filter or act on',
        'foh/quote/_paper' => 'the quotation body - the same paper on screen and in print, its lines are the quote itself',
        'foh/today/print' => 'the day sheet on paper for the desk - a printed document',
        'franchise/royalty-print' => 'the monthly royalty statement on paper, with both signatures - a printed document',
        'journey/show' => 'one booking\'s day route for the guest (time, room, who) - read or printed for that one guest, its lines are steps of one record, not a list to filter',
        'franchise/partials/redemption-rows' => 'the lines of the redemption statement, shared by its screen copy and its printed paper',
        'report/center-table' => 'the table body of the shared report page (accounts::report.show, $statementTable) - the page around it carries the filter panel, the toolbar, schedule and email; the rows keep their ⋮',
        'print/receipt' => 'the guest receipt (roll, A5, A4) - a printed document',
        // ⓘ CO 20 Dec 2026 (Abos3): a plan's rows live inside the one plan being edited or shown - the record itself, not a list
        'plans/package/show' => "the plan's own lines, shown inside one record (what this one package holds, with its total value)",
        'plans/membership/show' => "the plan's own lines, shown inside one record (the free sessions this one membership gives)",
    ];

    public function test_every_beauty_list_has_its_filter_bar_and_its_action_menu(): void
    {
        $root = dirname(__DIR__, 3).'/app/Modules/Beauty/Resources/views';
        $this->assertDirectoryExists($root);

        $red = [];
        $seen = [];
        $framed = $this->framedByTheirPages($root);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = str_replace('\\', '/', (string) $file);

            if (! str_ends_with($path, '.blade.php')) {
                continue;
            }

            $name = substr($path, strlen($root) + 1, -strlen('.blade.php'));
            $text = (string) file_get_contents($path);
            // Blade comments say nothing about the page
            $text = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $text);
            $raw = preg_match('/<table\b/i', $text) === 1;
            $tags = $this->tableTags($text);

            if (array_key_exists($name, self::PAPERS)) {
                $seen[$name] = $raw || $tags !== [];

                continue;
            }

            if ($raw) {
                $red[] = $name.': a raw <table> - draw the list with x-ui.table (with :row-menu) inside x-ui.filter-layout';
            }

            foreach ($tags as $tag) {
                if (preg_match('/\s:(row-menu|view-url)\s*=/', $tag) !== 1) {
                    $red[] = $name.': x-ui.table without :row-menu (or :view-url) - no "Action" column';
                }
            }

            // ⓘ বড় পাতার ভেতরের টুকরো (@include) — ফ্রেম সেই পাতার; প্রতিটা পাতাই ফ্রেমে থাকলে তবেই, ⋮ তবু টুকরোর নিজের
            if ($tags !== [] && ! in_array($name, $framed, true)) {
                if (! str_contains($text, '<x-ui.filter-layout')) {
                    $red[] = $name.': x-ui.table without x-ui.filter-layout (the filter panel, Panel::of)';
                }

                if (! str_contains($text, '<x-ui.toolbar')) {
                    $red[] = $name.': x-ui.table without x-ui.toolbar (title, count, search, sort, columns)';
                }
            }
        }

        foreach (self::PAPERS as $name => $why) {
            if (($seen[$name] ?? false) !== true) {
                $red[] = $name.': named as a paper but gone or drawing no table any more - take it off the PAPERS list';
            }
        }

        $this->assertSame([], $red, "Beauty lists without the house list frame or the row menu:\n".implode("\n", $red));
    }

    /**
     * ⭐ যে টুকরোগুলো কেবল ফ্রেমওয়ালা পাতায় বসে — প্রতিটা `@include('beauty::…')`-কারী পাতায় x-ui.filter-layout আর x-ui.toolbar দুটোই;
     *   একটাও না থাকলে (বা কেউ না বসালে) টুকরোটা নিজেই একটা পাতা, তখন নিজের ফ্রেম লাগে। ⓘ ছাড়ের তালিকা নয়: ফ্রেম সত্যিই আছে, পাতায়।
     *
     * @return list<string>
     */
    private function framedByTheirPages(string $root): array
    {
        $texts = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', (string) $file);
            if (str_ends_with($path, '.blade.php')) {
                $texts[substr($path, strlen($root) + 1, -strlen('.blade.php'))] = (string) preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($path));
            }
        }
        $includers = [];
        foreach ($texts as $page => $text) {
            preg_match_all("/@include(?:If|When)?\(\s*'beauty::([a-z0-9_.\-]+)'/i", $text, $m);
            foreach ($m[1] as $piece) {
                $includers[str_replace('.', '/', $piece)][] = $page;
            }
        }
        $out = [];
        foreach ($includers as $piece => $pages) {
            $ok = array_filter($pages, fn (string $p): bool => str_contains($texts[$p] ?? '', '<x-ui.filter-layout') && str_contains($texts[$p] ?? '', '<x-ui.toolbar'));
            if (count($ok) === count($pages)) {
                $out[] = $piece;
            }
        }

        return $out;
    }

    /**
     * Every <x-ui.table ...> opening tag, whole: it ends at the first '>' outside a double-quoted attribute value, so the
     * '=>' and '->' inside :row-menu="fn ($r) => ..." do not cut it short.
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
                // another component that only starts with the same letters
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
