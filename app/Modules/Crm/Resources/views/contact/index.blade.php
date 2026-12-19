{{-- ⭐ CRM তৃতীয় ফাঁক ১১ — সব মানুষ, দেখার দেয়ালের ভিতরে ([[ContactController]], [[Contacts]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
@php
    $columns = [
        ['key' => 'name', 'label' => __('crm::contact.name'),
         'render' => fn ($c) => new \Illuminate\Support\HtmlString(e($c->name).($c->is_primary ? ' '.view('crm::partials.badge', ['text' => __('crm::contact.primary')])->render() : ''))],
        ['key' => 'job_title', 'label' => __('crm::contact.job_title'), 'width' => '10rem'],
        ['key' => 'phone', 'label' => __('crm::contact.phone'), 'width' => '9rem', 'render' => fn ($c) => $fieldGuard->phone($c->phone)],
        ['key' => 'email', 'label' => __('crm::contact.email'), 'width' => '13rem', 'render' => fn ($c) => $fieldGuard->email($c->email)],
        ['key' => 'of', 'label' => __('crm::contact.of'),
         'render' => fn ($c) => $c->customer_id !== null
            ? new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline" href="'.e(route('customer.show', $c->customer_id)).'">'.e((string) $c->customer?->nameWithPoint()).'</a>')
            : new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline" href="'.e(route('sales.lead.show', $c->lead_id)).'">'.e(trim(($c->lead?->document_no ?? '').' · '.($c->lead?->name ?? ''))).'</a>')],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::contact.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::contact.title')" :subtitle="__('crm::contact.title_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <section data-boxed data-contact-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::contact.total') }}</p><p class="font-semibold tabular-nums">{{ $totals['all'] }}</p></div>
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::contact.total_primary') }}</p><p class="font-semibold tabular-nums">{{ $totals['primary'] }}</p></div>
        <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::contact.total_email') }}</p><p class="font-semibold tabular-nums">{{ $totals['with_email'] }}</p></div>
    </section>

    {{-- ⓘ খোঁজা শেয়ার্ড টুলবারের ঘরে (ToolbarTest; look19, ১৯ ডিসেম্বর ২০২৬) — `q` একই, টুলবার পাতার GET ফর্মের ভেতরে (টাইপ করলে ফর্মটাই জমা) --}}
    

    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'name_za', 'newest'])" :title="__('crm::contact.title')"
                          :columns="$columns" :search-placeholder="__('crm::contact.search')" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$contacts" :columns="$columns" :view-url="fn ($c) => $c->customer_id !== null ? route('customer.show', $c->customer_id) : route('sales.lead.show', $c->lead_id)" :empty="__('crm::contact.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$contacts" /></div>
    <x-ui.list-totals :rows="$contacts" :columns="$columns" />
</x-layouts.app>
