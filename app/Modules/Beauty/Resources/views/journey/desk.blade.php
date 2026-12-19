{{-- ⭐ বিউটি — ডেস্কের "এখন কোথায়" ([[JourneyController::desk()]], [[SpaJourney::today()]]): আজকের প্রতিটা স্পা-যাত্রা, চলতি ধাপ আর পরেরটা (§13-94) --}}
@php
    $step = fn (?array $s) => $s === null ? '—' : $s['service'].' · '.($s['rooms'] === [] ? '—' : implode(', ', $s['rooms'])).' · '.$s['starts']->format('H:i').'–'.$s['ends']->format('H:i');
    $columns = [
        ['key' => 'guest', 'label' => __('beauty::journey.f.guest'), 'width' => '12rem',
         'render' => fn ($j) => view('beauty::journey._link', ['appointment' => $j->appointment, 'text' => $guests->get($j->appointment->customer_id)?->name() ?? __('beauty::journey.walk_in')])],
        ['key' => 'steps', 'label' => __('beauty::journey.f.steps'), 'width' => '6rem', 'numeric' => true, 'render' => fn ($j) => count($j->steps)],
        ['key' => 'current', 'label' => __('beauty::journey.f.now'), 'width' => '18rem', 'wrap' => true, 'render' => fn ($j) => $step($j->current)],
        ['key' => 'next', 'label' => __('beauty::journey.f.next'), 'width' => '18rem', 'wrap' => true, 'render' => fn ($j) => $step($j->next)],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::journey.desk_title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::journey.desk_title')" :subtitle="$branches[$branch] ?? ''" />


    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-journey-desk class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents" data-journey-filter>
            <x-ui.toolbar :title="__('beauty::journey.desk_title')" :count="(string) $rows->total()" :columns="$columns" :search="false" :facets="$filters" view />
        </form>
        <x-ui.table :grid="request('view') === 'grid'" :empty="__('beauty::journey.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::journey($r->appointment, $guests->get($r->appointment->customer_id))])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" :totals="[['label' => __('beauty::journey.states.now'), 'value' => (string) $counts['now'], 'tone' => 'ok'], ['label' => __('beauty::journey.waiting'), 'value' => (string) $counts['waiting']]]" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
