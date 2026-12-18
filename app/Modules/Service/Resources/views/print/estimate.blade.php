{{-- ⭐ সার্ভিসের ফাঁক ৮৬ — এস্টিমেটের কাগজ (A4): গ্রাহক, যন্ত্র, সারি, মোট, মেয়াদ, আর "যন্ত্র না দেখে" কথাটা --}}
<style @nonce>
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: 10pt; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 1.5mm 1mm; border-bottom: 0.2mm solid #999; }
    .amt { text-align: right; }
    .total td { font-weight: bold; }
    .note { margin-top: 4mm; font-size: 9pt; }
</style>

<h2>{{ __('service::field.estimate') }} {{ $estimate->document_no }}</h2>
<p>{{ $estimate->customer_name }}@if ($estimate->customer_phone) · {{ $estimate->customer_phone }}@endif · {{ $estimate->created_at?->format('d/m/Y') }}</p>
<p>{{ $estimate->deviceName() }}@if ($estimate->problem) · {{ $estimate->problem }}@endif</p>
<table>
    @foreach ($estimate->lines as $line)
        <tr><td>{{ $line['description'] }}</td><td class="amt">৳{{ \App\Core\Support\Money::format((string) $line['amount']) }}</td></tr>
    @endforeach
    <tr class="total"><td>{{ __('service::field.estimate_total') }}</td><td class="amt">৳{{ \App\Core\Support\Money::format((string) $estimate->total) }}</td></tr>
</table>
@if ($estimate->valid_until)
    <p>{{ __('service::field.estimate_valid_until') }}: {{ $estimate->valid_until->format('d/m/Y') }}</p>
@endif
<p class="note">{{ __('service::field.estimate_print_note') }}</p>
