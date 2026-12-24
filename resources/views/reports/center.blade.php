{{--
    রিপোর্ট সেন্টার — সব মডিউলের রিপোর্ট এক পাতায়, মডিউল ধরে (রিপোর্ট সেন্টার ধাপ ১, ২ অক্টোবর ২০২৬)।

    ⓘ পাতাটা একটা মানচিত্র (`x-ui.site-map`, [[MapEngine]]) — অর্থের মানচিত্রের সাথে একই আঁকা। উপরে নিজের প্রিয়
    রিপোর্ট, তারপর মডিউলের কার্ড। ⛔ "বাকি" লাইন কেবল মালিক/অ্যাডমিন দেখেন; বাকিরা কেবল যা খোলে।
--}}
@php
    $pageTitle = $module === null ? __('report_center.title') : __('report_center.module_title', ['module' => $module['label']]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $pageTitle }}</x-slot:title>

    <x-ui.site-map :map="$map"
                   :title="$pageTitle"
                   :subtitle="$module === null ? __('report_center.subtitle') : __('report_center.module_subtitle')"
                   :done-label="__('report_center.lines_done')"
                   :reconciled-on="$reconciledOn">

        {{-- ⭐ খোঁজা আর মডিউল বাছাই (মালিক, ২৪ ডিসেম্বর ২০২৬: "এই রিপোর্টগুলো থেকে সার্চ করে বাছা যায়") — লেখা মাত্র তালিকা
             ছোট হয় ([[report-finder.js]]), বানান একটু ভুলেও কাছেরটা; Enter চাপলে প্রথমটা খোলে --}}
        <section data-boxed data-report-finder-bar
                 class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3">
            <label for="report-finder" class="mb-1 block text-sm font-semibold">{{ __('report_center.search') }}</label>
            <input id="report-finder" type="search" autocomplete="off" data-report-finder autofocus
                   placeholder="{{ __('report_center.search_hint') }}"
                   class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2">

            @if (count($chips) > 1)
                <nav class="mt-3 flex flex-wrap gap-1.5" aria-label="{{ __('report_center.all_modules') }}" data-report-modules>
                    <a href="{{ route('reports.center') }}" @if ($module === null) aria-current="page" @endif
                       @class(['rounded-full border px-3 py-1 text-sm',
                               'border-(--color-brand-600) bg-(--color-brand-50) font-semibold text-(--color-brand-700)' => $module === null,
                               'border-(--color-border) text-(--color-link) hover:bg-(--color-surface-sunken)' => $module !== null])>{{ __('report_center.all_modules') }}</a>
                    @foreach ($chips as $chip)
                        @php $on = $module !== null && $module['code'] === $chip['code']; @endphp
                        <a href="{{ route('reports.center', ['module' => $chip['code']]) }}" data-report-module="{{ $chip['code'] }}"
                           @if ($on) aria-current="page" @endif
                           @class(['rounded-full border px-3 py-1 text-sm',
                                   'border-(--color-brand-600) bg-(--color-brand-50) font-semibold text-(--color-brand-700)' => $on,
                                   'border-(--color-border) text-(--color-link) hover:bg-(--color-surface-sunken)' => ! $on])>{{ $chip['title'] }}</a>
                    @endforeach
                </nav>
            @endif

            <p class="mt-3 text-sm text-(--color-ink-muted)" data-report-none hidden role="status">{{ __('report_center.no_match') }}</p>
        </section>

        {{-- ⭐ আমার প্রিয় — রিপোর্টের পাতায় "এই দৃশ্যটা রেখে দিন" দিয়ে রাখা, ছাঁকনিসহ --}}
        <section data-boxed data-favourites
                 class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border)
                        bg-(--color-surface-card)">
            <h2 class="flex items-baseline gap-2 border-b border-(--color-border) bg-(--color-section-head) px-3 py-2">
                <span class="font-semibold">{{ __('report_center.favourites') }}</span>
            </h2>

            @if ($favourites === [])
                <p class="px-3 py-2 text-sm text-(--color-ink-muted)">{{ __('report_center.no_favourites') }}</p>
            @else
                <ul class="divide-y divide-(--color-border)">
                    @foreach ($favourites as $favourite)
                        {{-- ⓘ এক লাইনে নাম, পরের লাইনে কোন রিপোর্ট — সরু পর্দায় কিছুই কাটে না --}}
                        <li class="flex flex-wrap items-baseline gap-x-2 gap-y-1 px-3 py-1.5 text-sm">
                            <span class="text-(--color-brand-500)" aria-hidden="true">★</span>
                            <a href="{{ $favourite['url'] }}" data-favourite
                               class="min-w-0 flex-1 truncate text-(--color-link) hover:underline">{{ $favourite['name'] }}</a>
                            <span class="shrink-0 text-2xs text-(--color-ink-muted)">{{ $favourite['report'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </x-ui.site-map>
</x-layouts.app>
