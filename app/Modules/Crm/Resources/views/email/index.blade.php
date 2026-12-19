{{-- রেকর্ড থেকে পাঠানো মেইল — নিজের (manage চাবিতে সবার), খোলা আর ক্লিকের হার, পাতা ভাগ ([[SalesEmailController]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
@php
    $columns = [
        ['key' => 'sent_at', 'label' => __('crm::email.when'), 'width' => '10rem', 'render' => fn ($e) => $e->sent_at->format('d M Y, H:i')],
        ['key' => 'to', 'label' => __('crm::email.to'), 'width' => '13rem', 'render' => fn ($e) => $fieldGuard->email($e->to_email)],
        ['key' => 'subject', 'label' => __('crm::email.subject')],
        ['key' => 'from', 'label' => __('crm::email.from'), 'width' => '10rem', 'render' => fn ($e) => $e->sender?->name],
        ['key' => 'state', 'label' => __('crm::email.state'), 'width' => '9rem', 'render' => fn ($e) => view('crm::email.state', ['email' => $e])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::email.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::email.title')" :subtitle="__('crm::email.title_note')" />
    </x-slot:header>

    <section data-boxed data-email-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::email.total_sent') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['sent'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::email.total_opened') }}</p>
            <p class="font-semibold tabular-nums" data-open-pct>{{ $totals['opened'] }} · {{ $totals['open_pct'] === null ? '—' : $totals['open_pct'] . '%' }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::email.total_clicked') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['clicked'] }} · {{ $totals['click_pct'] === null ? '—' : $totals['click_pct'] . '%' }}</p>
        </div>
    </section>


    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])" :title="__('crm::email.title')"
                          :columns="$columns" :search-placeholder="__('crm::email.subject')" :share="false" :print="false">
                <x-slot:actions>
                    <x-ui.button tone="secondary" :href="route('crm.email.templates')">{{ __('crm::email.templates') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :rows="$emails" :columns="$columns" :row-attributes="fn ($e) => ['data-email' => $e->public_id]" :row-menu="fn ($e) => view('crm::email.row-menu', ['email' => $e])" :empty="__('crm::email.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$emails" /></div>
    <x-ui.list-totals :rows="$emails" :columns="$columns" />
</x-layouts.app>
