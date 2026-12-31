{{--
    উদ্ধৃতির সংস্করণ — যে উদ্ধৃতির নতুন সংস্করণ হয়েছে, মূল ধরে এক সারি।

    ⭐ মালিকের আন্তর্জাতিক পরিকল্পনা, ৪ অক্টোবর ২০২৬ — মেনুর "উদ্ধৃতির সংশোধন" এখন এই পাতা। একই মূল নম্বর, শেষে
    -R১, -R২ …; পুরনোগুলো কেবল পড়ার জন্য। ⓘ প্রতিটা সারি এক লাইনে একটা কথা (মালিকের পর্দা ডান দিক কাটে, ১ অক্টোবর ২০২৬),
    আর "সংস্করণ তুলনা" — পুরো ইতিহাস পাশাপাশি এক চাপে।
--}}
@php
    $abosHead = \App\Core\Support\AbosHead::on();
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::dates(__('core.list_filter.date'))]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::quotation.revisions.title') }}</x-slot:title>

    @unless ($abosHead)
    <x-slot:header>
        <x-ui.page-header :title="__('sales::quotation.revisions.title')" :subtitle="__('sales::quotation.revisions.note')">
            @can('create', \App\Modules\Sales\Models\SalesQuotation::class)
                <x-slot:actions><x-ui.button tone="primary" icon="plus" :href="route('sales.quotation.create')">{{ __('sales::quotation.action.new') }}</x-ui.button></x-slot:actions>
            @endcan
        </x-ui.page-header>
    </x-slot:header>
    @endunless

    <x-ui.filter-layout :filters="$abosHead ? $facetPanel : \App\Core\ListFilter\Facets::panel([])" form="list-form">
    <section data-boxed data-revision-families
             class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        @if ($abosHead)
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('sales::quotation.revisions.title')" :info="__('sales::quotation.revisions.note')"
                              :search-placeholder="__('sales::quotation.search')" :export="false" :share="false" :facets="$facetPanel" />
            </form>
        @else
        <form method="GET" action="{{ route('sales.quotation.revisions') }}" class="flex flex-wrap items-end gap-2 border-b border-(--color-border) p-4">
            <x-ui.field name="q" :label="__('sales::quotation.search')" :value="$q" />
            <x-ui.button type="submit" tone="secondary">{{ __('core.action.search') }}</x-ui.button>
        </form>
        @endif

        @if ($roots->isEmpty())
            @if ($abosHead)
                <x-ui.empty-state :message="$q ? __('core.empty.no_results') : __('sales::quotation.revisions.empty')" />
            @else
                <p class="p-4 text-sm text-(--color-ink-muted)">{{ $q ? __('core.empty.no_results') : __('sales::quotation.revisions.empty') }}</p>
            @endif
        @else
            <ul class="divide-y divide-(--color-border)">
                @foreach ($roots as $root)
                    @php($current = $latest->get($root->id))
                    <li data-family="{{ $root->id }}" class="px-4 py-3 text-sm">
                        <span class="block">
                            <span class="text-(--color-ink-muted)">{{ __('sales::quotation.revisions.base_no') }}:</span>
                            @include('sales::components.doc-link', ['document' => $root, 'route' => 'sales.quotation.show'])
                        </span>
                        <span class="block">{{ $root->customer?->nameWithPoint() }}</span>
                        <span class="block">
                            <span class="text-(--color-ink-muted)">{{ __('sales::quotation.revisions.count') }}:</span>
                            <span class="num">{{ (int) ($current?->revision_no ?? 0) }}</span>
                        </span>
                        @if ($current)
                            <span class="block">
                                <span class="text-(--color-ink-muted)">{{ __('sales::quotation.revisions.latest') }}:</span>
                                @include('sales::components.doc-link', ['document' => $current, 'route' => 'sales.quotation.show'])
                                · {{ \App\Core\Support\Money::format($current->total) }}
                            </span>
                            <span class="block">@include('sales::quotation.partials.status', ['quotation' => $current])</span>
                        @endif
                        <span class="mt-2 block">
                            <x-ui.button tone="secondary" :href="route('sales.quotation.compare', ['family' => $root->id])">
                                {{ __('sales::quotation.action.compare') }}
                            </x-ui.button>
                        </span>
                    </li>
                @endforeach
            </ul>

            <x-ui.pager :rows="$roots" />
        @endif
        <x-ui.list-totals :rows="$roots" />
    </section>
    </x-ui.filter-layout>
</x-layouts.app>
