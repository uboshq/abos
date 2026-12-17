{{--
    ⭐ E7 — উপহারের রসিদ: দাম, ছাড়, মোট, পেমেন্ট কিছুই নয় — দোকান, অর্ডার নম্বর, পণ্য, পরিমাণ আর বার্তা ([[GiftReceiptController]])।
    ⓘ মোড়কের লাইনও দেখায় না — উপহার পাওয়া মানুষের কাছে ওটা পণ্য নয়।
--}}
<style @nonce>
    * { box-sizing: border-box; }
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: 10pt; }
    .head { text-align: center; margin-bottom: 4mm; }
    .shop { font-weight: bold; font-size: 14pt; }
    .title { font-size: 12pt; margin-top: 1mm; }
    table.lines { width: 100%; border-collapse: collapse; margin-top: 3mm; }
    table.lines th, table.lines td { padding: 1mm; border-bottom: 0.1mm solid #999; text-align: left; vertical-align: top; }
    table.lines td.q, table.lines th.q { text-align: right; width: 20%; }
    .msg { margin-top: 5mm; padding: 3mm; border: 0.3mm dashed #555; white-space: pre-line; }
    .foot { margin-top: 5mm; font-size: 8pt; color: #333; text-align: center; }
</style>

<div class="head">
    <div class="shop">{{ $order->storefront?->name() }}</div>
    <div class="title">🎁 {{ __('commerce::gift.receipt') }}</div>
    <div>{{ __('commerce::gift.order_no') }}: {{ $no }} · {{ $order->created_at?->format('d M Y') }}</div>
</div>

<table class="lines">
    <thead>
        <tr>
            <th>{{ __('commerce::gift.item') }}</th>
            <th class="q">{{ __('commerce::gift.qty') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($order->salesOrder?->lines ?? [] as $line)
            {{-- ⓘ মোড়কের একটা একক বাদ; একই পণ্য উপহারেও কেনা থাকলে বাকিটা দেখায় --}}
            @php($qty = $order->gift_wrap && (int) $line->product_id === (int) $order->storefront?->gift_wrap_product_id ? bcsub((string) $line->ordered_qty, '1', 4) : (string) $line->ordered_qty)
            @continue(bccomp($qty, '0', 4) <= 0)
            <tr>
                <td>{{ $line->product?->name() }}</td>
                <td class="q">{{ rtrim(rtrim(number_format((float) $qty, 4, '.', ''), '0'), '.') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

@if (filled($order->gift_message))
    <div class="msg">{{ $order->gift_message }}</div>
@endif

<p class="foot">{{ __('commerce::gift.receipt_foot') }}</p>
