{{-- ⭐ সার্ভিসের ফাঁক ২২৯ — ফেরা গ্রাহক ([[KpiExtras::returning()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::kpix.ret_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::kpix.ret_title')" :subtitle="__('service::kpix.ret_hint')" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="from" type="date" :label="__('service::field.from')" :value="$from->toDateString()" /></div>
        <div class="w-44"><x-ui.field name="to" type="date" :label="__('service::field.to')" :value="$to->toDateString()" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        @error('from')<p class="w-full text-sm text-(--color-danger)">{{ $message }}</p>@enderror
    </form>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5" data-retention>
        @foreach (['jobs', 'known', 'returning', 'rate', 'avg_gap_days'] as $k)
            <section data-boxed data-ret="{{ $k }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-xs text-(--color-ink-muted)">{{ __('service::kpix.ret_is.'.$k) }}</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $ret[$k] === null ? '—' : ($k === 'rate' ? $ret[$k].'%' : $ret[$k]) }}</p>
            </section>
        @endforeach
    </div>
</x-layouts.app>
