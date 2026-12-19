{{-- ⭐ বিউটি — চেকলিস্টের ছাঁচ ([[ShopCheckController::lists()]]): ম্যানেজার প্রশ্নের তালিকা বানান, চালু/বন্ধ করেন (§13-90) --}}
@php
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $columns = [
        ['key' => 'name', 'label' => __('beauty::shopfloor.f.name'), 'width' => '16rem'],
        ['key' => 'kind', 'label' => __('beauty::shopfloor.f.kind'), 'width' => '9rem', 'render' => fn ($r) => __('beauty::shopfloor.kinds.'.$r->kind)],
        ['key' => 'item_count', 'label' => __('beauty::shopfloor.f.item_count'), 'width' => '6rem', 'numeric' => true, 'render' => fn ($r) => count((array) $r->items)],
        ['key' => 'active', 'label' => __('beauty::shopfloor.f.active'), 'width' => '7rem',
         'render' => fn ($r) => view('beauty::shop-floor._badge', ['tone' => $r->active ? 'success' : 'draft', 'text' => __($r->active ? 'beauty::shopfloor.yes' : 'beauty::shopfloor.no')])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::shopfloor.lists_title') }}</x-slot:title>
    <x-ui.errors />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-shop-checklists class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::shopfloor.lists_title')" :count="(string) $rows->total()" :columns="$columns" :search="false"
                :sort="['name' => __('beauty::lists.sort.name'), 'recent' => __('beauty::lists.sort.recent')]" :facets="$filters" view>
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" href="#checklist-new">{{ __('beauty::shopfloor.new_list') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :grid="request('view') === 'grid'" :empty="__('beauty::shopfloor.no_lists')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::shopChecklist($r)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>

    <section id="checklist-new" data-boxed data-shop-checklist-new class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('beauty::shopfloor.new_list') }}</h2>
        <form method="POST" action="{{ route('beauty.shop_check.lists.store') }}" class="grid gap-3 sm:grid-cols-2">
            @csrf
            <x-ui.select name="kind" :label="__('beauty::shopfloor.f.kind')" :selected="old('kind', 'open')" required
                :options="collect(\App\Modules\Beauty\Models\ShopFloor\ShopChecklist::KINDS)->mapWithKeys(fn ($k) => [$k => __('beauty::shopfloor.kinds.'.$k)])->all()" />
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::shopfloor.f.name') }}</span><input name="name" required maxlength="120" value="{{ old('name') }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1 sm:col-span-2"><span class="font-medium">{{ __('beauty::shopfloor.f.items_help') }}</span>
                <textarea name="items" required rows="8" maxlength="4000" class="{{ $field }}">{{ old('items') }}</textarea></label>
            <div class="sm:col-span-2"><x-ui.button type="submit" tone="primary">{{ __('beauty::shopfloor.save') }}</x-ui.button></div>
        </form>
    </section>
</x-layouts.app>
