{{-- ⭐ বিউটির রিপোর্ট সেন্টারের টেবিল — ভাগের পাতার (`accounts::report.show`) `$statementTable` দরজা দিয়ে; বাকি সব (ছাঁকনি, টুলবার,
     সূচি, ইমেইল, ছাপা) ভাগের পাতারই। ⓘ ডেমো অডিট (CO, ২০ ডিসেম্বর ২০২৬): কাঁচা টেবিলের জায়গায় x-ui.table, সারিতে ⋮।
     ⓘ ঘরের লেখা ভাগের ঘর-অংশ থেকেই ([[accounts::report.partials.cell]]) — টাকা, তারিখ, চাপলে-উৎস আগের মতো। --}}
@php
    $tableColumns = collect($columns)->map(fn ($column) => [
        'key' => $column->key,
        'label' => __($column->label),
        'numeric' => isset($numKeys[$column->key]),
        'width' => $column->width,
        'total' => $column->total ? 'shown' : null,
        'render' => fn ($row) => view('accounts::report.partials.cell', ['column' => $column, 'row' => $row, 'filters' => $filters]),
    ])->values()->all();
    $shown = fn (array $totals) => collect($columns)->filter(fn ($c) => $c->total && isset($totals[$c->key]))
        ->mapWithKeys(fn ($c) => [$c->key => \App\Core\Engines\Report\ReportResult::number($totals[$c->key], $c).($c->type === \App\Core\Engines\Report\ReportColumn::PERCENT ? '%' : '')])->all();
    $menu = fn ($row) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::reportCenterRow((array) $row, $columns, $filters)]);
@endphp
@if ($result->isSplitByBranch())
    @foreach ($result->sections as $section)
        <section data-report-section="{{ $section->branchId ?? $loop->index }}">
            <h2 class="bg-(--color-surface-hover) px-4 py-2 text-sm font-semibold">{{ $section->branchName }}</h2>
            <x-ui.table :rows="$section->rows" :columns="$tableColumns" :compact="\App\Core\Support\Ui::compact()" :grand="$shown($section->totals)"
                        :grand-label="$section->totalLabel ?? __('core.report.branch_total').' — '.$section->branchName"
                        :row-attributes="fn ($r) => ['data-report-row' => '']" :row-menu="$menu" />
            @if ($section->rowCount > count($section->rows))
                <p class="px-4 py-1 text-sm text-(--color-ink-muted)">{{ __('core.report.more_in_branch', ['count' => $section->rowCount - count($section->rows)]) }}</p>
            @endif
        </section>
    @endforeach
    <x-ui.list-totals :rows="$result->totalRows" :totals="collect($shown($result->totals))->map(fn ($v, $k) => ['label' => __(collect($columns)->firstWhere('key', $k)?->label ?? $k), 'value' => $v])->values()->all()" />
@else
    @php
        $page = new \Illuminate\Pagination\LengthAwarePaginator($result->rows, $result->totalRows, max(1, $result->perPage), $result->page,
            ['path' => request()->url(), 'query' => request()->query()]);
    @endphp
    <x-ui.table :rows="$result->rows" :columns="$tableColumns" :compact="\App\Core\Support\Ui::compact()" :grand="$shown($result->totals)"
                :grand-label="__('core.print.total')"
                :row-attributes="fn ($r) => ['data-report-row' => '']" :row-menu="$menu" />
    <x-ui.list-totals :rows="$page" />
    <x-ui.pager :rows="$page" />
@endif
