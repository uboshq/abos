{{-- ⭐ আনার আগে দেখা — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা পর্দা ২ ওকে): কী বসবে, দামের পছন্দ, তারপর এক ক্লিকে আনা। --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm align-top';
    $stat = 'rounded-(--radius-card) border border-(--color-border) p-3';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('inventory::catalog.preview_title') }}</x-slot:title>

    <x-ui.page-header :title="__('inventory::catalog.preview_title')" :subtitle="__('inventory::catalog.preview_note')" />

    <form method="POST" action="{{ route('inventory.product.catalog.store') }}" class="{{ $card }} p-5" data-catalog-preview>
        @csrf
        @foreach ($models as $m)<input type="hidden" name="models[]" value="{{ $m->id }}">@endforeach

        <div class="grid gap-3 sm:grid-cols-4">
            <div class="{{ $stat }}"><b class="block text-2xl tabular-nums">{{ $sum['brands'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('inventory::catalog.sum_brands', ['new' => $sum['new_brands']]) }}</span></div>
            <div class="{{ $stat }}"><b class="block text-2xl tabular-nums">{{ $sum['categories'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('inventory::catalog.sum_categories', ['new' => $sum['new_categories']]) }}</span></div>
            <div class="{{ $stat }}"><b class="block text-2xl tabular-nums">{{ $sum['models'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('inventory::catalog.sum_models') }}</span></div>
            <div class="{{ $stat }}" data-catalog-items="{{ $sum['items'] }}"><b class="block text-2xl tabular-nums">{{ $sum['items'] }}</b><span class="text-xs text-(--color-ink-muted)">{{ __('inventory::catalog.sum_items') }}</span></div>
        </div>

        <div class="mt-4 overflow-x-auto"><table class="ui-list w-full">
            <thead><tr><th class="{{ $th }}">{{ __('inventory::catalog.col_model') }}</th><th class="{{ $th }}">{{ __('inventory::catalog.col_version') }}</th><th class="{{ $th }}">{{ __('inventory::catalog.col_colours') }}</th><th class="{{ $th }} text-right">{{ __('inventory::catalog.mrp') }}</th></tr></thead>
            <tbody>
            @foreach ($models as $m)
                @foreach ($m->versions as $v)
                    @php $have = $copy->existing($m, $v); @endphp
                    <tr @class(['opacity-60' => $have !== null])>
                        <td class="{{ $td }} font-medium">{{ $m->fullName() }}@if ($m->track_serial)<span class="block text-xs font-normal text-(--color-ink-muted)">{{ __('inventory::catalog.imei_on') }}</span>@endif</td>
                        <td class="{{ $td }} tabular-nums">{{ $v->label !== '' ? $v->label : '—' }}</td>
                        <td class="{{ $td }}">
                            @if ($have !== null)
                                <span class="text-xs">{{ __('inventory::catalog.already_here') }} ({{ $have->code }})</span>
                            @else
                                {{ $v->colours->pluck('label')->implode(', ') ?: '—' }}
                            @endif
                        </td>
                        <td class="{{ $td }} text-right">@if ($v->mrp !== null)<x-ui.amount :value="(string) $v->mrp" />@else — @endif</td>
                    </tr>
                @endforeach
            @endforeach
            </tbody>
        </table></div>
        <x-ui.list-totals :rows="$models->count()" />

        <fieldset class="mt-5">
            <legend class="font-semibold">{{ __('inventory::catalog.price_title') }}</legend>
            <label class="mt-2 flex gap-3 rounded-(--radius-card) border border-(--color-border) p-3 has-[:checked]:border-(--color-brand-500)">
                <input type="radio" name="price" value="mrp" checked class="mt-1">
                <span><b class="block">{{ __('inventory::catalog.price_mrp') }}</b><span class="text-sm text-(--color-ink-muted)">{{ __('inventory::catalog.price_mrp_note') }}</span></span>
            </label>
            <label class="mt-2 flex gap-3 rounded-(--radius-card) border border-(--color-border) p-3 has-[:checked]:border-(--color-brand-500)">
                <input type="radio" name="price" value="blank" class="mt-1">
                <span><b class="block">{{ __('inventory::catalog.price_blank') }}</b><span class="text-sm text-(--color-ink-muted)">{{ __('inventory::catalog.price_blank_note') }}</span></span>
            </label>
        </fieldset>

        <p class="mt-4 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ __('inventory::catalog.not_from_catalog') }}</p>

        @if ($sum['items'] === 0 && $sum['already'] > 0)
            <p data-catalog-nothing class="mt-3 text-end text-sm text-(--color-ink-muted)" role="status">{{ __('inventory::catalog.nothing_new') }}</p>
        @endif

        <div class="mt-4 flex justify-end gap-2">
            <x-ui.button tone="secondary" :href="route('inventory.product.catalog.index')">{{ __('inventory::catalog.back') }}</x-ui.button>
            <x-ui.button tone="primary" type="submit" :disabled="$sum['items'] === 0">{{ __('inventory::catalog.bring', ['count' => $sum['items']]) }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
