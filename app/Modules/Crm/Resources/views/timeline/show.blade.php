{{-- ⭐ ৪৮ — গ্রাহকের পুরো টাইমলাইন: ধরন আর তারিখে ছাঁকা, পাতায় পাতায় ([[CustomerTimelineController]]) --}}
@php
    $columns = [
        ['key' => 'when', 'label' => __('crm::timeline.when'), 'width' => '11rem', 'render' => fn ($e) => $e->at->format('d M Y, H:i')],
        ['key' => 'what', 'label' => __('crm::timeline.what'), 'render' => fn ($e) => view('crm::timeline.what', ['e' => $e])],
        ['key' => 'paper', 'label' => __('crm::timeline.paper'), 'width' => '9rem', 'render' => fn ($e) => $e->documentNo ?? '—'],
        // ⓘ টাকা বা পয়েন্ট (ধরন ধরে) — এক এককের নয়, তাই যোগ নেই
        ['key' => 'amount', 'label' => __('crm::timeline.amount'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($e) => $e->amount === null ? '—' : rtrim(rtrim($e->amount, '0'), '.')],
        ['key' => 'about', 'label' => __('crm::timeline.about'), 'wrap' => true, 'render' => fn ($e) => $e->note ?? ''],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::timeline.panel_title') }} — {{ $customer->nameWithPoint() }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — গ্রাহক · ছাপা (?print=1 নিজে ছাপে); House-Rules (ba3) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.open_customer'), 'url' => route('customer.show', $customer), 'icon' => 'person'],
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
        ]" :title="__('crm::timeline.panel_title')" :subtitle="$customer->nameWithPoint()" />
    </x-slot:header>
    <x-ui.errors />
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    <p data-timeline-totals class="mb-2 text-sm">{{ __('crm::timeline.total_rows', ['n' => $totals['rows']]) }}</p>

    <div class="mb-4">
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — প্যানেলে ধরন আর তারিখ, বার (কলাম), ⋮ থেকে কাগজ বা গ্রাহক খোলা, পাতা, সর্বমোট (ba3, 20 Dec 2026) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" action="{{ route('crm.timeline.show', $customer->id) }}" class="contents" data-timeline-filter>
            <x-ui.toolbar :facets="$filters" :title="__('crm::timeline.panel_title')" :columns="$columns" :share="false" :print="false" :search="false" />
        </form>
        <x-ui.table :rows="$entries" :columns="$columns" :row-attributes="fn ($e) => ['data-timeline-kind' => $e->kind]"
                    :row-menu="fn ($e) => view('crm::timeline.row-menu', ['e' => $e, 'customer' => $customer])" :empty="__('crm::timeline.panel_none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$entries" /></div>
    <x-ui.list-totals :rows="$entries" />
    </div>
</x-layouts.app>
