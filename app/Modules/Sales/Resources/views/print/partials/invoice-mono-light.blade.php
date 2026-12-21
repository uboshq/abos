{{--
    ২৭ · মোনো ক্লাসিক হালকা — দুই ভাষার একটাই কাঠামো ($lang 'en' | 'bn')।
    মালিক, ৩০ সেপ্টেম্বর ২০২৬: *"mark kora kalo bracground bad diye ekta dio"* → *"ok etar bangla ekta eng ekta koro"*।
    ⓘ কালো ভরাট একটাও নেই — পণ্যের ছকের মাথা আর মোট বকেয়া মোটা দাগে আলাদা; কালি সবচেয়ে কম, ফটোকপিতে ঝাপসা হয় না।

    চাই: $doc, $facts, $company, $paper, $profile, $lang; ঐচ্ছিক $titleFont (ইংরেজি "INVOICE"-এর হরফ)।
    ⚠️ বাংলার শিরোনাম সবসময় হিন্দ শিলিগুড়ি — প্লেফেয়ার-জাতীয় লাতিন হরফে বাংলা অক্ষর নেই, দিলে বাক্স ছাপা হত।
    ⓘ সুইচ আর `data-*` চিহ্ন: বিল-যার-নামে, পরিবহন আর বিলের ঘর এখানে (দুই ভাষায়); ছক, টাকা, জমা, QR, সই ভাগের partial-এ।

    ⭐ ২৫ সারি এক A4 পাতায়, ১০০%-এ, নিচের সব ঘরসহ — মালিক, ৩ অক্টোবর ২০২৬: *"ei pristhay zate 25 item print hoy tar
    bebosta koro"*। ⛔ আগে ৮টা সারিতেই পাতা ভরত (লটসহ সারি ~১১.৫mm, বাকি ঘর ~১৮০mm) — ১৮ সারির বিলে টাকার ঘর,
    QR আর বকেয়া দ্বিতীয় পাতায় যেত। ⭐ এখন: কোড · লট নামের পাশে একই লাইনে (`inlineLot`), সারির ফাঁক কম, মাথা আর
    ঘরের মাঝের ফাঁক কম, QR জমার ছকের পাশে। ⓘ লেখা পড়ার মাপে থাকে — মূল লেখা ৮–৮.৫pt, কোনোটা ৮pt-এর নিচে নয়
    (কেবল আগের মতো ছোট শিরোনাম-চিহ্ন আর লট)। পরীক্ষা: [[ATwentyFiveLineBillFitsOneSheetTest]]।
--}}
@php
    $v = new \App\Modules\Sales\Support\InvoicePaperView($doc, $facts, $company, $profile);
    $lang = $lang ?? 'en';
    $bn = $lang === 'bn';
    $L = fn (string $key) => $v->label($key, $lang);
    $b = $facts['bill_to'];
    $tr = $facts['transport'];
    $bill = $facts['bill'];
    $titleCss = $bn ? 'font-family: hindsiliguri; font-size: 26pt; letter-spacing: 0;' : 'font-family: '.($titleFont ?? 'playfair').', freeserif; font-size: 28pt; letter-spacing: 1.5mm;';
@endphp

