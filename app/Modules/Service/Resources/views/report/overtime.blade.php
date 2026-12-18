{{-- ⭐ সার্ভিসের ফাঁক ২৮৩ — বাড়তি সময় ([[OpsReports::overtime()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.overtime') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.overtime')" :subtitle="__('service::field.overtime_hint', ['h' => intdiv($ot['limit'], 60)])" />

    <form method="GET" class="print-hide mb-4 flex flex-wrap items-end gap-2">
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">{{ __('service::field.from') }}</span><x-ui.date name="from" :value="$from->toDateString()" /></label>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">{{ __('service::field.to') }}</span><x-ui.date name="to" :value="$to->toDateString()" /></label>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        <x-ui.button tone="secondary" icon="download" :href="route('service.report.overtime_csv', ['from' => $from->toDateString(), 'to' => $to->toDateString()])" data-overtime-csv>{{ __('service::field.export_csv') }}</x-ui.button>
    </form>

    <section data-boxed data-overtime-techs class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <table class="ui-grid w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.technician') }}</th><th class="text-end">{{ __('service::field.overtime_days') }}</th><th class="text-end">{{ __('service::field.overtime_minutes') }}</th></tr></thead>
            <tbody>
                @forelse ($ot['techs'] as $t)
                    <tr class="border-t border-(--color-border)"><td>{{ $t['technician'] }}</td><td class="text-end tabular-nums">{{ $t['days'] }}</td><td class="text-end tabular-nums">{{ $t['over'] }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold"><td colspan="2">{{ __('service::field.kpi_travel_total') }}</td><td class="text-end tabular-nums" data-overtime-total>{{ $ot['over'] }}</td></tr></tfoot>
        </table>
    </section>

    {{-- ⭐ ফাঁক ৩১৯ — সপ্তাহের সীমা ছাড়ানো --}}
    @if ($ot['weeks']->isNotEmpty())
        <section data-boxed data-overtime-weeks class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('service::field.overtime_weeks', ['h' => intdiv($ot['week_limit'], 60)]) }}</h2>
            <table class="ui-grid w-full">
                <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.overtime_week_of') }}</th><th class="text-start">{{ __('service::field.technician') }}</th><th class="text-end">{{ __('service::field.overtime_worked') }}</th><th class="text-end">{{ __('service::field.overtime_minutes') }}</th></tr></thead>
                <tbody>
                    @foreach ($ot['weeks'] as $w)
                        <tr class="border-t border-(--color-border)" data-overtime-week><td>{{ \Illuminate\Support\Carbon::parse($w['week'])->format('d/m/Y') }}</td><td>{{ $w['technician'] }}</td><td class="text-end tabular-nums">{{ $w['minutes'] }}</td><td class="text-end tabular-nums">{{ $w['over'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <section data-boxed data-overtime-days class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.day_sheet_date') }}</th><th class="text-start">{{ __('service::field.technician') }}</th><th class="text-end">{{ __('service::field.overtime_worked') }}</th><th class="text-end">{{ __('service::field.overtime_minutes') }}</th></tr></thead>
            <tbody>
                @forelse ($ot['rows'] as $r)
                    <tr class="border-t border-(--color-border)" data-overtime-row>
                        <td>{{ \Illuminate\Support\Carbon::parse($r['day'])->format('d/m/Y') }}</td>
                        <td>{{ $r['technician'] }}</td>
                        <td class="text-end tabular-nums">{{ $r['minutes'] }}</td>
                        <td class="text-end tabular-nums">{{ $r['over'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$ot['rows']" />
    </section>
</x-layouts.app>
