{{-- ⭐ S6 — দিনের আনা-নেওয়া ([[JobLogisticsController::trips()]]); আগের দিনের বাকি পরিকল্পনাও উপরে থাকে --}}
@php
    use App\Modules\Service\Models\Trip;
    use Illuminate\Support\HtmlString;

    $canSettle = auth()->user()?->can('service.logistics.manage');
    $columns = [
        ['key' => 'scheduled_on', 'label' => __('service::field.trip_on'), 'width' => '8rem', 'render' => fn ($t) => $t->scheduled_on->format('d/m').($t->slot ? ' · '.$t->slot : '')],
        ['key' => 'kind', 'label' => __('service::field.trip_kind'), 'width' => '7rem', 'render' => fn ($t) => __('service::field.trip_kind_is.'.$t->kind)],
        ['key' => 'job', 'label' => __('service::doc.job'), 'width' => '9rem', 'render' => fn ($t) => $t->job === null ? null
            : new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $t->job->id])).'">'.e($t->job->document_no).'</a>')],
        ['key' => 'address', 'label' => __('service::field.address'), 'width' => '16rem', 'render' => fn ($t) => trim($t->address.($t->contact_phone ? ' · '.$t->contact_phone : ''))],
        ['key' => 'rider', 'label' => __('service::field.rider'), 'width' => '9rem'],
        ['key' => 'fee', 'label' => __('service::field.trip_fee'), 'width' => '6rem', 'align' => 'end', 'total' => 'money', 'render' => fn ($t) => \App\Core\Support\Money::format((string) $t->fee)],
        ['key' => 'state', 'label' => __('service::field.status'), 'width' => '14rem', 'render' => function ($t) use ($canSettle) {
            if ($t->state !== Trip::PLANNED || ! $canSettle) {
                return __('service::field.trip_state_is.'.$t->state);
            }
            $form = '<form method="POST" action="'.e(route('service.trip.settle', ['trip' => $t->id])).'" class="flex flex-wrap items-center gap-1">'.\Illuminate\Support\Facades\Blade::render('@csrf')
                .view('service::partials.cell-field', ['name' => 'note', 'id' => 'trip-note-'.$t->id, 'label' => __('service::field.note'),
                    'attrs' => ['placeholder' => __('service::field.note'), 'class' => 'w-24 text-xs']])->render();
            foreach ([Trip::DONE, Trip::FAILED, Trip::CANCELLED] as $s) {
                $form .= '<button type="submit" name="state" value="'.$s.'" class="text-xs font-medium text-(--color-link) hover:underline">'.e(__('service::field.trip_state_is.'.$s)).'</button>';
            }

            return new HtmlString($form.'</form>');
        }],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::day('date', __('service::field.trip_on'), $day->toDateString())]);
    $rowMenu = fn ($t) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build($t->scheduled_on->format('d/m').' · '.__('service::field.trip_kind_is.'.$t->kind), __('service::field.trip_state_is.'.$t->state), $t->job === null ? null : route('service.job.show', ['job' => $t->job->id]), $t->job?->document_no));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.trips') }}</x-slot:title>
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::menu.trips')" :count="(string) $trips->count()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_trips')" :rows="$trips" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="['fee' => \App\Core\Support\Money::sumOf($trips, fn ($t) => (string) $t->fee)]" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
