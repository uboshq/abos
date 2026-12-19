{{-- ⭐ D3-২ (17 Dec 2026) — অনলাইনে নেওয়া টাকা: গেটওয়ে ধরে মোট আর প্রতিটা চেষ্টা ([[PaymentController::index()]]) --}}
@php
    use App\Core\Support\Money;
    use App\Modules\Commerce\Support\CommerceRowMenu;
    use Illuminate\Support\HtmlString;

    $net = fn ($t) => Money::format(bcsub(Money::of($t->taken), Money::of($t->back), 4), 2);
    $totalColumns = [
        ['key' => 'gateway', 'label' => __('commerce::payment.gateway_label'), 'width' => '10rem', 'render' => fn ($t) => __('commerce::payment.gateway.'.$t->gateway)],
        ['key' => 'n', 'label' => __('commerce::payment.count'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($t) => (string) $t->n],
        ['key' => 'taken', 'label' => __('commerce::payment.taken'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($t) => Money::format($t->taken, 2)],
        ['key' => 'back', 'label' => __('commerce::payment.given_back'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($t) => Money::format($t->back, 2)],
        ['key' => 'net', 'label' => __('commerce::payment.net'), 'width' => '9rem', 'align' => 'end', 'render' => $net],
        ['key' => 'not_booked', 'label' => __('commerce::payment.not_in_books'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($t) => (string) $t->not_booked],
    ];
    $totalMenu = fn ($t) => CommerceRowMenu::menu(__('commerce::payment.gateway.'.$t->gateway), $net($t), null, null);
    $orderUrl = fn ($p) => $p->order ? route('commerce.order.show', $p->order) : null;
    $columns = [
        ['key' => 'created_at', 'label' => __('commerce::payment.when'), 'width' => '10rem', 'render' => fn ($p) => $p->created_at?->format('d M Y H:i')],
        ['key' => 'order', 'label' => __('commerce::payment.order'), 'width' => '9rem', 'render' => fn ($p) => $p->order
            ? new HtmlString('<a href="'.e($orderUrl($p)).'" class="underline">'.e($p->order->salesOrder?->document_no ?? '#'.$p->order->id).'</a>') : null],
        ['key' => 'gateway', 'label' => __('commerce::payment.gateway_label'), 'width' => '8rem', 'render' => fn ($p) => __('commerce::payment.gateway.'.$p->gateway)],
        ['key' => 'ref', 'label' => __('commerce::payment.gateway_ref'), 'width' => '11rem', 'render' => fn ($p) => $p->gateway_ref ?? $p->tran_id],
        ['key' => 'amount', 'label' => __('commerce::payment.amount'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($p) => Money::format($p->amount, 2)],
        ['key' => 'refunded', 'label' => __('commerce::payment.given_back'), 'width' => '8rem', 'align' => 'end',
         'render' => fn ($p) => bccomp(Money::of($p->refunded_amount), '0', 4) > 0 ? Money::format($p->refunded_amount, 2) : ''],
        ['key' => 'status', 'label' => __('commerce::payment.status_label'), 'width' => '8rem', 'render' => fn ($p) => __('commerce::payment.status.'.$p->status->value)],
        ['key' => 'books', 'label' => __('commerce::payment.books'), 'width' => '10rem', 'render' => fn ($p) => $p->receipt_voucher_id ? __('commerce::payment.in_books') : ($p->failed_reason ?? '')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('gateway', __('commerce::payment.gateway_label'),
            collect(\App\Modules\Commerce\Services\OnlinePayments::DRIVERS)->mapWithKeys(fn ($g) => [$g => __('commerce::payment.gateway.'.$g)])->all(), '—'),
        \App\Core\ListFilter\Facets::pick('status', __('commerce::payment.status_label'),
            collect(\App\Modules\Commerce\Support\PaymentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => __('commerce::payment.status.'.$s->value)])->all(), '—'),
        \App\Core\ListFilter\Facets::dates(__('commerce::payment.when')),
    ]);
    $rowMenu = fn ($p) => CommerceRowMenu::menu((string) ($p->gateway_ref ?? $p->tran_id), __('commerce::payment.status.'.$p->status->value), $orderUrl($p), $p->order?->salesOrder?->document_no);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::payment.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        @if ($canReconcile)
            <div class="flex justify-end"><x-ui.button :href="route('commerce.payment.settle')" tone="primary">{{ __('commerce::payment.settle') }}</x-ui.button></div>
        @endif

        <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <form id="list-form" method="GET" class="contents"></form>
        @if ($totals->isNotEmpty())
            <div data-boxed data-payment-totals class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::payment.gateway_label')" :count="(string) $totals->count()" :columns="$totalColumns" />
                <x-ui.table :row-menu="$totalMenu" :rows="$totals" :compact="\App\Core\Support\Ui::compact()" :columns="$totalColumns" />
            </div>
        @endif
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('commerce::payment.list_title')" :count="(string) $payments->total()" :columns="$columns" />
            <x-ui.table :row-menu="$rowMenu" :empty="__('commerce::payment.none')" :rows="$payments" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
            <x-ui.list-totals :rows="$payments" />
            <x-ui.pager :rows="$payments" />
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
