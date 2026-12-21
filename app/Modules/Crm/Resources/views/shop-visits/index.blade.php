{{-- ⭐ দোকান যাচাই — টাইল, যাচাইকারীর অগ্রগতি, তারপর সারি ([[ShopVisitController::index()]]; পরিকল্পনা ২৯–৩০, ৯) --}}
@php
    $tone = ['hot' => 'danger', 'warm' => 'pending', 'cold' => 'draft'];
    $columns = [
        ['key' => 'no', 'label' => __('crm::shop_visit.no'), 'width' => '7rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline" href="'.e(route('crm.shop_visit.show', $r->public_id)).'">'.e($r->document_no).'</a>')],
        ['key' => 'when', 'label' => __('crm::shop_visit.visited_on'), 'width' => '9rem', 'render' => fn ($r) => $r->visited_at?->format('d-m-Y H:i')],
        ['key' => 'shop', 'label' => __('crm::shop_visit.shop_name'),
         'render' => fn ($r) => $r->shop_name.($r->source === 'paper' ? ' · '.__('crm::shop_visit.source_paper') : '')],
        ['key' => 'phone', 'label' => __('crm::shop_visit.phone'), 'width' => '8rem', 'render' => fn ($r) => $r->phone ?: '—'],
        ['key' => 'address', 'label' => __('crm::shop_visit.address'), 'render' => fn ($r) => $r->address ?: '—'],
        ['key' => 'surveyor', 'label' => __('crm::shop_visit.surveyor'), 'width' => '9rem', 'render' => fn ($r) => $r->surveyor?->name ?? '—'],
        ['key' => 'score', 'label' => __('crm::shop_visit.score'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($r) => $r->score === null ? '—' : (string) $r->score],
        ['key' => 'interest', 'label' => __('crm::shop_visit.interest'), 'width' => '7rem',
         'render' => fn ($r) => view('crm::partials.badge', ['tone' => $tone[$r->interest] ?? 'draft', 'text' => __('crm::shop_visit.interest_'.$r->interest)])],
        ['key' => 'next', 'label' => __('crm::shop_visit.next_visit_at'), 'width' => '9rem', 'render' => fn ($r) => $r->next_visit_at?->format('d-m-Y H:i') ?? '—'],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::shop_visit.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::shop_visit.title')" :subtitle="__('crm::shop_visit.title_note')">
            @can('crm.visit.create')
                <x-slot:actions>
                    <x-ui.button tone="primary" :href="route('crm.shop_visit.create')" data-shop-visit-new>{{ __('crm::shop_visit.new') }}</x-ui.button>
                    <x-ui.button :href="route('crm.shop_visit.create', ['source' => 'paper'])">{{ __('crm::shop_visit.new_paper') }}</x-ui.button>
                </x-slot:actions>
            @endcan
        </x-ui.page-header>
    </x-slot:header>

    @if (session('status'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('status') }}</div>
    @endif

    {{-- টাইল — প্রতিটা চাপলে পেছনের সারি --}}
    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5" data-shop-visit-tiles>
        @foreach ([
            'today' => route('crm.shop_visit.index', ['from' => now()->toDateString(), 'to' => now()->toDateString()]),
            'hot' => route('crm.shop_visit.index', ['interest' => 'hot']),
            'due' => route('crm.activity.index', ['kind' => 'visit']),
            'late' => route('crm.activity.index', ['kind' => 'visit']),
            'won' => route('crm.shop_visit.index', ['from' => now()->startOfMonth()->toDateString()]),
        ] as $key => $url)
            <a href="{{ $url }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 hover:bg-(--color-surface-hover)" data-tile="{{ $key }}">
                <span class="block text-sm text-(--color-ink-muted)">{{ __('crm::shop_visit.tile_'.$key) }}</span>
                <span @class(['block text-2xl font-bold tabular-nums', 'text-(--color-danger)' => $key === 'late' && $tiles[$key] > 0])>{{ $tiles[$key] }}</span>
            </a>
        @endforeach
    </div>

    {{-- ⭐ ধাপ আর কোন উত্তর বেশি — ছাঁকনির ভিতরের যাচাই থেকে (পরিকল্পনা ৩১–৩২) --}}
    @if ($funnel['visits'] > 0)
        <div class="mb-4 grid gap-3 lg:grid-cols-2">
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-shop-visit-funnel>
                <h2 class="mb-2 font-semibold">{{ __('crm::shop_visit.funnel_h') }}</h2>
                <dl class="grid grid-cols-[1fr_auto_auto] gap-x-3 gap-y-1 text-sm">
                    @foreach (['visits', 'interested', 'demo', 'won'] as $step)
                        <dt>{{ __('crm::shop_visit.funnel_'.$step) }}</dt>
                        <dd class="text-end font-semibold tabular-nums">{{ $funnel[$step] }}</dd>
                        <dd class="text-end text-(--color-ink-muted) tabular-nums">{{ $step === 'visits' ? '' : round($funnel[$step] * 100 / max(1, $funnel['visits'])).'%' }}</dd>
                    @endforeach
                </dl>
            </section>
            @if ($answered !== [])
                <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-shop-visit-answers>
                    <h2 class="mb-2 font-semibold">{{ __('crm::shop_visit.problems_h') }}</h2>
                    @foreach ($answered as $q => $counts)
                        <p class="mt-2 text-xs font-semibold text-(--color-ink-muted)">{{ $q }}</p>
                        <ul class="text-sm">
                            @foreach ($counts as $choice => $n)
                                <li class="flex justify-between gap-2"><span>{{ $choice === 'yes' ? __('crm::shop_visit.yes') : ($choice === 'no' ? __('crm::shop_visit.no_') : $choice) }}</span><span class="tabular-nums">{{ $n }}</span></li>
                            @endforeach
                        </ul>
                    @endforeach
                </section>
            @endif
        </div>
    @endif

    @if ($seesAll && $board->isNotEmpty())
        <section class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-shop-visit-board>
            <h2 class="mb-2 font-semibold">{{ __('crm::shop_visit.board_h') }}</h2>
            {{-- ⓘ ছোট সারাংশ, তালিকা নয় — পাশাপাশি চার ঘর (নিচের আসল তালিকা x-ui.table-এ) --}}
            <dl class="grid grid-cols-[1fr_auto_auto_auto] gap-x-4 gap-y-1 text-sm">
                <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.surveyor') }}</dt>
                <dd class="text-end text-(--color-ink-muted)">{{ __('crm::shop_visit.board_today') }}</dd>
                <dd class="text-end text-(--color-ink-muted)">{{ __('crm::shop_visit.board_week') }}</dd>
                <dd class="text-end text-(--color-ink-muted)">{{ __('crm::shop_visit.board_hot') }}</dd>
                @foreach ($board as $b)
                    <dt class="border-t border-(--color-border) pt-1"><a class="text-(--color-link) underline" href="{{ route('crm.shop_visit.index', ['surveyor' => $b['id']]) }}">{{ $b['name'] }}</a></dt>
                    <dd @class(['border-t border-(--color-border) pt-1 text-end tabular-nums', 'text-(--color-danger)' => $targets['today'] > 0 && $b['today'] < $targets['today'], 'text-(--color-success)' => $targets['today'] > 0 && $b['today'] >= $targets['today']])>{{ $b['today'] }}@if ($targets['today'] > 0)<span class="text-(--color-ink-muted)">/{{ $targets['today'] }}</span>@endif</dd>
                    <dd class="border-t border-(--color-border) pt-1 text-end tabular-nums">{{ $b['week'] }}</dd>
                    <dd @class(['border-t border-(--color-border) pt-1 text-end tabular-nums', 'text-(--color-success)' => $targets['hot'] > 0 && $b['hot'] >= $targets['hot']])>{{ $b['hot'] }}@if ($targets['hot'] > 0)<span class="text-(--color-ink-muted)">/{{ $targets['hot'] }}</span>@endif</dd>
                @endforeach
            </dl>
        </section>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :title="__('crm::shop_visit.title')" :count="(string) $rows->total()" :columns="$columns" search
                          :search-placeholder="__('crm::shop_visit.search')" />
        </form>
        <x-ui.table :rows="$rows" :columns="$columns" :row-attributes="fn ($r) => ['data-shop-visit' => $r->public_id]"
                    :row-menu="fn ($r) => view('crm::shop-visits.row-menu', ['r' => $r])" :empty="__('crm::shop_visit.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
    <x-ui.list-totals :rows="$rows" :columns="$columns" />
</x-layouts.app>
