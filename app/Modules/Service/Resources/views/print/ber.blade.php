{{--
    ⭐ সার্ভিসের ফাঁক ১৫১ — মেরামত হয় না এমন যন্ত্রের চিঠি ([[JobCardController::berLetter()]]): যন্ত্র, কী পাওয়া গেল, কেন সারানো গেল না,
    মেরামতের আনুমানিক খরচ আর যন্ত্রের আনুমানিক দাম — বিমা বা অফিসে দেখানোর জন্য। ⓘ পাসকোড আর ভেতরের টীকা নয়।
--}}
<style @nonce>
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: 9.5pt; }
    .head { text-align: center; }
    .shop { font-weight: bold; font-size: 13pt; }
    .title { font-weight: bold; font-size: 12pt; margin-top: 2mm; }
    table.facts { width: 100%; border-collapse: collapse; margin-top: 3mm; }
    table.facts td { padding: 1mm 1.5mm; vertical-align: top; border-bottom: 0.1mm solid #ccc; }
    table.facts td.k { width: 35%; }
    .sign { margin-top: 14mm; }
</style>

<div class="head">
    <div class="shop">{{ $company?->name() }}</div>
    @if ($job->branch) <div>{{ $job->branch->name() }}@if ($job->branch->phone) · {{ $job->branch->phone }}@endif</div> @endif
    <div class="title">{{ __('service::field.ber_letter') }}</div>
    <div>{{ $job->document_no }} · {{ now()->format('d/m/Y') }}</div>
</div>

<table class="facts" data-ber-letter>
    <tr><td class="k">{{ __('service::field.customer') }}</td><td>{{ $job->customer_name }}</td></tr>
    <tr><td class="k">{{ __('service::field.device') }}</td><td>{{ $job->deviceName() }}</td></tr>
    @if ($job->imei1) <tr><td class="k">IMEI</td><td>{{ $job->imei1 }}{{ $job->imei2 ? ' / '.$job->imei2 : '' }}</td></tr> @endif
    @if ($job->serial_no) <tr><td class="k">{{ __('service::field.serial_no') }}</td><td>{{ $job->serial_no }}</td></tr> @endif
    <tr><td class="k">{{ __('service::field.received_at') }}</td><td>{{ $job->received_at?->format('d/m/Y') }}</td></tr>
    <tr><td class="k">{{ __('service::field.problem') }}</td><td>{{ $job->problem }}</td></tr>
    @if ($job->diagnosis) <tr><td class="k">{{ __('service::field.diagnosis') }}</td><td>{{ $job->diagnosis }}</td></tr> @endif
    <tr><td class="k">{{ __('service::field.ber_reason') }}</td><td><b>{{ __('service::field.ber_reason_is.'.$job->ber_reason) }}</b>@if ($job->ber_note) — {{ $job->ber_note }}@endif</td></tr>
    @if (bccomp((string) $job->quote_total, '0', 4) > 0) <tr><td class="k">{{ __('service::field.ber_repair_cost') }}</td><td>{{ \App\Core\Support\Money::format((string) $job->quote_total) }}</td></tr> @endif
    @if ($job->ber_value !== null) <tr><td class="k">{{ __('service::field.ber_value') }}</td><td>{{ \App\Core\Support\Money::format((string) $job->ber_value) }}</td></tr> @endif
    @if ($job->technician) <tr><td class="k">{{ __('service::field.technician') }}</td><td>{{ $job->technician->name() }}</td></tr> @endif
</table>

<p style="margin-top: 3mm;">{{ __('service::field.ber_statement') }}</p>

<div class="sign">______________________<br>{{ __('service::field.ber_signed') }}</div>
