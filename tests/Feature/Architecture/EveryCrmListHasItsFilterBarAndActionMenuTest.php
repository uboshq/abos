<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Owner order 19 Dec 2026 (twice): "no list has it" - every CRM list ends with the "Action" column and a row menu
 * (x-ui.table :row-menu, or :view-url when the whole row opens), and sits in the house list frame: the filter panel
 * (x-ui.filter-layout fed by [[\App\Core\ListFilter\Panel::of()]]) and the toolbar (title, count, search, sort, columns, facets).
 *
 * This guard reads the Blade text under app/Modules/Crm/Resources/views only (no database, no app):
 *   1. a raw <table> is red - lists are drawn by x-ui.table;
 *   2. an <x-ui.table ...> tag without :row-menu or :view-url is red;
 *   3. a view that draws an x-ui.table but has no x-ui.filter-layout or no x-ui.toolbar is red.
 *
 * The only way out is a named paper below, each with its reason: a printed or signed paper (or its body shared with the
 * screen copy of the same paper) is a document, not a list - it has no row actions and no filter bar on paper.
 * The exemption list only shrinks: a name whose file is gone, or which no longer draws a table, is red too.
 */
final class EveryCrmListHasItsFilterBarAndActionMenuTest extends TestCase
{
    /** view path (relative, without .blade.php) => why it is not a list */
    private const PAPERS = [
        // ⓘ CO 20 Dec 2026 (Abos3): a report counted at the moment from other records - its rows are figures, not stored
        //   records to filter; it still draws x-ui.table with a way to the record (:view-url or :row-menu)
        'today/index' => "today's work, counted now from tasks, deals and health for one person (picked above) - a worklist report, each row opens its record",
        'quality/index' => 'the data-quality worklist, scored now by DataQuality for one kind of record (the tabs above) - a report, each row opens its record',
        // ⓘ CO 20 Dec 2026 (Abos3): the lines of one record, shown on that record's own page - the record is the filter
        'event/show' => "the people signed up for this one event (export the whole list from here) - lines of one record, each opens its lead",
        'object/show' => 'the records of this one custom kind, capped on screen and exported whole (abos-64) - the kind page is the record, each row opens for editing',
        'visits/show' => "the pages this one visitor saw - lines of one record",
        'webform/show' => 'the entries sent through this one web form - lines of one record, each opens its lead',
        'revenue/show' => "this one deal's revenue instalments by month - lines of one record",
        'campaign/show' => "this one campaign's opens and clicks by group and by link - figures of one record",
        'deal_stage/stuck' => 'the deals stuck past their stage limit, counted now by StuckDeals - a report, each row opens the deal',
        'pipeline/inspect' => 'the deals that changed in a window and the speed of each stage, counted by PipelineInspection - a report, each deal row opens the deal',
        'builder/index' => "the report builder: its result is the report being built (columns and grouping chosen above, exported from here); the saved reports below carry their own row menu",
        'segment/form' => "the hand-picked members of this one segment, on the segment's own form - lines of one record, each with its row menu",
        // ⓘ CO 20 Dec 2026 (Abos3): a panel drawn inside another record's page (customer, lead, deal) - the host record is the
        //   filter and the panel's rows carry their own small forms; not a list page of its own
        'activity/table' => "one part of \"my day\" (due, coming, done today) - a day sheet whose rows carry their own done / move controls",
        'contact/deal' => "the people on one deal and their roles, set in place on the deal's page - a panel of one record",
        'contact/panel' => "the people of one customer or lead, drawn as a reporting tree on that record's page - a panel of one record",
        'deal_stage/panel' => "one deal's stage history on the deal's page - a panel of one record",
        'doc/panel' => "who opened the PDFs shared from one record, and for how long - a panel of one record",
        'email/panel' => "the one-to-one emails sent from one record, with opens and clicks - a panel of one record",
        'team/panel' => "the team on one deal or customer (who, what role, read or write) - a panel of one record",
        'timeline/panel' => "the 360-degree timeline on one customer's page (the newest 50) - a panel of one record",
        // ⓘ an input grid: its rows are inputs being typed, not records to filter or act on
        'contract/terms' => "the CRM terms of one service contract (hours and complaint limits per priority) - an input grid",
        'desk/setup' => 'the complaint desk set-up (members, skills, load, late hours) - an input grid',
        'deal_stage/rules' => 'which fields each stage needs before a deal may enter it - an input grid of ticks per stage',
        'bulk/index' => 'the records ticked for one bulk change (owner, status, stage) - a selection grid of checkboxes inside the change form',
        // ⓘ a paper shown to the customer
        'quote/public' => "the quotation the customer opens from the link to accept or decline - a paper, its lines are the quote itself",
        'revenue/index' => 'revenue by month and the deals with instalments in the window, counted by RevenueSchedules - a report, each deal row opens its schedule',
        'forecast/index' => "one month's forecast per person, counted by Forecasts, with the calls given below - a report, its rows are people",
        'forecast/products' => 'the pipeline and forecast by product for one month, counted by Forecasts::byProduct() - a report, its rows are products',
        'deal_stage/win_loss' => 'won and lost deals in a period: loss reasons and days per stage, counted on the fly - a report, its rows are reasons and stages',
        'speed/index' => 'speed to lead per person and the leads not yet touched, counted by SpeedToLead - a report, each lead row opens the lead',
        'credit/index' => "one month's won-deal credit per person, counted by DealCredits - a report, its rows are people",
        'goal/index' => "the activity-goal leaderboard for one month, counted by ActivityGoals - a report, its rows are people",
        'crosssell/index' => 'the cross-sell gaps, counted now by CrossSell from posted sales for one category (picked above) - a report, each row opens the customer',
    ];

    public function test_every_crm_list_has_its_filter_bar_and_its_action_menu(): void
    {
        $root = dirname(__DIR__, 3).'/app/Modules/Crm/Resources/views';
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

        $this->assertSame([], $red, "CRM lists without the house list frame or the row menu:\n".implode("\n", $red));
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
