{{-- ⭐ সার্ভিসের ফাঁক ৩১৪ — এলাকা ধরে কাজ ([[OpsReports::jobsByArea()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.jobs_by_area') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.jobs_by_area')" :subtitle="$from->format('d/m/Y').' – '.$to->format('d/m/Y')" />

    <form method="GET" class="print-hide mb-4 flex flex-wrap items-end gap-2">
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">{{ __('service::field.from') }}</span><x-ui.date name="from" :value="$from->toDateString()" /></label>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">{{ __('service::field.to') }}</span><x-ui.date name="to" :value="$to->toDateString()" /></label>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    <section data-boxed data-jobs-by-area class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <table class="ui-grid w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.equipment_area') }}</th><th class="text-end">{{ __('service::field.kpi_t_jobs') }}</th><th class="text-end">{{ __('service::field.area_active') }}</th><th class="text-end">{{ __('service::field.jobs_open') }}</th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr class="border-t border-(--color-border)" data-area-jobs>
                        <td>{{ $r['area'] !== '' ? $r['area'] : '—' }}</td>
                        <td class="text-end tabular-nums">{{ $r['jobs'] }}</td>
                        <td class="text-end tabular-nums">{{ $r['machines'] }}</td>
                        <td class="text-end tabular-nums">{{ $r['open'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold"><td>{{ __('service::field.kpi_travel_total') }}</td><td class="text-end tabular-nums">{{ $rows->sum('jobs') }}</td><td class="text-end tabular-nums">{{ $rows->sum('machines') }}</td><td class="text-end tabular-nums">{{ $rows->sum('open') }}</td></tr></tfoot>
        </table>
        <x-ui.list-totals :rows="$rows" />
    </section>
</x-layouts.app>
