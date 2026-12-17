{{--
    ⭐ সার্ভিসের ফাঁক ৯ — মেরামতের প্রতিবেদন, যন্ত্র হাতে দেওয়ার সময় ([[JobCardController::report()]])।
    ⓘ টাকার অঙ্ক নেই (সেটা কাউন্টারের বিলে); পাসকোড কখনো নয়।
--}}
@php
    $thermal = $paper->isThermal;
    $checks = collect($job->qc_checks ?? [])->map(fn ($r, $k) => __('service::field.check_is.'.$k).': '.__('service::field.result_is.'.$r))->implode(', ');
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
    h3 { font-size: {{ $thermal ? 8.5 : 10 }}pt; margin: 3mm 0 1mm; }
    .sign { margin-top: 10mm; width: 100%; }
    .sign td { width: 50%; text-align: center; padding-top: 6mm; border-top: 0.2mm solid #000; font-size: {{ $thermal ? 7 : 8 }}pt; }
</style>

<div class="head">
    <div class="shop">{{ $company?->name() }}</div>
    @if ($job->branch) <div>{{ $job->branch->name() }}</div> @endif
    <div>{{ __('service::field.repair_report') }}</div>
    <div class="no">{{ $job->document_no }}</div>
</div>

<table class="facts">
    <tr><td class="k">{{ __('service::field.received_at') }}</td><td>{{ $job->received_at?->format('d/m/Y') }}</td></tr>
    <tr><td class="k">{{ __('service::field.customer') }}</td><td>{{ $job->customer_name }} · {{ $job->customer_phone }}</td></tr>
    <tr><td class="k">{{ __('service::field.device') }}</td><td>{{ $job->deviceName() }}@if ($job->color) · {{ $job->color }}@endif</td></tr>
    @if ($job->imei1) <tr><td class="k">IMEI</td><td>{{ $job->imei1 }}@if ($job->imei2) / {{ $job->imei2 }}@endif</td></tr> @endif
    @if ($job->serial_no) <tr><td class="k">{{ __('service::field.serial_no') }}</td><td>{{ $job->serial_no }}</td></tr> @endif
    <tr><td class="k">{{ __('service::field.problem') }}</td><td>{{ $job->problem }}</td></tr>
    <tr><td class="k">{{ __('service::field.diagnosis') }}</td><td>{{ $job->diagnosis ?: '—' }}</td></tr>
    @if (! empty($job->diag_checks))
        <tr data-diag-print><td class="k">{{ __('service::field.diag_checks') }}</td><td>{{ collect($job->diag_checks)->map(fn ($r, $i) => $i.': '.__('service::field.result_is.'.$r))->implode(' · ') }}</td></tr>
    @endif
    <tr><td class="k">{{ __('service::field.outcome') }}</td><td>{{ $job->outcome ? __('service::field.outcome_is.'.$job->outcome) : '—' }}</td></tr>
    @if ($job->technician) <tr><td class="k">{{ __('service::field.technician') }}</td><td>{{ $job->technician->name() }}</td></tr> @endif
    @if ($checks !== '')
        <tr><td class="k">{{ __('service::field.qc_checks') }}</td><td>{{ $checks }}@if ($tester) — {{ $tester }}, {{ $job->qc_at?->format('d/m/Y H:i') }}@endif</td></tr>
    @endif
    @if ($job->battery_in !== null || $job->battery_out !== null)
        <tr data-battery-print><td class="k">{{ __('service::field.battery') }}</td><td>{{ __('service::field.before') }} {{ $job->battery_in !== null ? $job->battery_in.'%' : '—' }}{{ $job->cycles_in !== null ? ' ('.$job->cycles_in.')' : '' }} → {{ __('service::field.after') }} {{ $job->battery_out !== null ? $job->battery_out.'%' : '—' }}{{ $job->cycles_out !== null ? ' ('.$job->cycles_out.')' : '' }}</td></tr>
    @endif
    @if ($job->repair_warranty_to) <tr><td class="k">{{ __('service::field.repair_warranty_to') }}</td><td>{{ $job->repair_warranty_to->format('d/m/Y') }}</td></tr> @endif
    @if ($job->delivered_at) <tr><td class="k">{{ __('service::field.state_is.delivered') }}</td><td>{{ $job->delivered_at->format('d/m/Y H:i') }}</td></tr> @endif
</table>

@if ($job->lines->isNotEmpty())
    <h3>{{ __('service::field.parts_and_work') }}</h3>
    <table class="facts">
        @foreach ($job->lines as $line)
            <tr><td>{{ $line->description }}@if ($line->old_part !== null) <small>({{ __('service::field.old_part') }}: {{ __('service::field.old_part_is.'.$line->old_part) }})</small>@endif</td><td style="text-align: right; width: 18%;">× {{ rtrim(rtrim((string) $line->qty, '0'), '.') }}</td></tr>
        @endforeach
    </table>
@endif

<table class="sign"><tr>
    <td>{{ __('service::field.received_in_order') }}</td>
    <td>{{ __('service::field.handed_by') }}</td>
</tr></table>
