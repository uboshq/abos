{{--
    ⭐ যন্ত্রের ট্যাগ — লেবেল প্রিন্টারে এক স্টিকার, যন্ত্রের গায়ে বা ব্যাগে (সেটিং `service.tag.paper`, ডিফল্ট ৫০×৩০mm)।
    ⓘ তাক/বিন নম্বরের পাশে মোটা লেখায় (abos-64: লম্বা লাইনের শেষে কেটে যেত)।
    ⓘ জব নম্বরের বারকোড (Code 128) — বেঞ্চে স্ক্যান করলেই কার্ড। ⓘ অবস্থা দেখার QR আসবে লিংকের সাথে (S5)।
--}}
@php
    use App\Core\Support\Barcode;

    $width = is_array($paper->format) ? $paper->format[0] - 2 * $paper->margin - 2 : 60;
@endphp

<style @nonce>
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: 7pt; }
    .no { font-weight: bold; font-size: 10pt; text-align: center; }
    .line { text-align: center; white-space: nowrap; overflow: hidden; }
    .bars { text-align: center; line-height: 0; margin: 0.5mm 0; }
</style>

<div class="no">{{ $job->document_no }}@if ($job->express) ⚡@endif{{ $job->bin ? ' · '.$job->bin : '' }}</div>
@if (preg_match('/^[\x20-\x7E]+$/', $job->document_no))
    <div class="bars">{!! Barcode::pdf($job->document_no, $width, 8, 0.3) !!}</div>
@endif
<div class="line">{{ $job->customer_name }} · {{ $job->customer_phone }}</div>
<div class="line">{{ $job->deviceName() }}@if ($job->promised_on) · {{ $job->promised_on->format('d/m') }}@endif</div>
