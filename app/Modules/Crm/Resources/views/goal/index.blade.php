{{-- ⭐ CRM তৃতীয় ফাঁক ১৩ — কাজের লক্ষ্য আর লিডারবোর্ড ([[GoalController]], [[ActivityGoals]]) --}}
@php
    $ym = $month->format('Y-m');
    $metrics = \App\Modules\Crm\Services\ActivityGoals::METRICS;
@endphp
@php
    // ⭐ ছাঁকনি — পাতার আগের চাবিতেই, এখন সব তালিকার একই প্যানেলে (মালিক, ৩০ ডিসেম্বর ২০২৬: "তালিকার পাশে ফিল্টার বার … সব জায়গায়")
    $filters = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::month('month', __('crm::goal.month'), $ym),
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::goal.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::goal.title') . ' · ' . $month->format('M Y')" :subtitle="__('crm::goal.title_note')" />
    </x-slot:header>

    <x-ui.saved />
    <x-ui.errors />

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <form method="GET" action="{{ route('crm.goal.index') }}" id="list-form" class="contents">
        {{-- ⓘ ABOS-এর বার (ba3, 20 Dec 2026) — এই ছাঁকনির ফর্মেই, তাই কলাম আর ঘনত্ব বদলালেও বাছা মাস/ধরন থাকে --}}
        <x-ui.toolbar :title="__('crm::goal.title')" :search="false" :facets="$filters" :share="false" :print="false" />
    </form>

    @if (! $canManage && $place['rank'] !== null)
        <p class="mb-3 text-sm" data-goal-place>{{ __('crm::goal.your_place', ['rank' => $place['rank'], 'of' => $place['of']]) }}</p>
    @endif

    @php
        $columns = array_merge(
            [['key' => 'rank', 'label' => '#', 'numeric' => true, 'width' => '3rem', 'render' => fn ($r) => (string) $r['rank']],
             ['key' => 'name', 'label' => __('crm::goal.person'), 'render' => fn ($r) => $r['name']]],
            array_map(fn ($metric) => ['key' => 'm_'.$metric, 'label' => __('crm::goal.metrics.'.$metric), 'numeric' => true,
                'render' => fn ($r) => new \Illuminate\Support\HtmlString(e((string) $r['actual'][$metric]).($r['target'][$metric] !== null ? '<span class="text-(--color-ink-muted)"> / '.e((string) $r['target'][$metric]).'</span>' : ''))], $metrics),
            [['key' => 'overall', 'label' => __('crm::goal.overall'), 'numeric' => true, 'render' => fn ($r) => $r['percent'] === null ? '—' : $r['percent'].'%']],
        );
    @endphp
    {{-- ⓘ লিডারবোর্ড — হিসাবের রিপোর্ট (ActivityGoals), সারি মানুষ, রেকর্ড নয়; মোট নিচে --}}
    <section data-boxed data-goal-board class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.table :rows="$rows" :columns="$columns" />
        <dl class="flex flex-wrap justify-end gap-x-6 gap-y-1 border-t border-(--color-border) px-4 py-2 text-sm">
            <dt class="font-semibold">{{ __('crm::goal.total') }}</dt>
            @foreach ($metrics as $metric)
                <dd><span class="text-(--color-ink-muted)">{{ __('crm::goal.metrics.' . $metric) }}</span> <b class="tabular-nums">{{ $totals[$metric] }}</b></dd>
            @endforeach
        </dl>
    </section>

    @if ($canManage && $editable)
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 font-semibold">{{ __('crm::goal.set_title') }}</h2>
            <form method="POST" action="{{ route('crm.goal.set') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <input type="hidden" name="month" value="{{ $ym }}">
                <x-ui.select name="user_id" id="goal-user" :label="__('crm::goal.person')" :options="$people" />
                <x-ui.select name="metric" id="goal-metric" :label="__('crm::goal.metric')"
                             :options="collect($metrics)->mapWithKeys(fn ($m) => [$m => __('crm::goal.metrics.' . $m)])->all()" required />
                <x-ui.field name="target" id="goal-target" type="number" :label="__('crm::goal.target')" min="0" max="100000" required />
                <x-ui.button type="submit" tone="primary">{{ __('crm::goal.save') }}</x-ui.button>
            </form>
        </section>
    @endif
    </x-ui.filter-layout>
</x-layouts.app>
