{{-- ⭐ D4 (20 Dec 2026) — কুরিয়ারের পার্সেল: কুরিয়ার ধরে কাছে পড়ে থাকা COD, আর প্রতিটা পার্সেল ([[ShipmentController::index()]]) --}}
@php
    use App\Core\Support\Money;
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $expected = fn ($o) => Money::format(bcsub(Money::of($o->collected), Money::of($o->fees), 4), 2);
    $sumOf = fn ($items, \Closure $of) => collect($items)->reduce(fn (string $c, $r) => bcadd($c, Money::of($of($r)), 4), '0');
    // ⭐ কুরিয়ারের সারির যোগ — গোটা পাওনারই (কুরিয়ার ধরে ভাগ করা), তাই এটাই সর্বমোট (ba1 লাল, CO 20 Dec 2026)
    $owedTotals = [
        'n' => (string) collect($owed)->sum(fn ($o) => (int) $o->n),
        'collected' => Money::format($sumOf($owed, fn ($o) => $o->collected), 2),
        'fees' => Money::format($sumOf($owed, fn ($o) => $o->fees), 2),
        'expected' => Money::format($sumOf($owed, fn ($o) => bcsub(Money::of($o->collected), Money::of($o->fees), 4)), 2),
        'not_booked' => (string) collect($owed)->sum(fn ($o) => (int) $o->not_booked),
    ];
    $owedColumns = [
        ['key' => 'courier', 'label' => __('commerce::shipment.courier_label'), 'width' => '10rem', 'render' => fn ($o) => __('commerce::shipment.courier.'.$o->courier)],
        ['key' => 'n', 'label' => __('commerce::payment.count'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($o) => (string) $o->n],
        ['key' => 'collected', 'label' => __('commerce::shipment.collected'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($o) => Money::format($o->collected, 2)],
        ['key' => 'fees', 'label' => __('commerce::shipment.fee'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($o) => Money::format($o->fees, 2)],
        ['key' => 'expected', 'label' => __('commerce::shipment.expected'), 'width' => '9rem', 'align' => 'end', 'render' => $expected],
        ['key' => 'not_booked', 'label' => __('commerce::payment.not_in_books'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($o) => (string) $o->not_booked],
    ];
    $owedMenu = fn ($o) => CommerceRowMenu::menu(__('commerce::shipment.courier.'.$o->courier), $expected($o), null, null);
    $orderUrl = fn ($s) => $s->order ? route('commerce.order.show', $s->order) : null;
    $columns = [
        ['key' => 'created_at', 'label' => __('commerce::payment.when'), 'width' => '10rem', 'render' => fn ($s) => $s->created_at?->format('d M Y H:i')],
        ['key' => 'order', 'label' => __('commerce::payment.order'), 'width' => '10rem', 'render' => fn ($s) => $s->order
            ? new HtmlString('<a href="'.e($orderUrl($s)).'" class="underline">'.e($s->order->salesOrder?->document_no ?? '#'.$s->order->id).'</a>'
                .($s->order->is_gift ? ' <span title="'.e(__('commerce::gift.mark')).'">🎁<span class="sr-only">'.e(__('commerce::gift.mark')).'</span></span>' : ''))
            : null],
        ['key' => 'courier', 'label' => __('commerce::shipment.courier_label'), 'width' => '8rem', 'render' => fn ($s) => __('commerce::shipment.courier.'.$s->courier)],
        ['key' => 'consignment_id', 'label' => __('commerce::shipment.consignment'), 'width' => '10rem'],
        ['key' => 'status', 'label' => __('commerce::shipment.status_label'), 'width' => '9rem', 'render' => fn ($s) => __('commerce::shipment.status.'.$s->status->value)],
        ['key' => 'cod', 'label' => __('commerce::shipment.cod'), 'width' => '8rem', 'align' => 'end', 'total' => 'money',
         // ⓘ বাতিল পার্সেলের COD যোগে নয় — সর্বমোটও একই নিয়মে ([[ShipmentController::index()]])
         'raw' => fn ($s) => $s->status === \App\Modules\Commerce\Support\ShipmentStatus::CANCELLED ? '0' : (string) $s->cod_amount, 'render' => fn ($s) => Money::format($s->cod_amount, 2)],
        ['key' => 'collected', 'label' => __('commerce::shipment.collected'), 'width' => '8rem', 'align' => 'end', 'total' => 'money', 'raw' => fn ($s) => (string) ($s->collected ?? '0'),
         'render' => fn ($s) => bccomp(Money::of($s->collected), '0', 4) > 0 ? Money::format($s->collected, 2) : ''],
        ['key' => 'books', 'label' => __('commerce::payment.books'), 'width' => '10rem', 'render' => fn ($s) => $s->cod_voucher_id ? __('commerce::payment.in_books') : ($s->books_note ?? '')],
    ];
    // ⭐ বাছাই করা পার্সেলের লেবেল একসাথে; ⓘ বাতিল পার্সেলে ঘর নেই, সার্ভারও বাদ দেয়
    $canLabel = auth()->user()?->can('commerce.shipment.manage') ?? false;
    if ($canLabel) {
        array_unshift($columns, ['key' => 'pick', 'label' => __('commerce::order_bulk.pick'), 'width' => '3rem',
            'render' => fn ($s) => $s->status !== \App\Modules\Commerce\Support\ShipmentStatus::CANCELLED
                ? new HtmlString('<label class="flex min-h-(--spacing-touch) items-center justify-center">'
                    .'<input type="checkbox" name="ids[]" value="'.e($s->public_id).'" form="shipment-labels" class="size-4">'
                    .'<span class="sr-only">'.e(__('commerce::order_bulk.pick').' '.$s->consignment_id).'</span></label>')
                : '']);
    }
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('courier', __('commerce::shipment.courier_label'),
            collect(\App\Modules\Commerce\Models\CourierAccount::COURIERS)->mapWithKeys(fn ($c) => [$c => __('commerce::shipment.courier.'.$c)])->all(), '—'),
        \App\Core\ListFilter\Facets::pick('status', __('commerce::shipment.status_label'),
            collect(\App\Modules\Commerce\Support\ShipmentStatus::cases())->mapWithKeys(fn ($st) => [$st->value => __('commerce::shipment.status.'.$st->value)])->all(), '—'),
    ]);
    $rowMenu = fn ($s) => CommerceRowMenu::menu((string) $s->consignment_id, __('commerce::shipment.status.'.$s->status->value), $orderUrl($s), $s->order?->salesOrder?->document_no);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::shipment.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        <x-ui.saved flush />

        {{-- ⓘ খোঁজা (কনসাইনমেন্ট) শেয়ার্ড টুলবারের ঘরে (ToolbarTest; look19, ১৯ ডিসেম্বর ২০২৬) — `q` একই, টুলবার পাতার GET ফর্মের ভেতরে (টাইপ করলে ফর্মটাই জমা) --}}
        @can('commerce.payment.reconcile')
            <div class="flex justify-end"><x-ui.button :href="route('commerce.payment.settle')" tone="primary">{{ __('commerce::shipment.settle') }}</x-ui.button></div>
        @endcan

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        @if ($owed->isNotEmpty())
            <div data-boxed data-courier-owed class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::shipment.owed_title')" :count="(string) $owed->count()" :columns="$owedColumns" />
                <x-ui.table :row-menu="$owedMenu" :rows="$owed" :totals="$owedTotals" :totals-label="__('core.table.grand_total')" :compact="\App\Core\Support\Ui::compact()" :columns="$owedColumns" />
                <p class="px-4 py-2 text-xs text-(--color-ink-muted)">{{ __('commerce::shipment.owed_hint') }}</p>
            </div>
        @endif
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :facets="$facetPanel" :title="__('commerce::shipment.list_title')" :count="(string) $rows->total()" :columns="$columns" />
            </form>
            @if ($canLabel && $rows->isNotEmpty())
                <form method="GET" action="{{ route('commerce.shipment.labels.print') }}" target="_blank" id="shipment-labels" data-bulk-form
                      data-count-label="{{ __('core.bulk.count') }}" data-all-label="{{ __('core.bulk.all') }}"
                      class="flex flex-wrap items-end gap-3 border-b border-(--color-border) px-3 py-2">
                    <x-ui.select name="paper" id="label-paper" :label="__('commerce::shipment.label_paper')"
                                 :options="collect(\App\Modules\Commerce\Http\Controllers\ShipmentController::LABEL_PAPERS)->mapWithKeys(fn ($p) => [$p => str_replace(['label-', 'x'], ['', ' × '], $p).' mm'])->all()" selected="label-100x150" />
                    <x-ui.button type="submit" tone="secondary">{{ __('commerce::shipment.labels') }}</x-ui.button>
                </form>
            @endif
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::shipment.none')" :rows="$rows" :grand="$grand ?? []" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
