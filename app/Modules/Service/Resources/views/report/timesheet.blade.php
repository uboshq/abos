{{-- ⭐ সার্ভিসের ফাঁক 106 — টেকনিশিয়ানের টাইমশিট, শুধু পড়া ([[TimesheetController]], [[Timesheet]]) --}}
@php
    use App\Modules\Service\Http\Controllers\TimesheetController;
    use App\Modules\Service\Support\ServiceRowMenu;
    use Illuminate\Support\Carbon;

    $dayColumns = [['key' => 'technician', 'label' => __('service::field.technician'), 'width' => '13rem']];
    foreach ($sheet['days'] as $d) {
        $dayColumns[] = ['key' => 'd_'.$d, 'label' => Carbon::parse($d)->translatedFormat('D d/m'), 'width' => '6rem', 'align' => 'end',
            'render' => fn ($r) => TimesheetController::hours($r['days'][$d] ?? 0)];
    }
    $dayColumns[] = ['key' => 'hours', 'label' => __('service::field.ts_hours'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($r) => TimesheetController::hours($r['total'])];
    $dayColumns[] = ['key' => 'jobs', 'label' => __('service::field.rep_jobs'), 'width' => '5rem', 'align' => 'end', 'render' => fn ($r) => (string) $r['jobs']];
    $dayTotals = [];
    foreach ($sheet['totals'] as $d => $m) {
        $dayTotals['d_'.$d] = TimesheetController::hours($m);
    }
    $dayTotals['hours'] = TimesheetController::hours(array_sum($sheet['totals']));

    $weekColumns = [['key' => 'technician', 'label' => __('service::field.technician'), 'width' => '13rem']];
    foreach ($sheet['weeks'] as $wk) {
        $weekColumns[] = ['key' => 'w_'.$wk, 'label' => Carbon::parse($wk)->format('d/m'), 'width' => '5rem', 'align' => 'end',
            'render' => fn ($r) => TimesheetController::hours($r['weeks'][$wk] ?? 0)];
    }
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::day('week', __('service::field.ts_week'), $sheet['from']->toDateString())]);
    $techMenu = fn ($r) => ServiceRowMenu::render(ServiceRowMenu::build((string) $r['technician'], isset($r['total']) ? TimesheetController::hours($r['total']) : '', null, (string) $r['technician']));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.ts_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.ts_title')" :subtitle="__('service::field.ts_week_of', ['from' => $sheet['from']->format('d/m/Y')])" />

    <div class="mb-4 flex flex-wrap items-end gap-4">
        <a data-timesheet-export class="text-sm text-(--color-link) hover:underline" href="{{ route('service.report.timesheet.export', ['week' => $sheet['from']->toDateString()]) }}">{{ __('service::field.ts_export') }}</a>
        {{-- ⭐ ফাঁক 117 — মাসের বেতন-পাতা (CSV) --}}
        <form method="GET" action="{{ route('service.report.paysheet.export') }}" class="flex flex-wrap items-end gap-2" data-paysheet>
            <div class="w-44"><x-ui.field name="month" type="month" :label="__('service::field.paysheet_month')" :value="$sheet['from']->format('Y-m')" :max="today()->format('Y-m')" /></div>
            <x-ui.button type="submit" tone="secondary">{{ __('service::field.paysheet_export') }}</x-ui.button>
        </form>
    </div>

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-timesheet class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::field.ts_title')" :count="(string) $sheet['rows']->count()" :columns="$dayColumns" />
        </form>
        <x-ui.table :row-menu="$techMenu" :empty="__('service::message.no_rows')" :rows="$sheet['rows']" :compact="\App\Core\Support\Ui::compact()" :columns="$dayColumns"
                    :row-attributes="fn ($r) => ['data-ts-row' => true]"
                    :totals="$sheet['rows']->isEmpty() ? [] : $dayTotals" :totals-label="__('service::field.ts_total')" />
    </div>

    <div data-boxed data-timesheet-weeks class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::field.ts_weeks')" :count="(string) $sheet['weekly']->count()" :columns="$weekColumns" />
        <x-ui.table :row-menu="$techMenu" :empty="__('service::message.no_rows')" :rows="$sheet['weekly']" :compact="\App\Core\Support\Ui::compact()" :columns="$weekColumns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
