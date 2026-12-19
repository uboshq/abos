{{-- ⭐ সার্ভিসের ফাঁক 256 — দক্ষতার ছক ([[OpsReportController::skills()]]) --}}
@php
    use App\Modules\Service\Models\Technician;
    use Illuminate\Support\HtmlString;

    $tone = ['ok' => 'success', 'soon' => 'pending', 'expired' => 'danger'];
    $columns = [['key' => 'technician', 'label' => __('service::field.technician'), 'width' => '13rem', 'render' => fn ($r) => $r['technician']->name()]];
    foreach (Technician::SKILLS as $s) {
        $columns[] = ['key' => 's_'.$s, 'label' => __('service::field.skill_is.'.$s), 'width' => '8rem', 'render' => function ($r) use ($s, $tone) {
            $state = $r['cells'][$s] ?? 'none';
            $inner = $state === 'none' ? '—'
                : \Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$tone">{{ $text }}</x-ui.badge>', ['tone' => $tone[$state], 'text' => __('service::field.skills_state.'.$state)]);

            return new HtmlString('<span data-skill-cell="'.e($s.':'.$state).'">'.($state === 'none' ? e($inner) : $inner).'</span>');
        }];
    }
    $totals = [];
    foreach ($able as $s => $n) {
        $totals['s_'.$s] = new HtmlString('<span data-skill-able="'.e((string) $s).'">'.e((string) $n).'</span>');
    }
    $rows = collect($grid);
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($r) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build($r['technician']->name(), '', null, $r['technician']->name(), [
            auth()->user()?->can('update', $r['technician']) ? ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('service.technician.edit', ['technician' => $r['technician']->id])] : null,
        ]));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.skills_matrix') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.skills_matrix')" :subtitle="__('service::field.skills_matrix_hint')" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-skills-matrix class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::menu.skills_matrix')" :count="(string) $rows->count()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_rows')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-attributes="fn ($r) => ['data-skills-tech' => $r['technician']->id]" :totals="$totals" :totals-label="__('service::field.skills_able')" />
        <x-ui.list-totals :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
