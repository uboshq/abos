{{--
    ⭐ নিয়মের তালিকা — কোন ঘটনায়, কোন শর্তে, কার কাছে; চালু কি না, কোন সংস্করণ (মালিকের স্পেক §৪ "Rules", §৮; ধাপ ৩)।
--}}
@php
    // ⭐ ছাঁকনি ডান পাশের প্যানেলে — আগের ঘরগুলো, একই চাবি (মালিক, ২৩ নভেম্বর ২০২৬; [[Facets]])
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('module', __('notification::rule.module'),
            collect($modules)->mapWithKeys(fn ($m) => [$m => \App\Core\Support\NotificationKinds::sourceLabel($m)])->all(), __('core.notify.any')),
        \App\Core\ListFilter\Facets::pick('state', __('notification::rule.state'),
            collect(['active', 'inactive'])->mapWithKeys(fn ($s) => [$s => __('notification::rule.states.'.$s)])->all(), __('core.notify.any')),
    ]);
@endphp
@php
    // ⓘ ব্যাখ্যা নামের পাশে ⓘ-এ, "নতুন" মাথার সারিতে — কেবল তিন ABOS রূপে ([[AbosHead]]; মালিক, ২৪ নভেম্বর ২০২৬)
    $abosHead = \App\Core\Support\AbosHead::on();
    $columns = [
        ['key' => 'name', 'label' => __('notification::rule.name'), 'render' => fn ($r) => new \Illuminate\Support\HtmlString('<a href="'.e(route('notification.rules.edit', $r)).'" class="hover:underline">'.e($r->name).'</a>')],
        ['key' => 'event', 'label' => __('notification::rule.event'), 'wrap' => true, 'render' => fn ($r) => \App\Core\Support\NotificationKinds::sourceLabel($r->module).' · '.__(\App\Core\Support\NotificationKinds::all()[$r->event] ?? $r->event)],
        ['key' => 'conditions', 'label' => __('notification::rule.conditions'), 'render' => fn ($r) => (string) count((array) $r->conditions)],
        ['key' => 'priority', 'label' => __('notification::rule.priority'), 'render' => fn ($r) => $r->priority ? __('core.notify.priority.'.$r->priority) : __('notification::rule.as_module')],
        ['key' => 'template', 'label' => __('notification::rule.template'), 'render' => fn ($r) => $r->template?->name ?? __('notification::rule.as_module')],
        ['key' => 'state', 'label' => __('notification::rule.state'), 'render' => fn ($r) => __('notification::rule.states.'.($r->is_active ? 'active' : 'inactive'))],
        ['key' => 'version', 'label' => __('notification::rule.version'), 'numeric' => true, 'render' => fn ($r) => 'v'.$r->version],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('notification::rule.title') }}</x-slot:title>

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div @class(['space-y-4' => ! $abosHead, 'overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)' => $abosHead]) @if ($abosHead) data-boxed @endif>
        <form id="list-form" method="GET" class="contents">
        <x-ui.toolbar :title="__('notification::rule.title')" :info="__('notification::rule.note')" :search-placeholder="__('notification::rule.search')" :export="$abosHead" :share="false" :sort="$abosHead ? ['event' => __('notification::rule.event'), 'name' => __('notification::rule.name')] : []" :columns="$abosHead ? $columns : []" :facets="$facetPanel">
            @if ($abosHead)
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" :href="route('notification.rules.create')">{{ __('notification::rule.new') }}</x-ui.button>
                </x-slot:actions>
            @endif
        </x-ui.toolbar>
        </form>

        @unless ($abosHead)
            <div class="flex items-center justify-between gap-2">
                <p class="text-sm text-(--color-ink-muted)">{{ __('notification::rule.note') }}</p>
                <a href="{{ route('notification.rules.create') }}" class="shrink-0 rounded-(--radius-field) bg-(--color-brand-500) px-3 py-1.5 text-sm text-white">{{ __('notification::rule.new') }}</a>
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
                <x-ui.empty-state :message="__('notification::rule.empty')" />
            @else
                <p class="text-sm text-(--color-ink-muted)">{{ __('notification::rule.empty') }}</p>
            @endif
        @else
            @if ($abosHead)
            <x-ui.table :view-url="fn ($r) => route('notification.rules.edit', $r)" :rows="$rows" :columns="$columns" :row-attributes="fn ($r) => ['data-rule' => $r->id]" />
            @else
            <div class="overflow-x-auto">
                <table class="ui-grid">
                    <thead class="bg-(--color-surface-sunken) text-2xs text-(--color-ink-muted)">
                        <tr>
                            <th class="text-start">{{ __('notification::rule.name') }}</th>
                            <th class="text-start">{{ __('notification::rule.event') }}</th>
                            <th class="text-start">{{ __('notification::rule.conditions') }}</th>
                            <th class="text-start">{{ __('notification::rule.priority') }}</th>
                            <th class="text-start">{{ __('notification::rule.template') }}</th>
                            <th class="text-start">{{ __('notification::rule.state') }}</th>
                            <th class="text-end">{{ __('notification::rule.version') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $rule)
                            <tr class="border-t border-(--color-border)" data-rule="{{ $rule->id }}">
                                <td><a href="{{ route('notification.rules.edit', $rule) }}" class="hover:underline">{{ $rule->name }}</a></td>
                                <td class="text-2xs">
                                    {{ \App\Core\Support\NotificationKinds::sourceLabel($rule->module) }} ·
                                    {{ __(\App\Core\Support\NotificationKinds::all()[$rule->event] ?? $rule->event) }}
                                </td>
                                <td class="text-2xs">{{ count((array) $rule->conditions) }}</td>
                                <td class="text-2xs">{{ $rule->priority ? __('core.notify.priority.'.$rule->priority) : __('notification::rule.as_module') }}</td>
                                <td class="text-2xs">{{ $rule->template?->name ?? __('notification::rule.as_module') }}</td>
                                <td class="text-2xs">{{ __('notification::rule.states.'.($rule->is_active ? 'active' : 'inactive')) }}</td>
                                <td class="text-end text-2xs tabular-nums">v{{ $rule->version }}</td>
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
