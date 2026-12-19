{{-- ⭐ CRM তৃতীয় ফাঁক ২০ — পার্টনারদের ডিল রেজিস্ট্রেশন: অনুমোদন বা ফেরত ([[PartnerController::registrations()]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
@php
    $columns = [
        ['key' => 'prospect', 'label' => __('crm::partners.prospect'), 'wrap' => true,
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(e($r->prospect)
            .'<span class="block text-xs text-(--color-ink-muted)">'.e(collect([$r->contact_person, $fieldGuard->phone($r->phone), $fieldGuard->email($r->email)])->filter()->implode(' · ')).'</span>'
            .($r->notes ? '<span class="block text-xs">'.e($r->notes).'</span>' : ''))],
        ['key' => 'partner', 'label' => __('crm::partners.partner'), 'width' => '11rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(e((string) $r->partner?->name).'<span class="block text-xs text-(--color-ink-muted)">'.e($r->branch?->name().' · '.$r->created_at?->format('d M Y')).'</span>')],
        ['key' => 'value', 'label' => __('crm::partners.expected_value'), 'numeric' => true, 'width' => '9rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(e((string) $fieldGuard->money($r->expected_value)).($r->expected_close ? '<span class="block text-xs text-(--color-ink-muted)">'.e($r->expected_close->format('d M Y')).'</span>' : ''))],
        ['key' => 'clash', 'label' => __('crm::partners.clash'), 'width' => '8rem',
         'render' => fn ($r) => $r->clash ? view('crm::partials.badge', ['tone' => 'danger', 'text' => __('crm::partners.clashes.'.$r->clash)]) : ''],
        ['key' => 'state', 'label' => __('crm::partners.state'), 'width' => '11rem', 'render' => fn ($r) => view('crm::partners.registration-state', ['r' => $r])],
        ['key' => 'decide', 'label' => __('crm::partners.actions'), 'width' => '16rem', 'render' => fn ($r) => view('crm::partners.registration-decide', ['r' => $r])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::partners.registrations') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::partners.registrations')" :subtitle="__('crm::partners.registrations_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-3 text-sm" role="status">{{ session('saved') }}</p>
    @endif


    <p data-registrations-totals class="mb-2 text-sm">{{ __('crm::partners.reg_totals', $totals) }}</p>
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest', 'amount_high'])" :title="__('crm::partners.registrations')"
                          :columns="$columns" :search-placeholder="__('crm::partners.prospect')" :share="false" :print="false">
                <x-slot:actions>
                    <x-ui.button tone="secondary" :href="route('crm.partners.index')">{{ __('crm::partners.title') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :rows="$rows" :columns="$columns" :row-attributes="fn ($r) => ['data-registration' => $r->public_id]" :row-menu="fn ($r) => view('crm::partners.registration-menu', ['r' => $r])" :empty="__('crm::partners.no_registrations')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
    <x-ui.list-totals :rows="$rows" :columns="$columns" />
</x-layouts.app>
