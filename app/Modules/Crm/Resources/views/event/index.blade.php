{{-- ইভেন্ট আর ওয়েবিনার — তালিকা আর নতুন ([[EventController]]) --}}
@php
    $columns = [
        ['key' => 'when', 'label' => __('crm::event.when'), 'width' => '10rem', 'render' => fn ($e) => $e->starts_at->format('d M Y, H:i')],
        ['key' => 'title', 'label' => __('crm::event.event_title'),
         'render' => fn ($e) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('crm.event.show', $e->id)).'">'.e($e->title).'</a>')],
        ['key' => 'signed_up', 'label' => __('crm::event.signed_up'), 'numeric' => true, 'width' => '7rem', 'total' => 'quantity', 'raw' => fn ($e) => (string) ($counts[$e->id] ?? 0), 'render' => fn ($e) => (string) ($counts[$e->id] ?? 0)],
        ['key' => 'seats', 'label' => __('crm::event.seats'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($e) => (string) ($e->seats ?? '-')],
        ['key' => 'state', 'label' => __('crm::event.state'), 'width' => '7rem',
         'render' => fn ($e) => view('crm::partials.badge', ['tone' => $e->is_open && $e->ends_at->isFuture() ? 'success' : 'draft', 'text' => $e->is_open && $e->ends_at->isFuture() ? __('crm::event.open') : __('crm::event.closed')])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::event.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::event.title')" :subtitle="__('crm::event.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

<div class="mb-4" data-events>
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest', 'name_az'])" :title="__('crm::event.title')"
                          :columns="$columns" :search-placeholder="__('crm::event.event_title')" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$events" :columns="$columns" :view-url="fn ($e) => route('crm.event.show', $e->id)" :empty="__('crm::event.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$events" /></div>
    <x-ui.list-totals :rows="$events" :columns="$columns" />
    </div>

    @if ($canManage)
        <form method="POST" action="{{ route('crm.event.store') }}" data-boxed
              class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
            @csrf
            <h2 class="text-sm font-semibold sm:col-span-2">{{ __('crm::event.new') }}</h2>
            <x-ui.field name="title" :label="__('crm::event.event_title')" :value="old('title')" required />
            @if ($branches !== [])
                <x-ui.select name="branch_id" :label="__('crm::event.branch')" :options="$branches" :selected="old('branch_id')" required />
            @endif
            <x-ui.field name="starts_at" type="datetime-local" :label="__('crm::event.starts')" :value="old('starts_at')" required />
            <x-ui.field name="ends_at" type="datetime-local" :label="__('crm::event.ends')" :value="old('ends_at')" required />
            <x-ui.field name="place" :label="__('crm::event.place')" :value="old('place')" />
            <x-ui.field name="online_link" :label="__('crm::event.online_link')" :value="old('online_link')" />
            <x-ui.field name="seats" type="number" min="1" :label="__('crm::event.seats')" :value="old('seats')" />
            <div class="block sm:col-span-2">
                <label for="crm-event-index-about" class="mb-1 block text-sm font-medium">{{ __('crm::event.about') }}</label>
                <textarea id="crm-event-index-about" name="about" rows="4" maxlength="3000"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('about') }}</textarea>
            </div>
            <div class="sm:col-span-2">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            </div>
        </form>
    @endif
</x-layouts.app>
