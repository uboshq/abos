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
        $facetPanel = \App\Core\ListFilter\Facets::panel([
            \App\Core\ListFilter\Facets::many('brand', __('inventory::catalog.brands'), $brandList->mapWithKeys(fn ($b) => [$b->id => $b->name])->all()),
            \App\Core\ListFilter\Facets::flag('new', __('inventory::catalog.only_new')),
        ]);
        $kindLink = fn (array $g) => route('inventory.product.catalog.index', array_filter(['group' => $g, 'q' => $q !== '' ? $q : null]));
        $seg = 'whitespace-nowrap rounded-(--radius-field) px-3 py-1 text-sm font-medium';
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
                    @if ($groupList->count() > 1)
                        {{-- ⭐ আপনার দোকানের ধরন — এক চাপে বদলায়; বাঁয়ের ক্যাটাগরি সেই দলেরগুলোই দেখায় --}}
                        <nav aria-label="{{ __('inventory::catalog.groups') }}" class="ms-3 flex items-center gap-1 rounded-(--radius-field) border border-(--color-border) p-0.5" data-catalog-groups>
                            @foreach ($groupList as $g)
                                @php $on = $groups === [(int) $g->id]; @endphp
                                <a href="{{ $kindLink([$g->id]) }}" @if ($on) aria-current="true" @endif data-catalog-group="{{ $g->key }}"
                                   class="{{ $seg }} {{ $on ? 'bg-(--color-brand-600) text-white' : 'text-(--color-ink-muted) hover:bg-(--color-surface-hover)' }}">{{ $g->name() }}</a>
                            @endforeach
                            <a href="{{ $kindLink([0]) }}" @if ($groups === []) aria-current="true" @endif data-catalog-group="all"
                               class="{{ $seg }} {{ $groups === [] ? 'bg-(--color-brand-600) text-white' : 'text-(--color-ink-muted) hover:bg-(--color-surface-hover)' }}">{{ __('inventory::catalog.all_kinds') }}</a>
                        </nav>
                    @endif
                </x-slot:start>
            </x-ui.toolbar>
        </form>
    </div>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-4 lg:grid-cols-[16rem_1fr]">
        <div class="{{ $card }} h-fit p-4" data-catalog-filters>
            {{-- ⭐ টিক দিলেই ডানে সেই ক্যাটাগরির মডেল — বোতাম চাপতে হয় না (মালিক, ১৬ ডিসেম্বর ২০২৬: "কিছু চেঞ্জ হচ্ছে না") --}}
            <fieldset>
                <legend class="text-xs font-semibold text-(--color-ink-muted)">{{ __('inventory::catalog.categories') }}</legend>
                @foreach ($categoryList as $c)
                    <label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" form="list-form" name="category[]" value="{{ $c->id }}" data-submit-on-change @checked(in_array($c->id, $categories, true))> {{ $c->name() }}</label>
                @endforeach
            </fieldset>
            <noscript><x-ui.button tone="secondary" type="submit" form="list-form" class="mt-4 w-full justify-center">{{ __('inventory::catalog.filter') }}</x-ui.button></noscript>
        </div>

        <div class="{{ $card }} overflow-hidden">
            <form id="catalog-pick" method="GET" action="{{ route('inventory.product.catalog.preview') }}" data-catalog-pick data-picked-text="{{ __('inventory::catalog.picked_n') }}">
                {{-- ⭐ সব বাছুন — এই ছাঁকনির সবগুলো, তারপর যেটার টিক তুলবেন সেটা বাদ (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
                <input type="hidden" name="all" value="0" data-catalog-all-flag>
                @foreach ($groups as $g)<input type="hidden" name="group[]" value="{{ $g }}">@endforeach
                @foreach ($categories as $c)<input type="hidden" name="category[]" value="{{ $c }}">@endforeach
                @foreach ($brands as $b)<input type="hidden" name="brand[]" value="{{ $b }}">@endforeach
                @if ($q !== '')<input type="hidden" name="q" value="{{ $q }}">@endif
                @if ($onlyNew)<input type="hidden" name="new" value="1">@endif
                @if ($models->isNotEmpty())
                    <div class="flex flex-wrap items-center gap-3 border-b border-(--color-border) px-4 py-2 text-sm">
                        <label class="flex items-center gap-2 font-medium"><input type="checkbox" data-catalog-select-all data-total="{{ $models->total() }}"> {{ __('inventory::catalog.select_all', ['count' => $models->total()]) }}</label>
                        <span class="text-(--color-ink-muted)" data-catalog-picked-count aria-live="polite"></span>
                    </div>
                @endif
                <div class="grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4" data-catalog-grid>
                    @forelse ($models as $m)
                        @php
                            $labels = $m->versions->pluck('label')->filter()->implode(' · ');
                            $mrps = $m->versions->pluck('mrp')->filter();
                            $colours = $m->versions->flatMap->colours->unique('label');
                        @endphp
                        <label class="relative flex cursor-pointer gap-3 rounded-(--radius-card) border border-(--color-border) p-3 hover:border-(--color-brand-500) has-[:checked]:border-(--color-brand-500) has-[:checked]:bg-(--color-badge-success-bg)" data-catalog-model="{{ $m->id }}">
                            <input type="checkbox" name="models[]" value="{{ $m->id }}" class="mt-1" aria-label="{{ $m->fullName() }}">
                            <span class="min-w-0 flex-1">
                                <span class="block text-xs text-(--color-ink-muted)">{{ $m->brand->name }} · {{ $m->category->name() }}</span>
                                <span class="block font-semibold">{{ $m->fullName() }}</span>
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
