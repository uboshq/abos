{{-- ⭐ একজন বিক্রেতা — কতবার, কত টাকার, আর প্রতিটা কাগজ ([[UsedSellerController::show()]]; মালিক, ২৯ ডিসেম্বর ২০২৬) --}}
@php
    use App\Core\Support\DateFormat;
    use App\Core\Support\Money;
    use App\Modules\Sales\Models\TradeIn;
    use Illuminate\Support\HtmlString;

    $taken = fn ($t) => in_array($t->status, [TradeIn::SPENT, TradeIn::DONE], true) ? (string) $t->price : null;
    $grand = ['paid' => (string) ($sum?->paid ?? '0')];
    $columns = [
        ['key' => 'no', 'label' => __('sales::used_seller.paper'), 'render' => fn ($t) => $t->sales_invoice_id !== null
            ? new HtmlString('<a href="'.e(route('sales.invoice.show', ['invoice' => $t->sales_invoice_id])).'" class="font-medium text-(--color-link) hover:underline">'.e($t->drillDocumentNo()).'</a>')
            : $t->drillDocumentNo()],
        ['key' => 'date', 'label' => __('sales::used_seller.date'), 'render' => fn ($t) => DateFormat::format($t->trx_date)],
        ['key' => 'kind', 'label' => __('sales::used_seller.kind'), 'render' => fn ($t) => __('sales::used_seller.kind_'.($t->kind === TradeIn::KIND_BUY_BACK ? 'buy' : 'swap'))],
        ['key' => 'model', 'label' => __('sales::used_seller.model'), 'render' => fn ($t) => trim(($t->modelProduct?->name() ?? '—').' · '.($t->grade?->name() ?? ''), ' ·')],
        ['key' => 'imei', 'label' => 'IMEI', 'render' => fn ($t) => $t->piece?->serial_no ?? '—'],
        ['key' => 'state', 'label' => __('sales::used_seller.state'), 'render' => fn ($t) => __('sales::used_seller.state_'.$t->status)],
        ['key' => 'price', 'label' => __('sales::used_seller.price'), 'numeric' => true, 'render' => fn ($t) => Money::format((string) $t->price, 2)],
        // ⓘ যোগফল কেবল হয়ে যাওয়া কেনার — বাতিল আর অপেক্ষার কাগজের ঘর খালি, তাই মোট ওপরের "মোট কেনা"-র সমান
        ['key' => 'paid', 'label' => __('sales::used_seller.paid'), 'numeric' => true, 'total' => 'money', 'raw' => $taken, 'render' => fn ($t) => $taken($t) === null ? '—' : Money::format((string) $taken($t), 2)],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $seller->name() }}</x-slot:title>

    <x-ui.page-header :title="$seller->name()" :subtitle="__('sales::used_seller.title')">
        <x-slot:actions>
            <x-ui.button :href="route('sales.used_seller.index')" tone="secondary">{{ __('sales::used_seller.to_list') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.errors />

    <dl data-boxed class="mb-4 grid grid-cols-2 gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm md:grid-cols-6" data-used-seller-facts>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('sales::used_seller.phone') }}</dt><dd class="num">{{ $seller->phone ?: '—' }}</dd></div>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('sales::used_seller.nid') }}</dt><dd class="num" data-nid>{{ $nids === [] ? '—' : implode(', ', $nids) }}</dd></div>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('sales::used_seller.times') }}</dt><dd class="num" data-buys>{{ number_format((int) ($sum?->buys ?? 0)) }}</dd></div>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('sales::used_seller.last_on') }}</dt><dd class="num">{{ $sum?->last_on ? DateFormat::format($sum->last_on) : '—' }}</dd></div>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('sales::used_seller.kept') }}</dt><dd class="num">{{ Money::format((string) ($sum?->kept ?? '0'), 2) }}</dd></div>
        <div><dt class="text-xs text-(--color-ink-muted)">{{ __('sales::used_seller.paid') }}</dt><dd class="num font-semibold" data-paid>{{ Money::format((string) ($sum?->paid ?? '0'), 2) }}</dd></div>
    </dl>

    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.table :empty="__('sales::used_seller.empty')" :rows="$trades" :columns="$columns" :compact="\App\Core\Support\Ui::compact()" :grand="$grand"
            :row-attributes="fn ($t) => ['data-trade' => $t->id]" />
        <x-ui.list-totals :rows="$trades" :grand="$grand" :columns="$columns" />
        <x-ui.pager :rows="$trades" />
    </div>
</x-layouts.app>
