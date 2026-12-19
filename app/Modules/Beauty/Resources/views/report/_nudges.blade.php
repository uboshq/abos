{{-- ⭐ B4 — তাগিদের ফল: কোন ধরনে কতজনকে গেল আর কতজন ফিরলেন ([[\App\Modules\Beauty\Reports\BeautyReports::nudges()]]).
     সারির ⋮ — যাঁরা আসছেন না তাঁদের তালিকা। --}}
@php
    $sorts = ['sent' => __('beauty::report.nudge_sent'), 'came_back' => __('beauty::report.nudge_came_back'), 'rate' => __('beauty::report.nudge_rate')];
    $columns = [
        ['key' => 'kind', 'label' => __('beauty::report.nudge_kind'), 'width' => '12rem', 'render' => fn ($r) => __('beauty::retention.kind.'.$r['kind'])],
        ['key' => 'sent', 'label' => __('beauty::report.nudge_sent'), 'numeric' => true, 'total' => 'shown', 'width' => '6rem'],
        ['key' => 'no_consent', 'label' => __('beauty::report.nudge_no_consent'), 'numeric' => true, 'total' => 'shown', 'width' => '6rem'],
        ['key' => 'skipped', 'label' => __('beauty::report.nudge_skipped'), 'numeric' => true, 'total' => 'shown', 'width' => '6rem'],
        ['key' => 'guests', 'label' => __('beauty::report.nudge_guests'), 'numeric' => true, 'total' => 'shown', 'width' => '6rem'],
        ['key' => 'came_back', 'label' => __('beauty::report.nudge_came_back'), 'numeric' => true, 'total' => 'shown', 'width' => '6rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<span class="font-semibold" data-nudge-came-back>'.(int) $r['came_back'].'</span>')],
        ['key' => 'rate', 'label' => __('beauty::report.nudge_rate'), 'numeric' => true, 'total' => 'shown', 'width' => '6rem', 'render' => fn ($r) => $r['rate'].'%'],
    ];
    $grand = array_map(fn ($v) => (string) $v, $totals) + ['rate' => \App\Modules\Beauty\Reports\BeautyReports::percent($totals['came_back'], $totals['guests']).'%'];
@endphp
<p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::report.nudges_hint', ['days' => \App\Modules\Beauty\Reports\BeautyReports::NUDGE_RETURN_DAYS]) }}</p>
<x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')" report>
<div data-boxed data-report-table="nudges" class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm">
    <form id="list-form" method="GET" class="contents" data-report-filter>
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-ui.toolbar :title="__('beauty::report.tab.nudges')" :count="(string) count($rows)" :columns="$columns" :search="false" :sort="$sorts" :facets="$filters" :density="false" />
    </form>
    <x-ui.table :empty="__('beauty::report.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand"
                :row-attributes="fn ($r) => ['data-report-row' => $r['kind']]"
                :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::reportNudge($r)])" />
    <x-ui.list-totals :rows="count($rows)" :totals="collect($totals)->map(fn ($v, $k) => ['label' => __('beauty::report.nudge_'.$k), 'value' => (string) $v])->values()->all()" />
</div>
</x-ui.filter-layout>
