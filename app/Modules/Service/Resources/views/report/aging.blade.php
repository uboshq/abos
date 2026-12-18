{{-- ⭐ সার্ভিসের ফাঁক ২৪৬ — খোলা কাজের বয়স ([[OpsReports::aging()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.aging') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.aging')" :subtitle="__('service::field.aging_hint', ['n' => $aging['total']])" />

    <section data-boxed data-aging class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="ui-grid w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.status') }}</th>
                @foreach (array_keys(\App\Modules\Service\Services\OpsReports::BUCKETS) as $b)<th class="text-end">{{ __('service::field.aging_is.'.$b) }}</th>@endforeach
                <th class="text-end">{{ __('service::field.kpi_travel_total') }}</th></tr></thead>
            <tbody>
                @foreach ($aging['grid'] as $state => $row)
                    <tr class="border-t border-(--color-border)" data-aging-row="{{ $state }}"><td>{{ __('service::field.state_is.'.$state) }}</td>
                        @foreach ($row as $b => $n)<td class="text-end tabular-nums">@if ($n > 0)<a class="text-(--color-link) underline" href="{{ route('service.job.index', ['state' => $state]) }}">{{ $n }}</a>@else 0 @endif</td>@endforeach
                        <td class="text-end tabular-nums font-semibold">{{ array_sum($row) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold"><td>{{ __('service::field.kpi_travel_total') }}</td>
                @foreach ($aging['cols'] as $b => $n)<td class="text-end tabular-nums" data-aging-col="{{ $b }}">{{ $n }}</td>@endforeach
                <td class="text-end tabular-nums" data-aging-total>{{ $aging['total'] }}</td></tr></tfoot>
        </table>
    </section>

    <section data-boxed data-aging-oldest class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.aging_oldest') }}</h2>
        <table class="ui-list w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.kpi_variance_job') }}</th><th class="text-start">{{ __('service::field.customer') }}</th><th class="text-start">{{ __('service::field.model') }}</th><th class="text-start">{{ __('service::field.status') }}</th><th class="text-end">{{ __('service::field.aging_days') }}</th></tr></thead>
            <tbody>
                @forelse ($aging['oldest'] as $j)
                    <tr class="border-t border-(--color-border)"><td><a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $j->id]) }}">{{ $j->document_no }}</a></td><td>{{ $j->customer_name }}</td><td>{{ trim($j->brand.' '.$j->model) }}</td><td>{{ __('service::field.state_is.'.$j->status) }}</td><td class="text-end tabular-nums">{{ (int) $j->received_at->copy()->startOfDay()->diffInDays(today()) }}</td></tr>
                @empty
                    <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$aging['oldest']" />
    </section>
</x-layouts.app>
