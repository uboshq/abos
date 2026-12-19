<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\View\Components\Ui\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Phone web (owner, 20 Dec 2026): the shared pieces every screen is built from read well at 390px.
 *
 * Claims:
 *  - a list row is a compact card: id + name as its title, the pick box beside it, the row position (SL#) gone,
 *    the first few label lines shown and the rest behind its own "more" toggle;
 *  - a column can name its own phone role;
 *  - the report engine's grid carries a label on every cell (its phone card) and on every total with a figure;
 *  - the page head folds its earlier actions behind "More" on a phone, and draws nothing extra without actions;
 *  - every phone rule sits behind a screen-only phone width, so the desktop table and paper do not change;
 *  - a long module name cannot push the bottom bar wider than the phone.
 */
final class EveryScreenFitsAPhoneTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array<string, mixed>> */
    private function columns(): array
    {
        return [
            ['key' => 'pick', 'label' => 'Pick'],
            ['key' => 'sl', 'label' => 'SL#'],
            ['key' => 'code', 'label' => 'Code'],
            ['key' => 'name', 'label' => 'Name'],
            ['key' => 'area', 'label' => 'Area'],
            ['key' => 'phone_no', 'label' => 'Mobile'],
            ['key' => 'zone', 'label' => 'Zone'],
            ['key' => 'owner', 'label' => 'Owner'],
            ['key' => 'address', 'label' => 'Address', 'wrap' => true],
            ['key' => 'due', 'label' => 'Due', 'numeric' => true],
        ];
    }

    private function cell(string $html, string $label): string
    {
        $this->assertSame(1, preg_match('/<td data-label="'.preg_quote($label, '/').'"[^>]*>/', $html, $m), "no cell for {$label}");

        return $m[0];
    }

    public function test_a_list_row_reads_as_a_compact_card_on_a_phone(): void
    {
        $row = ['pick' => 'x', 'sl' => '1', 'code' => 'CUS-0005', 'name' => 'Appel Enterprise', 'area' => 'Phulpur', 'phone_no' => '01819',
            'zone' => 'North', 'owner' => 'apple', 'address' => 'highway', 'due' => '100.00'];
        $html = Blade::render('<x-ui.table :rows="$rows" :columns="$columns" />', ['rows' => [$row], 'columns' => $this->columns()]);

        $this->assertStringContainsString('data-phone="pick"', $this->cell($html, 'Pick'));
        $this->assertStringContainsString('data-phone="skip"', $this->cell($html, 'SL#'), 'the row position is not a fact worth a card line');
        $this->assertStringContainsString('data-phone="head"', $this->cell($html, 'Code'));
        $this->assertStringContainsString('data-phone="head"', $this->cell($html, 'Name'));

        $lines = ['Area', 'Mobile', 'Zone', 'Owner', 'Address', 'Due'];
        foreach ($lines as $i => $label) {
            $cell = $this->cell($html, $label);
            $this->assertStringNotContainsString('data-phone=', $cell, "{$label} is a plain label line");
            $i < Table::PHONE_SHOWN
                ? $this->assertStringNotContainsString('data-more', $cell, "{$label} is one of the first lines, shown")
                : $this->assertStringContainsString('data-more', $cell, "{$label} folds behind the toggle");
        }

        $folded = count($lines) - Table::PHONE_SHOWN;
        $this->assertGreaterThan(0, $folded, 'the setup must fold at least one line');
        $this->assertSame(1, substr_count($html, 'data-card-more'), 'one toggle per card');
        $this->assertStringContainsString(e(trans_choice('core.table.more_fields', $folded, ['count' => $folded])), $html);
        $this->assertStringContainsString(e(__('core.table.fewer_fields')), $html);
        $this->assertMatchesRegularExpression('/<td data-card-more class="print-hide">\s*<label>\s*<input type="checkbox" class="sr-only">/', $html,
            'the toggle is a real checkbox inside its label: keyboard and screen reader work without script');
    }

    public function test_a_short_row_has_no_toggle_and_a_column_may_name_its_role(): void
    {
        $columns = [['key' => 'when', 'label' => 'When'], ['key' => 'amount', 'label' => 'Amount', 'numeric' => true, 'phone' => 'show'], ['key' => 'note', 'label' => 'Note']];
        $html = Blade::render('<x-ui.table :rows="$rows" :columns="$columns" />', ['rows' => [['when' => 'today', 'amount' => '5', 'note' => 'n']], 'columns' => $columns]);

        $this->assertStringNotContainsString('data-card-more', $html);
        $this->assertStringNotContainsString('data-more', $html);
        $this->assertStringContainsString('data-phone="show"', $this->cell($html, 'Amount'));
        $this->assertStringContainsString('data-phone="head"', $this->cell($html, 'When'), 'with no id or name column the first text column titles the card');
    }

    public function test_the_report_grid_labels_every_cell_for_its_phone_card(): void
    {
        $view = (string) file_get_contents(base_path('app/Modules/Accounts/Resources/views/report/show.blade.php'));

        $this->assertStringContainsString('<table class="ui-grid report-cards">', $view);
        $this->assertSame(2, substr_count($view, '<td data-label="{{ __($column->label) }}" @if ($loop->first) data-phone="head" @endif'),
            'both row loops (one branch, split by branch) label their cells');
        $this->assertSame(2, substr_count($view, 'data-report-total'), 'branch total and grand total rows are marked');
        $this->assertSame(2, preg_match_all('/@elseif \(\$column->total && isset\(\$(section|result)->totals\[\$column->key\]\)\) data-label=/', $view),
            'only a total with a figure carries a label, so an empty total is not an empty card line');
    }

    public function test_the_page_head_folds_its_earlier_actions_on_a_phone(): void
    {
        $with = Blade::render('<x-ui.page-header title="T"><x-slot:actions><a href="#a">A</a><a href="#b">B</a><a href="#c">C</a></x-slot:actions></x-ui.page-header>');

        $this->assertMatchesRegularExpression('/<span class="contents" data-head-slot><a href="#a">A<\/a><a href="#b">B<\/a><a href="#c">C<\/a><\/span>/', $with,
            'the actions sit in a display:contents wrapper, so on the desktop they are the same flex items as before');
        $this->assertMatchesRegularExpression('/<label class="hidden" data-head-more>\s*<input type="checkbox" class="sr-only">/', $with);

        $without = Blade::render('<x-ui.page-header title="T" />');
        $this->assertStringNotContainsString('data-head-more', $without);

        $empty = Blade::render('<x-ui.page-header title="T"><x-slot:actions> </x-slot:actions></x-ui.page-header>');
        $this->assertStringNotContainsString('data-head-slot', $empty, 'an empty slot draws no wrapper (the ABOS head script counts the children)');
    }

    public function test_every_phone_rule_stays_off_the_desktop_and_paper(): void
    {
        $app = (string) file_get_contents(base_path('resources/css/app.css'));
        $this->assertStringContainsString("@import './phone.css';", $app);

        $css = (string) file_get_contents(base_path('resources/css/phone.css'));
        $body = (string) preg_replace('#/\*.*?\*/#s', '', $css);

        // Every top-level block is a media block: screen + phone width, or the desktop/print hiding of the toggle.
        $depth = 0;
        $tops = [];
        $start = 0;
        foreach (str_split($body) as $i => $ch) {
            if ($ch === '{') {
                if ($depth === 0) {
                    $tops[] = trim(substr($body, $start, $i - $start));
                }
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                if ($depth === 0) {
                    $start = $i + 1;
                }
            }
        }

        $this->assertNotEmpty($tops);
        foreach ($tops as $prelude) {
            $phone = preg_match('/^@media screen and \(max-width: (\d+(?:\.\d+)?)px\)$/', $prelude, $w) === 1 && (float) $w[1] < 768;
            $this->assertTrue($phone || $prelude === '@media (min-width: 768px), print',
                "phone.css has a rule outside a screen-only phone width: {$prelude}");
        }

        $this->assertMatchesRegularExpression('/@media \(min-width: 768px\), print \{\s*\.ui-list td\[data-card-more\] \{\s*display: none;/', $body,
            'the card toggle is not a desktop column and not on paper');
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b|rgb\(/', $body, 'colours come from tokens');
    }

    public function test_a_long_module_name_cannot_widen_the_bottom_bar(): void
    {
        $app = (string) file_get_contents(base_path('resources/css/app.css'));

        $this->assertMatchesRegularExpression('/\.bottom-nav-item \{[^}]*flex: 1 1 0%;[^}]*min-width: 0;/s', $app,
            '"System & Administration" pushed "More" off a 390px screen');
    }
}
