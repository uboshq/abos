{{-- ⭐ S5 — পড়ে থাকা যন্ত্র ([[AbandonedController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $link = fn ($j) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>');
    $days = fn ($j) => $j->stage_since === null ? 0 : (int) $j->stage_since->diffInDays(now());
    $columns = [
        ['key' => 'document_no', 'label' => __('service::doc.job'), 'width' => '9rem', 'render' => $link],
        ['key' => 'customer_name', 'label' => __('service::field.customer_name'), 'width' => '12rem', 'render' => fn ($j) => trim($j->customer_name.' · '.$j->customer_phone, ' ·')],
        ['key' => 'model', 'label' => __('service::field.device'), 'width' => '13rem', 'render' => fn ($j) => $j->deviceName()],
        ['key' => 'waiting', 'label' => __('service::field.waiting_days'), 'width' => '7rem',
         'render' => fn ($j) => $days($j) >= $limit ? new HtmlString('<span class="font-semibold text-(--color-danger)">'.$days($j).'</span>') : (string) $days($j)],
        ['key' => 'reminded_days', 'label' => __('service::field.reminded_at'), 'width' => '8rem', 'render' => fn ($j) => $j->reminded_days > 0 ? (string) $j->reminded_days : '—'],
        ['key' => 'abandoned_at', 'label' => __('service::field.abandoned'), 'width' => '12rem', 'render' => function ($j) use ($days, $limit) {
            if ($j->abandoned_at !== null) {
                // ⭐ ফাঁক ৬৯ — চিহ্ন দেওয়া যন্ত্র মজুদে তোলার পথ (চাবি থাকলে)
                if (auth()->user()?->can('service.abandoned.stock') && auth()->user()?->can('bill', $j)) {
                    return new HtmlString(e($j->abandoned_at->format('d/m/Y')).' · <a class="text-sm font-medium text-(--color-link) hover:underline" href="'
                        .e(route('service.abandoned.stock_form', ['job' => $j->id])).'">'.e(__('service::field.abandoned_to_stock')).'</a>');
                }

                return $j->abandoned_at->format('d/m/Y');
            }
            if ($days($j) < $limit || ! auth()->user()?->can('bill', $j)) {
                return null;
            }

            return new HtmlString('<form method="POST" action="'.e(route('service.abandoned.mark', ['job' => $j->id])).'">'.\Illuminate\Support\Facades\Blade::render('@csrf')
                .'<button type="submit" class="text-sm font-medium text-(--color-link) hover:underline">'.e(__('service::field.mark_abandoned')).'</button></form>');
        }],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::dates(__('core.list_filter.date'))]);
    $rowMenu = fn ($j) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build((string) $j->document_no, $j->deviceName(), route('service.job.show', ['job' => $j->id]), (string) $j->document_no, [
            $j->abandoned_at === null ? ['label' => __('service::field.mark_abandoned'), 'icon' => 'pause', 'url' => route('service.abandoned.mark', ['job' => $j->id]), 'method' => 'post', 'tone' => 'danger'] : null,
        ]));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.abandoned') }}</x-slot:title>
    <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('service::field.abandoned_hint', ['days' => $limit]) }}</p>
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::menu.abandoned')" :count="(string) $jobs->total()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_abandoned')" :rows="$jobs" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$jobs" />
        <x-ui.pager :rows="$jobs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
