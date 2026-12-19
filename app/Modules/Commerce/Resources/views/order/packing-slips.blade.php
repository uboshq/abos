{{--
    ⭐ গ্যাপ ১৮ — প্যাকিং স্লিপ, প্রতি অর্ডারে এক পাতা ([[PickListController::print()]])।
    ⛔ দাম, ছাড়, টাকা কিছুই নয় — বাক্সে যায়; কেবল দোকান, অর্ডার নম্বর, কার কাছে, পণ্য আর বাকি পরিমাণ।
--}}
<style @nonce>
    * { box-sizing: border-box; }
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: 10pt; }
    .slip { page-break-after: always; }
    .slip:last-child { page-break-after: auto; }
    .shop { font-weight: bold; font-size: 14pt; }
    .meta { margin: 1mm 0 3mm; }
    .to { padding: 2mm; border: 0.3mm solid #555; margin-bottom: 3mm; white-space: pre-line; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 1.2mm; border-bottom: 0.1mm solid #999; text-align: left; vertical-align: top; }
    td.n, th.n { text-align: right; width: 18%; }
    .note { margin-top: 3mm; font-size: 9pt; white-space: pre-line; }
</style>

@foreach ($orders as $order)
    <div class="slip">
        <div class="shop">{{ $order->storefront?->name() }}</div>
        <div class="meta">{{ __('commerce::pick_list.order_no') }}: {{ $order->salesOrder?->document_no ?? '#'.$order->id }} · {{ $order->created_at?->format('d M Y') }} · {{ __('commerce::order.fulfilment.'.$order->fulfilment->value) }}</div>
        <div class="to">{{ $order->ship_name ?: ($order->customer ? $order->customer->code.' · '.$order->customer->nameWithPoint() : '') }}
@if (filled($order->ship_phone)){{ $order->ship_phone }}
@endif
@if (filled($order->buyer_bin))BIN {{ $order->buyer_bin }}
@endif
@if (filled($order->ship_address)){{ $order->ship_address }}@if (filled($order->ship_area)), {{ $order->ship_area }}@endif
@endif</div>
        <table>
            <thead>
                <tr>
                    <th>{{ __('commerce::pick_list.col.product') }}</th>
                    <th class="n">{{ __('commerce::pick_list.col.qty') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->salesOrder?->lines ?? [] as $line)
                    @php($open = $line->pendingQty())
                    @continue(bccomp($open, '0', 4) <= 0)
                    <tr>
                        <td>{{ $line->product?->code }} · {{ $line->product?->name() }}</td>
                        <td class="n">{{ rtrim(rtrim(\App\Core\Support\Money::round($open, 4), '0'), '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if (filled($order->note))
            <div class="note">{{ $order->note }}</div>
        @endif
    </div>
@endforeach
