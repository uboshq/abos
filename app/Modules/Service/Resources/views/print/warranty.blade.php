{{--
    ⭐ সার্ভিসের ফাঁক ১২৬ — মেরামতের ওয়ারেন্টি কার্ড ([[JobCardController::warrantyCard()]]): যন্ত্র, কী সারানো হলো, শেষ দিন, শর্ত, QR।
    ⓘ দাম আর ভেতরের টীকা নয় — কার্ডটা গ্রাহকের হাতে থাকে।
--}}
<style @nonce>
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: 9pt; }
    .head { text-align: center; }
    .shop { font-weight: bold; font-size: 12pt; }
    .title { font-weight: bold; font-size: 11pt; margin-top: 1.5mm; }
    table.facts { width: 100%; border-collapse: collapse; margin-top: 2mm; }
    table.facts td { padding: 0.8mm 1mm; vertical-align: top; border-bottom: 0.1mm solid #ccc; }
    table.facts td.k { width: 38%; }
    .until { text-align: center; font-weight: bold; font-size: 11pt; margin: 2mm 0; }
    ul { margin: 1mm 0 0 4mm; padding: 0; }
</style>

<div class="head">
    <div class="shop">{{ $company?->name() }}</div>
    @if ($job->branch) <div>{{ $job->branch->name() }}@if ($job->branch->phone) · {{ $job->branch->phone }}@endif</div> @endif
    <div class="title">{{ __('service::field.warranty_card') }}</div>
    <div>{{ $job->document_no }}</div>
</div>

<table class="facts">
    <tr><td class="k">{{ __('service::field.device') }}</td><td>{{ $job->deviceName() }}</td></tr>
    @if ($job->imei1) <tr><td class="k">IMEI</td><td>{{ $job->imei1 }}{{ $job->imei2 ? ' / '.$job->imei2 : '' }}</td></tr> @endif
    @if ($job->serial_no) <tr><td class="k">{{ __('service::field.serial_no') }}</td><td>{{ $job->serial_no }}</td></tr> @endif
    <tr><td class="k">{{ __('service::field.customer') }}</td><td>{{ $job->customer_name }}</td></tr>
    <tr><td class="k">{{ __('service::field.delivered_on') }}</td><td>{{ $job->delivered_at?->format('d/m/Y') }}</td></tr>
    @if ($job->seal_no) <tr><td class="k">{{ __('service::field.seal_no') }}</td><td>{{ $job->seal_no }}</td></tr> @endif
</table>

<div class="until" data-warranty-until>{{ __('service::field.repair_warranty_to') }} {{ $job->repair_warranty_to->format('d/m/Y') }}</div>

@if ($covered->isNotEmpty())
    <div><b>{{ __('service::field.warranty_covers') }}</b></div>
    <ul>
        @foreach ($covered as $l)
            <li>{{ $l->description }}@if ($l->part_serial) · {{ $l->part_serial }}@endif</li>
        @endforeach
    </ul>
@endif

<div style="margin-top: 2mm;"><b>{{ __('service::field.warranty_terms') }}</b></div>
<ul>
    @foreach ($terms as $t)
        <li>{{ $t }}</li>
    @endforeach
</ul>

@if ($job->public_id)
    <div style="text-align: center; margin-top: 2mm;">
        <img src="data:image/svg+xml;base64,{{ base64_encode(\App\Core\Support\QrCode::svg($job->trackUrl(), scale: 4, quiet: 2)) }}" style="width: 22mm; height: 22mm;" alt="">
        <div style="font-size: 7.5pt;">{{ __('service::field.warranty_scan') }}</div>
    </div>
@endif
