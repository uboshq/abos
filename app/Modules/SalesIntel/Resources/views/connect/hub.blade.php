{{--
    ⭐ সংযোগের ঘর — নমুনা v6-এর পর্দা ২৩ (১০ ডিসেম্বর ২০২৬; [[ConnectionHubController]])।
    ⓘ মাথায় ট্যাব: সব · চালু · অপেক্ষায় (ডিপোর হ্যাঁ); চার টালি: চালু সংযোগ · আজ এল · আজ ফেরানো · ডিপোর হ্যাঁ-র অপেক্ষায়।
    ⓘ তালিকা: ডিপো/সফটওয়্যার · কোন পথে · যা পাঠানোর অনুমতি · দিনের সীমা · শেষ এসেছে · আজ এল · ফেরানো · অবস্থা; নিচে SR-এর ফোনের সারি।
    ⓘ শেষে আজ ফেরানোগুলো কারণসহ, আর তিনটা নিয়ম — সব পথে একই (নমুনার মতো)।
    ⓘ টালির রং কেবল সংখ্যায় আর ছোট বিন্দুতে — পাশের রঙিন দাগ নিষেধ (মালিক, ২ ডিসেম্বর)।
--}}
@php
    use App\Modules\SalesIntel\Http\Controllers\Connect\ApiKeyController;
    use Illuminate\Support\HtmlString;
    $tone = [
        'live' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
        'waiting' => 'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)',
        'withdrawn' => 'bg-(--color-badge-draft-bg) text-(--color-badge-draft-ink)',
        'revoked' => 'bg-(--color-badge-draft-bg) text-(--color-badge-draft-ink)',
    ];
    $tileInk = [
        'live' => ['text-(--color-badge-success-ink)', 'bg-(--color-badge-success-ink)'],
        'came' => ['text-(--color-badge-info-ink)', 'bg-(--color-badge-info-ink)'],
        'refused' => ['text-(--color-badge-danger-ink)', 'bg-(--color-badge-danger-ink)'],
        'waiting' => ['text-(--color-badge-warning-ink)', 'bg-(--color-badge-warning-ink)'],
    ];
    $tabs = [
        ['key' => 'all', 'label' => __('sales_intel::connect.hub.tab_all'), 'url' => route('sales_intel.connect.hub'), 'active' => $state === null],
        ['key' => 'live', 'label' => __('sales_intel::connect.hub.tab_live'), 'url' => route('sales_intel.connect.hub', ['state' => 'live']), 'count' => $tiles['live'], 'active' => $state === 'live'],
        ['key' => 'waiting', 'label' => __('sales_intel::connect.hub.tab_waiting'), 'url' => route('sales_intel.connect.hub', ['state' => 'waiting']), 'count' => $tiles['waiting'], 'active' => $state === 'waiting'],
    ];
    $columns = [
        ['key' => 'who', 'label' => __('sales_intel::connect.hub.who'),
         'render' => fn ($k) => new HtmlString('<b class="block">'.e($k->distributor ? $k->distributor->name : __('sales_intel::connect.head_office')).'</b>'
            .'<span class="text-2xs text-(--color-ink-muted)">'.e($k->name).'</span>')],
        ['key' => 'paths', 'label' => __('sales_intel::connect.hub.path'), 'width' => '10rem',
         'render' => fn ($k) => collect($k->paths)->map(fn ($p) => __('sales_intel::connect.hub.paths.'.$p))->implode(' · ')],
        ['key' => 'scopes', 'label' => __('sales_intel::connect.hub.allowed'), 'render' => fn ($k) => ApiKeyController::scopeLine($k)],
        ['key' => 'per_day', 'label' => __('sales_intel::connect.hub.how_often'), 'width' => '8rem',
         'render' => fn ($k) => $k->per_day !== null ? __('sales_intel::connect.consent.times', ['n' => $k->per_day]) : '—'],
        ['key' => 'last', 'label' => __('sales_intel::connect.hub.last'), 'width' => '9rem', 'render' => fn ($k) => $k->last_came?->format('d-m-Y H:i') ?? '—'],
        ['key' => 'came', 'label' => __('sales_intel::connect.hub.came_today'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($k) => number_format($k->came_today)],
        ['key' => 'refused', 'label' => __('sales_intel::connect.hub.refused'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($k) => number_format($k->refused_today)],
        ['key' => 'state', 'label' => __('sales_intel::field.status'), 'width' => '10rem',
         'render' => fn ($k) => new HtmlString('<span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold '.$tone[$k->hub_state].'">'.e(__('sales_intel::connect.hub.state.'.$k->hub_state)).'</span>')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.hub') }}</x-slot:title>

    <x-ui.list-tabs :tabs="$tabs" :label="__('sales_intel::menu.hub')" />

    <div class="my-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach (['live', 'came', 'refused', 'waiting'] as $t)
            <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4 py-3">
                <b class="flex items-center gap-2 text-2xl tabular-nums {{ $tileInk[$t][0] }}">
                    <span aria-hidden="true" class="size-2.5 rounded-full {{ $tileInk[$t][1] }}"></span>{{ number_format($tiles[$t]) }}
                </b>
                <p class="mt-0.5 text-sm text-(--color-ink-muted)">{{ __('sales_intel::connect.hub.tile_'.$t) }}</p>
            </div>
        @endforeach
    </div>

    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            @if ($state)
                <input type="hidden" name="state" value="{{ $state }}">
            @endif
            <x-ui.toolbar :title="__('sales_intel::menu.hub')" :info="__('sales_intel::connect.hub.info')" :filter="false" :columns="$columns" :search="false" />
        </form>
        <div class="flex flex-wrap justify-end gap-2 border-b border-(--color-border) p-3">
            <x-ui.button tone="secondary" :href="route('sales_intel.connect.docs')">{{ __('sales_intel::connect.docs_page') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('sales_intel.connect.codes')">{{ __('sales_intel::menu.codes') }}</x-ui.button>
            <x-ui.button tone="primary" :href="route('sales_intel.connect.keys.create')">{{ __('sales_intel::connect.hub.new') }}</x-ui.button>
        </div>

        <x-ui.table :rows="$rows" :columns="$columns" :compact="\App\Core\Support\Ui::compact()" :empty="__('sales_intel::connect.hub.none')" />
        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" />

        {{-- ⓘ SR-এর ফোন — চাবি নয়, SR-এর নিজের লগইন; সব ডিপো একসাথে এক সারিতে --}}
        <p class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-(--color-border) px-4 py-3 text-sm">
            <b>{{ __('sales_intel::connect.hub.paths.phone') }}</b>
            <span class="text-(--color-ink-muted)">{{ __('sales_intel::connect.hub.phone_note') }}</span>
            <span class="tabular-nums">{{ __('sales_intel::connect.hub.came_today') }}: {{ number_format($phone['came']) }}</span>
            <span class="tabular-nums">{{ __('sales_intel::connect.hub.last') }}: {{ $phone['last'] ? \Illuminate\Support\Carbon::parse($phone['last'])->format('d-m-Y H:i') : '—' }}</span>
        </p>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <section data-boxed class="min-w-0 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="text-base font-semibold">{{ trans_choice('sales_intel::connect.refused_title', $refused->count(), ['count' => $refused->count()]) }}</h2>
            @forelse ($refused as $call)
                <div @class(['mt-3 flex items-start gap-3', 'border-t border-(--color-border) pt-3' => ! $loop->first])>
                    <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full bg-(--color-badge-danger-bg) text-sm font-bold text-(--color-badge-danger-ink)">!</span>
                    <div class="min-w-0 text-sm">
                        <b class="tabular-nums">{{ $call->created_at->format('H:i') }} · {{ $call->key?->name }} · {{ $call->method }} {{ $call->status }}</b>
                        <p class="break-words text-(--color-ink-muted)">{{ $call->error ?: '—' }}</p>
                    </div>
                </div>
            @empty
                <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('sales_intel::connect.none_refused') }}</p>
            @endforelse
        </section>
        <section data-boxed class="min-w-0 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="text-base font-semibold">{{ __('sales_intel::connect.hub.rules_title') }}</h2>
            <ul class="mt-2 list-disc space-y-1 ps-5 text-sm">
                <li>{{ __('sales_intel::connect.hub.rule_scope') }}</li>
                <li>{{ __('sales_intel::connect.hub.rule_codes') }}</li>
                <li>{{ __('sales_intel::connect.hub.rule_history') }}</li>
            </ul>
        </section>
    </div>
</x-layouts.app>
