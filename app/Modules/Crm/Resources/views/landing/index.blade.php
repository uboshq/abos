{{-- ল্যান্ডিং পেজ — কর্মীর দিক: পাতা, দেখা-লিড-হার, নতুন ([[LandingPageController]]) --}}
@php
    $columns = [
        ['key' => 'title', 'label' => __('crm::landing.page_title'), 'render' => fn ($p) => $p->title],
        ['key' => 'address', 'label' => __('crm::landing.address'), 'width' => '17rem',
         'render' => fn ($p) => $p->is_active ? new \Illuminate\Support\HtmlString('<span class="break-all text-xs">'.e(route('crm.landing.public', $p->slug)).'</span>') : '-'],
        ['key' => 'views', 'label' => __('crm::landing.views'), 'numeric' => true, 'width' => '6rem', 'total' => 'quantity', 'raw' => fn ($p) => (string) $stats[$p->id]['views'], 'render' => fn ($p) => (string) $stats[$p->id]['views']],
        ['key' => 'leads', 'label' => __('crm::landing.leads'), 'numeric' => true, 'width' => '6rem', 'total' => 'quantity', 'raw' => fn ($p) => (string) $stats[$p->id]['leads'], 'render' => fn ($p) => (string) $stats[$p->id]['leads']],
        ['key' => 'rate', 'label' => __('crm::landing.rate'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($p) => $stats[$p->id]['rate'] === null ? '-' : $stats[$p->id]['rate'].'%'],
        ['key' => 'sources', 'label' => __('crm::landing.sources'), 'wrap' => true, 'render' => fn ($p) => collect($stats[$p->id]['sources'])->map(fn ($n, $k) => $k.' '.$n)->implode(', ') ?: '-'],
        ['key' => 'state', 'label' => __('crm::landing.state'), 'width' => '7rem',
         'render' => fn ($p) => view('crm::partials.badge', ['tone' => $p->is_active ? 'success' : 'draft', 'text' => $p->is_active ? __('crm::page.state.on') : __('crm::landing.closed')])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::landing.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::landing.title')" :subtitle="__('crm::landing.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <div class="mb-4">
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest', 'name_az'])" :title="__('crm::landing.title')"
                          :columns="$columns" :search-placeholder="__('crm::landing.page_title')" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$pages" :columns="$columns" :row-menu="fn ($p) => view('crm::landing.row-menu', ['p' => $p, 'canManage' => $canManage])" :empty="__('crm::landing.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$pages" /></div>
    <x-ui.list-totals :rows="$pages" :columns="$columns" />
    <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('crm::landing.utm_help') }}</p>
    </div>

    @if ($canManage)
        <form method="POST" action="{{ route('crm.landing.store') }}" data-boxed
              class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
            @csrf
            <h2 class="text-sm font-semibold sm:col-span-2">{{ __('crm::landing.new') }}</h2>
            <x-ui.field name="title" :label="__('crm::landing.page_title')" :value="old('title')" required />
            <x-ui.select name="web_form_id" :label="__('crm::landing.form')" :options="$forms" :selected="old('web_form_id')" required />
            @if ($branches !== [])
                <x-ui.select name="branch_id" :label="__('crm::landing.branch')" :options="$branches" :selected="old('branch_id')" required />
            @endif
            <x-ui.field name="button_label" :label="__('crm::landing.button')" :value="old('button_label')" />
            <div class="block sm:col-span-2">
                <label for="crm-landing-index-intro" class="mb-1 block text-sm font-medium">{{ __('crm::landing.intro') }}</label>
                <textarea id="crm-landing-index-intro" name="intro" rows="4" maxlength="3000"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('intro') }}</textarea>
            </div>
            <div class="block sm:col-span-2">
                <label for="crm-landing-index-points" class="mb-1 block text-sm font-medium">{{ __('crm::landing.points') }}</label>
                <textarea id="crm-landing-index-points" name="points" rows="4" maxlength="1500"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('points') }}</textarea>
            </div>
            <div class="sm:col-span-2">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            </div>
        </form>
    @endif
</x-layouts.app>
