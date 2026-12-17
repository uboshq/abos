{{-- ⭐ সার্ভিসের ফাঁক ৮৯ — কাউন্টারের দিনশেষ, শুধু পড়া ([[DayEndController]], [[DayEnd]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.eod_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.eod_title')" :subtitle="$eod['day']->format('d/m/Y')" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="day" type="date" :label="__('service::field.eod_day')" :value="$eod['day']->toDateString()" :max="today()->toDateString()" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    <section data-boxed data-day-end class="grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4">
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.eod_received') }}</div><div class="text-lg font-semibold tabular-nums" data-received>{{ $eod['received'] }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.eod_delivered') }}</div><div class="text-lg font-semibold tabular-nums" data-delivered>{{ $eod['delivered'] }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.eod_total') }}</div><div class="text-lg font-semibold tabular-nums" data-total>৳{{ \App\Core\Support\Money::format($eod['total']) }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.eod_receipts') }}</div><div class="text-lg font-semibold tabular-nums">{{ $eod['receipts'] }}</div></div>
    </section>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 font-semibold">{{ __('service::field.eod_by_method') }}</h2>
            @if ($eod['methods'] === [])
                <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.eod_none') }}</p>
            @else
                <ul class="divide-y divide-(--color-border) text-sm">
                    @foreach ($eod['methods'] as $m)
                        <li class="flex items-center justify-between gap-2 py-1.5" data-method="{{ $m['code'] }}">
                            <span>{{ $m['name'] }} <span class="text-xs text-(--color-ink-muted)">({{ $m['count'] }})</span></span>
                            <span class="tabular-nums">৳{{ \App\Core\Support\Money::format($m['amount']) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 font-semibold">{{ __('service::field.eod_by_technician') }}</h2>
            @if ($eod['technicians'] === [])
                <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.eod_none') }}</p>
            @else
                <ul class="divide-y divide-(--color-border) text-sm">
                    @foreach ($eod['technicians'] as $t)
                        <li class="flex items-center justify-between gap-2 py-1.5">
                            <span>{{ $t['name'] }} <span class="text-xs text-(--color-ink-muted)">({{ $t['jobs'] }} {{ __('service::field.eod_jobs') }})</span></span>
                            <span class="tabular-nums">৳{{ \App\Core\Support\Money::format($t['amount']) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('service::field.eod_note') }}</p>
</x-layouts.app>
