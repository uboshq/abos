{{-- ⭐ সার্ভিসের ফাঁক 79 — টেকনিশিয়ানের ভ্যানের মজুদ আর আবার ভরার তালিকা ([[VanController::show()]], [[VanStock]]) --}}
@php
    use Illuminate\Support\HtmlString;

    $qty = fn (string $q) => rtrim(rtrim($q, '0'), '.') ?: '0';
    $columns = [
        ['key' => 'product', 'label' => __('service::field.van_part'), 'width' => '16rem', 'render' => fn ($r) => $r['product']->name().' · '.$r['product']->code],
        ['key' => 'par', 'label' => __('service::field.van_par'), 'width' => '7rem', 'render' => fn ($r) => $qty($r['par'])],
        ['key' => 'have', 'label' => __('service::field.van_have'), 'width' => '7rem', 'render' => fn ($r) => $qty($r['have'])],
        ['key' => 'short', 'label' => __('service::field.van_short'), 'width' => '7rem', 'render' => fn ($r) => bccomp($r['short'], '0', 4) > 0
            ? new HtmlString('<span class="font-semibold text-(--color-danger)" data-van-short="'.e((string) $r['product']->id).'">'.e($qty($r['short'])).'</span>') : '—'],
    ];
    $rowsList = collect($rows);
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $partMenu = fn ($r) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build($r['product']->code.' · '.$r['product']->name(), '', null, (string) $r['product']->code));
    // ⭐ ফাঁক 203 — গোনার পাতার কলাম; ঘরগুলো গোনার ফর্মের (`form="van-count"`)
    $countColumns = [
        ['key' => 'product', 'label' => __('service::field.van_part'), 'width' => '16rem', 'render' => fn ($r) => $r['product']->code.' · '.$r['product']->name()],
        ['key' => 'book', 'label' => __('service::field.van_book'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($r) => $qty($r['book'])],
        ['key' => 'counted', 'label' => __('service::field.van_counted'), 'width' => '8rem', 'align' => 'end',
         'render' => fn ($r) => view('service::partials.cell-field', ['name' => 'counted['.$r['product']->id.']', 'id' => 'counted-'.$r['product']->id, 'type' => 'number',
             'label' => __('service::field.van_counted').' '.$r['product']->code, 'attrs' => ['step' => 'any', 'min' => '0', 'form' => 'van-count', 'class' => 'w-24 text-end']])],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.van_title', ['name' => $technician->name()]) }}</x-slot:title>
    <p class="mb-3 text-sm text-(--color-ink-muted)">
        @if ($technician->van)
            {{ __('service::field.van_is', ['code' => $technician->van->code]) }}
        @else
            {{ __('service::field.van_none') }}
        @endif
        · {{ __('service::field.van_hint') }}
    </p>
    @if ($manage && ! $technician->van)
        <form method="POST" action="{{ route('service.technician.van.open', ['technician' => $technician->id]) }}" class="mb-3">
            @csrf
            <x-ui.button type="submit" tone="primary">{{ __('service::field.van_open') }}</x-ui.button>
        </form>
    @endif
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.van_refill_list')" :count="(string) $rowsList->count()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$partMenu" :empty="__('service::field.van_no_levels')" :rows="$rowsList" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
    </div>
    @if ($manage)
        <form method="GET" action="{{ route('service.technician.van', ['technician' => $technician->id]) }}" class="mt-3 flex flex-wrap items-end gap-2" data-van-search>
            <div class="w-72"><x-ui.field name="q" :label="__('service::field.van_search')" :value="request('q')" /></div>
            <x-ui.button type="submit" tone="secondary">{{ __('service::field.van_search') }}</x-ui.button>
        </form>
        <form method="POST" action="{{ route('service.technician.van.level', ['technician' => $technician->id]) }}" class="mt-3 flex flex-wrap items-end gap-2">
            @csrf
            <div class="w-72"><x-ui.select name="product_id" :label="__('service::field.van_part')" required :options="$products" :placeholder="__('core.form.choose')" /></div>
            <div class="w-28"><x-ui.field name="par_qty" type="number" :label="__('service::field.van_par')" required /></div>
            <x-ui.button type="submit" tone="secondary">{{ __('service::field.van_level_save') }}</x-ui.button>
        </form>
        @if ($technician->van && $rowsList->contains(fn ($r) => bccomp($r['short'], '0', 4) > 0))
            <form method="POST" action="{{ route('service.technician.van.refill', ['technician' => $technician->id]) }}" class="mt-3">
                @csrf
                <x-ui.button type="submit" tone="primary">{{ __('service::field.van_refill') }}</x-ui.button>
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.van_refill_hint') }}</p>
            </form>
        @endif
    @endif
    {{-- ⭐ ফাঁক 203 — ভ্যানের মাল গোনা: খাতার সংখ্যা পাশে, গোনা লিখে মজুদের গণনার খসড়া (পার্থক্য মজুদের অনুমোদনে) --}}
    @if ($sheet !== [])
        <div data-boxed data-van-count class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.van_count')" :count="(string) count($sheet)" :columns="$countColumns" />
            <x-ui.table :row-menu="$partMenu" :rows="collect($sheet)" :compact="\App\Core\Support\Ui::compact()" :columns="$countColumns"
                        :row-attributes="fn ($r) => ['data-van-count-row' => $r['product']->id]"
                        :totals="['book' => '']" :totals-label="__('service::field.van_count_lines', ['n' => count($sheet)])" />
            <form id="van-count" method="POST" action="{{ route('service.technician.van.count', ['technician' => $technician->id]) }}" class="p-4">
                @csrf
                @error('counted')<p class="mb-1 text-sm text-(--color-danger)">{{ $message }}</p>@enderror
                <x-ui.button type="submit" tone="primary">{{ __('service::field.van_count_save') }}</x-ui.button>
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.van_count_hint') }}</p>
            </form>
        </div>
    @endif
    </x-ui.filter-layout>
</x-layouts.app>
