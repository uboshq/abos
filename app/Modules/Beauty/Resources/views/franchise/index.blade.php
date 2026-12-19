{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — চুক্তির তালিকা ([[AgreementController::index()]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'document_no', 'label' => __('beauty::franchise.f.document_no'), 'width' => '9rem',
         'render' => fn ($a) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('beauty.franchise.show', ['agreement' => $a->id])).'">'.e($a->document_no).'</a>')],
        ['key' => 'franchisee', 'label' => __('beauty::franchise.f.franchisee'), 'width' => '14rem', 'render' => fn ($a) => $a->franchisee?->name_bn ?: $a->franchisee?->name_en],
        ['key' => 'type', 'label' => __('beauty::franchise.f.type'), 'width' => '9rem', 'render' => fn ($a) => __('beauty::franchise.type.'.$a->type)],
        ['key' => 'starts_on', 'label' => __('beauty::franchise.f.starts_on'), 'width' => '8rem', 'render' => fn ($a) => $a->starts_on?->format('d/m/Y')],
        ['key' => 'ends_on', 'label' => __('beauty::franchise.f.ends_on'), 'width' => '8rem', 'render' => fn ($a) => $a->ends_on?->format('d/m/Y') ?? '—'],
        ['key' => 'initial_fee', 'label' => __('beauty::franchise.f.initial_fee'), 'width' => '9rem', 'render' => fn ($a) => \App\Core\Support\Money::format((string) $a->initial_fee)],
        ['key' => 'state', 'label' => __('beauty::franchise.f.state'), 'width' => '8rem', 'render' => fn ($a) => __('beauty::franchise.state.'.$a->state)],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::franchise.title') }}</x-slot:title>


    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-franchise-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::franchise.title')" :count="(string) $rows->total()" :columns="$columns" :search-placeholder="__('beauty::franchise.search')"
                :sort="['recent' => __('beauty::lists.sort.recent'), 'oldest' => __('beauty::lists.sort.oldest'), 'number' => __('beauty::lists.sort.number')]" :facets="$filters" view>
                <x-slot:actions>
                    @can('beauty.franchise.manage')
                        <x-ui.button tone="primary" icon="plus" :href="route('beauty.franchise.create')" data-franchise-new>{{ __('beauty::franchise.new') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :grid="request('view') === 'grid'" :empty="$q ? __('core.empty.no_results') : __('beauty::franchise.empty')"
                    :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::agreement($r)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
