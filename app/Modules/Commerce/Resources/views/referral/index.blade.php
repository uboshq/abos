{{-- ⭐ D5ছ (25 Dec 2026) — রেফারাল: কে কাকে আনলেন, প্রথম অর্ডার, পুরস্কার ([[ReferralController::index()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::referral.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        <form method="GET" action="{{ route('commerce.referral.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.select name="status" :label="__('commerce::referral.status_label')" placeholder="—" :selected="$filters['status'] ?? null"
                         :options="collect(['pending', 'rewarded', 'void'])->mapWithKeys(fn ($s) => [$s => __('commerce::referral.status.'.$s)])->all()" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.show') }}</x-ui.button>
        </form>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::referral.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::referral.referrer') }}</th>
                            <th scope="col">{{ __('commerce::referral.new_buyer') }}</th>
                            <th scope="col">{{ __('commerce::referral.first_order') }}</th>
                            <th scope="col">{{ __('commerce::referral.status_label') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::referral.amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r)
                            <tr>
                                <td>{{ $r->referrer?->name() }}</td>
                                <td>{{ $r->customer?->nameWithPoint() }}<br><span class="text-xs text-(--color-ink-muted)">{{ $r->created_at?->format('d M Y') }}</span></td>
                                <td>
                                    @if ($r->order)
                                        <a href="{{ route('commerce.order.show', $r->order) }}" class="underline">{{ $r->order->salesOrder?->document_no ?? '#'.$r->order->id }}</a>
                                    @endif
                                </td>
                                <td>{{ __('commerce::referral.status.'.$r->status) }}@if ($r->reason) · {{ __('commerce::referral.reason.'.$r->reason) }}@endif</td>
                                <td class="text-end tabular-nums">{{ $r->amount !== null ? \App\Core\Support\Money::format($r->amount, 2) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $rows->links() }}
                <x-ui.list-totals :rows="$rows" />
            @endif
        </section>
    </div>
</x-layouts.app>
