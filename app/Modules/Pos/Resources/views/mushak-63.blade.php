{{--
    ⭐ মূসক-৬.৩ কর চালানপত্র — NBR-এর ছক, A4 খাড়া ([[MushakController]])। ⓘ আলাদা ছাপার পাতা, শেলের বাইরে; ছাপুন বোতাম ছাপায় আসে না।
--}}
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <x-view-transition-quiet />
    <title>মূসক-৬.৩ · {{ $invoice->document_no }}</title>
    @vite(['resources/css/app.css'])
    <style @nonce>
        @page { size: A4 portrait; margin: 12mm; }
        body { font-family: 'Hind Siliguri', 'Inter', sans-serif; color: #111; background: #fff; font-size: 12px; }
        .m63 { max-width: 190mm; margin: 0 auto; padding: 8mm 0; }
        .m63 h1 { font-size: 15px; font-weight: 700; text-align: center; margin: 0; }
        .m63 .c { text-align: center; }
        .m63 .tag { position: absolute; right: 0; top: 0; border: 1px solid #111; padding: 2px 8px; font-weight: 700; }
        .m63 .head { position: relative; margin-bottom: 10px; }
        .m63 .party { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 24px; margin: 10px 0; }
        .m63 table { width: 100%; border-collapse: collapse; }
        .m63 th, .m63 td { border: 1px solid #333; padding: 4px 5px; vertical-align: top; }
        .m63 th { font-weight: 600; background: #f2f2f2; font-size: 11px; }
        .m63 .n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .m63 .sign { margin-top: 36px; display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
        .m63 .line { border-top: 1px solid #111; padding-top: 4px; }
        .m63 .bar { text-align: right; margin-bottom: 8px; }
        @media print { .m63 .bar { display: none; } .m63 { padding: 0; } }
    </style>
</head>
<body>
<div class="m63" data-mushak-63>
    <div class="bar"><button type="button" data-print-now class="rounded border px-3 py-1">ছাপুন</button></div>
    <div class="head">
        <span class="tag">মূসক-৬.৩</span>
        <p class="c">গণপ্রজাতন্ত্রী বাংলাদেশ সরকার<br>জাতীয় রাজস্ব বোর্ড</p>
        <h1 data-page-title>কর চালানপত্র</h1>
        <p class="c">[বিধি ৪০ এর উপ-বিধি (১) এর দফা (গ) ও দফা (চ) দ্রষ্টব্য]</p>
        <p class="c">নিবন্ধিত ব্যক্তির নাম: <b>{{ $company->name_bn ?: $company->name_en }}</b><br>
            নিবন্ধিত ব্যক্তির বিআইএন: <b>{{ $company->bin ?: '—' }}</b><br>
            চালানপত্র ইস্যুর ঠিকানা: {{ $invoice->branch?->address_bn ?: ($invoice->branch?->address_en ?: ($company->address_bn ?: $company->address_en)) }}</p>
    </div>
    <div class="party">
        <div>ক্রেতার নাম: <b>{{ $invoice->customer?->name() }}</b></div>
        <div>চালানপত্র নম্বর: <b>{{ $invoice->document_no }}</b></div>
        <div>ক্রেতার বিআইএন: ____________________</div>
        <div>ইস্যুর তারিখ: <b>{{ $invoice->trx_date?->format('d/m/Y') }}</b></div>
        <div>ক্রেতার ঠিকানা: {{ $invoice->customer?->address() ?: '—' }}</div>
        <div>ইস্যুর সময়: <b>{{ $invoice->created_at?->format('H:i') }}</b></div>
        <div>সরবরাহের গন্তব্যস্থল: {{ $invoice->delivery_address ?: ($invoice->customer?->address() ?: '—') }}</div>
        <div>যানবাহনের প্রকৃতি ও নম্বর: —</div>
    </div>
    <table>
        <thead>
        <tr>
            <th>ক্রমিক</th><th>পণ্য বা সেবার বর্ণনা (প্রযোজ্য ক্ষেত্রে ব্র্যান্ড নামসহ)</th><th>সরবরাহের একক</th><th>পরিমাণ</th>
            <th>একক মূল্য¹ (টাকায়)</th><th>মোট মূল্য¹ (টাকায়)</th><th>সম্পূরক শুল্কের হার</th><th>সম্পূরক শুল্কের পরিমাণ (টাকায়)</th>
            <th>মূল্য সংযোজন করের হার / সুনির্দিষ্ট কর</th><th>মূল্য সংযোজন কর / সুনির্দিষ্ট কর এর পরিমাণ (টাকায়)</th><th>সকল প্রকার শুল্ক ও করসহ মূল্য</th>
        </tr>
        <tr>@for ($i = 1; $i <= 11; $i++)<th>({{ $i }})</th>@endfor</tr>
        </thead>
        <tbody>
        @foreach ($lines as $l)
            <tr>
                <td class="n">{{ $l['n'] }}</td><td>{{ $l['name'] }}</td><td>{{ $l['unit'] }}</td><td class="n">{{ $l['qty'] }}</td>
                <td class="n">{{ \App\Core\Support\Money::format($l['unit_price']) }}</td><td class="n">{{ \App\Core\Support\Money::format($l['net']) }}</td>
                <td class="n">0%</td><td class="n">0.00</td><td class="n">{{ $l['vat_rate'] }}%</td>
                <td class="n">{{ \App\Core\Support\Money::format($l['vat']) }}</td><td class="n">{{ \App\Core\Support\Money::format($l['gross']) }}</td>
            </tr>
        @endforeach
        <tr>
            <td colspan="5" class="n"><b>সর্বমোট</b></td><td class="n"><b>{{ \App\Core\Support\Money::format($totals['net']) }}</b></td>
            <td></td><td class="n"><b>0.00</b></td><td></td><td class="n"><b>{{ \App\Core\Support\Money::format($totals['vat']) }}</b></td><td class="n"><b>{{ \App\Core\Support\Money::format($totals['gross']) }}</b></td>
        </tr>
        </tbody>
    </table>
    <div class="sign">
        <div></div>
        <div>
            <p class="line">প্রতিষ্ঠান কর্তৃপক্ষের দায়িত্বপ্রাপ্ত ব্যক্তির নাম:<br>পদবি:<br>স্বাক্ষর:<br>সীল</p>
        </div>
    </div>
    <p>¹ সকল প্রকার কর ব্যতীত মূল্য।</p>
</div>
<script @nonce>document.querySelector('[data-print-now]')?.addEventListener('click', () => window.print());</script>
</body>
</html>
