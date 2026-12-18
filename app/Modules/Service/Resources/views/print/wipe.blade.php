{{--
    ⭐ সার্ভিসের ফাঁক ১১৬ — ডেটা মোছার সনদ ([[JobCardController::wipeCertificate()]]): যন্ত্র, পদ্ধতি, কে, কবে, কী দেখে নিশ্চিত।
    ⓘ পাসকোড বা গ্রাহকের ডেটার কিছু কখনো নয়।
--}}
<style @nonce>
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: 10pt; }
    .head { text-align: center; }
    .shop { font-weight: bold; font-size: 14pt; }
    .title { font-weight: bold; font-size: 13pt; margin-top: 2mm; }
    table.facts { width: 100%; border-collapse: collapse; margin-top: 4mm; }
    table.facts td { padding: 1.2mm 1.5mm; vertical-align: top; border-bottom: 0.1mm solid #ccc; }
    table.facts td.k { width: 34%; color: #333; }
    .sign { margin-top: 16mm; width: 100%; }
    .sign td { width: 50%; text-align: center; padding-top: 6mm; border-top: 0.2mm solid #000; font-size: 8.5pt; }
</style>

<div class="head">
    <div class="shop">{{ $company?->name() }}</div>
    @if ($job->branch) <div>{{ $job->branch->name() }}</div> @endif
    <div class="title">{{ __('service::field.wipe_certificate') }}</div>
    <div>{{ $job->document_no }}</div>
</div>

<table class="facts">
    <tr><td class="k">{{ __('service::field.device') }}</td><td>{{ $job->deviceName() }}</td></tr>
    @if ($job->imei1) <tr><td class="k">IMEI</td><td>{{ $job->imei1 }}{{ $job->imei2 ? ' / '.$job->imei2 : '' }}</td></tr> @endif
    @if ($job->serial_no) <tr><td class="k">{{ __('service::field.serial_no') }}</td><td>{{ $job->serial_no }}</td></tr> @endif
    <tr><td class="k">{{ __('service::field.customer') }}</td><td>{{ $job->customer_name }}</td></tr>
    <tr><td class="k">{{ __('service::field.wipe_method') }}</td><td>{{ __('service::field.wipe_method_is.'.$job->wipe_method) }}</td></tr>
    <tr><td class="k">{{ __('service::field.wipe_note') }}</td><td>{{ $job->wipe_note }}</td></tr>
    <tr><td class="k">{{ __('service::field.wipe_at') }}</td><td>{{ $job->wipe_at?->format('d/m/Y H:i') }}</td></tr>
    <tr><td class="k">{{ __('service::field.wipe_by') }}</td><td>{{ $by ?? '—' }}</td></tr>
</table>

<p>{{ __('service::field.wipe_statement') }}</p>

<table class="sign">
    <tr><td>{{ __('service::field.wipe_by') }}</td><td>{{ __('service::field.customer') }}</td></tr>
</table>
