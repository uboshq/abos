{{--
    ⭐ সার্ভিসের ফাঁক ২৫৪ — বসানো যন্ত্রের গায়ের স্টিকার: EQ-নম্বরের বারকোড (Code 128), যন্ত্র, সিরিয়াল, গ্রাহক।
--}}
@php
    use App\Core\Support\Barcode;

    $width = is_array($paper->format) ? $paper->format[0] - 2 * $paper->margin - 2 : 60;
@endphp

<style @nonce>
    body { font-family: hindsiliguri, sans-serif; font-size: 7pt; }
    .no { font-weight: bold; font-size: 10pt; text-align: center; }
    .line { text-align: center; white-space: nowrap; overflow: hidden; }
    .bars { text-align: center; line-height: 0; margin: 0.5mm 0; }
</style>

<div class="no">{{ $equipment->tagNo() }}</div>
<div class="bars">{!! Barcode::pdf($equipment->tagNo(), $width, 8, 0.3) !!}</div>
<div class="line">{{ $equipment->name }} {{ trim($equipment->brand.' '.$equipment->model) }}@if ($equipment->serial_no) · {{ $equipment->serial_no }}@endif</div>
<div class="line">{{ $equipment->customer_name }}@if ($equipment->customer_phone) · {{ $equipment->customer_phone }}@endif</div>
