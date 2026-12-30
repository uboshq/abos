{{--
    আটকে থাকা ডিল — ধাপে পড়ে আছে বা পরের কাজ নেই ([[DealAlerts]]); দেখার দেয়ালের ভিতরে, সবচেয়ে পুরনো আগে।
--}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::alert.stuck') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::alert.stuck')" :subtitle="__('crm::alert.stuck_note')" />
    </x-slot:header>

    <section data-boxed data-stuck-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::alert.total') }}</p>
            <p class="font-semibold tabular-nums" data-count>{{ $totals['count'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::alert.stale') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['stale'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::alert.no_next_step') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['no_next_step'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::alert.value') }}</p>
            <p class="font-semibold tabular-nums">{{ $fieldGuard->money($totals['value']) }}</p>
        </div>
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <x-ui.filtered-list :filters="$filters">
        {{-- ⓘ আটকে থাকা ডিল — মুহূর্তে গোনা রিপোর্ট (StuckDeals), ⋮ থেকে সুযোগ খোলা --}}
        <x-ui.table :rows="$rows" :empty="__('crm::alert.none')" :row-attributes="fn ($r) => ['data-stuck-deal' => $r['deal']->document_no]"
                    :view-url="fn ($r) => route('sales.opportunity.show', $r['deal']->id)" :columns="[
            ['key' => 'deal', 'label' => __('crm::alert.deal'), 'render' => fn ($r) => $r['deal']->document_no.' · '.$r['deal']->title],
            ['key' => 'stage', 'label' => __('crm::stage.stage'), 'width' => '10rem', 'render' => fn ($r) => $r['deal']->stage ? ($r['deal']->stage->name_bn ?: $r['deal']->stage->name_en) : '—'],
            ['key' => 'salesperson', 'label' => __('crm::alert.salesperson'), 'width' => '10rem', 'render' => fn ($r) => $r['deal']->salesperson?->name ?? '—'],
            ['key' => 'days', 'label' => __('crm::alert.days'), 'numeric' => true, 'width' => '5rem', 'render' => fn ($r) => (string) $r['days']],
            ['key' => 'why', 'label' => __('crm::alert.why'), 'width' => '12rem', 'render' => fn ($r) => view('crm::deal_stage.stuck-why', ['row' => $r])],
            ['key' => 'value', 'label' => __('crm::alert.value'), 'numeric' => true, 'width' => '9rem', 'render' => fn ($r) => $fieldGuard->money($r['deal']->estimated_value)],
        ]" />
        <div class="mt-3">{{ $rows->links() }}</div>
        <x-ui.list-totals :rows="$rows" />
        </x-ui.filtered-list>
    </section>
</x-layouts.app>
