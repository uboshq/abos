{{-- ⭐ বিউটি B1 — সেবা-তালিকা ([[ServiceController::index()]]); দাম দাম-ইঞ্জিন থেকে, দেখা শাখার --}}
@php
    use App\Core\Support\Money;
    use Illuminate\Support\HtmlString;

    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use App\Modules\Beauty\Support\Lists\ServiceListFilters;

    $bn = app()->getLocale() === 'bn';
    $cats = $categories->keyBy('id');
    // ⭐ সারির ⋮ — দেখুন/প্রিভিউ/ইতিহাস · সম্পাদনা, চালু/বন্ধ, মুছুন (ধূসর, কারণসহ)
    $rowMenu = fn ($s) => view('beauty::partials.row-menu', ['items' => BeautyRowMenus::build(
        trim($s->code.' · '.($bn && $s->name_bn ? $s->name_bn : $s->name_en)), BeautyRowMenus::state((bool) $s->active),
        route('beauty.service.edit', $s->public_id), (string) ($s->code ?: $s->name_en), [
            BeautyRowMenus::edit(route('beauty.service.edit', $s->public_id), $canEdit),
            BeautyRowMenus::toggle(route('beauty.service.active', $s->public_id), (bool) $s->active, $canEdit),
            BeautyRowMenus::deleteKept(),
        ])]);
    $columns = [
        ['key' => 'code', 'label' => __('beauty::master.service.code'), 'width' => '7rem'],
        // ⓘ সর্বমোট = কয়টা সেবা (পুরো ছাঁকা তালিকা) — দামের যোগ অর্থহীন, তাই দামের ঘরে কিছু নয়
        ['key' => 'name', 'label' => __('beauty::master.service.name'), 'width' => '16rem', 'total' => 'shown', 'render' => fn ($s) => new HtmlString(
            '<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.service.edit', $s->public_id)).'">'.e($bn && $s->name_bn ? $s->name_bn : $s->name_en).'</a>'
            .($bn && $s->name_bn ? ' <span class="text-(--color-ink-muted)">'.e($s->name_en).'</span>' : ''))],
        ['key' => 'category', 'label' => __('beauty::master.service.category'), 'width' => '9rem', 'render' => fn ($s) => $bn && $cats->get($s->category_id)?->name_bn ? $cats->get($s->category_id)->name_bn : $cats->get($s->category_id)?->name_en],
        ['key' => 'duration_min', 'label' => __('beauty::master.service.minutes'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($s) => $s->prep_min || $s->cleanup_min ? $s->prep_min.' + '.$s->duration_min.' + '.$s->cleanup_min : (string) $s->duration_min],
        ['key' => 'price', 'label' => __('beauty::master.service.price_here'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($s) => Money::format($prices[$s->id] ?? '0')],
        ['key' => 'flags', 'label' => __('beauty::master.service.flags'), 'width' => '12rem', 'render' => fn ($s) => implode(' · ', array_filter([
            $s->online_bookable ? __('beauty::master.service.online') : null,
            $s->clinical ? __('beauty::master.service.clinical') : null,
            $s->consent_form_id ? __('beauty::master.service.consent') : null,
            $s->gender !== 'any' ? __('beauty::master.gender.'.$s->gender) : null,
            $s->active ? null : __('beauty::master.inactive'),
        ]))],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.services') }}</x-slot:title>
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::menu.services')">
    <div data-boxed data-service-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::menu.services')" :count="(string) $rows->total()" :columns="$columns"
                :search-placeholder="__('beauty::list.search.service')"
                :sort="\App\Core\ListFilter\ListSort::labels(array_keys(ServiceListFilters::SORTS))"
                :facets="$filters" view>
                <x-slot:actions>
                    @can('beauty.service.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('beauty.service.create')">{{ __('beauty::master.service.new') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::master.service.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
            :grand="['name' => __('beauty::master.service.count', ['n' => $rows->total()])]" :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
