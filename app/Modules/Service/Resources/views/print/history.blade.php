{{--
    ⭐ সার্ভিসের ফাঁক ৫৬ — গ্রাহকের জন্য কাজের পুরো ইতিহাস ([[JobCardController::history()]]): কবে কোন ধাপে, কতক্ষণ।
    ⓘ ভেতরের টীকা নয় — কেবল যেগুলো গ্রাহককে দেখানোর জন্য বাছা (ফাঁক ১২); টাকা নেই, পাসকোড কখনো নয়।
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
    table.facts td.k { width: 30%; color: #333; }
    .note { color: #333; }
</style>

<div class="head">
    <div class="shop">{{ $company?->name() }}</div>
    @if ($job->branch) <div>{{ $job->branch->name() }}</div> @endif
    <div>{{ __('service::field.job_history') }}</div>
    <div class="no">{{ $job->document_no }}</div>
    <div>{{ $job->customer_name }} · {{ $job->deviceName() }}</div>
</div>

<table class="facts">
    <tr><td class="k">{{ $job->received_at?->format('d/m/Y H:i') }}</td><td>{{ __('service::field.state_is.received') }}</td></tr>
    @foreach ($events as $e)
        <tr>
            <td class="k">{{ $e->happened_at?->format('d/m/Y H:i') }}</td>
            <td>{{ __('service::field.state_is.'.$e->to_state) }}@if ($e->for_customer && $e->note) <div class="note">{{ $e->note }}</div>@endif</td>
        </tr>
    @endforeach
    <tr><td class="k">{{ __('service::field.status') }}</td><td><b>{{ __('service::field.state_is.'.$job->status) }}</b></td></tr>
</table>
