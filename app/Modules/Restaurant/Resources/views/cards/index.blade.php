{{--
    ⭐ মেনু ব্যবস্থাপনা — কার্ডের তালিকা (মালিক, ১৭ ডিসেম্বর ২০২৬; [[MenuCardController]])।
    প্রতিটা সারি নিজেই ফর্ম: নাম, শাখা, পথ, দিন, সময়, চালু। ⓘ Alpine নেই — CSP-নিরাপদ।
--}}
@php
    // ⓘ কার্ডের ঘর সারির ভেতরেই — প্রতিটা সারির নিজের ফর্ম (`card-{id}`); যার চাবি নেই সে কেবল পড়ে
    $cell = fn (string $which) => fn ($c) => view('restaurant::cards._cell', ['c' => $c, 'which' => $which, 'branches' => $branches, 'channels' => $channels, 'canManage' => $canManage, 'openNow' => $openNow]);
    $columns = [
        ['key' => 'code', 'label' => __('restaurant::cards.code'), 'width' => '8rem', 'render' => $cell('code')],
        ['key' => 'name', 'label' => __('restaurant::cards.name_bn').' / '.__('restaurant::cards.name_en'), 'width' => '12rem', 'render' => $cell('name')],
        ['key' => 'branch', 'label' => __('restaurant::cards.branch'), 'width' => '10rem', 'render' => $cell('branch')],
        ['key' => 'channel', 'label' => __('restaurant::cards.channel'), 'width' => '9rem', 'render' => $cell('channel')],
        ['key' => 'days', 'label' => __('restaurant::cards.days'), 'width' => '12rem', 'render' => $cell('days')],
        ['key' => 'hours', 'label' => __('restaurant::cards.hours'), 'width' => '12rem', 'render' => $cell('hours')],
        ['key' => 'items', 'label' => __('restaurant::cards.items'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($c) => $c->items_count],
        ['key' => 'active', 'label' => __('restaurant::cards.active'), 'width' => '7rem', 'render' => $cell('active')],
        ['key' => 'save', 'label' => __('restaurant::cards.save'), 'width' => '6rem', 'render' => $cell('save')],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.menu_cards') }}</x-slot:title>

    <x-ui.page-header :title="__('restaurant::menu.menu_cards')" :subtitle="__('restaurant::cards.lead')" />

    <div class="space-y-4" data-menu-cards>
        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
        <div data-boxed data-card-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('restaurant::menu.menu_cards')" :count="(string) $cards->total()" :columns="$columns" search :search-placeholder="__('restaurant::cards.code')"
                    :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['code', 'name', 'recent'])" :facets="$filters" />
            </form>
            @if ($canManage)
                @foreach ($cards as $c)
                    <form id="card-{{ $c->id }}" method="POST" action="{{ route('restaurant.card.update', $c->id) }}">@csrf @method('PUT')</form>
                @endforeach
            @endif
            <x-ui.table :empty="__('restaurant::cards.none')" :rows="$cards" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                        :row-attributes="fn ($c) => ['data-card-row' => $c->code]"
                        :row-menu="fn ($c) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::card($c)])" />
            <x-ui.list-totals :rows="$cards" />
            <x-ui.pager :rows="$cards" />
        </div>
        </x-ui.filter-layout>

        @if ($canManage)
            <form method="POST" action="{{ route('restaurant.card.store') }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4" data-card-new>
                @csrf
                <h2 class="font-semibold sm:col-span-4">{{ __('restaurant::cards.add') }}</h2>
                <x-ui.field id="new-card-code" name="code" required maxlength="20" class="uppercase" :label="__('restaurant::cards.code')" />
                <x-ui.field id="new-card-bn" name="name_bn" maxlength="80" :label="__('restaurant::cards.name_bn')" />
                <x-ui.field id="new-card-en" name="name_en" required maxlength="80" :label="__('restaurant::cards.name_en')" />
                <x-ui.select id="new-card-branch" name="branch_id" :label="__('restaurant::cards.branch')" :placeholder="__('restaurant::cards.all_branches')"
                    :options="$branches->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all()" />
                <x-ui.select id="new-card-channel" name="channel" :label="__('restaurant::cards.channel')"
                    :options="collect($channels)->mapWithKeys(fn ($ch) => [$ch => __('restaurant::cards.channel_'.$ch)])->all()" />
                <fieldset class="flex flex-wrap items-end gap-2 text-sm sm:col-span-2">
                    <legend class="mb-1 font-medium">{{ __('restaurant::cards.days') }}</legend>
                    @for ($d = 1; $d <= 7; $d++)
                        <label class="flex items-center gap-1"><input type="checkbox" name="days[]" value="{{ $d }}" checked>{{ __('restaurant::cards.day_'.$d) }}</label>
                    @endfor
                </fieldset>
                <x-ui.field id="new-card-start" name="starts_at" type="time" :label="__('restaurant::cards.starts_at')" />
                <x-ui.field id="new-card-end" name="ends_at" type="time" :label="__('restaurant::cards.ends_at')" />
                <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('restaurant::cards.add') }}</x-ui.button></div>
            </form>
        @endif
    </div>
</x-layouts.app>
