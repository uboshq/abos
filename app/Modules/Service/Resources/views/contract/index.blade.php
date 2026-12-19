{{-- ⭐ S6 — সেবা চুক্তির তালিকা ([[ContractController]]) --}}
@php
    use App\Modules\Service\Models\Contract;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'document_no', 'label' => __('service::field.contract_no'), 'width' => '9rem',
         'render' => fn ($c) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.contract.show', ['contract' => $c->id])).'">'.e($c->document_no).'</a>')],
        ['key' => 'title', 'label' => __('service::field.contract_title'), 'width' => '14rem'],
        ['key' => 'customer', 'label' => __('service::field.customer'), 'width' => '12rem', 'render' => fn ($c) => $c->customer?->nameWithPoint()],
        ['key' => 'kind', 'label' => __('service::field.contract_kind'), 'width' => '9rem', 'render' => fn ($c) => __('service::field.contract_kind_is.'.$c->kind)],
        ['key' => 'items', 'label' => __('service::field.devices'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($c) => (string) $c->items->count()],
        ['key' => 'ends_on', 'label' => __('service::field.contract_period'), 'width' => '12rem', 'render' => fn ($c) => $c->starts_on->format('d/m/Y').' – '.$c->ends_on->format('d/m/Y')],
        ['key' => 'price', 'label' => __('service::field.price'), 'width' => '8rem', 'align' => 'end', 'total' => 'money', 'render' => fn ($c) => \App\Core\Support\Money::format((string) $c->price)],
        ['key' => 'status', 'label' => __('service::field.status'), 'width' => '8rem',
         'render' => fn ($c) => __('service::field.contract_state_is.'.$c->state())],
    ];
    // ⭐ ফাঁক ১০৩ — "শিগগির শেষ" তালিকায় এক চাপে নবায়ন
    if ($ending && auth()->user()?->can('service.contract.manage')) {
        $columns[] = ['key' => 'renew', 'label' => '', 'width' => '7rem', 'render' => fn ($c) => view('service::contract.partials.renew', ['contract' => $c])];
    }
    // ⭐ তালিকার ছাঁচ — ছাঁকনি প্যানেল (পুরোনো চাবি ending) আর সারির ⋮ (মালিক, 19 Dec 2026)
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::flag('ending', __('service::field.contracts_ending'))]);
    $rowMenu = fn ($c) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build((string) $c->document_no, __('service::field.contract_state_is.'.$c->state()),
        route('service.contract.show', ['contract' => $c->id]), (string) $c->document_no, [
            auth()->user()?->can('update', $c) ? ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('service.contract.edit', ['contract' => $c->id])] : null,
        ]));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.contracts') }}</x-slot:title>
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::menu.contracts')" :count="(string) $contracts->total()" :columns="$columns">
            <x-slot:actions>
                <x-ui.button tone="secondary" :href="route('service.contract.visits')">{{ __('service::field.visits_due') }}</x-ui.button>
                <x-ui.button tone="secondary" :href="route('service.contract.index', $ending ? [] : ['ending' => 1])" data-contracts-ending>{{ __('service::field.contracts_ending') }}</x-ui.button>
                @can('create', Contract::class)
                    <x-ui.button tone="primary" icon="plus" :href="route('service.contract.create')">{{ __('service::field.new_contract') }}</x-ui.button>
                @endcan
            </x-slot:actions>
        </x-ui.toolbar>
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_contracts')" :rows="$contracts" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []" />
        <x-ui.list-totals :rows="$contracts" :grand="$grand ?? []" :columns="$columns" />
        <x-ui.pager :rows="$contracts" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
