{{-- ⭐ সার্ভিসের ফাঁক ২০২ — কাজ শেষ, বিল হয়নি ([[UnbilledController]]) --}}
@php
    use App\Modules\Service\Models\JobCard;
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.unbilled_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.unbilled_title')" :subtitle="__('service::field.unbilled_hint')" />

    <section data-boxed data-unbilled class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($jobs->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.unbilled_empty') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::doc.job') }}</th>
                    <th class="text-start">{{ __('service::field.device') }}</th>
                    <th class="text-start">{{ __('service::field.customer_name') }}</th>
                    <th class="text-start">{{ __('service::field.status') }}</th>
                    <th class="text-end">{{ __('service::field.unbilled_days') }}</th>
                    <th class="text-end">{{ __('service::field.unbilled_amount') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($jobs as $j)
                        <tr class="border-t border-(--color-border)" data-unbilled-row="{{ $j->id }}">
                            <td><a class="font-medium text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $j->id]) }}">{{ $j->document_no }}</a></td>
                            <td>{{ $j->deviceName() }}</td>
                            <td>{{ $j->customer_name }}</td>
                            <td><x-ui.badge :tone="$j->status === JobCard::DELIVERED ? 'danger' : ($j->status === JobCard::READY ? 'pending' : 'info')">{{ __('service::field.state_is.'.$j->status) }}</x-ui.badge></td>
                            <td class="text-end tabular-nums">{{ (int) ($j->stage_since ?? $j->received_at)?->diffInDays(now()) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($amounts[$j->id] ?? '0') }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="5">{{ __('service::field.unbilled_page_total', ['n' => $jobs->count(), 'all' => $jobs->total()]) }}</td>
                    <td class="text-end tabular-nums" data-unbilled-total>{{ \App\Core\Support\Money::format($pageTotal) }}</td>
                </tr></tfoot>
            </table>
            <x-ui.list-totals :rows="$jobs" />
            <div class="mt-3"><x-ui.pager :rows="$jobs" /></div>
        @endif
    </section>
</x-layouts.app>
