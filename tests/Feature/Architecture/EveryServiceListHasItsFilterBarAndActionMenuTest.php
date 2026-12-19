<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Owner order 19 Dec 2026 (twice): "no list has it" - every Service list ends with the "Action" column and a row menu
 * (x-ui.table :row-menu, or :view-url when the whole row opens), and sits in the house list frame (same rules as [[EveryBeautyListHasItsFilterBarAndActionMenuTest]]): the filter panel
 * (x-ui.filter-layout fed by [[\App\Core\ListFilter\Panel::of()]]) and the toolbar (title, count, search, sort, columns, facets).
 *
 * This guard reads the Blade text under app/Modules/Service/Resources/views only (no database, no app):
 *   1. a raw <table> is red - lists are drawn by x-ui.table;
 *   2. an <x-ui.table ...> tag without :row-menu or :view-url is red;
 *   3. a view that draws an x-ui.table but has no x-ui.filter-layout or no x-ui.toolbar is red.
 *
 * The only way out is a named paper below, each with its reason: a printed or signed paper (or its body shared with the
 * screen copy of the same paper) is a document, not a list - it has no row actions and no filter bar on paper.
 * The exemption list only shrinks: a name whose file is gone, or which no longer draws a table, is red too.
 */
final class EveryServiceListHasItsFilterBarAndActionMenuTest extends TestCase
{
    /** view path (relative, without .blade.php) => why it is not a list */
    private const PAPERS = [
        // ⓘ CO 19 Dec 2026 (Abos3): these exemptions are agreed, each with its reason
        'print/ber' => 'the beyond-economic-repair letter for the customer - a printed document',
        'print/estimate' => 'the repair estimate on paper - a printed document',
        'print/history' => "one device's repair history on paper - a printed document",
        'print/quote' => 'the repair quotation on paper - a printed document',
        'print/report' => 'the repair report handed over with the device - a printed document',
        'print/slip' => 'the job slip given at intake - a printed document',
        'print/warranty' => 'the repair warranty card - a printed document',
        'print/wipe' => 'the data-wipe certificate - a printed document',
        'estimate/show' => "one estimate's own lines and total - the record itself, not a list to filter or act on",
        'job/form' => 'the intake form: its grid is the damage-zone checkboxes being ticked (zone x mark), not records',
        'field/day-sheet' => "the technician's day sheet, printed for the van - a printed document",
        'field/board' => 'the visit calendar: technicians down, hours or days across - a calendar grid, each visit opens from its cell',
        'price/public' => 'the open price page for customers, without login - a guest has no row actions and no filter panel',
        'report/index' => 'the service report dashboard: small summary tables whose rows are group totals (by technician, brand, week), not records',
        'report/insights' => 'the insights dashboard: summary tables of group totals and rates, not records to filter or act on',
        'report/kpi' => 'the KPI dashboard: summary tables of measures by technician and period, not records',
        'price/import' => 'the preview of an uploaded file before it is saved: its rows are lines of the file, not records yet',
    ];

    public function test_every_service_list_has_its_filter_bar_and_its_action_menu(): void
    {
        $root = dirname(__DIR__, 3).'/app/Modules/Service/Resources/views';
        $this->assertDirectoryExists($root);

        $red = [];
        $seen = [];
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

            if ($tags !== []) {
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

        $this->assertSame([], $red, "Service lists without the house list frame or the row menu:\n".implode("\n", $red));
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
