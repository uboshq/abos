{{-- ⭐ D7 (29 Dec 2026) — রাইডারের পাওনা আর হাতে থাকা COD ([[QuickCommerce::paySheet()]]); টাকা হিসাবের পেমেন্ট ভাউচারে --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::quick.pay_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <section data-boxed aria-labelledby="pay-h" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="pay-h" class="text-base font-semibold">{{ __('commerce::quick.pay_title') }}</h2>
            <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('commerce::quick.pay_note') }}</p>
            @if ($rows === [])
                <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('commerce::quick.none') }}</p>
            @else
                <table class="ui-grid mt-2">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::quick.rider') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::quick.drops') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::quick.due') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::quick.cash_held') }}</th>
                            <th scope="col"><span class="sr-only">{{ __('commerce::quick.settle') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php($rider = $riders->get($row->rider_id))
                            <tr>
                                <td>{{ $rider?->name }}<br><span class="text-xs text-(--color-ink-muted)">{{ $rider?->phone }}</span></td>
                                <td class="text-right tabular-nums">{{ $row->drops }}</td>
                                <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($row->pay, 2) }}</td>
                                <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($row->cash, 2) }}</td>
                                <td>
                                    @if ($rider)
                                        <form method="POST" action="{{ route('commerce.quick.settle', $rider) }}" class="flex flex-wrap items-end gap-2">
                                            @csrf
                                            <input type="text" name="ref" maxlength="60" required aria-label="{{ __('commerce::quick.ref') }}" placeholder="{{ __('commerce::quick.ref') }}"
                                                   class="w-40 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">
                                            <x-ui.button type="submit" tone="primary">{{ __('commerce::quick.settle') }}</x-ui.button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section data-boxed aria-labelledby="recent-h" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 id="recent-h" class="text-base font-semibold">{{ __('commerce::quick.recent') }}</h2>
            @if ($recent->isEmpty())
                <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('commerce::quick.none') }}</p>
            @else
                <table class="ui-list mt-2">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::quick.settled_at') }}</th>
                            <th scope="col">{{ __('commerce::quick.rider') }}</th>
                            <th scope="col">{{ __('commerce::quick.order') }}</th>
                            <th scope="col">{{ __('commerce::quick.ref') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::quick.due') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recent as $run)
                            <tr>
                                <td class="tabular-nums">{{ $run->settled_at?->format('d M Y H:i') }}</td>
                                <td>{{ $run->rider?->name }}</td>
                                <td>{{ $run->order?->salesOrder?->document_no }}</td>
                                <td>{{ $run->settled_ref }}</td>
                                <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($run->pay, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-layouts.app>
