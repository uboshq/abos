{{-- ⭐ টাকা পাওয়ার রসিদ (১৫ ডিসেম্বর ২০২৬) --}}
@php $inv = $payment->invoice; $c = $inv?->company; $fmt = fn ($v) => number_format((float) $v, 2); @endphp
@include('platform._print-head', ['title' => $payment->receipt_no ?: ('#'.$payment->id), 'heading' => __('platform.print.receipt_heading')])
<div class="two">
    <div class="box"><div class="muted">{{ __('platform.print.received_from') }}</div><div class="b">{{ $c?->legal_name ?: $c?->name() }}</div><div class="muted">@if ($c?->bin) BIN: {{ $c->bin }} @endif</div></div>
    <div class="box"><div>{{ __('platform.print.receipt_no') }}: <span class="b">{{ $payment->receipt_no ?: $payment->id }}</span></div><div>{{ __('platform.bill.received_on') }}: {{ $payment->received_on?->format('d-m-Y') }}</div><div>{{ __('platform.bill.no') }}: {{ $inv?->number }}</div></div>
</div>
<table class="ui-list">
    <tr><th>{{ __('platform.bill.method') }}</th><td>{{ __('platform.bill.methods.'.$payment->method) }} {{ $payment->reference }}</td></tr>
    <tr><th>{{ __('platform.bill.amount') }} (৳)</th><td class="r b">{{ $fmt($payment->amount) }}</td></tr>
    @if (bccomp((string) $payment->vds, '0', 2) > 0)<tr><th>{{ __('platform.bill.vds') }}</th><td class="r">{{ $fmt($payment->vds) }}</td></tr>@endif
    <tr><th>{{ __('platform.print.left_due') }}</th><td class="r">{{ $fmt($inv?->status === 'void' ? 0 : $inv?->due()) }}</td></tr>
</table>
<div class="sign"><span>{{ $payment->recorder?->name }}</span><span>{{ __('platform.print.authorised') }}</span></div>
</body></html>
