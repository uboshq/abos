{{-- ⭐ সার্ভিসের ফাঁক ১০৬ — টেকনিশিয়ানের টাইমশিট, শুধু পড়া ([[TimesheetController]], [[Timesheet]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.ts_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.ts_title')" :subtitle="__('service::field.ts_week_of', ['from' => $sheet['from']->format('d/m/Y')])" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="week" type="date" :label="__('service::field.ts_week')" :value="$sheet['from']->toDateString()" :max="today()->toDateString()" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        <a data-timesheet-export class="text-sm text-(--color-link) hover:underline" href="{{ route('service.report.timesheet.export', ['week' => $sheet['from']->toDateString()]) }}">{{ __('service::field.ts_export') }}</a>
    </form>

    {{-- ⭐ ফাঁক ১১৭ — মাসের বেতন-পাতা (CSV) --}}
    <form method="GET" action="{{ route('service.report.paysheet.export') }}" class="mb-4 flex flex-wrap items-end gap-2" data-paysheet>
        <div class="w-44"><x-ui.field name="month" type="month" :label="__('service::field.paysheet_month')" :value="$sheet['from']->format('Y-m')" :max="today()->format('Y-m')" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.paysheet_export') }}</x-ui.button>
    </form>

    <section data-boxed data-timesheet class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-(--color-ink-muted)">
                    <th class="px-2 py-1.5 text-start">{{ __('service::field.technician') }}</th>
                    @foreach ($sheet['days'] as $d)
                        <th class="px-2 py-1.5 text-end">{{ \Illuminate\Support\Carbon::parse($d)->translatedFormat('D d/m') }}</th>
                    @endforeach
                    <th class="px-2 py-1.5 text-end">{{ __('service::field.ts_hours') }}</th>
                    <th class="px-2 py-1.5 text-end">{{ __('service::field.rep_jobs') }}</th>
                </tr>
            </thead>
            <tbody>
            @forelse ($sheet['rows'] as $r)
                <tr class="border-t border-(--color-border)" data-ts-row>
                    <td class="px-2 py-1.5">{{ $r['technician'] }}</td>
                    @foreach ($r['days'] as $m)
                        <td class="px-2 py-1.5 text-end tabular-nums {{ $m === 0 ? 'text-(--color-ink-muted)' : '' }}">{{ \App\Modules\Service\Http\Controllers\TimesheetController::hours($m) }}</td>
                    @endforeach
                    <td class="px-2 py-1.5 text-end font-semibold tabular-nums">{{ \App\Modules\Service\Http\Controllers\TimesheetController::hours($r['total']) }}</td>
                    <td class="px-2 py-1.5 text-end tabular-nums">{{ $r['jobs'] }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="px-2 py-1.5 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
            @endforelse
            </tbody>
            @if ($sheet['rows']->isNotEmpty())
                <tfoot>
                    <tr class="border-t border-(--color-border) font-semibold">
                        <td class="px-2 py-1.5">{{ __('service::field.ts_total') }}</td>
                        @foreach ($sheet['totals'] as $m)
                            <td class="px-2 py-1.5 text-end tabular-nums">{{ \App\Modules\Service\Http\Controllers\TimesheetController::hours($m) }}</td>
                        @endforeach
                        <td class="px-2 py-1.5 text-end tabular-nums">{{ \App\Modules\Service\Http\Controllers\TimesheetController::hours(array_sum($sheet['totals'])) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </section>

    <section data-boxed data-timesheet-weeks class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.ts_weeks') }}</h2>
        <table class="w-full text-sm">
            <thead>
                <tr class="text-(--color-ink-muted)">
                    <th class="px-2 py-1.5 text-start">{{ __('service::field.technician') }}</th>
                    @foreach ($sheet['weeks'] as $w)
                        <th class="px-2 py-1.5 text-end">{{ \Illuminate\Support\Carbon::parse($w)->format('d/m') }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
            @forelse ($sheet['weekly'] as $r)
                <tr class="border-t border-(--color-border)">
                    <td class="px-2 py-1.5">{{ $r['technician'] }}</td>
                    @foreach ($r['weeks'] as $m)
                        <td class="px-2 py-1.5 text-end tabular-nums">{{ \App\Modules\Service\Http\Controllers\TimesheetController::hours($m) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="9" class="px-2 py-1.5 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
</x-layouts.app>
