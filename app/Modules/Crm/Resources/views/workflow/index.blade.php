{{-- নিয়মের ছক — নিয়ম, চলার গোনা, শেষ ৫০ বার চলা ([[WorkflowController]]) --}}
@php
    $num = fn ($v) => (string) $v;
    $columns = [
        ['key' => 'name', 'label' => __('crm::workflow.name'), 'render' => fn ($r) => $r->name],
        ['key' => 'when', 'label' => __('crm::workflow.when'), 'width' => '12rem', 'render' => fn ($r) => (__('crm::workflow.triggers')[$r->trigger] ?? $r->trigger)],
        ['key' => 'if', 'label' => __('crm::workflow.if_count'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($r) => $num(count((array) $r->conditions))],
        ['key' => 'then', 'label' => __('crm::workflow.then_count'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($r) => $num(count((array) $r->actions))],
        ['key' => 'waiting', 'label' => __('crm::workflow.waiting'), 'numeric' => true, 'width' => '7rem',
         'render' => fn ($r) => new \Illuminate\Support\HtmlString('<span data-waiting>'.e((string) ($waiting[$r->id] ?? 0)).'</span>'.($r->wait_days > 0 ? '<span class="block text-xs text-(--color-ink-muted)">'.e(__('crm::workflow.after_days', ['n' => $r->wait_days])).'</span>' : ''))],
        ['key' => 'done', 'label' => __('crm::workflow.done'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($r) => $num($counts[$r->id]['done'] ?? 0)],
        ['key' => 'skipped', 'label' => __('crm::workflow.skipped'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($r) => $num($counts[$r->id]['skipped'] ?? 0)],
        ['key' => 'failed', 'label' => __('crm::workflow.failed'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($r) => $num($counts[$r->id]['failed'] ?? 0)],
        ['key' => 'state', 'label' => __('crm::workflow.state'), 'width' => '7rem',
         'render' => fn ($r) => view('crm::partials.badge', ['tone' => $r->is_active ? 'success' : 'draft', 'text' => __($r->is_active ? 'crm::workflow.on' : 'crm::workflow.off')])],
    ];
    $runColumns = [
        ['key' => 'at', 'label' => __('crm::workflow.at'), 'width' => '10rem', 'render' => fn ($run) => $run->at?->format('d M Y, H:i')],
        ['key' => 'name', 'label' => __('crm::workflow.name'), 'render' => fn ($run) => $names[$run->workflow_id] ?? '-'],
        ['key' => 'on_what', 'label' => __('crm::workflow.on_what'), 'width' => '12rem', 'render' => fn ($run) => $run->subject_type.' #'.$run->subject_id],
        ['key' => 'state', 'label' => __('crm::workflow.state'), 'width' => '7rem',
         'render' => fn ($run) => view('crm::partials.badge', ['tone' => match ($run->status) { 'done' => 'success', 'failed' => 'danger', default => 'draft' }, 'text' => __('crm::workflow.'.$run->status)])],
        ['key' => 'detail', 'label' => __('crm::workflow.detail'), 'wrap' => true, 'render' => fn ($run) => \Illuminate\Support\Str::limit((string) json_encode($run->detail, JSON_UNESCAPED_UNICODE), 160)],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::workflow.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::workflow.title')" :subtitle="__('crm::workflow.note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    @if ($canManage)
        <form method="GET" action="{{ route('crm.workflow.create') }}" class="mb-4 flex flex-wrap items-end gap-2">
            <x-ui.select name="trigger" id="new-rule-trigger" :label="__('crm::workflow.when')"
                         :options="collect(array_keys(\App\Modules\Crm\Services\Workflows::TRIGGERS))->mapWithKeys(fn ($t) => [$t => (__('crm::workflow.triggers')[$t] ?? $t)])->all()" required />
            <x-ui.button type="submit" tone="primary" icon="plus">{{ __('crm::workflow.new') }}</x-ui.button>
        </form>
    @endif

<div class="mb-4" data-workflows>
    {{-- ⭐ ABOS-এর তালিকার ছাঁচ — ছাঁকনি প্যানেল (গোনাসহ), বার (খোঁজা, সাজানো, কলাম), ⋮, পাতা, সর্বমোট (CO ২০ ডিসেম্বর ২০২৬) --}}
    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$filters" :sort="\App\Core\ListFilter\ListSort::labels(['code', 'name_az', 'newest'])" :title="__('crm::workflow.title')"
                          :columns="$columns" :search-placeholder="__('crm::workflow.name')" :share="false" :print="false" />
        </form>
        <x-ui.table :rows="$rules" :columns="$columns" :row-menu="fn ($r) => view('crm::workflow.row-menu', ['r' => $r, 'canManage' => $canManage])" :empty="__('crm::workflow.none')" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-3"><x-ui.pager :rows="$rules" /></div>
    <x-ui.list-totals :rows="$rules" :columns="$columns" />
    </div>

    {{-- ⓘ শেষ ৫০ বার চলা — একই পাতার দ্বিতীয় তালিকা; ছাঁকনি উপরের নিয়মের তালিকায়, এখানে ⋮ থেকে নিয়মটা খোলা --}}
    <section data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)" data-workflow-runs>
        <h2 class="px-4 pt-3 pb-2 text-sm font-semibold">{{ __('crm::workflow.last_runs') }}</h2>
        <x-ui.table :rows="$runs" :columns="$runColumns" :view-url="fn ($run) => $canManage && isset($names[$run->workflow_id]) ? route('crm.workflow.edit', $run->workflow_id) : null" :empty="__('crm::workflow.no_runs')" />
    </section>
</x-layouts.app>
