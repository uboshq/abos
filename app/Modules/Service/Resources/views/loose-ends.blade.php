{{-- ⭐ সার্ভিসের ফাঁক ২১০–২১২ — টাকা আর মাল যেখানে আটকে ([[LooseEndsController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.loose_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.loose_title')" :subtitle="__('service::field.loose_hint')" />

    {{-- ২১০ --}}
    <section data-boxed data-loose-unclaimed class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.loose_unclaimed') }}</h2>
        @if ($unclaimed->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::doc.job') }}</th>
                    <th class="text-start">{{ __('service::field.device') }}</th>
                    <th class="text-start">{{ __('service::field.loose_parts_on') }}</th>
                    <th class="text-end">{{ __('service::field.loose_parts_cost') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($unclaimed as $j)
                        <tr class="border-t border-(--color-border)" data-unclaimed-row="{{ $j->id }}">
                            <td><a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $j->id]) }}">{{ $j->document_no }}</a></td>
                            <td>{{ $j->deviceName() }}</td>
                            <td>{{ $j->parts_issued_at?->format('d/m/Y') }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $j->parts_issue_cost) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="3">{{ __('service::field.loose_rows', ['n' => $unclaimed->count()]) }}</td>
                    <td class="text-end tabular-nums" data-unclaimed-total>{{ \App\Core\Support\Money::format((string) $unclaimed->reduce(fn (string $s, $j) => bcadd($s, (string) $j->parts_issue_cost, 4), '0')) }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ২১১ --}}
    <section data-boxed data-loose-storage class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.loose_storage') }}</h2>
        @if ($storage->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::doc.job') }}</th>
                    <th class="text-start">{{ __('service::field.customer_name') }}</th>
                    <th class="text-end">{{ __('service::field.loose_storage_days') }}</th>
                    <th class="text-end">{{ __('service::field.loose_storage_amount') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($storage as $r)
                        <tr class="border-t border-(--color-border)" data-storage-row="{{ $r['job']->id }}">
                            <td><a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $r['job']->id]) }}">{{ $r['job']->document_no }}</a></td>
                            <td>{{ $r['job']->customer_name }} · {{ $r['job']->customer_phone }}</td>
                            <td class="text-end tabular-nums">{{ $r['days'] }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $r['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="3">{{ __('service::field.loose_rows', ['n' => $storage->count()]) }}</td>
                    <td class="text-end tabular-nums" data-storage-total>{{ \App\Core\Support\Money::format((string) $storage->reduce(fn (string $s, array $r) => bcadd($s, (string) $r['amount'], 4), '0')) }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ২১২ --}}
    <section data-boxed data-loose-orders class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.loose_orders') }}</h2>
        @if ($orders->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::doc.job') }}</th>
                    <th class="text-start">{{ __('service::field.loose_order_paper') }}</th>
                    <th class="text-start">{{ __('service::field.loose_order_where') }}</th>
                    <th class="text-end">{{ __('service::field.loose_order_days') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($orders as $j)
                        @php($paper = $papers[$j->special_order_id] ?? null)
                        @php($where = $j->special_order_arrived_at !== null ? 'arrived' : ($paper?->purchase_order_id !== null ? 'ordered' : 'asked'))
                        <tr class="border-t border-(--color-border)" data-order-row="{{ $j->id }}" data-order-state="{{ $where }}">
                            <td><a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $j->id]) }}">{{ $j->document_no }}</a></td>
                            <td>@if ($paper)<a class="text-(--color-link) hover:underline" href="{{ route('purchase.requisition.show', ['requisition' => $paper->id]) }}">{{ $paper->document_no }}</a>@else — @endif</td>
                            <td><x-ui.badge :tone="$where === 'arrived' ? 'success' : ($where === 'ordered' ? 'info' : 'pending')">{{ __('service::field.loose_order_is.'.$where) }}</x-ui.badge></td>
                            <td class="text-end tabular-nums">{{ (int) ($paper?->trx_date ?? $j->stage_since ?? now())->diffInDays(now()) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="4">{{ __('service::field.loose_rows', ['n' => $orders->count()]) }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>
</x-layouts.app>
