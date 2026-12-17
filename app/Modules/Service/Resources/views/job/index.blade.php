@php
    use App\Modules\Service\Models\JobCard;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'document_no', 'label' => __('service::doc.job'), 'width' => '9rem',
         'render' => fn ($j) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>'
             .($j->express ? ' <span class="text-(--color-danger)">⚡</span>' : ''))],
        ['key' => 'received_at', 'label' => __('service::field.received_at'), 'width' => '9rem',
         'render' => fn ($j) => $j->received_at?->format('d/m/Y H:i')],
        ['key' => 'customer_name', 'label' => __('service::field.customer'), 'width' => '14rem',
         'render' => fn ($j) => $j->customer_name.' · '.$j->customer_phone],
        ['key' => 'model', 'label' => __('service::field.device'), 'width' => '14rem',
         'render' => fn ($j) => $j->deviceName().($j->imei1 ? ' · '.$j->imei1 : '')],
        ['key' => 'intake_kind', 'label' => __('service::field.intake_kind'), 'width' => '10rem',
         'render' => fn ($j) => __('service::field.kind_short.'.$j->intake_kind)],
        ['key' => 'promised_on', 'label' => __('service::field.promised_on'), 'width' => '8rem',
         'render' => fn ($j) => $j->promised_on?->format('d/m/Y')],
        ['key' => 'status', 'label' => __('service::field.status'), 'width' => '9rem',
         'render' => fn ($j) => __('service::field.state_is.'.$j->status)],
    ];

    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('state', __('service::field.status'),
            ['open' => __('service::field.open_only')] + collect(JobCard::STATES)->mapWithKeys(fn ($s) => [$s => __('service::field.state_is.'.$s)])->all(),
            '—'),
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.jobs') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('service::menu.jobs')"
                          :count="trans_choice('service::message.job_count', $jobs->total(), ['count' => $jobs->total()])"
                          :columns="$columns"
                          :search-placeholder="__('service::field.search')"
                          :sort="$sortOptions" :facets="$facetPanel">
                <x-slot:actions>
                    @can('create', JobCard::class)
                        <x-ui.button tone="primary" icon="plus" :href="route('service.job.create')">
                            {{ __('service::menu.new_job') }}
                        </x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :empty="$q ? __('core.empty.no_results') : __('service::message.no_jobs')"
                    :rows="$jobs" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />

        <x-ui.list-totals :rows="$jobs" />
        <x-ui.pager :rows="$jobs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
