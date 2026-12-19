{{-- ⭐ S6 ধাপ ৩ — দিনের সাইট-ভিজিট ([[FieldVisitController::index()]]); টেকনিশিয়ান নিজেরটা, আগের দিনের খোলা যাওয়াও উপরে --}}
@php
    use App\Modules\Service\Models\FieldVisit;
    use Illuminate\Support\HtmlString;

    $link = fn (string $href, string $text) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e($href).'">'.e($text).'</a>');
    $columns = [
        ['key' => 'scheduled_at', 'label' => __('service::field.visit_at'), 'width' => '8rem',
            'render' => fn ($v) => $link(route('service.field.show', ['visit' => $v->id]), $v->scheduled_at->format('d/m H:i'))],
        ['key' => 'job', 'label' => __('service::doc.job'), 'width' => '9rem', 'render' => fn ($v) => $v->job === null ? null
            : $link(route('service.job.show', ['job' => $v->job->id]), (string) $v->job->document_no)],
        ['key' => 'technician', 'label' => __('service::field.technician'), 'width' => '9rem', 'render' => fn ($v) => $v->technician?->name()],
        ['key' => 'address', 'label' => __('service::field.address'), 'width' => '16rem', 'render' => fn ($v) => trim($v->address.($v->contact_phone ? ' · '.$v->contact_phone : ''))],
        ['key' => 'purpose', 'label' => __('service::field.visit_purpose'), 'width' => '12rem'],
        ['key' => 'state', 'label' => __('service::field.status'), 'width' => '7rem', 'render' => fn ($v) => __('service::field.field_state_is.'.$v->state)],
    ];
    // ⭐ পুরোনো দিন আর টেকনিশিয়ানের ঘর এখন ছাঁকনি প্যানেলে (একই চাবি date, technician)
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::day('date', __('service::field.visit_at'), $day->toDateString()),
        $restricted ? null : \App\Core\ListFilter\Facets::pick('technician', __('service::field.technician'), $technicians->mapWithKeys(fn ($t) => [$t->id => $t->name()])->all(), __('service::field.all_technicians')),
    ]);
    $rowMenu = fn ($v) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build($v->scheduled_at->format('d/m H:i'), __('service::field.field_state_is.'.$v->state), route('service.field.show', ['visit' => $v->id]), $v->job?->document_no, [
            $v->job !== null ? ['label' => __('service::doc.job'), 'icon' => 'paper', 'url' => route('service.job.show', ['job' => $v->job->id])] : null,
        ]));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.field_service') }}</x-slot:title>
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.site_visits')" :count="(string) $visits->count()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_field_visits')" :rows="$visits" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$visits->count()" :columns="$columns" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
