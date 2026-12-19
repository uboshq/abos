{{-- ⭐ CRM তৃতীয় ফাঁক ১৫ — ক্রস-সেলের ফাঁকা ঘর ([[CrossSellController]], [[CrossSell]]) --}}
@php
    $columns = [
        ['key' => 'customer', 'label' => __('crm::crosssell.customer'),
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline" href="'.e(route('customer.show', $r['id'])).'">'.e((string) ($names[$r['id']] ?? null)?->name()).'</a>'
            .'<span class="block text-xs text-(--color-ink-muted)">'.e(collect(array_keys($r['bought']))->map(fn ($id) => $categories[$id]['name'] ?? '')->join(' · ')).'</span>')],
        ['key' => 'bought', 'label' => __('crm::crosssell.bought'), 'numeric' => true, 'width' => '9rem', 'render' => fn ($r) => \App\Core\Support\Money::format($r['total']),
         'total' => 'money', 'raw' => fn ($r) => $r['total']],
        ['key' => 'offer', 'label' => __('crm::crosssell.offer'), 'wrap' => true,
         'render' => fn ($r) => view('crm::crosssell.ideas', ['row' => $r, 'categories' => $categories, 'canTask' => $canTask])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::crosssell.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::crosssell.title')" :subtitle="__('crm::crosssell.title_note', ['pct' => \App\Modules\Crm\Services\CrossSell::MIN_PCT, 'n' => \App\Modules\Crm\Services\CrossSell::MIN_BUYERS, 'months' => \App\Modules\Crm\Services\CrossSell::MONTHS])" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-3 text-sm" role="status">{{ session('saved') }}</p>
    @endif

    @if (! $on)
        <x-ui.empty-state :message="__('crm::crosssell.sales_off')" />
    @else
        <section data-boxed data-crosssell-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::crosssell.buyers') }}</p><p class="font-semibold tabular-nums">{{ $totals['customers'] }}</p></div>
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::crosssell.with_ideas') }}</p><p class="font-semibold tabular-nums">{{ $totals['with_ideas'] }}</p></div>
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::crosssell.ideas') }}</p><p class="font-semibold tabular-nums">{{ $totals['ideas'] }}</p></div>
        </section>

        <form method="GET" action="{{ route('crm.crosssell.index') }}" id="list-form" class="mb-4 flex flex-wrap items-end gap-2">

            {{-- ⓘ ABOS-এর বার (ba3, 20 Dec 2026) — এই ছাঁকনির ফর্মেই, তাই কলাম আর ঘনত্ব বদলালেও বাছা মাস/ধরন থাকে --}}

            <div class="basis-full"><x-ui.toolbar :title="__('crm::crosssell.title')" :columns="$columns" :search="false" :filter="false" :share="false" :print="false" /></div>
            <x-ui.select name="category" :label="__('crm::crosssell.category')"
                :options="['' => __('crm::crosssell.every_category')] + collect($categories)->map(fn ($c) => $c['name'] . ' (' . $c['buyers'] . ')')->all()"
                :selected="$category" />
            <x-ui.button type="submit" tone="secondary">{{ __('crm::crosssell.show') }}</x-ui.button>
        </form>

        <section data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            {{-- ⓘ ফাঁকা ঘর মুহূর্তে গোনা (CrossSell), শ্রেণি উপরের বাছাইয়ে — ⋮ থেকে গ্রাহক খোলা --}}
            <x-ui.table :rows="$rows" :columns="$columns" :grand="$grand" :row-attributes="fn ($r) => ['data-crosssell' => ($names[$r['id']] ?? null)?->public_id ?? $r['id']]"
                        :view-url="fn ($r) => route('customer.show', $r['id'])" :empty="__('crm::crosssell.none')" />
            <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
            <x-ui.list-totals :rows="$rows" />
        </section>
    @endif
</x-layouts.app>
