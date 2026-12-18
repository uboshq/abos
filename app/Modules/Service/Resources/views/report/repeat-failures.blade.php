{{-- ⭐ সার্ভিসের ফাঁক ২৯২ — বারবার বিকল হওয়া যন্ত্র ([[OpsReports::repeatFailures()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.repeat_failures') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.repeat_failures')" :subtitle="__('service::field.repeat_failures_hint', ['n' => $report['min']])" />

    <section data-boxed data-repeat-failures class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.equipment_name') }}</th><th class="text-start">{{ __('service::field.customer') }}</th><th class="text-start">{{ __('service::field.equipment_installed') }}</th><th class="text-end">{{ __('service::field.repeat_failures_jobs') }}</th></tr></thead>
            <tbody>
                @forelse ($report['rows'] as $e)
                    <tr class="border-t border-(--color-border)" data-repeat-row="{{ $e->id }}">
                        <td><a class="text-(--color-link) underline" href="{{ route('service.equipment.show', ['equipment' => $e->id]) }}">{{ $e->tagNo() }}</a> · {{ $e->name }} {{ trim($e->brand.' '.$e->model) }} {{ $e->serial_no }}</td>
                        <td>{{ $e->customer_name }} {{ $e->customer_phone }}</td>
                        <td>{{ $e->installed_on?->format('d/m/Y') ?? '—' }}</td>
                        <td class="text-end tabular-nums">{{ $e->recent_jobs }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$report['rows']" />
    </section>
</x-layouts.app>
