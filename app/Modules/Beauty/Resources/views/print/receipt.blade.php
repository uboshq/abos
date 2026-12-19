{{--
    ⭐ বিউটির রসিদ (abos-64; [[ReceiptController]], তথ্য [[BeautyReceipt]]) — রোলে (৫৮/৮০ মিমি) আর A5/A4-এ একই মার্কআপ, কাগজ বদলালে কেবল মাপ।
    ⓘ লাইনের নিচে কে করলেন; টিপ আলাদা সারিতে (বিলের বাইরে, কর্মীর); আগাম জের, পরের বুকিং, মতামতের QR।
--}}
@php
    use App\Core\Support\Money;

    $thermal = $paper->isThermal;
    $m = fn (string $v) => $paper->money(Money::format($v));
@endphp

<style @nonce>
    * { box-sizing: border-box; }
    body { font-family: hindsiliguri, sans-serif; color: black; font-size: {{ $thermal ? 8 : 9.5 }}pt; }
    .c { text-align: center; }
    .shop { font-weight: bold; font-size: {{ $thermal ? 10 : 13 }}pt; }
    .rule { border-top: 0.3mm dashed gray; margin: 1.5mm 0; }
    table.l { width: 100%; border-collapse: collapse; }
    table.l td { vertical-align: top; padding: 0.4mm 0; }
    table.l td.r { text-align: right; white-space: nowrap; }
    .by { font-size: {{ $thermal ? 7 : 8 }}pt; color: dimgray; }
    .sum td { font-weight: bold; }
    .small { font-size: {{ $thermal ? 7 : 8 }}pt; }
</style>

<div class="c" data-beauty-receipt>
    <div class="shop">{{ ($company ?? null)?->name() }}</div>
    @if ($invoice->branch) <div>{{ $invoice->branch->name() }}</div> @endif
    <div>{{ __('beauty::foh.receipt.title') }} · {{ $invoice->document_no }}</div>
    <div class="small">{{ $at->format('d/m/Y H:i') }}@if ($invoice->customer) · {{ $invoice->customer->name() }}@endif</div>
    @unless ($paid) <div class="small"><b>{{ __('beauty::foh.receipt.unpaid') }}</b></div> @endunless
</div>

<div class="rule"></div>
<table class="l">
    @foreach ($lines as $l)
        <tr>
            <td>{{ $l['name'] }}@if (bccomp($l['qty'], '1', 4) !== 0) × {{ rtrim(rtrim($l['qty'], '0'), '.') }}@endif
                @if ($l['by']) <div class="by" data-receipt-by>{{ __('beauty::foh.receipt.by', ['name' => $l['by']]) }}</div> @endif
            </td>
            <td class="r">{{ $m($l['amount']) }}</td>
        </tr>
    @endforeach
    <tr class="sum"><td>{{ __('beauty::foh.receipt.bill_total') }}</td><td class="r">{{ $m((string) $invoice->total) }}</td></tr>
</table>

@if ($tips !== [])
    <div class="rule"></div>
    <table class="l" data-receipt-tips>
        @foreach ($tips as $t)
            <tr><td>{{ __('beauty::foh.receipt.tip_for', ['name' => $t['name']]) }}</td><td class="r">{{ $m($t['amount']) }}</td></tr>
        @endforeach
        <tr class="sum"><td>{{ __('beauty::foh.receipt.grand') }}</td><td class="r">{{ $m($grand) }}</td></tr>
    </table>
    <div class="small">{{ __('beauty::foh.receipt.tip_note') }}</div>
@endif

@if ($prepaid !== [])
    <div class="rule"></div>
    <div class="small"><b>{{ __('beauty::foh.receipt.prepaid_left') }}</b></div>
    <table class="l small" data-receipt-prepaid>
        @foreach ($prepaid as $p)
            <tr><td>{{ $p['label'] }}</td><td class="r">{{ $p['left'] }}</td></tr>
        @endforeach
    </table>
@endif

@if ($next)
    <div class="rule"></div>
    <div class="small" data-receipt-next><b>{{ __('beauty::foh.receipt.next') }}</b> {{ $next['at'] }} · {{ $next['service'] }}</div>
@endif

@if ($reviewUrl)
    <div class="rule"></div>
    <div class="c" data-receipt-review>
        <img src="data:image/svg+xml;base64,{{ base64_encode(\App\Core\Support\QrCode::svg($reviewUrl, scale: 4, quiet: 2)) }}" style="width: 22mm; height: 22mm;" alt="">
        <div class="small">{{ __('beauty::foh.receipt.review_scan') }}</div>
    </div>
@endif

<div class="rule"></div>
<div class="c small">{{ __('beauty::foh.receipt.thanks') }}</div>
