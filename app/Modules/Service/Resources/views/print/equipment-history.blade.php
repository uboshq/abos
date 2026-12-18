{{--
    ⭐ সার্ভিসের ফাঁক ২৭৫ — বসানো যন্ত্রের সার্ভিসের ইতিহাসের কাগজ: খুঁটিনাটি, সার্ভিসের খাতা, মিটার, কাজ।
--}}
<style @nonce>
    body { font-family: hindsiliguri, sans-serif; font-size: 9pt; }
    h1 { font-size: 13pt; margin: 0 0 2mm; }
    h2 { font-size: 10pt; margin: 4mm 0 1mm; }
    .row { border-bottom: 0.2mm solid; padding: 1mm 0; }
    .muted { font-size: 8pt; }
</style>

<h1>{{ $equipment->tagNo() }} · {{ $equipment->name }} {{ trim($equipment->brand.' '.$equipment->model) }}</h1>
<div>{{ __('service::field.serial_no') }}: {{ $equipment->serial_no ?? '—' }} · {{ __('service::field.customer') }}: {{ $equipment->customer_name }} {{ $equipment->customer_phone }}</div>
<div>{{ __('service::field.equipment_location') }}: {{ $equipment->location ?? '—' }} · {{ __('service::field.equipment_installed') }}: {{ $equipment->installed_on?->format('d/m/Y') ?? '—' }}</div>
<div>{{ __('service::field.equipment_csv.next_service_on') }}: {{ $equipment->next_service_on?->format('d/m/Y') ?? '—' }} · {{ __('service::field.equipment_warranty_until') }}: {{ $equipment->warranty_until?->format('d/m/Y') ?? '—' }} · {{ __('service::field.equipment_contract') }}: {{ $equipment->contract?->document_no ?? '—' }}</div>

<h2>{{ __('service::field.equipment_services') }}</h2>
@forelse ($services as $sv)
    <div class="row">{{ $sv->done_on->format('d/m/Y') }} — {{ $sv->note ?? '—' }} @if ($sv->reading) · {{ $sv->reading }} @endif · {{ $sv->doer?->name }} @if ($sv->onTime() === false) · {{ __('service::field.equipment_service_late') }} @endif</div>
@empty
    <div class="muted">{{ __('service::message.no_rows') }}</div>
@endforelse

<h2>{{ __('service::field.readings') }} @if ($equipment->meter_unit)({{ $equipment->meter_unit }})@endif</h2>
@forelse ($readings as $r)
    <div class="row">{{ $r->read_on->format('d/m/Y') }} — {{ $r->reading }} {{ $r->note }}</div>
@empty
    <div class="muted">{{ __('service::message.no_rows') }}</div>
@endforelse

<h2>{{ __('service::field.equipment_history') }}</h2>
@forelse ($jobs as $j)
    <div class="row">{{ $j->received_at?->format('d/m/Y') }} — {{ $j->document_no }} · {{ __('service::field.state_is.'.$j->status) }} · {{ \Illuminate\Support\Str::limit((string) $j->problem, 90) }}</div>
@empty
    <div class="muted">{{ __('service::message.no_rows') }}</div>
@endforelse
