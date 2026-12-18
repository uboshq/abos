{{-- ⭐ সার্ভিসের ফাঁক ৩৩২ — বিপদের খাতা ([[OpsReports::hazards()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.hazards') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.hazards')" :subtitle="$from->format('d/m/Y').' – '.$to->format('d/m/Y')" />

    <form method="GET" class="print-hide mb-4 flex flex-wrap items-end gap-2">
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">{{ __('service::field.from') }}</span><x-ui.date name="from" :value="$from->toDateString()" /></label>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">{{ __('service::field.to') }}</span><x-ui.date name="to" :value="$to->toDateString()" /></label>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    <section data-boxed data-hazards class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.arrived_at') }}</th><th class="text-start">{{ __('service::field.kpi_variance_job') }}</th><th class="text-start">{{ __('service::field.customer') }}</th><th class="text-start">{{ __('service::field.address') }}</th><th class="text-start">{{ __('service::field.technician') }}</th><th class="text-start">{{ __('service::field.visit_hazard_note') }}</th></tr></thead>
            <tbody>
                @forelse ($rows as $v)
                    <tr class="border-t border-(--color-border)" data-hazard="{{ $v->id }}">
                        <td>{{ $v->arrived_at?->format('d/m/Y H:i') }}</td>
                        <td><a class="text-(--color-link) underline" href="{{ route('service.field.show', ['visit' => $v->id]) }}">{{ $v->job?->document_no ?? '—' }}</a></td>
                        <td>{{ $v->job?->customer_name }}</td>
                        <td>{{ $v->address }}</td>
                        <td>{{ $v->technician?->name() ?? '—' }}</td>
                        <td><x-ui.badge tone="danger">{{ $v->hazard_note }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$rows" />
    </section>
</x-layouts.app>
