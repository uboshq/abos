{{-- বুকিং লিংক — কর্মীর দিক: লিংক, সামনের সাক্ষাৎ, নতুন লিংক ([[BookingPageController]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
@php
    $columns = [
        ['key' => 'title', 'label' => __('crm::booking.link_title'), 'render' => fn ($p) => $p->title],
        ['key' => 'owner', 'label' => __('crm::booking.owner'), 'width' => '10rem', 'render' => fn ($p) => $owners[$p->owner_user_id] ?? '-'],
        ['key' => 'when_open', 'label' => __('crm::booking.when_open'), 'wrap' => true,
         'render' => fn ($p) => collect($p->weekdays)->map(fn ($d) => __('crm::booking.day.'.$d))->implode(', ').' · '.$p->day_start.'–'.$p->day_end.' · '.__('crm::booking.minutes', ['n' => $p->duration_minutes])],
        ['key' => 'address', 'label' => __('crm::booking.address'), 'width' => '17rem',
         'render' => fn ($p) => $p->is_active ? new \Illuminate\Support\HtmlString('<span class="break-all text-xs">'.e(route('crm.book.public', $p->token)).'</span>') : '-'],
        ['key' => 'state', 'label' => __('crm::booking.state'), 'width' => '7rem',
         'render' => fn ($p) => view('crm::partials.badge', ['tone' => $p->is_active ? 'success' : 'draft', 'text' => $p->is_active ? __('crm::page.state.on') : __('crm::booking.closed')])],
    ];
    $upcomingColumns = [
        ['key' => 'when', 'label' => __('crm::booking.when'), 'width' => '10rem', 'render' => fn ($b) => $b->starts_at->format('d M Y, H:i')],
        ['key' => 'who', 'label' => __('crm::booking.who'),
         'render' => fn ($b) => new \Illuminate\Support\HtmlString(e($b->name).' <span class="text-(--color-ink-muted)">'.e((string) ($b->phone !== null ? $fieldGuard->phone($b->phone) : $fieldGuard->email($b->email))).'</span>')],
        ['key' => 'link', 'label' => __('crm::booking.link_title'), 'width' => '12rem', 'render' => fn ($b) => $titles[$b->page_id] ?? '-'],
        ['key' => 'cancel', 'label' => __('crm::booking.cancel'), 'width' => '18rem', 'render' => fn ($b) => view('crm::booking.cancel-cell', ['b' => $b])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::booking.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::booking.title')" :subtitle="__('crm::booking.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

<div class="mb-4" data-pages>
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'newest', 'oldest'])" :title="__('crm::booking.links')"
                          :columns="$columns" :search-placeholder="__('crm::booking.link_title')" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$pages" :columns="$columns" :row-menu="fn ($p) => view('crm::booking.row-menu', ['p' => $p])" :empty="__('crm::booking.no_links')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$pages" /></div>
    <x-ui.list-totals :rows="$pages" :columns="$columns" />
    </div>

    {{-- ⓘ সামনের সাক্ষাৎ — একই পাতার দ্বিতীয় তালিকা; বাতিলের কারণ সারিতেই লেখা হয়, ⋮ থেকে লিড খোলা --}}
    <section data-boxed class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)" data-upcoming>
        <h2 class="px-4 pt-3 pb-2 text-sm font-semibold">{{ __('crm::booking.upcoming') }}</h2>
        <x-ui.table :rows="$upcoming" :columns="$upcomingColumns" :view-url="fn ($b) => $b->lead_id !== null ? route('sales.lead.show', $b->lead_id) : null" :empty="__('crm::booking.no_upcoming')" />
    </section>

    <form method="POST" action="{{ route('crm.booking.store') }}" data-boxed
          class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
        @csrf
        <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::booking.new_link') }}</h2>
        <x-ui.field name="title" :label="__('crm::booking.link_title')" :value="old('title')" required />
        @if (count($people) > 1)
            <x-ui.select name="owner_user_id" :label="__('crm::booking.owner')" :options="$people" :selected="old('owner_user_id', auth()->id())" />
        @endif
        @if ($branches !== [])
            <x-ui.select name="branch_id" :label="__('crm::booking.branch')" :options="$branches" :selected="old('branch_id')" required />
        @endif
        <x-ui.field name="duration_minutes" type="number" min="10" max="240" :label="__('crm::booking.duration')" :value="old('duration_minutes', 30)" />
        <x-ui.field name="buffer_minutes" type="number" min="0" max="120" :label="__('crm::booking.buffer')" :value="old('buffer_minutes', 0)" />
        <x-ui.field name="day_start" type="time" :label="__('crm::booking.day_start')" :value="old('day_start', '10:00')" />
        <x-ui.field name="day_end" type="time" :label="__('crm::booking.day_end')" :value="old('day_end', '17:00')" />
        <x-ui.field name="notice_hours" type="number" min="0" max="168" :label="__('crm::booking.notice')" :value="old('notice_hours', 4)" />
        <x-ui.field name="horizon_days" type="number" min="1" max="60" :label="__('crm::booking.horizon')" :value="old('horizon_days', 14)" />
        <x-ui.field name="per_day_limit" type="number" min="1" max="50" :label="__('crm::booking.per_day')" :value="old('per_day_limit', 8)" />
        <x-ui.field name="location" :label="__('crm::booking.location')" :value="old('location')" />
        <fieldset class="sm:col-span-2 xl:col-span-3">
            <legend class="mb-1 text-sm font-medium">{{ __('crm::booking.weekdays') }}</legend>
            <div class="flex flex-wrap gap-3">
                @foreach ($days as $d)
                    <label class="flex items-center gap-1 text-sm">
                        <input type="checkbox" name="weekdays[]" value="{{ $d }}" @checked(in_array($d, array_map('intval', (array) old('weekdays', [0, 1, 2, 3, 4, 6])), true))>
                        {{ __('crm::booking.day.' . $d) }}
                    </label>
                @endforeach
            </div>
        </fieldset>
        <div class="sm:col-span-2 xl:col-span-3">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
