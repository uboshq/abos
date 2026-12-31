{{--
    ⭐ পার্সেলের গায়ের লেবেল — এক পাতা এক স্টিকার ([[ShipmentController::labels()]]; ৩১ ডিসেম্বর ২০২৬)।
    ⓘ সাদা-কালো, থার্মাল প্রিন্টারের জন্য; মালের তালিকা নেই (বাক্সের বাইরে লেখা থাকে না) — তা প্যাকিং স্লিপে।
--}}
<style @nonce>
    body { font-family: hindsiliguri, sans-serif; font-size: 10pt; }
    .label { page-break-after: always; }
    .label.last { page-break-after: auto; }
    .top { font-size: 12pt; font-weight: bold; border-bottom: 0.4mm solid; padding-bottom: 1mm; }
    .code { text-align: center; padding: 2mm 0 1mm; }
    .no { text-align: center; font-size: 12pt; font-weight: bold; }
    .to { border: 0.4mm solid; padding: 2mm; margin-top: 2mm; }
    .name { font-size: 13pt; font-weight: bold; }
    .cod { text-align: center; font-size: 15pt; font-weight: bold; border: 0.6mm solid; padding: 1.5mm; margin-top: 2mm; }
    .foot { font-size: 8pt; margin-top: 2mm; }
</style>

@foreach ($rows as $s)
    <div class="label{{ $loop->last ? ' last' : '' }}">
        <div class="top">{{ __('commerce::shipment.courier.'.$s->courier) }} · {{ $s->order?->storefront?->name() }}</div>
        <div class="code">{!! \App\Core\Support\Barcode::pdf((string) ($s->tracking_code ?: $s->consignment_id), 90, 16) !!}</div>
        <div class="no">{{ $s->tracking_code ?: $s->consignment_id }}</div>
        <div class="to">
            <div class="name">{{ $s->order?->ship_name }}</div>
            <div class="name">{{ $s->order?->ship_phone }}</div>
            <div>{{ $s->order?->ship_address }}@if (filled($s->order?->ship_area)), {{ $s->order->ship_area }}@endif</div>
        </div>
        <div class="cod">{{ bccomp(\App\Core\Support\Money::of($s->cod_amount), '0', 4) === 1
            ? __('commerce::shipment.label_cod', ['amount' => \App\Core\Support\Money::format($s->cod_amount, 2)])
            : __('commerce::shipment.label_paid') }}</div>
        <div class="foot">{{ __('commerce::pick_list.order_no') }}: {{ $s->order?->salesOrder?->document_no }}@if ($s->tracking_code && $s->tracking_code !== $s->consignment_id) · {{ $s->consignment_id }}@endif · {{ $s->created_at?->format('d M Y') }}@if ($s->weight_grams) · {{ $s->weight_grams }} g @endif</div>
    </div>
@endforeach
