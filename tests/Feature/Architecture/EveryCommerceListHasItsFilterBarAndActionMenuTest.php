<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Owner order 19 Dec 2026 (twice): "no list has it" - every Commerce list ends with the "Action" column and a row menu
 * (x-ui.table :row-menu, or :view-url when the whole row opens), and sits in the house list frame (same rules as [[EveryBeautyListHasItsFilterBarAndActionMenuTest]]): the filter panel
 * (x-ui.filter-layout fed by [[\App\Core\ListFilter\Panel::of()]]) and the toolbar (title, count, search, sort, columns, facets).
 *
 * This guard reads the Blade text under app/Modules/Commerce/Resources/views only (no database, no app):
 *   1. a raw <table> is red - lists are drawn by x-ui.table;
 *   2. an <x-ui.table ...> tag without :row-menu or :view-url is red;
 *   3. a view that draws an x-ui.table but has no x-ui.filter-layout or no x-ui.toolbar is red.
 *
 * The only way out is a named paper below, each with its reason: a printed or signed paper (or its body shared with the
 * screen copy of the same paper) is a document, not a list - it has no row actions and no filter bar on paper.
 * The exemption list only shrinks: a name whose file is gone, or which no longer draws a table, is red too.
 */
final class EveryCommerceListHasItsFilterBarAndActionMenuTest extends TestCase
{
    /** view path (relative, without .blade.php) => why it is not a list */
    private const PAPERS = [
        // ⓘ CO 19 Dec 2026 (Abos3): these exemptions are agreed, each with its reason
        'order/show' => "one online order's own lines and totals - the record itself, not a list to filter or act on",
        'order/edit-lines' => "the form that changes one order's lines: its rows are the quantities being typed, not records",
        'order/gift-receipt' => 'the gift receipt (no prices) - a printed document',
        'order/packing-slips' => 'the packing slips for a batch of orders - a printed document',
        'order/pick-list-print' => 'the pick list on paper for the store room - a printed document',
        'flash/form' => "the form that builds one flash sale: its rows are that sale's own products and prices being typed",
        'experiment/index' => "each A/B test shows its own two variant rows (A and B) with their result - one record's outcome, not a list",
        'report/index' => 'the online-shop report dashboard: small summary tables of group totals (today, by shop, top products), not records',
        'storefront/account' => "the shopper's own account page on the public shop - not a staff list; no filter panel or row actions for a buyer",
        'storefront/compare' => 'the side-by-side product compare table on the public shop - for buyers, not a staff list',
        'storefront/pay' => "the buyer's payment page on the public shop: the order being paid, not a staff list",
    ];

    public function test_every_commerce_list_has_its_filter_bar_and_its_action_menu(): void
    {
        $root = dirname(__DIR__, 3).'/app/Modules/Commerce/Resources/views';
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

        $this->assertSame([], $red, "Commerce lists without the house list frame or the row menu:\n".implode("\n", $red));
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
