{{-- ⭐ প্ল্যাটফর্ম › কুপন (১৫ ডিসেম্বর ২০২৬, ধাপ C) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.coupon.title') }}</x-slot:title>
    @include('platform._nav')
    <h1 data-page-title class="mb-1 text-xl font-semibold">{{ __('platform.coupon.title') }}</h1>
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ __('platform.coupon.note') }}</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="{{ $card }} lg:col-span-2" data-platform-coupons>
            @if ($coupons->isEmpty())<p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>@else
            <table class="ui-grid w-full"><thead><tr><th class="{{ $th }}">{{ __('platform.coupon.code') }}</th><th class="{{ $th }}">{{ __('platform.discount.value') }}</th><th class="{{ $th }}">{{ __('platform.coupon.months') }}</th><th class="{{ $th }}">{{ __('platform.coupon.uses') }}</th><th class="{{ $th }}">{{ __('platform.coupon.expires') }}</th><th class="{{ $th }}"></th></tr></thead><tbody>
            @foreach ($coupons as $c)
                <tr @class(['opacity-60' => ! $c->usable()])><td class="{{ $td }} font-mono font-semibold">{{ $c->code }}@if ($c->note)<span class="block font-sans text-xs font-normal text-(--color-ink-muted)">{{ $c->note }}</span>@endif</td>
                    <td class="{{ $td }}">{{ $c->kind === 'percent' ? rtrim(rtrim((string) $c->value, '0'), '.').'%' : '৳'.$c->value }}</td><td class="{{ $td }} tabular-nums">{{ $c->months }}</td><td class="{{ $td }} tabular-nums">{{ $c->used }} / {{ $c->max_uses ?? '∞' }}</td>
                    <td class="{{ $td }}">{{ $c->expires_on?->translatedFormat('j M Y') ?? '—' }}</td>
                    <td class="{{ $td }}">@can('platform.plans')<form method="POST" action="{{ route('platform.coupons.toggle', $c) }}">@csrf<x-ui.button tone="secondary" type="submit">{{ $c->is_active ? __('platform.coupon.stop') : __('platform.coupon.start') }}</x-ui.button></form>@endcan</td></tr>
            @endforeach
            </tbody></table>@endif
        </section>
        @can('platform.plans')
        <section class="{{ $card }}">
            <h2 class="mb-2 font-semibold">{{ __('platform.coupon.new') }}</h2>
            <form method="POST" action="{{ route('platform.coupons.store') }}" class="space-y-2">@csrf
                <label class="block text-sm">{{ __('platform.coupon.code') }}<input name="code" required maxlength="32" placeholder="EID25" class="{{ $field }} font-mono uppercase"></label>
                <div class="grid grid-cols-2 gap-2">
                    <label class="text-sm">{{ __('platform.discount.kind') }}<select name="kind" class="{{ $field }}"><option value="percent">{{ __('platform.discount.percent') }}</option><option value="amount">{{ __('platform.discount.amount') }}</option></select></label>
                    <label class="text-sm">{{ __('platform.discount.value') }}<input name="value" required inputmode="decimal" class="{{ $field }} text-right"></label>
                    <label class="text-sm">{{ __('platform.coupon.months') }}<input name="months" type="number" min="1" max="36" required value="1" class="{{ $field }}"></label>
                    <label class="text-sm">{{ __('platform.coupon.max_uses') }}<input name="max_uses" type="number" min="1" class="{{ $field }}"></label>
                </div>
                <label class="block text-sm">{{ __('platform.coupon.expires') }}<input type="date" name="expires_on" class="{{ $field }}"></label>
                <label class="block text-sm">{{ __('platform.coupon.note_label') }}<input name="note" maxlength="191" class="{{ $field }}"></label>
                <x-ui.button type="submit">{{ __('platform.coupon.create') }}</x-ui.button>
            </form>
        </section>
        @endcan
    </div>
    @include('platform._audit', ['actions' => ['coupon']])
</x-layouts.app>
