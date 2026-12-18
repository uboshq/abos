{{-- ⭐ সার্ভিসের ফাঁক ৮৬ — যন্ত্র ছাড়া দ্রুত এস্টিমেটের তালিকা ([[EstimateController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'document_no', 'label' => __('service::field.estimate'), 'width' => '9rem',
         'render' => fn ($e) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.estimate.show', ['estimate' => $e->id])).'">'.e($e->document_no).'</a>')],
        ['key' => 'created_at', 'label' => __('service::field.received_at'), 'width' => '9rem', 'render' => fn ($e) => $e->created_at?->format('d/m/Y H:i')],
        ['key' => 'customer_name', 'label' => __('service::field.customer'), 'width' => '14rem', 'render' => fn ($e) => trim($e->customer_name.' · '.$e->customer_phone, ' ·')],
        ['key' => 'model', 'label' => __('service::field.device'), 'width' => '12rem', 'render' => fn ($e) => $e->deviceName()],
        ['key' => 'total', 'label' => __('service::field.estimate_total'), 'width' => '8rem', 'render' => fn ($e) => \App\Core\Support\Money::format((string) $e->total)],
        ['key' => 'state', 'label' => __('service::field.status'), 'width' => '8rem',
         'render' => fn ($e) => $e->job_card_id ? __('service::field.estimate_converted') : ($e->expired() ? __('service::field.estimate_expired') : '—')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.estimates') }}</x-slot:title>

    <div data-boxed data-estimates class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form method="GET" class="contents">
            <x-ui.toolbar :title="__('service::menu.estimates')" :count="(string) $estimates->total()" :columns="$columns" :search-placeholder="__('service::field.search')">
                <x-slot:actions>
                    <x-ui.button tone="secondary" :href="route('service.declined.index')">{{ __('service::field.declined_link') }}</x-ui.button>
                    @can('create', \App\Modules\Service\Models\JobCard::class)
                        <x-ui.button tone="primary" icon="plus" :href="route('service.estimate.create')">{{ __('service::field.estimate_new') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :empty="$q ? __('core.empty.no_results') : __('service::message.no_estimates')"
                    :rows="$estimates" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []" />

        <x-ui.list-totals :rows="$estimates" />
        <x-ui.pager :rows="$estimates" />
    </div>
</x-layouts.app>
