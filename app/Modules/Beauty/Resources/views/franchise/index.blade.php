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

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <x-ui.select name="state" :label="__('beauty::franchise.f.state')" :selected="$state" placeholder="—"
                :options="collect(\App\Modules\Beauty\Models\Franchise\FranchiseAgreement::STATES)->mapWithKeys(fn ($s) => [$s => __('beauty::franchise.state.'.$s)])->all()" />
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.show') }}</x-ui.button>
        </form>
        @can('beauty.franchise.manage')
            <x-ui.button tone="primary" icon="plus" :href="route('beauty.franchise.create')" data-franchise-new>{{ __('beauty::franchise.new') }}</x-ui.button>
        @endcan
    </div>

    <div data-boxed data-franchise-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form method="GET" class="contents">
            <input type="hidden" name="state" value="{{ $state }}">
            <x-ui.toolbar :title="__('beauty::franchise.title')" :count="(string) $rows->total()" :columns="$columns" :search-placeholder="__('beauty::franchise.search')" />
        </form>
        <x-ui.table :empty="$q ? __('core.empty.no_results') : __('beauty::franchise.empty')"
                    :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []"
                    :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::agreement($r)])" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
</x-layouts.app>
