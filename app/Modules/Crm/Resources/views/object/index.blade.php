{{-- নিজের ধরনের রেকর্ড — ধরনগুলো আর নতুন ধরন ([[CustomObjectController]]) --}}
@php
    $columns = [
        ['key' => 'name', 'label' => __('crm::object.name'),
         'render' => fn ($o) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('crm.object.show', $o->id)).'">'.e($o->name()).'</a>')],
        ['key' => 'links_to', 'label' => __('crm::object.links_to'), 'width' => '12rem', 'render' => fn ($o) => __('crm::object.links.'.$o->links_to)],
        ['key' => 'records', 'label' => __('crm::object.records'), 'numeric' => true, 'width' => '7rem', 'total' => 'quantity', 'raw' => fn ($o) => (string) ($counts[$o->id] ?? 0), 'render' => fn ($o) => (string) ($counts[$o->id] ?? 0)],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::object.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::object.title')" :subtitle="__('crm::object.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

<div class="mb-4" data-custom-objects>
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'name_za', 'newest'])" :title="__('crm::object.title')"
                          :columns="$columns" :search-placeholder="__('crm::object.name')" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$objects" :columns="$columns" :view-url="fn ($o) => route('crm.object.show', $o->id)" :empty="__('crm::object.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$objects" /></div>
    <x-ui.list-totals :rows="$objects" :columns="$columns" />
    </div>

    @if ($canDesign)
        <form method="POST" action="{{ route('crm.object.define') }}" data-boxed
              class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
            @csrf
            <h2 class="text-sm font-semibold sm:col-span-3">{{ __('crm::object.new') }}</h2>
            <x-ui.field name="name_en" :label="__('crm::object.name_en')" :value="old('name_en')" required />
            <x-ui.field name="name_bn" :label="__('crm::object.name_bn')" :value="old('name_bn')" />
            <x-ui.select name="links_to" :label="__('crm::object.links_to')" :selected="old('links_to', 'none')"
                         :options="collect(\App\Modules\Crm\Models\CustomObject::LINKS)->mapWithKeys(fn ($l) => [$l => __('crm::object.links.' . $l)])->all()" />
            <div class="sm:col-span-3">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            </div>
        </form>
    @endif
</x-layouts.app>
