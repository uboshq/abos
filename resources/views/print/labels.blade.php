{{--
    পণ্যের লেবেল — নিজের ছাপা।

    ── কেন এই কাগজটার নিজের লেআউট, `print.layout` নয় ────────────────────
    বাকি প্রতিটা কাগজ একটা ডকুমেন্ট: মাথায় প্রতিষ্ঠানের নাম, নিচে সই।
    লেবেলের শীটে ওসব কিছুই থাকে না — গোটা কাগজটাই সমান মাপের ঘরের একটা
    জাল, আর প্রতিটা ঘর কেটে আলাদা করে পণ্যের গায়ে সাঁটা হয়। মাথা বসালে
    প্রথম সারিটা নিচে নেমে যেত, আর প্রি-কাট স্টিকার শীটের সাথে জালটা আর
    মিলত না।

    ── কেন দাম ঐচ্ছিক ──────────────────────────────────────────────────
    ডিলারের গুদামের লেবেলে দাম থাকা ভালো নয় — ওখানে দাম গ্রাহকভেদে
    আলাদা। দোকানের তাকের লেবেলে উল্টো, দামটাই মূল জিনিস।
--}}
@php
    use App\Core\Support\Barcode;
    use App\Core\Support\Money;

    $thermal = $paper->isThermal;

    /*
     * ⭐ স্টিকারের মাপ (`label-40x30`, মালিক ১৩ ডিসেম্বর ২০২৬) — এক পাতা = এক স্টিকার। লেখা আর দাগ স্টিকারের
     * মাপ ধরে: ১৫×১০mm-এ কেবল দাগ আর নম্বর, নাম ধরে না।
     */
    $sticker = $paper->isLabel;
    [$sw, $sh] = $sticker ? $paper->format : [0, 0];
    $small = $sticker && min($sw, $sh) <= 15;

    // থার্মাল রোলে এক সারিতে একটাই লেবেল; A4-তে তিনটা পাশাপাশি
    $columns = $thermal ? 1 : 3;
@endphp

