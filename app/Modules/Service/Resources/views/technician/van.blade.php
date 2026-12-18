{{-- ⭐ সার্ভিসের ফাঁক ৭৯ — টেকনিশিয়ানের ভ্যানের মজুদ আর আবার ভরার তালিকা ([[VanController::show()]], [[VanStock]]) --}}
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
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('service::field.van_refill_list')" :count="(string) $rowsList->count()" :columns="$columns" />
        <x-ui.table :empty="__('service::field.van_no_levels')" :rows="$rowsList" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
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
</x-layouts.app>
