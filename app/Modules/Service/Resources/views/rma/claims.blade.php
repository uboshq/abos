@php
    use App\Modules\Service\Models\JobCard;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'document_no', 'label' => __('service::doc.job'), 'width' => '9rem',
         'render' => fn ($j) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>')],
        ['key' => 'model', 'label' => __('service::field.device'), 'width' => '13rem', 'render' => fn ($j) => $j->deviceName()],
        ['key' => 'intake_kind', 'label' => __('service::field.intake_kind'), 'width' => '10rem', 'render' => fn ($j) => __('service::field.kind_short.'.$j->intake_kind)],
        ['key' => 'warranty_kind', 'label' => __('service::field.warranty'), 'width' => '9rem',
         'render' => fn ($j) => $j->warranty_kind ? __('service::field.warranty_kind_is.'.$j->warranty_kind) : null],
        ['key' => 'claim_amount', 'label' => __('service::field.claim_amount'), 'width' => '8rem', 'align' => 'end', 'total' => 'money',
         'render' => fn ($j) => $j->claim_amount !== null ? \App\Core\Support\Money::format((string) $j->claim_amount) : null],
        ['key' => 'claim_state', 'label' => __('service::field.claim_state'), 'width' => '8rem',
         'render' => fn ($j) => $j->claim_state ? __('service::field.claim_state_is.'.$j->claim_state) : '—'],
        ['key' => 'claim_settled_on', 'label' => __('service::field.claim_settled_on'), 'width' => '8rem', 'render' => fn ($j) => $j->claim_settled_on?->format('d/m/Y')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('state', __('service::field.claim_state'),
            collect(JobCard::CLAIM_STATES)->mapWithKeys(fn ($s) => [$s => __('service::field.claim_state_is.'.$s)])->all(), '—'),
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.warranty_claims') }}</x-slot:title>
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('service::menu.warranty_claims')" :count="(string) $jobs->total()" :columns="$columns" :facets="$facetPanel" />
        </form>
        <x-ui.table :empty="__('service::message.no_claims')" :rows="$jobs" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []" />
        <x-ui.list-totals :rows="$jobs" :grand="$grand ?? []" :columns="$columns" />
        <x-ui.pager :rows="$jobs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
