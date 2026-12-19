{{-- ⭐ আগাম বিক্রির দায়, শাখা ধরে, বাছা দিনের শেষে — খাতার ২১৫৭ আর ২১৫১-এর সাথে পাশাপাশি ([[\App\Modules\Beauty\Reports\BeautyPrepaidReports::liability()]]).
     ⓘ ফারাক ০ মানে খাতা আর আগাম-বইয়ের হিসাব এক; অন্য কিছু হলে লাল। সারির ⋮ — সেই শাখার দিন-শেষ, মেয়াদের তালিকা। --}}
@php
    $sorts = ['branch' => __('beauty::report.branch'), 'open' => __('beauty::report.open'), 'diff_packages' => __('beauty::report.diff_packages')];
    $diff = fn (string $k) => fn ($r) => new \Illuminate\Support\HtmlString('<span data-diff="'.e(substr($k, 5)).'" class="'.(bccomp((string) $r[$k], '0', 2) === 0 ? '' : 'font-semibold text-(--color-danger)').'">'.e($money($r[$k])).'</span>');
    $columns = [['key' => 'branch', 'label' => __('beauty::report.branch'), 'width' => '12rem']];
    foreach (['package', 'membership', 'wallet', 'gift', 'open', 'ledger_packages', 'diff_packages', 'ledger_wallets', 'diff_wallets'] as $k) {
        $columns[] = ['key' => $k, 'label' => __('beauty::report.'.$k), 'numeric' => true, 'total' => 'money', 'width' => '8rem',
            'render' => str_starts_with($k, 'diff_') ? $diff($k) : fn ($r) => $money($r[$k])];
    }
@endphp
<p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::report.liability_hint') }}</p>
<x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')" report>
<div data-boxed data-report-table="liability" class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) text-sm">
    <form id="list-form" method="GET" class="contents" data-report-filter>
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-ui.toolbar :title="__('beauty::report.tab.liability')" :count="(string) count($rows)" :columns="$columns" :search="false" :sort="$sorts" :facets="$filters" :density="false" />
    </form>
    <x-ui.table :empty="__('beauty::report.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$totals"
                :row-attributes="fn ($r) => ['data-report-row' => $r['branch_id']]"
                :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::reportLiability($r, $to->toDateString())])" />
    <x-ui.list-totals :rows="count($rows)" :totals="[
        ['label' => __('beauty::report.open'), 'value' => $money($totals['open'])],
        ['label' => __('beauty::report.diff_packages'), 'value' => $money($totals['diff_packages'])],
        ['label' => __('beauty::report.diff_wallets'), 'value' => $money($totals['diff_wallets'])],
    ]" />
</div>
</x-ui.filter-layout>
