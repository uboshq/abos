{{--
    ⭐ রেস্টুরেন্টের পেমেন্ট — দিনের বিল, এসেছে, বাকি, পথ আর ওয়েটার ধরে (মালিক, ১৭ ডিসেম্বর ২০২৬; [[PaymentController]])।
    ⓘ কেবল পড়া — টাকা নেওয়া কাউন্টারে। Alpine নেই — CSP-নিরাপদ।
--}}
@php($field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal')
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2))
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.payments') }}</x-slot:title>

    <div class="space-y-4" data-rest-payments>
        @include('restaurant::partials.no-branch')
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 data-page-title class="text-xl font-semibold">{{ __('restaurant::menu.payments') }}</h1>
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::payments.lead') }}</p>
            </div>
            <form method="GET" class="flex items-end gap-2">
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('restaurant::payments.day') }}
                    <input type="date" name="date" value="{{ $day->toDateString() }}" class="{{ $field }}">
                </label>
                <x-ui.button type="submit">{{ __('restaurant::payments.show') }}</x-ui.button>
            </form>
        </div>

        <section class="grid gap-3 sm:grid-cols-3" data-payments-summary>
            <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::payments.billed') }}</p>
                <p class="text-2xl font-bold tabular-nums" data-sum-billed>{{ $money($sum['billed']) }}</p>
            </div>
            <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::payments.paid') }}</p>
                <p class="text-2xl font-bold tabular-nums" data-sum-paid>{{ $money($sum['paid']) }}</p>
            </div>
            <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::payments.waiting') }}</p>
                <p class="text-2xl font-bold tabular-nums" data-sum-waiting>{{ $sum['waiting'] }}</p>
            </div>
        </section>

        <div class="grid gap-3 sm:grid-cols-2">
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-payments-by-way>
                <h2 class="mb-2 font-semibold">{{ __('restaurant::payments.by_way') }}</h2>
                @forelse ($sum['by_way'] as $way => $amount)
                    <p class="flex justify-between text-sm"><span>{{ \Illuminate\Support\Str::headline($way) }}</span><span class="tabular-nums">{{ $money($amount) }}</span></p>
                @empty
                    <p class="text-sm text-(--color-ink-muted)">—</p>
                @endforelse
            </section>
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-payments-by-waiter>
                <h2 class="mb-2 font-semibold">{{ __('restaurant::payments.by_waiter') }}</h2>
                @forelse ($sum['by_waiter'] as $waiter => $amount)
                    <p class="flex justify-between text-sm"><span>{{ $waiter }}</span><span class="tabular-nums">{{ $money($amount) }}</span></p>
                @empty
                    <p class="text-sm text-(--color-ink-muted)">—</p>
                @endforelse
            </section>
        </div>

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-payments-list>
            <div class="overflow-x-auto">
                <table class="ui-list w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th>{{ __('restaurant::payments.order') }}</th>
                            <th>{{ __('restaurant::payments.table') }}</th>
                            <th>{{ __('restaurant::payments.bill') }}</th>
                            <th class="text-right">{{ __('restaurant::payments.total') }}</th>
                            <th class="text-right">{{ __('restaurant::payments.received') }}</th>
                            <th class="text-right">{{ __('restaurant::payments.due') }}</th>
                            <th>{{ __('restaurant::payments.receipts') }}</th>
                            <th>{{ __('restaurant::payments.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $r)
                            <tr data-payment-row="{{ $r['order']->order_no }}">
                                <td><a class="underline" href="{{ route('restaurant.order.show', $r['order']->id) }}">{{ $r['order']->order_no }}</a></td>
                                <td>{{ $r['order']->table?->code ?? __('restaurant::orders.kind_'.$r['order']->kind) }}</td>
                                <td class="tabular-nums">{{ $r['order']->invoice?->document_no }}</td>
                                <td class="text-right tabular-nums">{{ $money($r['total']) }}</td>
                                <td class="text-right tabular-nums">{{ $money($r['paid']) }}</td>
                                <td class="text-right tabular-nums">{{ $money($r['due']) }}</td>
                                <td class="text-xs">@foreach ($r['receipts'] as $v){{ $v->document_no }} · {{ \Illuminate\Support\Str::headline((string) ($v->instrument ?: 'cash')) }} · {{ $money($v->amount) }}<br>@endforeach</td>
                                <td><x-ui.badge :tone="$r['order']->status === 'paid' ? 'success' : 'pending'">{{ __('restaurant::orders.status_'.$r['order']->status) }}</x-ui.badge></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="p-3 text-center text-(--color-ink-muted)">{{ __('restaurant::payments.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