@if ($sticker)
<style @nonce>
    * { box-sizing: border-box; }
    body { font-family: hindsiliguri, sans-serif; color: #000; font-size: {{ $paper->fontSize }}pt; }
    div.sticker { text-align: center; overflow: hidden; }
    .name { font-weight: bold; line-height: 1.1; overflow: hidden; font-size: {{ $paper->fontSize + 3 }}pt; }
    /* ⓘ নম্বরটা নামের সমান বড় — ছোট হলে দোকানে পড়া যায় না (মালিক, ১৮ ডিসেম্বর ২০২৬, ৩৮×২৫ স্টিকার) */
    .code { font-size: {{ max(7, $paper->fontSize + 1.5) }}pt; font-weight: bold; letter-spacing: 0.3mm; }
    .price { font-weight: bold; font-size: {{ $paper->fontSize + 5 }}pt; line-height: 1; }
    .bars { line-height: 0; }
    .shop { font-weight: bold; font-size: {{ $paper->fontSize + 2 }}pt; letter-spacing: 0.2mm; text-transform: uppercase; line-height: 1.1; white-space: nowrap; overflow: hidden; }
    /* ⭐ QR-এর রূপ — বাঁয়ে বর্গ QR, ডানে লেখা; লেখার মাপ বারকোডের রূপের একই (মালিকের OK নকশা) */
    table.qr { width: 100%; border-collapse: collapse; }
    table.qr td { vertical-align: middle; padding: 0; }
    table.qr td.text { text-align: left; padding-left: 1mm; overflow: hidden; }
    table.qr .code { letter-spacing: 0; }
</style>

@foreach ($labels as $label)
    @if (! $loop->first)
        <pagebreak />
    @endif
    @if (($code ?? 'barcode') === 'qr')
        {{-- ⭐ QR — মালিকের নমুনা (২০ ডিসেম্বর ২০২৬): উপরে দোকানের নাম পুরো চওড়ায় বড় ও মোটা · মাঝে বাঁয়ে যত বড় সম্ভব QR, ডানে রং → দাম → নম্বর
             (বড়, স্পষ্ট) · নিচে পণ্যের নাম ও মডেল পুরো চওড়ায়, এক লাইনে না ধরলে দুই লাইনে, দরকারে হরফ ছোট — কিছুই কাটা নয় --}}
        @php
            /*
             * ⓘ মাপ মালিকের নমুনা থেকে, মিলিমিটারে (৩৮×২৫-এ): দোকান ১০.৫pt মোটা · QR যত জায়গা থাকে · রং ৬.৫pt · দাম ১৪pt · নম্বর ৭.৫pt · নাম ৬.৫pt;
             *   অন্য স্টিকারে একই অনুপাতে ($k)। কাগজের নিজের হরফের মাপ এখানে খাটে না — নমুনাটাই নিয়ম।
             */
            $k = min($sw / 38, $sh / 25);
            $inner = $sw - 2 * $paper->margin;
            $showShop = ! $small && ($show['shop'] ?? true) && filled($company?->name_en);
            $shopFit = $showShop
                ? \App\Core\Support\LabelText::fit(mb_strtoupper(\Illuminate\Support\Str::limit((string) $company->name_en, 40, '')), $inner * 0.98, round(10.5 * $k, 1), 5.0)
                : null;

            $colour = trim((string) ($label['colour'] ?? ''));
            $nameText = (string) (($colour !== '' ? ($label['plain'] ?? null) : null) ?? $label['name']);
            $namePt = round(6.5 * $k, 1);
            $perLine = fn (float $pt) => max(6, (int) floor($inner / ($pt * 0.19)));
            $lines = 0;
            if (! $small && ($show['name'] ?? true) && $nameText !== '') {
                while ($namePt > 4 && mb_strlen($nameText) > 2 * $perLine($namePt)) {
                    $namePt -= 0.25;
                }
                $lines = mb_strlen($nameText) > $perLine($namePt) ? 2 : 1;
            }

            // ⓘ QR-এর চারপাশে ১ ঘর ফাঁকা (মালিক: "QR আরও বড়") (স্টিকারের সাদা কিনারও ফাঁকার কাজ করে) — ৪ ঘরে কোডটা নমুনার অর্ধেক হয়ে যেত
            // ⓘ উপর-নিচের লেখার পরে যত জায়গা থাকে, QR ততটা (ঘর প্রিন্টারের ডটে মেলে, তাই চাওয়ার চেয়ে একটু ছোট আসে)
            $shopH = $shopFit ? $shopFit['pt'] * 0.3528 * 1.05 + 0.5 : 0;
            $nameH = $lines * $namePt * 0.3528 * 1.12 + ($lines ? 0.5 : 0);
            // ⓘ ২.২mm = দুই দাগ (০.৫+০.৫) + তাদের ফাঁক + টেবিলের উপর-নিচ — দাগ মোটা করার পরে নাম পরের স্টিকারে যেত
            $qrSide = max(8, min($sh - 2 * $paper->margin - $shopH - $nameH - 2.2, $inner * 0.48));
            $textWidth = $inner - $qrSide - 1.5;

            // ⓘ ডানের লেখা (রং · দাম · নম্বর) QR-এর উচ্চতায় না ধরলে নিচের নাম পরের স্টিকারে গড়াত — তখন তিনটাই এক অনুপাতে ছোট
            $avail = max(8, $sh - 2 * $paper->margin - $shopH - $nameH - 2.2);
            $pricePt = round(14 * $k, 1);
            $codePt0 = round(7.5 * $k, 1);
            $colourPt0 = round(6.5 * $k, 1);
            $hasColour = trim((string) ($label['colour'] ?? '')) !== '';
            $textH = (($hasColour ? $colourPt0 * 1.3 : 0) + $pricePt * 1.25 + $codePt0 * 1.35) * 0.3528;
            if ($textH > $avail) {
                $f = $avail / $textH;
                $pricePt = round($pricePt * $f, 1);
                $codePt0 = round($codePt0 * $f, 1);
                $colourPt0 = round($colourPt0 * $f, 1);
            }
            $codeFit = \App\Core\Support\LabelText::fit((string) $label['payload'], $textWidth * 0.95, $codePt0, 4.0, 0.0);
            $colourFit = $colour !== '' ? \App\Core\Support\LabelText::fit($colour, $textWidth * 0.95, $colourPt0, 4.0, 0.0) : null;
        @endphp
        {{-- ⓘ দাগ দুটো ০.৫mm — ০.২/০.২৫mm থার্মালে (২০৩ dpi, ডট ০.১২৫mm) ভাঙা আসত (মালিক, ২০ ডিসেম্বর ২০২৬) --}}
        @if ($shopFit)
            <div style="font-size: {{ $shopFit['pt'] }}pt; letter-spacing: {{ $shopFit['spacing'] }}mm; text-align: center; font-weight: bold; line-height: 1.05; white-space: nowrap; border-bottom: 0.5mm solid #000; padding-bottom: 0.4mm">{{ $shopFit['text'] }}</div>
        @endif
        <table class="qr" style="margin-top: 0.3mm; margin-bottom: 0.3mm"><tr>
            <td style="width: {{ round($qrSide, 2) }}mm">{!! Barcode::qr($label['payload'], $qrSide, 1) !!}</td>
            <td class="text" style="padding-left: 1.5mm">
                @if ($colourFit)
                    <div style="font-weight: bold; font-size: {{ $colourFit['pt'] }}pt; white-space: nowrap; line-height: 1.15">{{ $colourFit['text'] }}</div>
                @endif
                @if ($label['price'] !== null && ! $small)
                    <div style="font-weight: bold; font-size: {{ $pricePt }}pt; line-height: 1.05; white-space: nowrap">{{ Money::tag($label['price']) }}</div>
                @endif
                <div style="font-size: {{ $codeFit['pt'] }}pt; letter-spacing: {{ $codeFit['spacing'] }}mm; white-space: nowrap; font-weight: bold; line-height: 1.2">{{ $codeFit['text'] }}</div>
            </td>
        </tr></table>
        @if ($lines > 0)
            <div style="font-size: {{ $namePt }}pt; font-weight: bold; text-align: left; border-top: 0.5mm solid #000; padding-top: 0.4mm; line-height: 1.15">{{ $nameText }}</div>
        @endif
    @else
    <div class="sticker">
        {{-- ⓘ নাম এক লাইনে ধরে এমন করে ছাঁটা (৪০mm-এর বেশি উঁচু স্টিকারে দুই লাইন) — উপচালে স্টিকার পরের পাতায় গড়াত --}}
        {{-- ⓘ দোকানের নাম সবার উপরে, ছোট করে (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
        @if (! $small && ($show['shop'] ?? true) && filled($company?->name_en))
            {{-- ⓘ বারকোডের ধরনেও এক লাইনে — মালিকের "done" মাপই সবচেয়ে বড়, লম্বা নামে নিজে ছোট হয় ([[LabelText::fit()]]) --}}
            @php
                $shopName = mb_strtoupper(\Illuminate\Support\Str::limit((string) $company->name_en, 40, ''));
                $shopFit = \App\Core\Support\LabelText::fit($shopName, $sw - 2 * $paper->margin, $paper->fontSize + 2);
            @endphp
            <div class="shop" style="font-size: {{ $shopFit['pt'] }}pt; letter-spacing: {{ $shopFit['spacing'] }}mm">{{ $shopFit['text'] }}</div>
        @endif
        {{-- ⓘ নকশা মালিকের "done" (১৮ ডিসেম্বর) — পাতার ঘরে বন্ধ করলে কেবল সেই অংশ বাদ, বাকি মাপ যেমন ছিল --}}
        @if (! $small && ($show['name'] ?? true))
            @php
                $colour = (string) ($label['colour'] ?? '');
                // ⓘ রং থাকলে নাম এক ধাপ ছোট — মডেল আর রং দুটোই ধরে ("Awei KA5 Black+Yellow")
                $nameSize = $paper->fontSize + ($colour !== '' ? 1.5 : 3);
                $fit = max(8, (int) (($sw - 2 * $paper->margin) / ($nameSize * 0.2)) * ($sh >= 40 ? 2 : 1));
                $full = (string) $label['name'];
                // ⭐ লম্বা নামে মাঝখান ছাঁটা, রং শেষে থেকে যায় — "Awei Y887 Wireless… Orange"
                if ($colour !== '' && mb_strlen($full) > $fit && mb_strlen($colour) < $fit - 4) {
                    $base = \Illuminate\Support\Str::endsWith(mb_strtolower($full), mb_strtolower($colour)) ? trim(mb_substr($full, 0, mb_strlen($full) - mb_strlen($colour))) : $full;
                    $shown = \Illuminate\Support\Str::limit($base, $fit - mb_strlen($colour) - 1).' '.$colour;
                } else {
                    $shown = \Illuminate\Support\Str::limit($full, $fit);
                }
            @endphp
            <div class="name" style="font-size: {{ $nameSize }}pt">{{ $shown }}</div>
        @endif

        {{-- ⓘ দাগ স্টিকারের প্রস্থে আঁটে (দুই পাশে মার্জিন বাদ — দাগের নিজের ৪ X ফাঁকা অংশ তার ভেতরেই), ০.৩৩mm-এর বেশি পুরু নয়; উচ্চতা
             স্টিকারের প্রায় এক-তৃতীয়াংশ। ⭐ আগের ৫% বাড়তি ছাড় তোলা (MRG, ২০ ডিসেম্বর ২০২৬): ৩৮×২৫-এ ১৫ অঙ্কের IMEI-র দরকার ৩৫.৫mm —
             ছাড়ে ৩৪.২ থাকত, দাগ ১ ডটে নামত; এখন ৩৬-এ পুরো ২ ডট (০.২৫mm) --}}
        <div class="bars">{!! Barcode::pdf($label['payload'], $sw - 2 * $paper->margin, round(max(4, min(18, $sh * 0.26)), 1)) !!}</div>

        {{-- ⭐ নম্বর এক লাইনে — ১৫×১০-এ ১৩ অঙ্ক (৭pt, ০.৩mm ফাঁক ≈ ২১mm) ১৪mm ঘরে ভেঙে পরের পাতায় যেত (Mac imp2, ২০ ডিসেম্বর ২০২৬);
             মালিকের মাপই সবচেয়ে বড়, ধরলে বদলায় না; ছাঁটা নয়, ৪pt পর্যন্ত ([[LabelText::fit()]])। ⓘ ঘরের ৯৫% — mPDF শেষ অক্ষরের পরেও
             letter-spacing গোনে, পুরো মাপে ধরলে শেষ অঙ্কটা পরের পাতায় যেত --}}
        @php
            $codeFit = \App\Core\Support\LabelText::fit((string) $label['payload'], ($sw - 2 * $paper->margin) * 0.95, max(7, $paper->fontSize + 1.5), 4.0, 0.3);
        @endphp
        <div class="code" style="font-size: {{ $codeFit['pt'] }}pt; letter-spacing: {{ $codeFit['spacing'] }}mm; white-space: nowrap">{{ $codeFit['text'] }}</div>

        @if ($label['price'] !== null && ! $small)
            <div class="price">{{ Money::tag($label['price']) }}</div>
        @endif
    </div>
    @endif
@endforeach
@else

<style @nonce>
    * { box-sizing: border-box; }

    body {
        font-family: hindsiliguri, sans-serif;
        color: #000;
        font-size: {{ $thermal ? 8 : 9 }}pt;
    }

    /*
        জালটা টেবিল দিয়ে, grid বা flex দিয়ে নয়।

        mPDF-এ flex নেই আর grid আংশিক — ভাঙলে লেবেলগুলো একটার নিচে
        একটা লম্বা হয়ে বেরোত, আর গোটা শীটটা নষ্ট হত।
    */
    table.sheet { width: 100%; border-collapse: collapse; }

    td.label {
        width: {{ round(100 / $columns, 4) }}%;
        padding: {{ $thermal ? 1 : 2 }}mm;
        text-align: center;
        vertical-align: top;
        border: 0.2mm dashed #999;
    }

    .name {
        font-weight: bold;
        font-size: {{ $thermal ? 8 : 9 }}pt;
        line-height: 1.2;
        height: {{ $thermal ? 8 : 9 }}mm;
        overflow: hidden;
    }

    .code { font-size: {{ $thermal ? 6.5 : 7.5 }}pt; letter-spacing: 0.3mm; margin-top: 0.8mm; }
    .price { font-weight: bold; font-size: {{ $thermal ? 9 : 11 }}pt; margin-top: 0.5mm; }
    .bars { margin-top: 1mm; line-height: 0; }
</style>

<table class="sheet">
    @foreach ($labels->chunk($columns) as $row)
        <tr>
            @foreach ($row as $label)
                <td class="label">
                    @if ($show['name'] ?? true)
                        <div class="name">{{ $label['name'] }}</div>
                    @endif

                    <div class="bars">{!! Barcode::pdf($label['payload'], $thermal ? $paper->format[0] - 2 * $paper->margin - 3 : 56, $thermal ? 10 : 12, $thermal ? 0.3 : 0.33) !!}</div>

                    {{-- দাগের নিচে লেখাটাও থাকে: স্ক্যানার না পড়লে
                         মানুষ হাতে টাইপ করতে পারেন, আর ওটাই একমাত্র
                         উপায় যদি লেবেলটা ভাঁজ পড়ে বা ঘষা লাগে। --}}
                    <div class="code">{{ $label['payload'] }}</div>

                    @if ($label['price'] !== null)
                        <div class="price">{{ Money::tag($label['price']) }}</div>
                    @endif
                </td>
            @endforeach

            {{-- শেষ সারিটা অসম্পূর্ণ হলে খালি ঘর — নাহলে টেবিলের শেষ
                 ঘরটা চওড়া হয়ে যেত আর স্টিকারের জালের সাথে মিলত না। --}}
            @for ($blank = $row->count(); $blank < $columns; $blank++)
                <td class="label"></td>
            @endfor
        </tr>
    @endforeach
</table>
@endif
