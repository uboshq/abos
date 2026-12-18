{{-- ⭐ সার্ভিসের ফাঁক ১৪৯ — দামের তালিকার দাম বদলের ইতিহাস ([[PriceHistoryController]]) --}}
@php
    use App\Core\Support\Money;

    $money = fn ($v) => $v === null || $v === '' ? '—' : Money::format((string) $v);
    $columns = [
        ['key' => 'created_at', 'label' => __('service::field.price_changed_on'), 'width' => '10rem', 'render' => fn ($c) => $c->created_at?->format('d/m/Y H:i')],
        ['key' => 'audit_trail_id', 'label' => __('service::field.price_name'), 'width' => '16rem',
         'render' => fn ($c) => ($i = $items->get((int) $c->trail?->auditable_id)) ? trim($i->name.' · '.trim($i->brand.' '.$i->model), ' ·') : '#'.$c->trail?->auditable_id],
        ['key' => 'field', 'label' => __('service::field.price_changed_field'), 'width' => '8rem', 'render' => fn ($c) => __('service::field.'.$c->field)],
        ['key' => 'old_value', 'label' => __('service::field.price_old'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($c) => $money($c->old_value)],
        ['key' => 'new_value', 'label' => __('service::field.price_new'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($c) => $money($c->new_value)],
        ['key' => 'user', 'label' => __('service::field.price_changed_by'), 'width' => '10rem', 'render' => fn ($c) => $c->trail?->user?->name ?? '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.price_history_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.price_history_title')" :subtitle="__('service::field.price_history_hint')" />

    <form method="GET" class="mb-3 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="from" type="date" :label="__('service::field.from')" :value="$from->toDateString()" /></div>
        <div class="w-44"><x-ui.field name="to" type="date" :label="__('service::field.to')" :value="$to->toDateString()" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    <div data-boxed data-price-history class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.table :empty="__('service::message.no_rows')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
</x-layouts.app>