<style @nonce>
    /* ⭐ ২৫ সারি এক পাতায় (৩ অক্টোবর ২০২৬) — সারির ফাঁক ২.২→০.৬mm, ঘরের মাঝে ৬→২.৫mm, শিরোনাম ৩৮→২৮pt */
    body { font-family: hindsiliguri, sans-serif; font-size: 8.5pt; color: #111; }
    table { border-collapse: collapse; }
    .co-name { font-size: 13pt; font-weight: bold; color: #000; }
    .co-meta { font-size: 7.5pt; color: #555; }
    .title { text-align: right; font-weight: bold; color: #000; line-height: 1; }
    .dup { text-align: right; font-size: 7.5pt; font-weight: bold; margin-top: 0.5mm; }
    .notice { text-align: center; font-weight: bold; border: 0.4mm solid #000; padding: 1mm; margin-top: 2mm; font-size: 10pt; }
    .cap { font-size: {{ $bn ? '7.5pt' : '6.8pt' }}; font-weight: bold; letter-spacing: {{ $bn ? '0' : '0.5mm' }}; color: #555; }
    table.three { width: 100%; margin-top: 2.5mm; border-top: 1mm solid #000; }
    table.three td { width: 33%; vertical-align: top; font-size: 8pt; line-height: 1.25; padding: 1.5mm 4mm 0 0; }
    .party { font-weight: bold; font-size: 9pt; }
    .sub { font-size: 7.5pt; color: #555; font-weight: normal; }
    table.items { width: 100%; margin-top: 2.5mm; }
    table.items th { color: #000; font-size: {{ $bn ? '8pt' : '7.5pt' }}; font-weight: bold; letter-spacing: {{ $bn ? '0' : '0.3mm' }}; padding: 1.2mm 1.5mm; text-align: left; border-top: 0.8mm solid #000; border-bottom: 0.4mm solid #000; }
    table.items th.num { text-align: right; }
    table.items td { padding: 0.35mm 1.5mm; border-bottom: 0.2mm solid #c8c8c8; font-size: 8.5pt; line-height: 1.2; vertical-align: top; }
    /* ⭐ পণ্যের নাম বড় আর স্পষ্ট — মালিক, ২০ ডিসেম্বর ২০২৬ (A4 মোনো ক্লাসিক হালকা); কোড-লটের ছোট লাইন আগের মাপে */
    /* ⓘ ১২pt থাকে (মালিক, ২০ ডিসেম্বর) — লাইনের ফাঁক আর সারির প্যাডিং কমে, যাতে ২৫ সারি ১০০%-এ এক পাতায় (মালিক, ৩ অক্টোবর; Mac run rt21re) */
    table.items td.item-name { font-size: 12pt; font-weight: bold; color: #000; line-height: 1.05; }
    table.items td.item-name .sub { font-size: 7.5pt; font-weight: normal; }
    table.items tr.grand td { font-weight: bold; border-top: 0.6mm solid #000; border-bottom: 0.6mm solid #000; padding: 1.2mm 1.5mm; }
    .free { font-weight: bold; }
    .num { text-align: right; white-space: nowrap; }
    td.num { font-family: dejavusans; }
    table.bottom { width: 100%; margin-top: 2.5mm; }
    table.bottom td.side { vertical-align: top; font-size: 8.5pt; }
    .pay-head { font-size: 7.5pt; font-weight: bold; color: #555; }
    table.pay { width: 100%; margin-top: 0.5mm; }
    table.pay th { font-size: 7pt; color: #555; text-align: left; padding: 0.6mm 1mm; border-bottom: 0.3mm solid #000; }
    table.pay td { font-size: 8pt; padding: 0.6mm 1mm; border-bottom: 0.2mm solid #c8c8c8; }
    table.sums { width: 100%; }
    table.sums td { padding: 0.35mm 2mm; font-size: 8.5pt; }
    table.sums tr.net td { font-weight: bold; border-top: 0.3mm solid #000; }
    table.sums tr.owed td { font-weight: bold; font-size: 11pt; padding: 1.2mm 2mm; border-top: 0.8mm solid #000; border-bottom: 0.8mm solid #000; }
    .words { margin-top: 1.5mm; font-size: 8pt; }
    .footnote { margin-top: 2.5mm; font-size: 8.5pt; font-weight: bold; text-align: center; }
    table.signatures { width: 100%; margin-top: 10mm; }
    table.signatures td { text-align: center; padding: 0 5mm; font-size: 8pt; }
    .sig-line { border-top: 0.3mm solid #000; padding-top: 0.8mm; }
    table.foot { width: 100%; margin-top: 2.5mm; border-top: 0.3mm solid #000; }
    table.foot td { padding-top: 1mm; font-size: 7pt; color: #555; }
</style>

<table style="width: 100%">
    <tr>
        <td style="vertical-align: middle">
            <table><tr>
                @if ($v->logo)<td style="padding-right: 3mm; vertical-align: middle"><img src="{{ $v->logo }}" style="height: 14mm;" alt=""></td>@endif
                <td style="vertical-align: middle">
                    <div class="co-name">{{ $v->head['name'] }}</div>
                    @include('sales::print.partials.invoice-company', ['v' => $v])
                </td>
            </tr></table>
        </td>
        <td style="width: 72mm; vertical-align: middle">
            <div class="title" style="{{ $titleCss }}">{{ $bn ? $L('heading') : mb_strtoupper($L('heading')) }}</div>
            @if ($v->duplicate)<div class="dup" data-duplicate>{{ $bn ? $v->bn('duplicate') : $v->en('duplicate') }}</div>@endif
        </td>
    </tr>
</table>

@if ($v->notices !== [])<div class="notice">{{ implode(' · ', $v->notices) }}</div>@endif

<table class="three">
    <tr>
        <td>
            <div class="cap">{{ mb_strtoupper($L('bill_to')) }}</div>
            <div class="party">{{ $bn ? '' : $v->en('ms').' ' }}{{ $b['name'] }}</div>
            @if (filled($b['point']))<div>{{ $L('point') }}: {{ $b['point'] }}</div>@endif
            @if (filled($b['address']))<div>{{ $b['address'] }}</div>@endif
            @if (filled($b['phone']))<div>{{ $L('phone') }}: {{ $b['phone'] }}</div>@endif
        </td>
        <td>
            <div class="cap">{{ mb_strtoupper($L('transport')) }}</div>
            @if ($v->shows('transport'))
                <div data-transport>
                    @if (filled($tr['carrier']))<div class="party">{{ $tr['carrier'] }}</div>@endif
                    @if (filled($tr['vehicle']))<div>{{ $L('vehicle') }}: {{ $tr['vehicle'] }}</div>@endif
                    @if (filled($tr['driver_phone']))<div>{{ $L('driver_phone') }}: {{ $tr['driver_phone'] }}</div>@endif
                    @if (filled($tr['delivery_date']))<div>{{ $L('delivery_date') }}: {{ $tr['delivery_date'] }}</div>@endif
                </div>
            @endif
        </td>
        <td style="padding-right: 0">
            {{-- ⭐ বিলের ঘর সব এখানে — নম্বর, তারিখ, অর্ডার, ধরন, তৈরি --}}
            <div class="cap">{{ mb_strtoupper((string) __('sales::invoice_design.details', [], $lang)) }}</div>
            <div>{{ $L('bill_no') }}: <strong>{{ $bill['bill_no'] }}</strong></div>
            <div>{{ $L('bill_date') }}: {{ $bill['bill_date'] }}</div>
            @if ($v->shows('order_no'))<div data-order-no>{{ $L('order_no') }}: {{ $bill['order_no'] }}</div>@endif
            @if ($v->shows('invoice_type'))<div data-invoice-type>{{ $L('type') }}: <strong>{{ $bill['type'] }}</strong></div>@endif
            <div>{{ $L('created_by') }}: {{ $bill['created_by'] }}</div>
        </td>
    </tr>
</table>

@include('sales::print.partials.invoice-items', ['v' => $v, 'facts' => $facts, 'paper' => $paper, 'upper' => ! $bn, 'lang' => $lang, 'inlineLot' => true])

<table class="bottom">
    <tr>
        <td class="side" style="width: 56%; padding-right: 6mm">
            {{-- ⭐ QR জমার ছকের পাশে, নিচে নয় — ২৫ সারির পাতায় ~২৫mm বাঁচে (৩ অক্টোবর ২০২৬) --}}
            <table style="width: 100%"><tr>
                <td style="vertical-align: top; padding-right: 3mm">
                    @include('sales::print.partials.invoice-payments', ['v' => $v, 'doc' => $doc, 'lang' => $lang])
                    @if ($v->shows('amount_words'))
                        <div class="words" data-words><strong>{{ $L('in_words') }}</strong>
                            {{ $bn ? \App\Core\Support\AmountInWords::of(str_replace(',', '', (string) $v->sums['net_payable']), 'bn') : $facts['words'] }}</div>
                    @endif
                </td>
                @if ($v->qr !== '')<td style="width: 24mm; vertical-align: top">@include('sales::print.partials.invoice-qr', ['v' => $v, 'width' => '20mm'])</td>@endif
            </tr></table>
        </td>
        <td class="side">@include('sales::print.partials.invoice-sums', ['v' => $v, 'paper' => $paper, 'lang' => $lang])</td>
    </tr>
</table>

<div class="footnote"><div style="text-align: left; font-size: 80%; line-height: 1.35">{!! nl2br(e($v->footnote)) !!}</div></div>
@include('sales::print.partials.invoice-signatures', ['v' => $v])

<table class="foot">
    <tr>
        <td>{{ $v->head['name'] }}@if ($v->head['phone'] !== '') · {{ $v->head['phone'] }}@endif</td>
        <td style="text-align: right">{{ $v->printedAt() }}</td>
    </tr>
</table>
