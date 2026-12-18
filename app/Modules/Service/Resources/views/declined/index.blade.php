{{-- ⭐ সার্ভিসের ফাঁক ১২১ — গ্রাহক "না" বলা কাজ ([[DeclinedWorkController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'document_no', 'label' => __('service::field.job_no'), 'width' => '9rem',
         'render' => fn ($j) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>')],
        ['key' => 'consent_at', 'label' => __('service::field.declined_on'), 'width' => '9rem', 'render' => fn ($j) => $j->consent_at?->format('d/m/Y')],
        ['key' => 'customer_name', 'label' => __('service::field.customer'), 'width' => '14rem', 'render' => fn ($j) => trim($j->customer_name.' · '.$j->customer_phone, ' ·')],
        ['key' => 'model', 'label' => __('service::field.device'), 'width' => '12rem', 'render' => fn ($j) => $j->deviceName()],
        ['key' => 'quote_total', 'label' => __('service::field.declined_amount'), 'width' => '8rem', 'render' => fn ($j) => \App\Core\Support\Money::format((string) $j->quote_total)],
        ['key' => 'action', 'label' => '', 'width' => '10rem',
         'render' => fn ($j) => $j->declined_estimate_id
             ? new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('service.estimate.show', ['estimate' => $j->declined_estimate_id])).'">'.e(__('service::field.declined_open_estimate')).'</a>')
             : new HtmlString('<form method="POST" action="'.e(route('service.declined.estimate', ['job' => $j->id])).'">'.\Illuminate\Support\Facades\Blade::render('@csrf').'<button type="submit" class="text-(--color-link) hover:underline">'.e(__('service::field.declined_make_estimate')).'</button></form>')],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.declined_title') }}</x-slot:title>

    <div data-boxed data-declined class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form method="GET" class="contents">
            <x-ui.toolbar :title="__('service::field.declined_title')" :count="(string) $jobs->total()" :columns="$columns" :search-placeholder="__('service::field.search')" />
        </form>

        <x-ui.table :empty="$q ? __('core.empty.no_results') : __('service::message.no_rows')"
                    :rows="$jobs" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []" />

        <x-ui.list-totals :rows="$jobs" :columns="$columns" />
        <x-ui.pager :rows="$jobs" />
    </div>
</x-layouts.app>
