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
    @php
        $money = fn ($c) => $c->kind === 'percent' ? rtrim(rtrim((string) $c->value, '0'), '.').'%' : '৳'.number_format((float) $c->value, 2);
        $couponColumns = [
            ['key' => 'code', 'label' => __('platform.coupon.code'), 'width' => '12rem', 'render' => fn ($c) => new \Illuminate\Support\HtmlString('<span class="font-mono font-semibold">'.e($c->code).'</span>'.($c->note ? '<span class="block text-xs text-(--color-ink-muted)">'.e($c->note).'</span>' : ''))],
            ['key' => 'value', 'label' => __('platform.discount.value'), 'numeric' => true, 'width' => '8rem', 'render' => $money],
            ['key' => 'months', 'label' => __('platform.coupon.months'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($c) => $c->months],
            ['key' => 'uses', 'label' => __('platform.coupon.uses'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($c) => $c->used.' / '.($c->max_uses ?? '∞')],
            ['key' => 'expires', 'label' => __('platform.coupon.expires'), 'width' => '9rem', 'render' => fn ($c) => $c->expires_on?->translatedFormat('j M Y') ?? '—'],
            ['key' => 'state', 'label' => __('platform.coupon.state'), 'width' => '7rem', 'render' => fn ($c) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$t">{{ $l }}</x-ui.badge>', ['t' => $c->usable() ? 'success' : 'draft', 'l' => $c->is_active ? __('platform.coupon.start') : __('platform.coupon.stop')]))],
        ];
        $canPlans = auth()->user()->can('platform.plans');
    @endphp
    @if ($canPlans)
        @component('platform._new-panel', ['id' => 'new-coupon', 'title' => __('platform.coupon.new'), 'open' => $errors->any()])
            <form method="POST" action="{{ route('platform.coupons.store') }}" class="grid gap-3 sm:grid-cols-3 xl:grid-cols-7 items-end">@csrf
                <label class="block text-sm">{{ __('platform.coupon.code') }}<input name="code" required maxlength="32" placeholder="EID25" class="{{ $field }} font-mono uppercase"></label>
                
                    <label class="text-sm">{{ __('platform.discount.kind') }}<select name="kind" class="{{ $field }}"><option value="percent">{{ __('platform.discount.percent') }}</option><option value="amount">{{ __('platform.discount.amount') }}</option></select></label>
                    <label class="text-sm">{{ __('platform.discount.value') }}<input name="value" required inputmode="decimal" class="{{ $field }} text-right"></label>
                    <label class="text-sm">{{ __('platform.coupon.months') }}<input name="months" type="number" min="1" max="36" required value="1" class="{{ $field }}"></label>
                    <label class="text-sm">{{ __('platform.coupon.max_uses') }}<input name="max_uses" type="number" min="1" class="{{ $field }}"></label>
                
                <label class="block text-sm">{{ __('platform.coupon.expires') }}<input type="date" name="expires_on" class="{{ $field }}"></label>
                <label class="block text-sm">{{ __('platform.coupon.note_label') }}<input name="note" maxlength="191" class="{{ $field }}"></label>
                <x-ui.button type="submit">{{ __('platform.coupon.create') }}</x-ui.button>
            </form>
        @endcomponent
    @endif
    @include('platform._listpage', ['barTitle' => __('platform.coupon.title'), 'columns' => $couponColumns, 'rows' => $coupons, 'sortKeys' => ['newest', 'oldest', 'code', 'amount_high'],
        'new' => $canPlans ? [__('platform.coupon.new'), '#new-coupon'] : null,
        'rowMenu' => $canPlans ? fn ($c) => view('platform._row-post', ['items' => [[$c->is_active ? __('platform.coupon.stop') : __('platform.coupon.start'), route('platform.coupons.toggle', $c), 'refresh']]]) : null])
    @include('platform._audit', ['actions' => ['coupon']])
</x-layouts.app>
