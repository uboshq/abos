{{-- ⭐ CRM তৃতীয় ফাঁক ২০ — পার্টনার: আমন্ত্রণ, নতুন লিংক, চালু-বন্ধ ([[PartnerController]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
@php
    $columns = [
        ['key' => 'name', 'label' => __('crm::partners.name'),
         'render' => fn ($p) => new \Illuminate\Support\HtmlString(e($p->name).($p->contact_name ? '<span class="block text-xs text-(--color-ink-muted)">'.e($p->contact_name).'</span>' : ''))],
        ['key' => 'email', 'label' => __('crm::partners.email'), 'width' => '13rem', 'render' => fn ($p) => $fieldGuard->email($p->email)],
        ['key' => 'branch', 'label' => __('crm::partners.branch'), 'width' => '9rem', 'render' => fn ($p) => $p->branch?->name()],
        ['key' => 'owner', 'label' => __('crm::partners.owner'), 'width' => '9rem', 'render' => fn ($p) => $p->owner?->name],
        ['key' => 'last_login', 'label' => __('crm::partners.last_login'), 'width' => '10rem', 'render' => fn ($p) => $p->last_login_at?->format('d M Y, H:i') ?? __('crm::partners.never')],
        ['key' => 'pending', 'label' => __('crm::partners.pending'), 'numeric' => true, 'width' => '6rem', 'total' => 'quantity', 'raw' => fn ($p) => (string) $p->pending_count, 'render' => fn ($p) => (string) $p->pending_count],
        ['key' => 'state', 'label' => __('crm::partners.state'), 'width' => '9rem',
         'render' => fn ($p) => view('crm::partials.badge', ! $p->is_active ? ['tone' => 'draft', 'text' => __('crm::partners.off')]
            : ($p->awaitsPassword() ? ['tone' => 'pending', 'text' => __('crm::partners.awaits_password')] : ['tone' => 'success', 'text' => __('crm::partners.on')]))],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::partners.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::partners.title')" :subtitle="__('crm::partners.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-3 text-sm" role="status">{{ session('saved') }}</p>
    @endif
    @if (session('door_link'))
        <section data-boxed data-door-link class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('crm::partners.door_link') }}</h2>
            <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::partners.door_link_note') }}</p>
            <p class="break-all font-mono text-sm select-all">{{ session('door_link') }}</p>
        </section>
    @endif

    <p class="mb-3 text-sm"><a class="underline" href="{{ route('crm.partners.registrations', ['status' => 'pending']) }}">{{ __('crm::partners.registrations') }}</a></p>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::partners.new') }}</h2>
        <form method="POST" action="{{ route('crm.partners.store') }}" class="grid gap-3 sm:grid-cols-3">
            @csrf
            <x-ui.field name="name" id="partner-name" :label="__('crm::partners.name')" :value="old('name')" required />
            <x-ui.field name="contact_name" id="partner-contact" :label="__('crm::partners.contact_name')" :value="old('contact_name')" />
            <x-ui.field name="email" id="partner-email" type="email" :label="__('crm::partners.email')" :value="old('email')" required />
            <x-ui.field name="phone" id="partner-phone" :label="__('crm::partners.phone')" :value="old('phone')" />
            <x-ui.select name="branch_id" id="partner-branch" :label="__('crm::partners.branch')" :options="$branches" :selected="old('branch_id')" />
            <x-ui.select name="owner_user_id" id="partner-owner" :label="__('crm::partners.owner')" :options="$people" :selected="old('owner_user_id', auth()->id())" />
            <p class="text-xs text-(--color-ink-muted) sm:col-span-2">{{ __('crm::partners.owner_hint') }}</p>
            <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('crm::partners.invite') }}</x-ui.button></div>
        </form>
    </section>

    <p data-partners-totals class="mb-2 text-sm">{{ __('crm::partners.totals', $totals) }}</p>
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'name_za', 'newest'])" :title="__('crm::partners.title')"
                          :columns="$columns" :search-placeholder="__('crm::partners.name')" :share="false" :print="false">
                <x-slot:actions>
                    <x-ui.button tone="secondary" :href="route('crm.partners.registrations', ['status' => 'pending'])">{{ __('crm::partners.registrations') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :rows="$rows" :columns="$columns" :row-attributes="fn ($p) => ['data-partner' => $p->public_id]" :row-menu="fn ($p) => view('crm::partners.row-menu', ['p' => $p])" :empty="__('crm::partners.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
    <x-ui.list-totals :rows="$rows" :columns="$columns" />
</x-layouts.app>
