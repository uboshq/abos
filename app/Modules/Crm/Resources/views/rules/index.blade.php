{{-- ⭐ CRM তৃতীয় ফাঁক ১৯ — লিড আর গ্রাহকের রেকর্ডের নিয়ম ([[RecordRuleController]]) --}}
@php
    $columns = [
        ['key' => 'object', 'label' => __('crm::rules.object'), 'width' => '12rem', 'render' => fn ($r) => __('crm::rules.objects.'.$r->object).' · '.__('crm::rules.fields.'.$r->field)],
        ['key' => 'rule', 'label' => __('crm::rules.rule'), 'wrap' => true,
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(e(__('crm::rules.rules.'.$r->rule).($r->value !== null ? ' '.$r->value : ''))
            .($r->when_field ? ' <span class="text-xs text-(--color-ink-muted)">'.e(__('crm::rules.when', ['field' => __('crm::rules.fields.'.$r->when_field), 'value' => $r->when_value])).'</span>' : ''))],
        ['key' => 'message', 'label' => __('crm::rules.message'), 'wrap' => true, 'render' => fn ($r) => $r->message],
        ['key' => 'branch', 'label' => __('crm::rules.branch'), 'width' => '10rem', 'render' => fn ($r) => $r->branch?->name() ?? __('crm::rules.every_branch')],
        ['key' => 'state', 'label' => __('crm::rules.state'), 'width' => '7rem',
         'render' => fn ($r) => view('crm::partials.badge', ['tone' => $r->is_active ? 'success' : 'draft', 'text' => $r->is_active ? __('crm::rules.on') : __('crm::rules.off')])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::rules.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::rules.title')" :subtitle="__('crm::rules.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-3 text-sm" role="status">{{ session('saved') }}</p>
    @endif

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::rules.new') }}</h2>
        <form method="POST" action="{{ route('crm.rules.store') }}" class="grid gap-3 sm:grid-cols-3">
            @csrf
            <x-ui.select name="object" id="rule-object" :label="__('crm::rules.object')" :options="collect(\App\Modules\Crm\Services\RecordRuleBook::FIELDS)->keys()->mapWithKeys(fn ($o) => [$o => __('crm::rules.objects.' . $o)])->all()" :selected="old('object', 'lead')" />
            <x-ui.select name="field" id="rule-field" :label="__('crm::rules.field')" :options="collect(\App\Modules\Crm\Services\RecordRuleBook::FIELDS)->flatMap(fn ($f, $o) => collect($f)->keys()->mapWithKeys(fn ($k) => [$k => __('crm::rules.fields.' . $k)]))->all()" :selected="old('field')" />
            <x-ui.select name="rule" id="rule-rule" :label="__('crm::rules.rule')" :options="collect(\App\Modules\Crm\Services\RecordRuleBook::RULES)->keys()->mapWithKeys(fn ($r) => [$r => __('crm::rules.rules.' . $r)])->all()" :selected="old('rule', 'required')" />
            <x-ui.field name="value" id="rule-value" :label="__('crm::rules.value')" :value="old('value')" :hint="__('crm::rules.value_hint')" />
            <x-ui.select name="when_field" id="rule-when-field" :label="__('crm::rules.when_field')" :options="['' => __('crm::rules.always')] + collect(\App\Modules\Crm\Services\RecordRuleBook::FIELDS)->flatMap(fn ($f, $o) => collect($f)->keys()->mapWithKeys(fn ($k) => [$k => __('crm::rules.fields.' . $k)]))->all()" :selected="old('when_field')" />
            <x-ui.field name="when_value" id="rule-when-value" :label="__('crm::rules.when_value')" :value="old('when_value')" />
            <x-ui.field name="message" id="rule-message" :label="__('crm::rules.message')" :value="old('message')" required />
            <x-ui.select name="branch_id" id="rule-branch" :label="__('crm::rules.branch')" :options="['' => __('crm::rules.every_branch')] + $branches" :selected="old('branch_id')" />
            <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('crm::rules.add') }}</x-ui.button></div>
        </form>
    </section>

    <p data-rules-totals class="mb-2 text-sm">{{ __('crm::rules.totals', $totals) }}</p>
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['code', 'newest', 'oldest'])" :title="__('crm::rules.title')"
                          :columns="$columns" :search-placeholder="__('crm::rules.message')" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$rows" :columns="$columns" :row-attributes="fn ($r) => ['data-rule' => $r->public_id]" :row-menu="fn ($r) => view('crm::rules.row-menu', ['r' => $r])" :empty="__('crm::rules.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rows" /></div>
    <x-ui.list-totals :rows="$rows" :columns="$columns" />
</x-layouts.app>
