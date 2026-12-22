{{--
    ⭐ উৎপাদন আদেশের ছাপা পাতা — মেঝে আর গুদামের জন্য ([[ProductionOrderController::print()]]): কী বানাতে হবে, কত, কোন BOM,
       আর প্রতিটা কাঁচামাল কত লাগবে, কত দেওয়া হয়েছে। ⓘ খরচ কখনো নয় — কাগজটা মেঝেতে ঘোরে।
       ⛔ বাতিল আদেশ ছাপা হয় না (404) — বন্ধ আদেশে মাথায় "বন্ধ" লেখা থাকে।
--}}
@php
    $thermal = $paper->isThermal;
    $qty = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
@endphp

<style @nonce>
    * { box-sizing: border-box; }
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: {{ $thermal ? 8 : 9.5 }}pt; }
    .head { text-align: center; }
    .shop { font-weight: bold; font-size: {{ $thermal ? 10 : 13 }}pt; }
    .no { font-weight: bold; font-size: {{ $thermal ? 11 : 14 }}pt; margin-top: 1mm; }
    .state { margin-top: 1mm; font-weight: bold; }
    table.facts { width: 100%; border-collapse: collapse; margin-top: 2mm; }
    table.facts td, table.facts th { padding: 0.6mm 1mm; vertical-align: top; border-bottom: 0.1mm solid #ccc; text-align: left; }
    table.facts td.k { width: 34%; color: #333; }
    td.n, th.n { text-align: right; }
    .note { margin-top: 2mm; font-size: {{ $thermal ? 7 : 8 }}pt; }
    .sign { margin-top: 12mm; width: 100%; }
    .sign td { width: 33%; text-align: center; padding-top: 6mm; border-top: 0.2mm solid #000; font-size: {{ $thermal ? 7 : 8 }}pt; }
</style>

<div class="head">
    <div class="shop">{{ $company?->name() }}</div>
    <div>{{ __('production::doc.order') }}</div>
    <div class="no">{{ $order->document_no }}</div>
    @if ($order->status === \App\Modules\Production\Models\ProductionOrder::CLOSED)
        <div class="state">{{ __('production::field.status_closed') }}</div>
    @endif
</div>

<table class="facts">
    <tr><td class="k">{{ __('production::field.product') }}</td><td>{{ $order->product?->name() }}</td></tr>
    <tr><td class="k">{{ __('production::field.bom') }}</td><td>{{ $order->bom?->code }} v{{ $order->bom?->version }}</td></tr>
    <tr><td class="k">{{ __('production::field.planned_qty') }}</td><td>{{ $qty($order->planned_qty) }} {{ $order->product?->unit?->name() }}</td></tr>
    <tr><td class="k">{{ __('production::field.made_qty') }}</td><td>{{ $qty($order->made_qty) }}</td></tr>
    <tr><td class="k">{{ __('production::field.warehouse') }}</td><td>{{ $order->warehouse?->name() }}</td></tr>
    <tr><td class="k">{{ __('production::field.planned_on') }}</td><td>{{ $order->planned_on?->format('d/m/Y') }}</td></tr>
    <tr><td class="k">{{ __('production::field.status') }}</td><td>{{ __('production::field.status_'.$order->status) }}</td></tr>
</table>

<table class="facts">
    <tr>
        <th>{{ __('production::field.line_product') }}</th>
        <th class="n">{{ __('production::field.need') }}</th>
        <th class="n">{{ __('production::field.issued') }}</th>
        <th class="n">{{ __('production::field.left') }}</th>
    </tr>
    @foreach ($needs as $need)
        <tr>
            <td>{{ $need['product']?->name() }}</td>
            <td class="n">{{ $qty($need['need']) }} {{ $need['product']?->unit?->name() }}</td>
            <td class="n">{{ $qty($need['issued']) }}</td>
            <td class="n">{{ $qty($need['left']) }}</td>
        </tr>
    @endforeach
</table>

@if ($order->note)
    <div class="note">{{ $order->note }}</div>
@endif

<table class="sign">
    <tr>
        <td>{{ __('production::field.sign_store') }}</td>
        <td>{{ __('production::field.sign_floor') }}</td>
        <td>{{ __('production::field.sign_manager') }}</td>
    </tr>
</table>
