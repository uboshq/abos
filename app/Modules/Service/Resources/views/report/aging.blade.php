{{-- ⭐ সার্ভিসের ফাঁক 246 — খোলা কাজের বয়স ([[OpsReports::aging()]]) --}}
@php
    use App\Modules\Service\Services\OpsReports;
    use App\Modules\Service\Support\ServiceRowMenu;
    use Illuminate\Support\HtmlString;

    // অবস্থা × বয়সের ভাগ — প্রতিটা ঘর সেই অবস্থার কাজের তালিকায় নিয়ে যায়
    $gridRows = collect($aging['grid'])->map(fn ($row, $state) => ['state' => $state, 'cells' => $row]);
    $gridColumns = [['key' => 'state', 'label' => __('service::field.status'), 'width' => '10rem', 'render' => fn ($r) => __('service::field.state_is.'.$r['state'])]];
    foreach (array_keys(OpsReports::BUCKETS) as $b) {
        $gridColumns[] = ['key' => 'b_'.$b, 'label' => __('service::field.aging_is.'.$b), 'width' => '7rem', 'align' => 'end',
            'render' => fn ($r) => ($r['cells'][$b] ?? 0) > 0
                ? new HtmlString('<a class="text-(--color-link) underline" href="'.e(route('service.job.index', ['state' => $r['state']])).'">'.e((string) $r['cells'][$b]).'</a>')
                : '0'];
    }
    $gridColumns[] = ['key' => 'total', 'label' => __('service::field.kpi_travel_total'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($r) => (string) array_sum($r['cells'])];
    $gridTotals = [];
    foreach ($aging['cols'] as $b => $n) {
        $gridTotals['b_'.$b] = new HtmlString('<span data-aging-col="'.e((string) $b).'">'.e((string) $n).'</span>');
    }
    $gridTotals['total'] = new HtmlString('<span data-aging-total>'.e((string) $aging['total']).'</span>');

    $oldColumns = [
        ['key' => 'document_no', 'label' => __('service::field.kpi_variance_job'), 'width' => '9rem',
         'render' => fn ($j) => new HtmlString('<a class="text-(--color-link) underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>')],
        ['key' => 'customer_name', 'label' => __('service::field.customer'), 'width' => '13rem'],
        ['key' => 'model', 'label' => __('service::field.model'), 'width' => '12rem', 'render' => fn ($j) => trim($j->brand.' '.$j->model)],
        ['key' => 'status', 'label' => __('service::field.status'), 'width' => '9rem', 'render' => fn ($j) => __('service::field.state_is.'.$j->status)],
        ['key' => 'days', 'label' => __('service::field.aging_days'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($j) => (string) (int) $j->received_at->copy()->startOfDay()->diffInDays(today())],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $stateMenu = fn ($r) => ServiceRowMenu::render(ServiceRowMenu::build(__('service::field.state_is.'.$r['state']), (string) array_sum($r['cells']), route('service.job.index', ['state' => $r['state']]), null));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.aging') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.aging')" :subtitle="__('service::field.aging_hint', ['n' => $aging['total']])" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <form id="list-form" method="GET" class="contents"></form>
    <div data-boxed data-aging class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::menu.aging')" :count="(string) $gridRows->count()" :columns="$gridColumns" />
        <x-ui.table :row-menu="$stateMenu" :empty="__('service::message.no_rows')" :rows="$gridRows" :compact="\App\Core\Support\Ui::compact()" :columns="$gridColumns"
                    :row-attributes="fn ($r) => ['data-aging-row' => $r['state']]" :totals="$gridTotals" :totals-label="__('service::field.kpi_travel_total')" />
    </div>

    <div data-boxed data-aging-oldest class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::field.aging_oldest')" :count="(string) count($aging['oldest'])" :columns="$oldColumns" />
        <x-ui.table :row-menu="fn ($j) => ServiceRowMenu::job($j)" :empty="__('service::message.no_rows')" :rows="$aging['oldest']" :compact="\App\Core\Support\Ui::compact()" :columns="$oldColumns" />
        <x-ui.list-totals :rows="$aging['oldest']" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
