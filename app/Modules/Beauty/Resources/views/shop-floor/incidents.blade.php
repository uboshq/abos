{{-- ⭐ বিউটি — ঘটনার খাতা ([[IncidentController::index()]]): দুর্ঘটনা, অভিযোগ, ক্ষতি — খোলাগুলো আগে; ম্যানেজার কী করা হলো লিখে বন্ধ করেন (§13-91) --}}
@php
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $canClose = auth()->user()?->can('beauty.incident.close') ?? false;
    $sev = ['low' => 'info', 'medium' => 'pending', 'high' => 'danger'];
    $columns = [
        ['key' => 'occurred_at', 'label' => __('beauty::shopfloor.f.occurred_at'), 'width' => '9rem',
         'render' => fn ($r) => $r->occurred_at?->setTimezone(\App\Modules\Beauty\Support\BranchClock::zone($r->branch_id))->format('d/m/Y H:i')],
        ['key' => 'branch', 'label' => __('beauty::shopfloor.f.branch'), 'width' => '10rem', 'render' => fn ($r) => $branches[(int) $r->branch_id] ?? '—'],
        ['key' => 'kind', 'label' => __('beauty::shopfloor.f.kind'), 'width' => '8rem', 'render' => fn ($r) => __('beauty::shopfloor.incident_kinds.'.$r->kind)],
        ['key' => 'severity', 'label' => __('beauty::shopfloor.f.severity'), 'width' => '7rem',
         'render' => fn ($r) => view('beauty::shop-floor._badge', ['tone' => $sev[$r->severity] ?? 'draft', 'text' => __('beauty::shopfloor.severities.'.$r->severity)])],
        ['key' => 'summary', 'label' => __('beauty::shopfloor.f.summary'), 'width' => '18rem', 'wrap' => true],
        ['key' => 'who', 'label' => __('beauty::shopfloor.f.professional'), 'width' => '10rem',
         'render' => fn ($r) => trim(($r->professional?->display_name ?? '').($r->customer ? ' · '.$r->customer->name() : ''), ' ·') ?: '—'],
        ['key' => 'action_taken', 'label' => __('beauty::shopfloor.f.action_taken'), 'width' => '16rem', 'wrap' => true, 'render' => fn ($r) => $r->action_taken ?? '—'],
        ['key' => 'state', 'label' => __('beauty::shopfloor.f.state'), 'width' => '7rem',
         'render' => fn ($r) => view('beauty::shop-floor._badge', ['tone' => $r->state === 'open' ? 'pending' : 'success', 'text' => __('beauty::shopfloor.states.'.$r->state)])],
        ['key' => 'reported_by', 'label' => __('beauty::shopfloor.f.reported_by'), 'width' => '9rem', 'render' => fn ($r) => $r->reporter?->name ?? '—'],
    ];
    if ($canClose) {
        $columns[] = ['key' => 'close', 'label' => '', 'width' => '16rem', 'render' => fn ($r) => $r->state === 'open' ? view('beauty::shop-floor._close', ['incident' => $r]) : ''];
    }
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::shopfloor.incidents_title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::shopfloor.incidents_title')" :subtitle="__('beauty::shopfloor.open_count', ['n' => $open])" />

    <form method="GET" class="print-hide mb-3 flex flex-wrap items-end gap-2" data-incident-filter>
        <x-ui.select name="state" :label="__('beauty::shopfloor.f.state')" :selected="$state" :placeholder="__('beauty::shopfloor.all')"
            :options="['open' => __('beauty::shopfloor.states.open'), 'closed' => __('beauty::shopfloor.states.closed')]" />
        <x-ui.select name="kind" :label="__('beauty::shopfloor.f.kind')" :selected="$kind" :placeholder="__('beauty::shopfloor.all')"
            :options="collect(\App\Modules\Beauty\Models\ShopFloor\Incident::KINDS)->mapWithKeys(fn ($k) => [$k => __('beauty::shopfloor.incident_kinds.'.$k)])->all()" />
        <x-ui.button type="submit" tone="secondary">{{ __('beauty::shopfloor.show') }}</x-ui.button>
    </form>
    <x-ui.errors />

    <div data-boxed data-incidents class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('beauty::shopfloor.incidents_title')" :count="(string) $rows->total()" :columns="$columns" :search="false" :filter="false" />
        <x-ui.table :empty="__('beauty::shopfloor.no_incidents')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::incident($r)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" :totals="[['label' => __('beauty::shopfloor.states.open'), 'value' => (string) $open, 'tone' => 'bad']]" />
        <x-ui.pager :rows="$rows" />
    </div>

    <section data-boxed data-incident-new class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('beauty::shopfloor.new_incident') }}</h2>
        <form method="POST" action="{{ route('beauty.incident.store') }}" class="grid gap-3 sm:grid-cols-3">
            @csrf
            <x-ui.select name="branch_id" :label="__('beauty::shopfloor.f.branch')" :options="$branches" :selected="old('branch_id', \App\Core\Support\CompanyContext::branchId())" required />
            <x-ui.select name="kind" :label="__('beauty::shopfloor.f.kind')" :selected="old('kind')" required
                :options="collect(\App\Modules\Beauty\Models\ShopFloor\Incident::KINDS)->mapWithKeys(fn ($k) => [$k => __('beauty::shopfloor.incident_kinds.'.$k)])->all()" />
            <x-ui.select name="severity" :label="__('beauty::shopfloor.f.severity')" :selected="old('severity', 'low')" required
                :options="collect(\App\Modules\Beauty\Models\ShopFloor\Incident::SEVERITIES)->mapWithKeys(fn ($k) => [$k => __('beauty::shopfloor.severities.'.$k)])->all()" />
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::shopfloor.f.occurred_at') }}</span><input type="datetime-local" name="occurred_at" required value="{{ old('occurred_at') }}" class="{{ $field }}"></label>
            <x-ui.select name="professional_id" :label="__('beauty::shopfloor.f.professional')" :options="$professionals" :selected="old('professional_id')" placeholder="—" />
            <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::shopfloor.f.customer_id') }}</span><input type="number" name="customer_id" min="1" value="{{ old('customer_id') }}" class="{{ $field }}"></label>
            <label class="flex flex-col gap-1 sm:col-span-3"><span class="font-medium">{{ __('beauty::shopfloor.f.summary') }}</span><textarea name="summary" required rows="3" maxlength="500" class="{{ $field }}">{{ old('summary') }}</textarea></label>
            <label class="flex flex-col gap-1 sm:col-span-3"><span class="font-medium">{{ __('beauty::shopfloor.f.action_taken') }}</span><textarea name="action_taken" rows="2" maxlength="500" class="{{ $field }}">{{ old('action_taken') }}</textarea></label>
            <div class="sm:col-span-3"><x-ui.button type="submit" tone="primary">{{ __('beauty::shopfloor.report') }}</x-ui.button></div>
        </form>
    </section>
</x-layouts.app>
