{{--
    ⭐ জব স্লিপ — দুই কপি: গ্রাহকের আর দোকানের (RepairDesk/Odoo-র মতো)। A4/A5 বা রসিদ রোল, সেটিং `service.slip.paper`।
    ⓘ গ্রাহকের কপিতে পাসকোড কখনো ছাপা হয় না; কেবল "রাখা আছে"।
--}}
@php
    use App\Core\Support\Barcode;

    $thermal = $paper->isThermal;
    $device = $job->deviceName();
    // ⭐ ফাঁক ৬৭ — যন্ত্রের ধরনের নিজস্ব ঘর
    $extra = app(\App\Modules\Service\Services\JobFields::class)->shown($job);
    $copies = [__('service::field.customer_copy'), __('service::field.shop_copy')];
@endphp

<style @nonce>
    * { box-sizing: border-box; }
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: {{ $thermal ? 8 : 9.5 }}pt; }
    .copy { padding-bottom: 4mm; margin-bottom: 4mm; border-bottom: 0.3mm dashed #555; page-break-inside: avoid; }
    .head { text-align: center; }
    .shop { font-weight: bold; font-size: {{ $thermal ? 10 : 13 }}pt; }
    .no { font-weight: bold; font-size: {{ $thermal ? 11 : 14 }}pt; margin-top: 1mm; }
    .tag { display: inline-block; border: 0.3mm solid #000; padding: 0.3mm 1.5mm; font-size: {{ $thermal ? 7 : 8 }}pt; }
    table.facts { width: 100%; border-collapse: collapse; margin-top: 2mm; }
    table.facts td { padding: 0.6mm 1mm; vertical-align: top; border-bottom: 0.1mm solid #ccc; }
    table.facts td.k { width: 34%; color: #333; }
    .terms { margin-top: 2mm; font-size: {{ $thermal ? 6.5 : 7.5 }}pt; white-space: pre-line; }
    .sign { margin-top: 8mm; width: 100%; }
    .sign td { width: 50%; text-align: center; padding-top: 6mm; border-top: 0.2mm solid #000; font-size: {{ $thermal ? 7 : 8 }}pt; }
    .bars { text-align: center; margin-top: 1.5mm; line-height: 0; }
</style>

@foreach ($copies as $copy)
    <div class="copy">
        <div class="head">
            <div class="shop">{{ ($company ?? null)?->name() }}</div>
            @if ($job->branch) <div>{{ $job->branch->name() }}</div> @endif
            <div>{{ __('service::doc.job') }} · <span class="tag">{{ $copy }}</span></div>
            <div class="no">{{ $job->document_no }}</div>
            @if (preg_match('/^[\x20-\x7E]+$/', $job->document_no))
                <div class="bars">{!! Barcode::pdf($job->document_no, $thermal ? $paper->format[0] - 2 * $paper->margin - 4 : 60, 9) !!}</div>
            @endif
        </div>

        {{-- ⭐ S5 — গ্রাহকের কপিতে অবস্থা দেখার QR (লগইন ছাড়া পাতা, [[TrackController]]) --}}
        @if ($loop->first && $job->public_id)
            <div style="text-align: center; margin: 1mm 0;">
                <img src="data:image/svg+xml;base64,{{ base64_encode(\App\Core\Support\QrCode::svg($job->trackUrl(), scale: 4, quiet: 2)) }}" style="width: 22mm; height: 22mm;" alt="">
                <div style="font-size: 7.5pt;">{{ __('service::field.track_scan') }}</div>
            </div>
        @endif

        <table class="facts">
            <tr><td class="k">{{ __('service::field.received_at') }}</td><td>{{ $job->received_at?->format('d/m/Y H:i') }}</td></tr>
            <tr><td class="k">{{ __('service::field.customer') }}</td><td>{{ $job->customer_name }} · {{ $job->customer_phone }}</td></tr>
            <tr><td class="k">{{ __('service::field.device') }}</td><td>{{ $device }}@if ($job->color) · {{ $job->color }}@endif</td></tr>
            @if ($job->imei1) <tr><td class="k">IMEI</td><td>{{ $job->imei1 }}@if ($job->imei2) / {{ $job->imei2 }}@endif</td></tr> @endif
            @if ($job->serial_no) <tr><td class="k">{{ __('service::field.serial_no') }}</td><td>{{ $job->serial_no }}</td></tr> @endif
            @foreach ($extra as $cf)<tr><td class="k">{{ $cf['label'] }}</td><td>{{ $cf['value'] }}</td></tr>@endforeach
            <tr><td class="k">{{ __('service::field.intake_kind') }}</td><td>{{ __('service::field.kind_is.'.$job->intake_kind) }}</td></tr>
            <tr><td class="k">{{ __('service::field.problem') }}</td><td>{{ $job->problem }}</td></tr>
            <tr><td class="k">{{ __('service::field.accessories') }}</td><td>{{ collect($job->accessories ?? [])->map(fn ($a) => __('service::field.accessory_is.'.$a))->implode(', ') ?: '—' }}</td></tr>
            @if (! empty($job->condition_zones))
                <tr><td class="k">{{ __('service::field.condition_zones') }}</td><td data-slip-zones>{{ $job->zonesText() }}</td></tr>
            @endif
            <tr><td class="k">{{ __('service::field.conditions') }}</td><td>{{ collect($job->conditions ?? [])->map(fn ($c) => __('service::field.condition_is.'.$c))->implode(', ') ?: '—' }}@if ($job->condition_note) — {{ $job->condition_note }}@endif</td></tr>
            @if ($job->activation_lock)<tr><td class="k">{{ __('service::field.activation_lock') }}</td><td>{{ __('service::field.activation_lock_is.'.$job->activation_lock) }}</td></tr>@endif
            @if ($job->data_backup)<tr><td class="k">{{ __('service::field.data_backup') }}</td><td>{{ __('service::field.data_backup_is.'.$job->data_backup) }}</td></tr>@endif
            <tr><td class="k">{{ __('service::field.passcode') }}</td><td>{{ $job->hasPasscode() ? __('service::field.passcode_set') : __('service::field.passcode_none') }}</td></tr>
            @if ($job->estimate_amount !== null)
                <tr><td class="k">{{ __('service::field.estimate_amount') }}</td><td>৳ {{ \App\Core\Support\Money::format((string) $job->estimate_amount) }}</td></tr>
            @endif
            @if ($job->preapproved_limit !== null)
                <tr><td class="k">{{ __('service::field.preapproved_limit') }}</td><td>৳ {{ \App\Core\Support\Money::format((string) $job->preapproved_limit) }}</td></tr>
            @endif
            @if ($job->promised_on) <tr><td class="k">{{ __('service::field.promised_on') }}</td><td>{{ $job->promised_on->format('d/m/Y') }}</td></tr> @endif
        </table>

        <div class="terms"><b>{{ __('service::field.terms') }}</b>
{{ $terms }}</div>

        {{-- ⭐ ফাঁক ২০ — জমার সময় আঁকা সই থাকলে সইয়ের ঘরে সেটাই --}}
        @if ($job->intake_signature)
            <div style="text-align: center; margin-top: 2mm;">
                <img src="{{ $job->intake_signature }}" style="height: 14mm;" alt="">
                <div style="font-size: 7pt;">{{ $job->intake_signer }}</div>
            </div>
        @endif
        <table class="sign"><tr>
            <td>{{ __('service::field.signature') }}</td>
            <td>{{ __('service::field.staff_signature') }}</td>
        </tr></table>
    </div>
@endforeach
