@php
    use Illuminate\Support\HtmlString;

    $qty = fn (string $q) => rtrim(rtrim($q, '0'), '.') ?: '0';
    $columns = [
        ['key' => 'product', 'label' => __('service::field.part'), 'width' => '18rem', 'render' => fn ($r) => trim(($r['product']?->code ?? '').' · '.($r['product']?->name() ?? '—'))],
        ['key' => 'jobs', 'label' => __('service::field.jobs'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($r) => (string) $r['jobs']],
        ['key' => 'need', 'label' => __('service::field.need'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($r) => $qty($r['need'])],
        ['key' => 'have', 'label' => __('service::field.have'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($r) => $r['short'] ? new HtmlString('<span class="font-semibold text-(--color-danger)">'.e($qty($r['have'])).'</span>') : $qty($r['have'])],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.parts_requests') }}</x-slot:title>
    <x-ui.page-header :title="__('service::menu.parts_requests')" :subtitle="__('service::message.parts_hint')">
        @if (Route::has('purchase.requisition.index'))
            @can('purchase.requisition.view')
                <x-slot:actions>
                    <x-ui.button tone="secondary" :href="route('purchase.requisition.index')">{{ __('service::field.to_purchase') }}</x-ui.button>
                </x-slot:actions>
            @endcan
        @endif
    </x-ui.page-header>
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.table :empty="__('service::message.no_parts')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
    </div>
</x-layouts.app>
