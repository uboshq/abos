{{--
    ⭐ কর্মীর ব্যক্তিগত ব্লক সময় — এই সময়ে নতুন বুকিং বসে না।
    ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — আগে খালি <ul>; এখন ছাঁকনি ([[BlockListFilters]]), খোঁজা, কলাম, সারির ⋮ (সরান, ক্যালেন্ডার)।
--}}
@php
    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use App\Modules\Beauty\Support\Lists\BlockListFilters;
    use Illuminate\Support\Facades\Route;

    $columns = [
        ['key' => 'pro', 'label' => __('beauty::desk.professional'), 'width' => '12rem', 'render' => fn ($b) => $b->pro],
        ['key' => 'when', 'label' => __('beauty::desk.block.date'), 'width' => '12rem', 'render' => fn ($b) => $b->from->format('d/m/Y H:i').'–'.$b->to->format('H:i')],
        ['key' => 'reason', 'label' => __('beauty::desk.block.reason'), 'width' => '16rem', 'wrap' => true, 'render' => fn ($b) => (string) $b->model->reason],
    ];
    $rowMenu = fn ($b) => view('beauty::partials.row-menu', ['items' => BeautyRowMenus::build(
        $b->pro.' · '.$b->from->format('d/m H:i'), __($b->to->isPast() ? 'beauty::list.when.past' : 'beauty::list.when.coming'), null, null, [
            Route::has('beauty.calendar') ? ['label' => __('beauty::list.action.pro_calendar'), 'icon' => 'calendar', 'url' => route('beauty.calendar', ['date' => $b->from->toDateString()])] : null,
            ['label' => __('beauty::desk.block.remove'), 'icon' => 'trash', 'tone' => 'danger', 'method' => 'post', 'url' => route('beauty.blocks.destroy', $b->model->public_id),
             'confirm' => __('beauty::list.action.remove_block_confirm'), 'off' => $b->to->isPast() ? __('beauty::list.why.block_past') : null],
        ])]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::desk.block.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::desk.block.title')" />

    @if (session('saved'))
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <section id="blocks-new" data-boxed data-blocks-new class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('beauty::desk.block.new') }}</h2>
        <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('beauty::desk.block.hint') }}</p>
        <form method="POST" action="{{ route('beauty.blocks.store') }}" class="grid gap-3 sm:grid-cols-5">
            @csrf
            <x-ui.select name="professional_id" :label="__('beauty::desk.professional')" :options="$pros" :selected="old('professional_id')" required />
            <x-ui.field name="date" type="date" :label="__('beauty::desk.block.date')" :value="old('date', now()->toDateString())" required />
            <x-ui.field name="from" type="time" :label="__('beauty::desk.block.from')" :value="old('from')" required />
            <x-ui.field name="to" type="time" :label="__('beauty::desk.block.to')" :value="old('to')" required />
            <x-ui.field name="reason" :label="__('beauty::desk.block.reason')" :value="old('reason')" required />
            <div class="sm:col-span-5"><x-ui.button type="submit" data-blocks-save>{{ __('beauty::desk.block.save') }}</x-ui.button></div>
        </form>
    </section>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::desk.block.title')">
    <div data-boxed data-blocks-list class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::desk.block.coming')" :count="(string) $rows->total()" :columns="$columns"
                :search-placeholder="__('beauty::desk.block.reason')"
                :sort="\App\Core\ListFilter\ListSort::labels(array_keys(BlockListFilters::SORTS))"
                :facets="$filters" view>
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" href="#blocks-new">{{ __('beauty::desk.block.new') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::desk.block.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
            :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
