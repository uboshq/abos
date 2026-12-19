{{-- ⭐ দিন বন্ধের পাতায় আজকের টাকা ফেরত — কে, কত, মালিক নিজে না অনুমতি নিয়ে (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬; [[CounterRefunds::onDay()]]) --}}
@if ($refundsToday->isNotEmpty())
    <section data-boxed data-day-refunds class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" aria-labelledby="z-refunds-h">
        <h2 id="z-refunds-h" class="mb-2 font-semibold">{{ __('sales::refund.day_title') }}</h2>
        <ul class="grid gap-1 text-sm">
            @foreach ($refundsToday as $row)
                <li class="flex flex-wrap gap-x-3">
                    <span>{{ $row->asker?->name }}</span>
                    <span class="tabular-nums">৳{{ \App\Core\Support\Money::format((string) $row->amount) }}</span>
                    <span>{{ $row->customer?->nameWithPoint() }}</span>
                    <span class="text-(--color-ink-muted)">{{ __('sales::refund.status_'.$row->status) }}@if ($row->approval) · {{ __('sales::refund.approval_'.$row->approval) }}@endif @if ($row->approver) · {{ $row->approver->name }}@endif</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-2 text-sm tabular-nums" data-day-refunds-total>{{ __('sales::refund.day_total', ['amount' => \App\Core\Support\Money::format((string) $refundsToday->where('status', \App\Modules\Sales\Models\CounterRefund::PAID)->reduce(fn (string $s, $r) => bcadd($s, (string) $r->amount, 4), '0'))]) }}</p>
    </section>
@endif
