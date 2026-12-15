{{-- ⭐ ছাপার বিল — মূসক-৬.৩ ধাঁচ: বিক্রেতা ও ক্রেতার BIN, মূসক আলাদা, কথায় নয় সংখ্যায় (১৫ ডিসেম্বর ২০২৬) --}}
@php $c = $invoice->company; $fmt = fn ($v) => number_format((float) $v, 2); @endphp
@include('platform._print-head', ['title' => $invoice->number, 'heading' => __('platform.print.bill_heading'), 'sub' => __('platform.print.bill_sub')])
<div class="two">
    <div class="box"><div class="muted">{{ __('platform.print.buyer') }}</div><div class="b">{{ $c?->legal_name ?: $c?->name() }}</div>
        <div>{{ $c?->address_bn ?: $c?->address_en }}</div><div class="muted">@if ($c?->bin) BIN: {{ $c->bin }} · @endif{{ $c?->billing_email ?: $c?->email }}</div></div>
    <div class="box"><div>{{ __('platform.bill.no') }}: <span class="b">{{ $invoice->number }}</span></div><div>{{ __('platform.bill.period') }}: {{ $invoice->period }}</div>
        <div>{{ __('platform.bill.issued_on') }}: {{ $invoice->issued_on?->format('d-m-Y') }}</div><div>{{ __('platform.bill.due_on') }}: {{ $invoice->due_on?->format('d-m-Y') }}</div></div>
</div>
<table class="ui-list">
    <thead><tr><th>#</th><th>{{ __('platform.bill.item') }}</th><th class="r">{{ __('platform.bill.qty') }}</th><th class="r">{{ __('platform.bill.rate') }}</th><th class="r">{{ __('platform.bill.amount') }}</th></tr></thead>
    <tbody>
    @foreach ((array) $invoice->lines as $i => $line)
        <tr><td>{{ $i + 1 }}</td><td>{{ $line['label'] ?? '' }}</td><td class="r">{{ $line['qty'] ?? '' }}</td><td class="r">{{ $fmt($line['rate'] ?? 0) }}</td><td class="r">{{ $fmt($line['amount'] ?? 0) }}</td></tr>
    @endforeach
    <tr><td colspan="4" class="r">{{ __('platform.bill.subtotal') }} − {{ __('platform.bill.discount') }}</td><td class="r">{{ $fmt(bcsub((string) $invoice->subtotal, (string) $invoice->discount, 2)) }}</td></tr>
    <tr><td colspan="4" class="r">{{ __('platform.bill.vat') }} ({{ $invoice->plan?->vat_percent ?? 0 }}%)</td><td class="r">{{ $fmt($invoice->vat) }}</td></tr>
    <tr class="b"><td colspan="4" class="r">{{ __('platform.bill.total') }} (৳)</td><td class="r">{{ $fmt($invoice->total) }}</td></tr>
    <tr><td colspan="4" class="r">{{ __('platform.bill.paid') }}@if (bccomp((string) $invoice->vds, '0', 2) > 0) ({{ __('platform.bill.vds') }} {{ $fmt($invoice->vds) }}) @endif</td><td class="r">{{ $fmt($invoice->paid) }}</td></tr>
    <tr class="b"><td colspan="4" class="r">{{ __('platform.bill.due') }}</td><td class="r">{{ $fmt($invoice->status === 'void' ? 0 : $invoice->due()) }}</td></tr>
    </tbody>
</table>
@if (\App\Core\Platform\Models\PlatformSetting::get('pay_instructions'))<p class="muted">{{ \App\Core\Platform\Models\PlatformSetting::get('pay_instructions') }}</p>@endif
@if ($invoice->status === 'void')<p class="b">{{ __('platform.bill.status_void') }} — {{ $invoice->void_reason }}</p>@endif
<div class="sign"><span>{{ __('platform.print.prepared_by') }}</span><span>{{ __('platform.print.authorised') }}</span></div>
</body></html>
