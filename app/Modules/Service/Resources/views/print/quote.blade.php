{{--
    ⭐ সার্ভিসের ফাঁক ৫১ — গ্রাহকের জন্য কোটেশনের ছাপা পাতা ([[JobCardController::quote()]]): সারি, রোগনির্ণয়ের ফি, মোট আর মেয়াদ।
    ⓘ পাসকোড বা কেনা দাম কখনো নয়।
--}}
@php
    $thermal = $paper->isThermal;
@endphp

<style @nonce>
    * { box-sizing: border-box; }
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: {{ $thermal ? 8 : 9.5 }}pt; }
    .head { text-align: center; }
    .shop { font-weight: bold; font-size: {{ $thermal ? 10 : 13 }}pt; }
    .no { font-weight: bold; font-size: {{ $thermal ? 11 : 14 }}pt; margin-top: 1mm; }
    table.facts { width: 100%; border-collapse: collapse; margin-top: 2mm; }
    table.facts td { padding: 0.6mm 1mm; vertical-align: top; border-bottom: 0.1mm solid #ccc; }
    table.facts td.k { width: 34%; color: #333; }
    td.amt { text-align: right; width: 26%; }
    tr.total td { font-weight: bold; border-top: 0.3mm solid #000; }
    .note { margin-top: 2mm; font-size: {{ $thermal ? 7 : 8 }}pt; }
    .sign { margin-top: 10mm; width: 100%; }
    .sign td { width: 50%; text-align: center; padding-top: 6mm; border-top: 0.2mm solid #000; font-size: {{ $thermal ? 7 : 8 }}pt; }
</style>

<div class="head">
    <div class="shop">{{ $company?->name() }}</div>
    @if ($job->branch) <div>{{ $job->branch->name() }}</div> @endif
    <div>{{ __('service::field.quote_doc') }}</div>
    <div class="no">{{ $job->document_no }}</div>
</div>

<table class="facts">
    <tr><td class="k">{{ __('service::field.customer') }}</td><td>{{ $job->customer_name }} · {{ $job->customer_phone }}</td></tr>
    @if ($job->customer_po)<tr><td class="k">{{ __('service::field.customer_po') }}</td><td>{{ $job->customer_po }}</td></tr>@endif
    <tr><td class="k">{{ __('service::field.device') }}</td><td>{{ $job->deviceName() }}</td></tr>
    <tr><td class="k">{{ __('service::field.diagnosis') }}</td><td>{{ $job->diagnosis ?: '—' }}</td></tr>
    <tr><td class="k">{{ __('service::field.quote_sent_on') }}</td><td>{{ $job->quote_sent_at?->format('d/m/Y') ?? '—' }}</td></tr>
</table>

<table class="facts">
    @foreach ($job->lines as $line)
        <tr><td>{{ $line->description }} × {{ rtrim(rtrim((string) $line->qty, '0'), '.') }}@if ($line->customer_supplied) — {{ __('service::field.own_part_note') }}@endif @if ($line->option_no) ({{ __('service::field.option_n', ['n' => $line->option_no]) }})@endif</td><td class="amt">৳{{ \App\Core\Support\Money::format((string) $line->amount) }}</td></tr>
    @endforeach
    @if (bccomp((string) $job->diagnosis_fee, '0', 4) > 0)
        <tr><td>{{ __('service::field.diagnosis_fee') }}</td><td class="amt">৳{{ \App\Core\Support\Money::format((string) $job->diagnosis_fee) }}</td></tr>
    @endif
    <tr class="total"><td>{{ __('service::field.quote_total') }}</td><td class="amt">৳{{ \App\Core\Support\Money::format((string) $job->quote_total) }}</td></tr>
</table>

@if (! empty($job->risk_kinds))
    <div class="note">
        <b>{{ __('service::field.risk_waiver') }}</b>
        @foreach ($job->risk_kinds as $r)<div>· {{ __('service::field.risk_text.'.$r) }}</div>@endforeach
    </div>
@endif

<div class="note">
    @if ($validUntil) {{ __('service::field.quote_valid_until', ['date' => $validUntil->format('d/m/Y')]) }} · @endif
    {{ __('service::field.quote_print_note') }}
</div>

<table class="sign"><tr>
    <td>{{ __('service::field.quote_customer_agrees') }}</td>
    <td>{{ __('service::field.handed_by') }}</td>
</tr></table>
