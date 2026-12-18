{{-- ⭐ S5 — সেবার দামের তালিকা ([[PriceItemController]]) --}}
@php
    use App\Modules\Service\Models\PriceItem;
    use Illuminate\Support\HtmlString;

    $canEdit = auth()->user()?->can('create', PriceItem::class);
    $columns = [
        ['key' => 'name', 'label' => __('service::field.price_name'), 'width' => '14rem', 'render' => fn ($i) => $canEdit
            ? new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.price.edit', ['item' => $i->id])).'">'.e($i->name).'</a>')
            : $i->name],
        ['key' => 'model', 'label' => __('service::field.device'), 'width' => '13rem',
         'render' => fn ($i) => trim(($i->device_type ? __('service::field.device_type_is.'.$i->device_type).' · ' : '').trim($i->brand.' '.$i->model)) ?: __('service::field.any_device')],
        ['key' => 'fault', 'label' => __('service::field.fault'), 'width' => '11rem'],
        ['key' => 'labour_price', 'label' => __('service::field.labour_price'), 'width' => '8rem', 'align' => 'end',
         'render' => fn ($i) => \App\Core\Support\Money::format((string) $i->labour_price)],
        ['key' => 'part', 'label' => __('service::field.part'), 'width' => '11rem', 'render' => fn ($i) => $i->part ? $i->part->code.' · '.$i->part->name() : null],
        ['key' => 'minutes', 'label' => __('service::field.std_minutes'), 'width' => '6rem', 'align' => 'end'],
        ['key' => 'warranty_days', 'label' => __('service::field.repair_warranty_days'), 'width' => '7rem', 'align' => 'end'],
        ['key' => 'is_active', 'label' => __('service::field.active'), 'width' => '6rem', 'render' => fn ($i) => $i->is_active ? '✓' : '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.price_list') }}</x-slot:title>
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('service::menu.price_list')" :count="(string) $items->total()" :columns="$columns">
            <x-slot:actions>
                @if ($canEdit)
                    <x-ui.button tone="secondary" :href="route('service.price.history')">{{ __('service::field.price_history_open') }}</x-ui.button>
                    <x-ui.button tone="secondary" :href="route('service.price.import')">{{ __('service::field.import_open') }}</x-ui.button>
                    <x-ui.button tone="primary" icon="plus" :href="route('service.price.create')">{{ __('service::field.new_price') }}</x-ui.button>
                @endif
            </x-slot:actions>
        </x-ui.toolbar>
        <x-ui.table :empty="__('service::message.no_prices')" :rows="$items" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$items" />
        <x-ui.pager :rows="$items" />
    </div>
</x-layouts.app>
