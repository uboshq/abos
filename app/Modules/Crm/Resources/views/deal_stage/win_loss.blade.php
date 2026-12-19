{{--
    হার-জিত — সময়ের ভিতরে বন্ধ হওয়া সুযোগ, হারের কারণ, ধাপে গড় দিন ([[StageGates]]); দেখার দেয়াল মেনে।
--}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::stage.win_loss') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::stage.win_loss')" :subtitle="__('crm::stage.win_loss_note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="GET" action="{{ route('crm.deal_stage.win_loss') }}" class="mb-4 flex flex-wrap items-end gap-3">
        <x-ui.field name="from" type="date" :label="__('crm::stage.period_from')" :value="$from->toDateString()" />
        <x-ui.field name="to" type="date" :label="__('crm::stage.period_to')" :value="$to->toDateString()" />
        <x-ui.button type="submit" tone="secondary">{{ __('crm::stage.show') }}</x-ui.button>
        @can('crm.stage_rule.manage')
            <x-ui.button tone="secondary" :href="route('crm.deal_stage.rules')">{{ __('crm::stage.rules') }}</x-ui.button>
        @endcan
    </form>

    <section data-boxed data-win-loss class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::stage.won') }}</p>
            <p class="font-semibold tabular-nums" data-won>{{ $report['won'] }} · {{ $fieldGuard->money($report['won_value']) }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::stage.lost') }}</p>
            <p class="font-semibold tabular-nums" data-lost>{{ $report['lost'] }} · {{ $fieldGuard->money($report['lost_value']) }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::stage.rate') }}</p>
            <p class="font-semibold tabular-nums" data-rate>{{ $report['rate'] === null ? '—' : $report['rate'] . '%' }}</p>
        </div>
    </section>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::stage.reasons') }}</h2>
        {{-- ⓘ হারের কারণ — হিসাবের রিপোর্ট, সারি কারণ, রেকর্ড নয় --}}
        <x-ui.table :rows="$report['reasons']" :row-attributes="fn ($r) => ['data-reason' => true]" :empty="__('crm::stage.reasons_none')" :columns="[
            ['key' => 'reason', 'label' => __('crm::stage.reason'), 'wrap' => true, 'render' => fn ($r) => $r['reason']],
            ['key' => 'count', 'label' => __('crm::stage.count'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => (string) $r['count']],
            ['key' => 'value', 'label' => __('crm::stage.value'), 'numeric' => true, 'width' => '10rem', 'render' => fn ($r) => $fieldGuard->money($r['value'])],
        ]" />
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::stage.days_by_stage') }}</h2>
        {{-- ⓘ ধাপে কদিন — হিসাবের রিপোর্ট, সারি ধাপ, রেকর্ড নয় --}}
        <x-ui.table :rows="$report['stages']" :empty="__('crm::stage.days_none')" :columns="[
            ['key' => 'stage', 'label' => __('crm::stage.stage'), 'render' => fn ($r) => $r['stage']],
            ['key' => 'moves', 'label' => __('crm::stage.moves'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => (string) $r['moves']],
            ['key' => 'days', 'label' => __('crm::stage.avg_days'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => (string) $r['days']],
        ]" />
    </section>
</x-layouts.app>
