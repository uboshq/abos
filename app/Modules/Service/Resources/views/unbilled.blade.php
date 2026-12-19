{{-- ⭐ সার্ভিসের ফাঁক ২০২ — কাজ শেষ, বিল হয়নি ([[UnbilledController]]) --}}
@php
    use App\Modules\Service\Models\JobCard;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'document_no', 'label' => __('service::doc.job'), 'width' => '9rem',
         'render' => fn ($j) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>')],
        ['key' => 'device', 'label' => __('service::field.device'), 'width' => '13rem', 'render' => fn ($j) => $j->deviceName()],
        ['key' => 'customer_name', 'label' => __('service::field.customer_name'), 'width' => '13rem'],
        ['key' => 'status', 'label' => __('service::field.status'), 'width' => '9rem',
         'render' => fn ($j) => \Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$tone">{{ $text }}</x-ui.badge>', [
             'tone' => $j->status === JobCard::DELIVERED ? 'danger' : ($j->status === JobCard::READY ? 'pending' : 'info'),
             'text' => __('service::field.state_is.'.$j->status),
         ])],
        ['key' => 'days', 'label' => __('service::field.unbilled_days'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($j) => (string) (int) ($j->stage_since ?? $j->received_at)?->diffInDays(now())],
        ['key' => 'amount', 'label' => __('service::field.unbilled_amount'), 'width' => '9rem', 'align' => 'end',
         'render' => fn ($j) => \App\Core\Support\Money::format($amounts[$j->id] ?? '0')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $rowMenu = fn ($j) => \App\Modules\Service\Support\ServiceRowMenu::job($j);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.unbilled_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.unbilled_title')" :subtitle="__('service::field.unbilled_hint')" />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-unbilled class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.unbilled_title')" :count="(string) $jobs->total()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::field.unbilled_empty')" :rows="$jobs" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-attributes="fn ($j) => ['data-unbilled-row' => $j->id]"
                    :totals="['amount' => new HtmlString('<span data-unbilled-total>'.e(\App\Core\Support\Money::format($pageTotal)).'</span>')]"
                    :totals-label="__('service::field.unbilled_page_total', ['n' => $jobs->count(), 'all' => $jobs->total()])" />
        <x-ui.list-totals :rows="$jobs" />
        <x-ui.pager :rows="$jobs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
