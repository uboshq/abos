{{--
    ⭐ বিউটির গ্রাহক — কোম্পানি-জোড়া এক প্রোফাইলের তালিকা ([[CustomerController::index()]])।
    ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026: "ফিল্টারের বারটাও দেও নাই") — ছাঁকনি ([[GuestListFilters]]), খোঁজা, সাজানো,
      কলাম, দৃশ্য; সারির ⋮ মেনু ([[BeautyRowMenus]])। ⓘ আগে খালি HTML টেবিল ছিল।
--}}
@php
    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use App\Modules\Beauty\Support\Lists\GuestListFilters;
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\HtmlString;

    $user = auth()->user();
    $columns = [
        ['key' => 'name', 'label' => __('beauty::guest.name'), 'width' => '16rem', 'render' => fn ($c) => new HtmlString(
            '<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.customer.show', $c)).'">'.e($c->nameWithPoint()).'</a>')],
        ['key' => 'phone', 'label' => __('beauty::guest.phone'), 'width' => '10rem', 'render' => fn ($c) => new HtmlString('<span class="font-mono">'.e($c->phone).'</span>')],
        ['key' => 'visits', 'label' => __('beauty::guest.visits'), 'width' => '6rem', 'numeric' => true, 'render' => fn ($c) => (string) (int) $c->beauty_visits],
    ];
    // ⭐ সারির ⋮ — দেখুন/প্রিভিউ/ইতিহাস · নতুন বুকিং, গ্রাহকের পুরো পাতা, সম্পাদনা; মোছা নেই (বিল আর বুকিং নাম ধরে রাখে)
    $rowMenu = fn ($c) => view('beauty::partials.row-menu', ['items' => BeautyRowMenus::build(
        trim(($c->code ? $c->code.' · ' : '').$c->nameWithPoint()), BeautyRowMenus::state((bool) $c->is_active),
        route('beauty.customer.show', $c), (string) ($c->code ?: $c->phone), [
            ['label' => __('beauty::list.action.new_booking'), 'icon' => 'plus', 'url' => route('beauty.booking.create'),
             'off' => $user?->can('beauty.appointment.create') ? null : __('core.row_menu.why_no_key')],
            Route::has('customer.show') && $user?->can('customer.view')
                ? ['label' => __('beauty::list.action.customer_page'), 'icon' => 'customer', 'url' => route('customer.show', $c->id)] : null,
            Route::has('customer.edit') ? BeautyRowMenus::edit(route('customer.edit', $c->id), (bool) $user?->can('customer.update')) : null,
            BeautyRowMenus::deleteKept(),
        ])]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::guest.title') }}</x-slot:title>
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::guest.title')">
    <div data-boxed data-guest-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::guest.title')" :count="(string) $rows->total()" :columns="$columns"
                :search-placeholder="__('beauty::guest.search')"
                :sort="\App\Core\ListFilter\ListSort::labels(array_keys(GuestListFilters::SORTS))"
                :facets="$filters" view>
                <x-slot:actions>
                    @can('beauty.appointment.create')
                        <x-ui.button tone="primary" icon="plus" :href="route('beauty.booking.create')">{{ __('beauty::list.action.new_booking') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::guest.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
            :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" :totals="[['label' => __('beauty::guest.visits_on_page'), 'value' => (string) $totals['visits']]]" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
