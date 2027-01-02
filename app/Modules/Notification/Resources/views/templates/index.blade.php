{{--
    ⭐ টেমপ্লেটের তালিকা — কোড, নাম, শ্রেণি, প্রকাশিত সংস্করণ (মালিকের স্পেক §৪ "Templates", §৯গ; ধাপ ৩)।
--}}
@php
    // ⓘ ব্যাখ্যা নামের পাশে ⓘ-এ, "নতুন" মাথার সারিতে — কেবল তিন ABOS রূপে ([[AbosHead]]; মালিক, ২৪ নভেম্বর ২০২৬)
    $abosHead = \App\Core\Support\AbosHead::on();
    $columns = [
        ['key' => 'code', 'label' => __('notification::template.code'), 'width' => '12rem', 'render' => fn ($r) => (string) $r->code],
        ['key' => 'name', 'label' => __('notification::template.name'), 'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a href="'.e(route('notification.templates.edit', $r)).'" class="hover:underline">'.e($r->name).'</a>')],
        ['key' => 'category', 'label' => __('notification::template.category'), 'render' => fn ($r) => __('core.notify.category.'.$r->category)],
        ['key' => 'published', 'label' => __('notification::template.published'), 'render' => fn ($r) => $r->published ? 'v'.$r->published->version : __('notification::template.draft_only')],
        ['key' => 'versions', 'label' => __('notification::template.versions'), 'numeric' => true, 'render' => fn ($r) => (string) $r->versions_count],
    ];

    // ⭐ ছাঁকনি ডান পাশের প্যানেলে ([[Facets]]; মালিক, ২৪ নভেম্বর ২০২৬)
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('category', __('notification::template.category'),
            collect(\App\Core\Support\NotificationKinds::CATEGORIES)->mapWithKeys(fn ($c) => [$c => __('core.notify.category.'.$c)])->all(), __('core.notify.any')),
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('notification::template.title') }}</x-slot:title>

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div @class(['space-y-4' => ! $abosHead, 'overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)' => $abosHead]) @if ($abosHead) data-boxed @endif>
        <form id="list-form" method="GET" class="contents">
        <x-ui.toolbar :title="__('notification::template.title')" :info="__('notification::template.note')" :search-placeholder="__('notification::template.search')" :export="$abosHead" :share="false" :sort="$abosHead ? ['name' => __('notification::template.name'), 'code' => __('notification::template.code')] : []" :columns="$abosHead ? $columns : []" :facets="$facetPanel">
            @if ($abosHead)
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" :href="route('notification.templates.create')">{{ __('notification::template.new') }}</x-ui.button>
                </x-slot:actions>
            @endif
        </x-ui.toolbar>
        </form>

        @unless ($abosHead)
            <div class="flex items-center justify-between gap-2">
                <p class="text-sm text-(--color-ink-muted)">{{ __('notification::template.note') }}</p>
                <a href="{{ route('notification.templates.create') }}" class="shrink-0 rounded-(--radius-field) bg-(--color-brand-500) px-3 py-1.5 text-sm text-white">{{ __('notification::template.new') }}</a>
            </div>
        @endunless

        @if ($abosHead && (session('saved') || session('failed') || $errors->any()))
            <div class="px-3 pt-2">@include('notification::partials.flash')</div>
        @elseif (! $abosHead)
            @include('notification::partials.flash')
        @endif

        <div>
        @if ($rows->isEmpty())
            @if ($abosHead)
                <x-ui.empty-state :message="__('notification::template.empty')" />
            @else
                <p class="text-sm text-(--color-ink-muted)">{{ __('notification::template.empty') }}</p>
            @endif
        @else
            @if ($abosHead)
            <x-ui.table :view-url="fn ($r) => route('notification.templates.edit', $r)" :rows="$rows" :columns="$columns" :row-attributes="fn ($r) => ['data-template' => $r->id]" />
            @else
            <div class="overflow-x-auto">
                <table class="ui-grid">
                    <thead class="bg-(--color-surface-sunken) text-2xs text-(--color-ink-muted)">
                        <tr>
                            <th class="text-start">{{ __('notification::template.code') }}</th>
                            <th class="text-start">{{ __('notification::template.name') }}</th>
                            <th class="text-start">{{ __('notification::template.category') }}</th>
                            <th class="text-start">{{ __('notification::template.published') }}</th>
                            <th class="text-end">{{ __('notification::template.versions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $template)
                            <tr class="border-t border-(--color-border)" data-template="{{ $template->id }}">
                                <td class="font-mono text-2xs">{{ $template->code }}</td>
                                <td><a href="{{ route('notification.templates.edit', $template) }}" class="hover:underline">{{ $template->name }}</a></td>
                                <td class="text-2xs">{{ __('core.notify.category.'.$template->category) }}</td>
                                <td class="text-2xs">{{ $template->published ? 'v'.$template->published->version : __('notification::template.draft_only') }}</td>
                                <td class="text-end text-2xs tabular-nums">{{ $template->versions_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        @endif
        </div>

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
