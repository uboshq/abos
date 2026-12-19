{{--
    ⭐ অপচয় — লেখা, তারিখ ধরে তালিকা, কারণ ধরে খরচ (মালিক, ১৭ ডিসেম্বর ২০২৬; [[WastageController]])।
    ⓘ Alpine নেই — CSP-নিরাপদ; পণ্য বাছা datalist দিয়ে।
--}}
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2))
@php
    $columns = [
        ['key' => 'waste_no', 'label' => __('restaurant::wastage.no'), 'width' => '8rem'],
        ['key' => 'trx_date', 'label' => __('restaurant::wastage.date'), 'width' => '7rem', 'render' => fn ($w) => $w->trx_date->format('d-m-Y')],
        ['key' => 'item', 'label' => __('restaurant::wastage.item'), 'width' => '14rem', 'wrap' => true,
         'render' => fn ($w) => new \Illuminate\Support\HtmlString(e((string) $w->product?->name()).($w->by_recipe ? ' <span class="text-xs">('.e(__('restaurant::wastage.by_recipe')).')</span>' : '')
            .($w->note ? '<span class="block text-xs">'.e($w->note).'</span>' : ''))],
        ['key' => 'qty', 'label' => __('restaurant::wastage.qty'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($w) => \App\Core\Support\Money::quantity((string) $w->qty, 3)],
        ['key' => 'cause', 'label' => __('restaurant::wastage.cause'), 'width' => '8rem', 'render' => fn ($w) => __('restaurant::wastage.cause_'.$w->cause)],
        ['key' => 'reason', 'label' => __('restaurant::wastage.reason'), 'width' => '6rem', 'render' => fn ($w) => $w->reason?->code],
        ['key' => 'cost', 'label' => __('restaurant::wastage.cost'), 'numeric' => true, 'total' => 'money', 'width' => '8rem', 'render' => fn ($w) => $money($w->cost)],
        ['key' => 'by', 'label' => __('restaurant::wastage.by'), 'width' => '8rem', 'render' => fn ($w) => $w->creator?->name],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.wastage') }}</x-slot:title>

    <x-ui.page-header :title="__('restaurant::menu.wastage')" :subtitle="__('restaurant::wastage.lead')" />

    <div class="space-y-4" data-rest-wastage>
        <x-ui.errors />
        @include('restaurant::partials.no-branch')
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @if ($canManage)
            @if ($reasons->isEmpty())
                <p class="rounded-(--radius-card) border border-(--color-warning) bg-(--color-surface-card) p-3 text-sm" data-wastage-no-reasons>{{ __('restaurant::wastage.no_reasons') }}</p>
            @else
                <form method="POST" action="{{ route('restaurant.wastage.store') }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4" data-wastage-new>
                    @csrf
                    <h2 class="font-semibold sm:col-span-4">{{ __('restaurant::wastage.new') }}</h2>
                    <div class="sm:col-span-2"><x-ui.field name="product" list="waste-products" :value="old('product')" required maxlength="120" autocomplete="off" :label="__('restaurant::wastage.item')" /></div>
                    <datalist id="waste-products">
                        @foreach ($products as $p)
                            <option value="{{ $p->code }} · {{ $p->name() }}"></option>
                        @endforeach
                    </datalist>
                    <x-ui.field name="qty" type="number" min="0.001" step="0.001" :value="old('qty', 1)" required numeric :label="__('restaurant::wastage.qty')" />
                    <x-ui.select name="cause" :label="__('restaurant::wastage.cause')" :selected="old('cause')"
                        :options="collect(\App\Modules\Restaurant\Models\Wastage::CAUSES)->mapWithKeys(fn ($c) => [$c => __('restaurant::wastage.cause_'.$c)])->all()" />
                    <x-ui.select name="reason_code_id" required :label="__('restaurant::wastage.reason')" :selected="old('reason_code_id')"
                        :options="$reasons->mapWithKeys(fn ($r) => [$r->id => $r->code.' · '.($r->name_bn && app()->getLocale() === 'bn' ? $r->name_bn : $r->name_en)])->all()" />
                    <x-ui.select name="warehouse_id" :label="__('restaurant::wastage.warehouse')" :placeholder="__('restaurant::wastage.default_store')"
                        :options="$warehouses->mapWithKeys(fn ($w) => [$w->id => $w->name()])->all()" />
                    <x-ui.field name="trx_date" type="date" :value="old('trx_date', today()->toDateString())" :max="today()->toDateString()" :label="__('restaurant::wastage.date')" />
                    <x-ui.field name="note" :value="old('note')" maxlength="300" :label="__('restaurant::wastage.note')" />
                    <div class="sm:col-span-4"><x-ui.button type="submit" tone="danger">{{ __('restaurant::wastage.save') }}</x-ui.button></div>
                </form>
            @endif
        @endif

        <section class="grid gap-3 sm:grid-cols-4" data-wastage-summary>
            <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::wastage.total') }}</p>
                <p class="text-2xl font-bold tabular-nums" data-wastage-total>{{ $money($total) }}</p>
            </div>
            @foreach ($byCause as $cause => $c)
                <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-wastage-cause="{{ $cause }}">
                    <p class="text-sm text-(--color-ink-muted)">{{ __('restaurant::wastage.cause_'.$cause) }} · {{ $c->n }}</p>
                    <p class="text-lg font-semibold tabular-nums">{{ $money($c->cost) }}</p>
                </div>
            @endforeach
        </section>

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('restaurant::lists.noun')">
        <div data-boxed data-wastage-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('restaurant::menu.wastage')" :count="(string) $rows->total()" :columns="$columns" search :search-placeholder="__('restaurant::wastage.no').' · '.__('restaurant::wastage.item')"
                    :sort="\App\Modules\Restaurant\Support\RestaurantLists::sorts(['recent', 'oldest', 'amount'])" :facets="$filters" />
            </form>
            <x-ui.table :empty="__('restaurant::wastage.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="['cost' => $total]"
                        :row-attributes="fn ($w) => ['data-wastage-row' => $w->waste_no]"
                        :row-menu="fn ($w) => view('restaurant::partials.row-menu', ['items' => \App\Modules\Restaurant\Support\RestaurantRowMenu::wastage($w)])" />
            <x-ui.list-totals :rows="$rows" :totals="[['label' => __('restaurant::wastage.total'), 'value' => $money($total), 'tone' => 'bad']]" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
