{{-- ⭐ সার্ভিসের ফাঁক ১৪১ — কোন যন্ত্রাংশ কোন মডেলে লাগে ([[PartFitController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $manage = auth()->user()?->can('service.price.manage') ?? false;
    $columns = [
        ['key' => 'product_id', 'label' => __('service::field.fit_part'), 'width' => '16rem', 'render' => fn ($f) => trim(($f->product?->code ?? '').' · '.($f->product?->name() ?? ''), ' ·')],
        ['key' => 'brand', 'label' => __('service::field.brand'), 'width' => '10rem'],
        ['key' => 'model', 'label' => __('service::field.model'), 'width' => '12rem', 'render' => fn ($f) => $f->model ?? __('service::field.fit_all_models')],
        ['key' => 'note', 'label' => __('service::field.note'), 'width' => '14rem'],
        ['key' => 'action', 'label' => '', 'width' => '7rem',
         'render' => fn ($f) => $manage ? new HtmlString('<form method="POST" action="'.e(route('service.fit.destroy', ['fit' => $f->id])).'">'.csrf_field().method_field('DELETE').'<button type="submit" class="text-(--color-link) hover:underline">'.e(__('service::field.fit_remove')).'</button></form>') : ''],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.fit_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.fit_title')" :subtitle="__('service::field.fit_hint')" />

    @if ($manage)
        <form method="POST" action="{{ route('service.fit.store') }}" data-fit-add class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-5">
            @csrf
            <x-ui.field name="part_code" :label="__('service::field.product_code')" required />
            <x-ui.field name="brand" :label="__('service::field.brand')" required />
            <x-ui.field name="model" :label="__('service::field.model')" :hint="__('service::field.fit_model_hint')" />
            <x-ui.field name="note" :label="__('service::field.note')" />
            <div class="flex items-end"><x-ui.button type="submit">{{ __('service::field.fit_add') }}</x-ui.button></div>
        </form>
    @endif

    <div data-boxed data-fit-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form method="GET" class="contents">
            <x-ui.toolbar :title="__('service::field.fit_title')" :count="(string) $rows->total()" :columns="$columns" :search-placeholder="__('service::field.search')" />
        </form>
        <x-ui.table :empty="$q ? __('core.empty.no_results') : __('service::message.no_rows')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
</x-layouts.app>
