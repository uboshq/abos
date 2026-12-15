{{-- ⭐ ক্যাটালগ থেকে আনুন — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা পর্দা ১ ওকে): বাঁয়ে ছাঁকনি, ডানে মডেলের কার্ড, টিক দিয়ে বাছা।
     ⓘ জাভাস্ক্রিপ্ট ছাড়া: টিকগুলো একটা GET ফর্ম ("আনার আগে দেখুন"); "এই পাতার সবগুলো" আলাদা ফর্ম, পাতার সব মডেল লুকানো ঘরে। --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)';
    $chip = 'inline-flex items-center rounded-full border border-(--color-border) px-2 py-0.5 text-xs text-(--color-ink-muted)';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('inventory::catalog.title') }}</x-slot:title>

    {{-- ⓘ খোঁজা শেয়ার্ড টুলবারে (সব তালিকার মতো); বাঁয়ের ছাঁকনির ঘরগুলো form="list-form" দিয়ে একই GET ফর্মে — খুঁজলে বাছা ক্যাটাগরি-ব্র্যান্ড হারায় না --}}
    <form id="list-form" method="GET" action="{{ route('inventory.product.catalog.index') }}" class="contents">
        <x-ui.toolbar :title="__('inventory::catalog.title')" :subtitle="__('inventory::catalog.subtitle')" :search-placeholder="__('inventory::catalog.search')"
            :filter="false" :export="false" :print="false" :share="false" :density="false" :quiet="['category', 'brand', 'new']">
        </x-ui.toolbar>
    </form>

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">{{ $errors->first() }}</div>
    @endif

    <div class="grid gap-4 lg:grid-cols-[16rem_1fr]">
        <div class="{{ $card }} h-fit p-4" data-catalog-filters>
            {{-- ⭐ আপনার দোকানের ধরন — কোন দলের ক্যাটালগ (১৬ ডিসেম্বর ২০২৬) --}}
            @if ($groupList->count() > 1)
            <fieldset class="mb-4" data-catalog-groups>
                <legend class="text-xs font-semibold text-(--color-ink-muted)">{{ __('inventory::catalog.groups') }}</legend>
                @foreach ($groupList as $g)
                    <label class="mt-1 flex items-center gap-2 text-sm font-medium"><input type="checkbox" form="list-form" name="group[]" value="{{ $g->id }}" @checked(in_array($g->id, $groups, true))> {{ $g->name() }}</label>
                @endforeach
            </fieldset>
            @endif
            <fieldset>
                <legend class="text-xs font-semibold text-(--color-ink-muted)">{{ __('inventory::catalog.categories') }}</legend>
                @foreach ($categoryList as $c)
                    <label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" form="list-form" name="category[]" value="{{ $c->id }}" @checked(in_array($c->id, $categories, true))> {{ $c->name() }}</label>
                @endforeach
            </fieldset>

            <fieldset class="mt-4">
                <legend class="text-xs font-semibold text-(--color-ink-muted)">{{ __('inventory::catalog.brands') }}</legend>
                <div class="max-h-72 overflow-y-auto pr-1">
                    @foreach ($brandList as $b)
                        <label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" form="list-form" name="brand[]" value="{{ $b->id }}" @checked(in_array($b->id, $brands, true))> {{ $b->name }}</label>
                    @endforeach
                </div>
            </fieldset>

            <label class="mt-4 flex items-center gap-2 text-sm"><input type="checkbox" form="list-form" name="new" value="1" @checked($onlyNew)> {{ __('inventory::catalog.only_new') }}</label>

            <x-ui.button tone="secondary" type="submit" form="list-form" class="mt-4 w-full justify-center">{{ __('inventory::catalog.filter') }}</x-ui.button>
        </div>

        <div class="{{ $card }} overflow-hidden">
            <form id="catalog-pick" method="GET" action="{{ route('inventory.product.catalog.preview') }}">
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
                    @if ($models->isNotEmpty())
                        <form method="GET" action="{{ route('inventory.product.catalog.preview') }}" data-catalog-all>
                            @foreach ($models as $m)<input type="hidden" name="models[]" value="{{ $m->id }}">@endforeach
                            <x-ui.button tone="secondary" type="submit">{{ __('inventory::catalog.all_on_page', ['count' => $models->count()]) }}</x-ui.button>
                        </form>
                    @endif
                    <x-ui.button tone="primary" type="submit" form="catalog-pick">{{ __('inventory::catalog.see_before') }}</x-ui.button>
                </div>
            </div>

            <x-ui.pager :rows="$models" />
            <x-ui.list-totals :rows="$models" />
        </div>
    </div>
</x-layouts.app>
