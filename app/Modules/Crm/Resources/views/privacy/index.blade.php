{{-- গ্রাহকের ব্যক্তিগত তথ্যের অনুরোধ — খাতা আর নতুন ([[PersonalDataController]]) --}}
@php
    $columns = [
        ['key' => 'request_no', 'label' => __('crm::privacy.no'), 'width' => '9rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(
             '<a class="text-(--color-link) hover:underline" href="' . e(route('crm.privacy.show', $r->id)) . '">' . e($r->request_no) . '</a>')],
        ['key' => 'customer', 'label' => __('crm::privacy.customer'), 'render' => fn ($r) => $names[(int) $r->customer_id] ?? '-'],
        ['key' => 'kind', 'label' => __('crm::privacy.kind'), 'width' => '8rem', 'render' => fn ($r) => __('crm::privacy.kinds.' . $r->kind)],
        ['key' => 'status', 'label' => __('crm::privacy.status_label'), 'width' => '9rem', 'render' => fn ($r) => __('crm::privacy.status.' . $r->status)],
        ['key' => 'created_at', 'label' => __('crm::privacy.when'), 'width' => '9rem', 'render' => fn ($r) => $r->created_at?->format('d M Y')],
    ];
    $vias = collect(\App\Modules\Crm\Services\PersonalData::VIAS)->mapWithKeys(fn ($v) => [$v => __('crm::privacy.vias.' . $v)])->all();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::privacy.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::privacy.title')" :subtitle="__('crm::privacy.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <form method="POST" action="{{ route('crm.privacy.store') }}" data-boxed
          class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-4">
        @csrf
        <x-ui.select name="customer_id" id="privacy-customer" :label="__('crm::privacy.customer')" required :options="$customers->all()" :selected="old('customer_id')" />
        <x-ui.select name="kind" id="privacy-kind" :label="__('crm::privacy.kind')" required :options="__('crm::privacy.kinds')" :selected="old('kind')" />
        <x-ui.select name="asked_via" id="privacy-via" :label="__('crm::privacy.asked_via')" required :options="$vias" :selected="old('asked_via')" />
        <x-ui.field name="note" :label="__('crm::privacy.note_label')" :value="old('note')" />
        <div class="sm:col-span-2 xl:col-span-4">
            <x-ui.button type="submit" tone="primary">{{ __('crm::privacy.open') }}</x-ui.button>
        </div>
    </form>

    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল, বার (খোঁজা, সাজানো, কলাম), পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])" :title="__('crm::privacy.title')"
                          :columns="$columns" :search-placeholder="__('crm::privacy.no')" :share="false" :print="false" />
        </form>
        <x-ui.table :view-url="fn ($r) => route('crm.privacy.show', $r->id)" :rows="$requests" :columns="$columns" :empty="__('crm::privacy.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$requests" /></div>
    <x-ui.list-totals :rows="$requests" :columns="$columns" />
</x-layouts.app>
