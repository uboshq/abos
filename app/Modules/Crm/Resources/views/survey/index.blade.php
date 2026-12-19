{{-- CSAT আর NPS — মাসের ফল, কম নম্বরের উত্তর, নিয়ম ([[SurveyController]]) --}}
@php
    $columns = [
        ['key' => 'when', 'label' => __('crm::survey.when'), 'width' => '8rem', 'render' => fn ($r) => $r->answered_at?->format('d M Y')],
        ['key' => 'kind', 'label' => __('crm::survey.kind'), 'width' => '6rem', 'render' => fn ($r) => strtoupper((string) $r->kind)],
        ['key' => 'score', 'label' => __('crm::survey.score'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => (string) $r->score],
        ['key' => 'comment', 'label' => __('crm::survey.comment'), 'wrap' => true, 'render' => fn ($r) => $r->comment ?: '-'],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::survey.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::survey.title')" :subtitle="__('crm::survey.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <form method="GET" action="{{ route('crm.survey.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-ui.month name="month" :value="$ym" />
        <x-ui.button type="submit" tone="secondary">{{ __('crm::survey.show') }}</x-ui.button>
    </form>

    <section data-boxed class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
        <div>
            <p class="text-xs text-(--color-ink-muted)">NPS</p>
            <p class="text-2xl font-semibold tabular-nums" data-nps>{{ $nps['nps'] ?? '-' }}</p>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::survey.nps_parts', ['p' => $nps['promoters'], 'n' => $nps['passives'], 'd' => $nps['detractors'], 'a' => $nps['answers']]) }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">CSAT</p>
            <p class="text-2xl font-semibold tabular-nums" data-csat>{{ $csat['satisfied_pct'] === null ? '-' : $csat['satisfied_pct'] . '%' }}</p>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::survey.csat_parts', ['a' => $csat['answers']]) }}</p>
        </div>
    </section>

    <div class="mb-4">
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <input type="hidden" name="month" value="{{ $ym }}">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])" :title="__('crm::survey.low_answers')"
                          :columns="$columns" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$low" :columns="$columns" :view-url="fn ($r) => $r->customer_id !== null ? route('customer.show', $r->customer_id) : null" :empty="__('crm::survey.no_low')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$low" /></div>
    <x-ui.list-totals :rows="$low" :columns="$columns" />
    </div>

    @if ($canManage)
        <form method="POST" action="{{ route('crm.survey.settings') }}" data-boxed
              class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 xl:grid-cols-3">
            @csrf
            <h2 class="text-sm font-semibold sm:col-span-2 xl:col-span-3">{{ __('crm::survey.rules') }}</h2>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="csat_enabled" value="0">
                <input type="checkbox" name="csat_enabled" value="1" @checked(old('csat_enabled', $settings->csat_enabled))>
                {{ __('crm::survey.csat_enabled') }}
            </label>
            <x-ui.field name="csat_delay_hours" type="number" min="0" max="168" :label="__('crm::survey.csat_delay_hours')" :value="old('csat_delay_hours', $settings->csat_delay_hours)" />
            <x-ui.field name="csat_low_score" type="number" min="1" max="4" :label="__('crm::survey.csat_low_score')" :value="old('csat_low_score', $settings->csat_low_score)" />
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="nps_enabled" value="0">
                <input type="checkbox" name="nps_enabled" value="1" @checked(old('nps_enabled', $settings->nps_enabled))>
                {{ __('crm::survey.nps_enabled') }}
            </label>
            <x-ui.field name="nps_active_days" type="number" min="7" max="365" :label="__('crm::survey.nps_active_days')" :value="old('nps_active_days', $settings->nps_active_days)" />
            <x-ui.field name="nps_per_year" type="number" min="1" max="4" :label="__('crm::survey.nps_per_year')" :value="old('nps_per_year', $settings->nps_per_year)" />
            <x-ui.field name="nps_low_score" type="number" min="0" max="8" :label="__('crm::survey.nps_low_score')" :value="old('nps_low_score', $settings->nps_low_score)" />
            <x-ui.field name="fatigue_days" type="number" min="1" max="365" :label="__('crm::survey.fatigue_days')" :value="old('fatigue_days', $settings->fatigue_days)" />
            <x-ui.field name="expires_days" type="number" min="1" max="60" :label="__('crm::survey.expires_days')" :value="old('expires_days', $settings->expires_days)" />
            <div class="sm:col-span-2 xl:col-span-3">
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            </div>
        </form>
    @endif
</x-layouts.app>
