{{-- ⭐ CRM পঞ্চম ফাঁক ৩১ — আজকের কাজ ([[TodayController]], [[TodayList]]) --}}
@php
    $columns = [
        ['key' => 'kind', 'label' => __('crm::today.kind'), 'width' => '8rem',
         'render' => fn ($r) => view('crm::partials.badge', ['tone' => $r['kind'] === 'task' ? 'info' : ($r['kind'] === 'deal' ? 'pending' : 'danger'), 'text' => __('crm::today.kinds.'.$r['kind'])])],
        ['key' => 'what', 'label' => __('crm::today.what'),
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(($r['url'] !== null ? '<a class="text-(--color-link) hover:underline" href="'.e($r['url']).'">'.e($r['title']).'</a>' : e($r['title']))
            .'<span class="block text-xs text-(--color-ink-muted)">'.e((string) $r['sub']).'</span>')],
        ['key' => 'why', 'label' => __('crm::today.why'), 'wrap' => true,
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<span class="text-xs" data-today-why>'.e(collect($r['why'])->map(fn ($w) => str_starts_with($w['code'], 'health:')
            ? __('crm::health.reasons.'.substr($w['code'], 7))
            : __('crm::today.why_'.$w['code'], ['n' => $w['n'] ?? '']))->join(' · ')).'</span>')],
    ];
@endphp
@php
    // ⭐ ছাঁকনি — পাতার আগের চাবিতেই, এখন সব তালিকার একই প্যানেলে (মালিক, ৩০ ডিসেম্বর ২০২৬: "তালিকার পাশে ফিল্টার বার … সব জায়গায়")
    $filters = \App\Core\ListFilter\Facets::panel([
        ! $all ? null : \App\Core\ListFilter\Facets::one('who', __('crm::today.who'), $team, (string) $who),
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::today.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::today.title')" :subtitle="__('crm::today.title_note')" />
    </x-slot:header>

        <x-ui.filter-layout :filters="$filters" form="list-form">
        <form method="GET" action="{{ route('crm.today.index') }}" id="list-form" class="contents">
            {{-- ⓘ ABOS-এর বার (ba3, 20 Dec 2026) — এই ছাঁকনির ফর্মেই, তাই কলাম আর ঘনত্ব বদলালেও বাছা মাস/ধরন থাকে --}}
            <x-ui.toolbar :title="__('crm::today.title')" :columns="$columns" :search="false" :facets="$filters" :share="false" :print="false" />
        </form>

    <p data-today-totals class="mb-4 text-sm">{{ __('crm::today.totals', $counts) }}</p>

    {{-- ⓘ আজকের কাজ মুহূর্তে গোনা (কাজ, ডিল, স্বাস্থ্য থেকে), জমা সারি নয় — তাই ছাঁকনি নয়, "কার" বাছাই উপরে; ⋮ থেকে খোলা --}}
    <section data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.table :rows="$rows" :columns="$columns" :row-attributes="fn ($r) => ['data-today-row' => $r['kind']]" :view-url="fn ($r) => $r['url']" :empty="__('crm::today.nothing')" />
    </section>
    <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
    <x-ui.list-totals :rows="$rows" />
    </x-ui.filter-layout>
</x-layouts.app>
