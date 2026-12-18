{{-- ⭐ ক্যাটালগ থেকে আনুন — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা পর্দা ১ ওকে): বাঁয়ে ছাঁকনি, ডানে মডেলের কার্ড, টিক দিয়ে বাছা।
     ⓘ জাভাস্ক্রিপ্ট ছাড়া: টিকগুলো একটা GET ফর্ম ("আনার আগে দেখুন"); "এই পাতার সবগুলো" আলাদা ফর্ম, পাতার সব মডেল লুকানো ঘরে। --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)';
    $chip = 'inline-flex items-center rounded-full border border-(--color-border) px-2 py-0.5 text-xs text-(--color-ink-muted)';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('inventory::catalog.title') }}</x-slot:title>

    @php
        // ⭐ উপরে এক লাইনের বার — পাতার নাম, দোকানের ধরন, খোঁজা, ছাঁকনি (মালিক, ১৬ ডিসেম্বর ২০২৬: "ফিল্টার বাটন … ফিল্টারের বার নাই")
        // ⓘ ব্র্যান্ড, নতুন আর দাম এখন বাঁয়ের "ফিল্টার" প্যানেলে (মালিক, ১৮ ডিসেম্বর ২০২৬) — উপরে কেবল খোঁজা
        $facetPanel = \App\Core\ListFilter\Facets::panel([]);
        $anyFilter = $categories !== [] || $brands !== [] || $onlyNew || $prices !== [] || $forms !== [] || $origin !== '' || $classes !== [];
        $clearLink = route('inventory.product.catalog.index', array_filter(['group' => $groups !== [] ? $groups : (request()->has('group') ? [0] : null), 'q' => $q !== '' ? $q : null]));
        $box = 'lg:h-[calc(100dvh-15rem)] lg:min-h-[24rem] lg:overflow-y-auto overscroll-contain';
        $opt = 'flex items-center gap-2 rounded px-1.5 py-1 text-sm hover:bg-(--color-surface-hover)';
        $count = 'ms-auto text-xs tabular-nums text-(--color-ink-muted)';
        $kindLink = fn (array $g) => route('inventory.product.catalog.index', array_filter(['group' => $g, 'q' => $q !== '' ? $q : null]));
    @endphp
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-catalog-bar class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" action="{{ route('inventory.product.catalog.index') }}" class="contents">
            @foreach ($groups as $g)<input type="hidden" name="group[]" value="{{ $g }}">@endforeach
            @if ($groups === [] && request()->has('group'))<input type="hidden" name="group[]" value="0">@endif
            <x-ui.toolbar :count="trans_choice('core.count.records', $models->total(), ['count' => $models->total()])"
                :search-placeholder="__('inventory::catalog.search')" :facets="$facetPanel"
                :export="false" :print="false" :share="false" :density="false" :quiet="['category']">
                <x-slot:start>
                    <h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('inventory::catalog.title') }}</h1>
                </x-slot:start>
            </x-ui.toolbar>
        </form>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">{{ $errors->first() }}</div>
    @endif

    {{-- ⭐ বাঁয়ে "ফিল্টার" প্যানেল (দল ধরে: ক্যাটাগরি · ব্র্যান্ড · নতুন এসেছে · দামের সীমা), ডানে মডেল — দুই পাশ আলাদা স্ক্রল, পাতা ভাঙে না
         (মালিক, ১৮ ডিসেম্বর ২০২৬); টিক দিলেই ডানে কেবল সেগুলো --}}
    <div class="grid gap-4 lg:grid-cols-[17rem_1fr]">
        <aside class="{{ $card }} {{ $box }} p-3" data-catalog-filters aria-label="{{ __('inventory::catalog.filter_panel') }}">
            <div class="sticky top-0 z-[1] -mx-3 -mt-3 mb-2 flex items-center gap-2 border-b border-(--color-border) bg-(--color-surface-card) px-3 py-2">
                <h2 class="text-sm font-semibold">{{ __('inventory::catalog.filter_panel') }}</h2>
                @if ($anyFilter)<a href="{{ $clearLink }}" class="ms-auto text-xs text-(--color-link) hover:underline" data-catalog-clear>{{ __('inventory::catalog.clear_all') }}</a>@endif
            </div>

            {{-- ⭐ দোকানের ধরন — বাঁয়ের প্রথম দল, এক চাপে বদলায়; বাকি ছাঁকনি সেই দলেরই (মালিক, ১৮ ডিসেম্বর ২০২৬: "দোকান টাইপ লিখে … গ্রুপ করবা") --}}
            @if ($groupList->count() > 1)
                {{-- ⭐ দোকানের ধরন — ড্রপডাউন; বাছলে নিচে সেই দোকানের গ্রুপগুলো (মালিক, ১৮ ডিসেম্বর ২০২৬: "প্রথমে দোকান বাছার জন্য একটা ড্রপ ডাউন") --}}
                <form method="GET" action="{{ route('inventory.product.catalog.index') }}" class="mb-2 pt-1" data-catalog-groups>
                    @if ($q !== '')<input type="hidden" name="q" value="{{ $q }}">@endif
                    <label class="block text-xs font-semibold uppercase tracking-wide text-(--color-ink-muted)" for="catalog-kind">{{ __('inventory::catalog.groups') }}</label>
                    <select id="catalog-kind" name="group[]" class="mt-1 w-full font-semibold" data-submit-on-change data-catalog-kind>
                        @foreach ($groupList as $g)
                            <option value="{{ $g->id }}" data-catalog-group="{{ $g->key }}" @selected($groups === [(int) $g->id])>{{ $g->name() }}</option>
                        @endforeach
                        <option value="0" data-catalog-group="all" @selected($groups === [])>{{ __('inventory::catalog.all_kinds') }}</option>
                    </select>
                    <noscript><x-ui.button tone="secondary" type="submit" class="mt-1 w-full justify-center">{{ __('inventory::catalog.filter') }}</x-ui.button></noscript>
                </form>
            @endif

            {{-- ⓘ ফার্মেসিতে ওষুধের গ্রুপ সবার আগে — দোকানির প্রথম প্রশ্ন "কোন গ্রুপের ওষুধ" --}}
            @if ($classList->isNotEmpty())
                <details open class="group mb-2 border-t border-(--color-border) pt-2" data-catalog-facet="class">
                    <summary class="flex cursor-pointer list-none items-center gap-2 py-1 text-xs font-semibold uppercase tracking-wide text-(--color-ink-muted)">
                        {{ __('inventory::catalog.drug_class') }}@if ($classes !== [])<span class="rounded-full bg-(--color-brand-600) px-1.5 text-[10px] text-white">{{ count($classes) }}</span>@endif
                        <x-ui.licon name="chevron-right" :size="14" class="ms-auto transition-transform group-open:rotate-90" />
                    </summary>
                    @foreach ($classList as $class => $n)
                        <label class="{{ $opt }}"><input type="checkbox" form="list-form" name="class[]" value="{{ $class }}" data-submit-on-change @checked(in_array((string) $class, $classes, true))> {{ $class }}<span class="{{ $count }}">{{ $n }}</span></label>
                    @endforeach
                </details>
            @endif
            <details open class="group mb-2 border-t border-(--color-border) pt-2" data-catalog-facet="category">
                <summary class="flex cursor-pointer list-none items-center gap-2 py-1 text-xs font-semibold uppercase tracking-wide text-(--color-ink-muted)">
                    {{ __('inventory::catalog.categories') }}@if ($categories !== [])<span class="rounded-full bg-(--color-brand-600) px-1.5 text-[10px] text-white">{{ count($categories) }}</span>@endif
                    <x-ui.licon name="chevron-right" :size="14" class="ms-auto transition-transform group-open:rotate-90" />
                </summary>
                {{-- ⭐ পণ্যের ধরনের গ্রুপ — মাথা (অডিও, ঘড়ি, ফোনের সুরক্ষা …) আর তার নিচেরগুলো; মাথা বাছলে নিচের সব --}}
                @foreach ($parentList as $p)
                    @php $kids = $categoryList->where('parent_id', $p->id); @endphp
                    <label class="{{ $opt }} font-semibold" data-catalog-parent="{{ $p->id }}"><input type="checkbox" form="list-form" name="category[]" value="{{ $p->id }}" data-submit-on-change @checked(in_array((int) $p->id, $categories, true))> {{ $p->name() }}<span class="{{ $count }}">{{ $kids->sum('models_count') }}</span></label>
                    @foreach ($kids as $c)
                        <label class="{{ $opt }} ms-5"><input type="checkbox" form="list-form" name="category[]" value="{{ $c->id }}" data-submit-on-change @checked(in_array($c->id, $categories, true))> {{ $c->name() }}<span class="{{ $count }}">{{ $c->models_count }}</span></label>
                    @endforeach
                @endforeach
                @foreach ($categoryList->whereNull('parent_id') as $c)
                    <label class="{{ $opt }}"><input type="checkbox" form="list-form" name="category[]" value="{{ $c->id }}" data-submit-on-change @checked(in_array($c->id, $categories, true))> {{ $c->name() }}<span class="{{ $count }}">{{ $c->models_count }}</span></label>
                @endforeach
            </details>

            <details @if ($brands !== [] || $categories === []) open @endif class="group mb-2 border-t border-(--color-border) pt-2" data-catalog-facet="brand">
                <summary class="flex cursor-pointer list-none items-center gap-2 py-1 text-xs font-semibold uppercase tracking-wide text-(--color-ink-muted)">
                    {{ __($isPharmacy ? 'inventory::catalog.companies' : 'inventory::catalog.brands') }}@if ($brands !== [])<span class="rounded-full bg-(--color-brand-600) px-1.5 text-[10px] text-white">{{ count($brands) }}</span>@endif
                    <x-ui.licon name="chevron-right" :size="14" class="ms-auto transition-transform group-open:rotate-90" />
                </summary>
                @foreach ($brandList as $b)
                    <label class="{{ $opt }}"><input type="checkbox" form="list-form" name="brand[]" value="{{ $b->id }}" data-submit-on-change @checked(in_array((int) $b->id, $brands, true))> {{ $b->name }}<span class="{{ $count }}">{{ $b->models_count }}</span></label>
                @endforeach
            </details>

            <details open class="group mb-2 border-t border-(--color-border) pt-2" data-catalog-facet="new">
                <summary class="flex cursor-pointer list-none items-center gap-2 py-1 text-xs font-semibold uppercase tracking-wide text-(--color-ink-muted)">
                    {{ __('inventory::catalog.new_arrivals') }}
                    <x-ui.licon name="chevron-right" :size="14" class="ms-auto transition-transform group-open:rotate-90" />
                </summary>
                <label class="{{ $opt }}"><input type="checkbox" form="list-form" name="new" value="1" data-submit-on-change @checked($onlyNew)> {{ __('inventory::catalog.only_new') }}</label>
            </details>

            {{-- ⭐ ওষুধের ছাঁকনি — কেবল ওষুধ থাকলে (মালিক, ১৮ ডিসেম্বর ২০২৬: "জেনেরিক নেম … স্ট্রেংথ … ফর্ম") --}}
            @if ($formList->isNotEmpty())
                <details open class="group mb-2 border-t border-(--color-border) pt-2" data-catalog-facet="form">
                    <summary class="flex cursor-pointer list-none items-center gap-2 py-1 text-xs font-semibold uppercase tracking-wide text-(--color-ink-muted)">
                        {{ __('inventory::catalog.dosage_form') }}@if ($forms !== [])<span class="rounded-full bg-(--color-brand-600) px-1.5 text-[10px] text-white">{{ count($forms) }}</span>@endif
                        <x-ui.licon name="chevron-right" :size="14" class="ms-auto transition-transform group-open:rotate-90" />
                    </summary>
                    @foreach ($formList as $form => $n)
                        <label class="{{ $opt }}"><input type="checkbox" form="list-form" name="form[]" value="{{ $form }}" data-submit-on-change @checked(in_array((string) $form, $forms, true))> {{ app()->getLocale() === 'bn' ? (\App\Core\Platform\Catalog\StartingPharmacyList::formBn((string) $form) ?? $form) : $form }}<span class="{{ $count }}">{{ $n }}</span></label>
                    @endforeach
                </details>
                <details open class="group mb-2 border-t border-(--color-border) pt-2" data-catalog-facet="origin">
                    <summary class="flex cursor-pointer list-none items-center gap-2 py-1 text-xs font-semibold uppercase tracking-wide text-(--color-ink-muted)">
                        {{ __('inventory::catalog.origin') }}
                        <x-ui.licon name="chevron-right" :size="14" class="ms-auto transition-transform group-open:rotate-90" />
                    </summary>
                    @foreach (['' => 'origin_all', 'bd' => 'origin_bd', 'import' => 'origin_import'] as $value => $key)
                        <label class="{{ $opt }}"><input type="radio" form="list-form" name="origin" value="{{ $value }}" data-submit-on-change @checked($origin === $value)> {{ __('inventory::catalog.'.$key) }}</label>
                    @endforeach
                </details>
            @endif

            <details open class="group border-t border-(--color-border) pt-2" data-catalog-facet="price">
                <summary class="flex cursor-pointer list-none items-center gap-2 py-1 text-xs font-semibold uppercase tracking-wide text-(--color-ink-muted)">
                    {{ __('inventory::catalog.price_range') }}@if ($prices !== [])<span class="rounded-full bg-(--color-brand-600) px-1.5 text-[10px] text-white">{{ count($prices) }}</span>@endif
                    <x-ui.licon name="chevron-right" :size="14" class="ms-auto transition-transform group-open:rotate-90" />
                </summary>
                @foreach ($priceBands as $band)
                    <label class="{{ $opt }}"><input type="checkbox" form="list-form" name="price[]" value="{{ $band }}" data-submit-on-change @checked(in_array($band, $prices, true))> {{ __('inventory::catalog.price_band.'.$band) }}</label>
                @endforeach
            </details>
            <noscript><x-ui.button tone="secondary" type="submit" form="list-form" class="mt-4 w-full justify-center">{{ __('inventory::catalog.filter') }}</x-ui.button></noscript>
        </aside>

        <div class="{{ $card }} {{ $box }} flex flex-col overflow-hidden lg:overflow-hidden">
            <form id="catalog-pick" class="min-h-0 flex-1 overflow-y-auto overscroll-contain" method="GET" action="{{ route('inventory.product.catalog.preview') }}" data-catalog-pick data-picked-text="{{ __('inventory::catalog.picked_n') }}">
                {{-- ⭐ সব বাছুন — এই ছাঁকনির সবগুলো, তারপর যেটার টিক তুলবেন সেটা বাদ (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
                <input type="hidden" name="all" value="0" data-catalog-all-flag>
                @foreach ($groups as $g)<input type="hidden" name="group[]" value="{{ $g }}">@endforeach
                @foreach ($categories as $c)<input type="hidden" name="category[]" value="{{ $c }}">@endforeach
                @foreach ($brands as $b)<input type="hidden" name="brand[]" value="{{ $b }}">@endforeach
                @if ($q !== '')<input type="hidden" name="q" value="{{ $q }}">@endif
                @if ($onlyNew)<input type="hidden" name="new" value="1">@endif
                @foreach ($prices as $pr)<input type="hidden" name="price[]" value="{{ $pr }}">@endforeach
                @if ($models->isNotEmpty())
                    <div class="sticky top-0 z-[1] flex bg-(--color-surface-card) flex-wrap items-center gap-3 border-b border-(--color-border) px-4 py-2 text-sm">
                        <label class="flex items-center gap-2 font-medium"><input type="checkbox" data-catalog-select-all data-total="{{ $models->total() }}"> {{ __('inventory::catalog.select_all', ['count' => $models->total()]) }}</label>
                        <span class="text-(--color-ink-muted)" data-catalog-picked-count aria-live="polite"></span>
                    </div>
                @endif
                <div class="grid gap-2 p-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4" data-catalog-grid>
                    @php $lastCategory = null; @endphp
                    @forelse ($models as $m)
                        @if ($m->category_id !== $lastCategory)
                            @php $lastCategory = $m->category_id; @endphp
                            {{-- ⭐ ক্যাটাগরির মাথা — ডানের তালিকা দল ধরে ছোট ছোট ভাগে --}}
                            <h3 class="col-span-full mt-1 border-b border-(--color-border) pb-1 text-sm font-semibold first:mt-0" data-catalog-group-head>{{ $m->category->name() }}</h3>
                        @endif
                        @php
                            $labels = $m->versions->pluck('label')->filter()->implode(' · ');
                            $mrps = $m->versions->pluck('mrp')->filter();
                            $colours = $m->versions->flatMap->colours->unique('label');
                        @endphp
                        <label class="relative flex cursor-pointer gap-3 rounded-(--radius-card) border border-(--color-border) px-3 py-2 hover:border-(--color-brand-500) has-[:checked]:border-(--color-brand-500) has-[:checked]:bg-(--color-badge-success-bg)" data-catalog-model="{{ $m->id }}">
                            <input type="checkbox" name="models[]" value="{{ $m->id }}" class="mt-1" aria-label="{{ $m->fullName() }}">
                            <span class="min-w-0 flex-1">
                                <span class="block text-xs text-(--color-ink-muted)">{{ $m->brand->name }} · {{ $m->category->name() }}</span>
                                <span class="block font-semibold">{{ $m->fullName() }}</span>
                                {{-- ⭐ ওষুধ — জেনেরিক আর প্রেসক্রিপশন (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
                                @if ($m->isMedicine())
                                    <span class="mt-0.5 block text-xs" data-catalog-generic>{{ $m->generic_name }}@if ($m->rx_required) · <strong>{{ __('inventory::catalog.rx') }}</strong>@endif @if ($m->brand->origin === 'import') · {{ __('inventory::catalog.imported') }}@endif</span>
                                @endif
                                @if ($labels !== '')<span class="mt-1 block text-xs tabular-nums">{{ $labels }}</span>@endif
                                @if ($colours->isNotEmpty())
                                    <span class="mt-1 block text-xs text-(--color-ink-muted)">{{ $colours->pluck('label')->implode(', ') }}</span>
                                @endif
                                <span class="mt-2 flex flex-wrap items-center gap-1">
                                    @if ($mrps->isNotEmpty())
                                        <span class="{{ $chip }}">{{ __('inventory::catalog.mrp') }}: <x-ui.amount :value="(string) $mrps->min()" />@if ($mrps->count() > 1)–<x-ui.amount :value="(string) $mrps->max()" />@endif</span>
                                    @endif
                                    @if ($m->published_at !== null && $m->published_at->gte($newSince))<span class="{{ $chip }}" data-new-model>{{ __('inventory::catalog.new_tag') }}</span>@endif
                                    @if ($m->track_serial)<span class="{{ $chip }}">IMEI</span>@endif
                                    @if ($here[$m->id] ?? false)<span class="{{ $chip }}" data-already-here>{{ __('inventory::catalog.already_here') }}</span>@endif
                                </span>
                            </span>
                        </label>
                    @empty
                        <p class="col-span-full py-10 text-center text-sm text-(--color-ink-muted)">{{ __('inventory::catalog.none') }}</p>
                    @endforelse
                </div>
            </form>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-(--color-border) px-4 py-3">
                <p class="text-sm text-(--color-ink-muted)">{{ __('inventory::catalog.pick_hint') }}</p>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button tone="primary" type="submit" form="catalog-pick">{{ __('inventory::catalog.see_before') }}</x-ui.button>
                </div>
            </div>

            <x-ui.pager :rows="$models" />
            <x-ui.list-totals :rows="$models" />
        </div>
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
