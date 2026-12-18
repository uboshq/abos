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

    {{-- ২১৩ --}}
    <section data-boxed data-loose-stuck class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.loose_stuck') }}</h2>
        @if ($stuck->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::doc.job') }}</th>
                    <th class="text-start">{{ __('service::field.status') }}</th>
                    <th class="text-end">{{ __('service::field.loose_stuck_lines') }}</th>
                    <th class="text-end">{{ __('service::field.qty') }}</th>
                    <th></th>
                </tr></thead>
                <tbody>
                    @foreach ($stuck as $r)
                        <tr class="border-t border-(--color-border)" data-stuck-row="{{ $r['job']->id }}">
                            <td><a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $r['job']->id]) }}">{{ $r['job']->document_no }}</a></td>
                            <td>{{ __('service::field.state_is.'.$r['job']->status) }}</td>
                            <td class="text-end tabular-nums">{{ $r['lines'] }}</td>
                            <td class="text-end tabular-nums">{{ rtrim(rtrim($r['qty'], '0'), '.') }}</td>
                            <td class="text-end">
                                @can('update', $r['job'])
                                    <form method="POST" action="{{ route('service.loose_ends.release', ['job' => $r['job']->id]) }}" data-stuck-release>
                                        @csrf
                                        <button type="submit" class="text-xs font-medium text-(--color-link) hover:underline">{{ __('service::field.loose_stuck_release') }}</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="5">{{ __('service::field.loose_rows', ['n' => $stuck->count()]) }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ২১৪ --}}
    <section data-boxed data-loose-loaners class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.loose_loaners') }}</h2>
        @if ($loaners->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::doc.job') }}</th>
                    <th class="text-start">{{ __('service::field.loose_loaner') }}</th>
                    <th class="text-end">{{ __('service::field.loose_order_days') }}</th>
                    <th class="text-end">{{ __('service::field.books_match_deposit') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($loaners as $i)
                        <tr class="border-t border-(--color-border)" data-loaner-out="{{ $i->id }}">
                            <td>@if ($i->job)<a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $i->job->id]) }}">{{ $i->job->document_no }}</a> · {{ $i->job->customer_phone }}@endif</td>
                            <td>{{ $i->loaner?->name }}</td>
                            <td class="text-end tabular-nums">{{ (int) $i->issued_at?->diffInDays(now()) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $i->deposit_amount) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="3">{{ __('service::field.loose_rows', ['n' => $loaners->count()]) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $loaners->reduce(fn (string $s, $i) => bcadd($s, (string) $i->deposit_amount, 4), '0')) }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>
</x-layouts.app>
