{{-- ⭐ ছাপার পাতার মাথা — A4, সাদা-কালো, বিক্রেতার পরিচয় প্ল্যাটফর্ম সেটিং থেকে (১৫ ডিসেম্বর ২০২৬) --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<style @nonce>
    @page { size: A4; margin: 14mm; }
    body { font: 13px/1.5 'Noto Sans Bengali', 'Hind Siliguri', system-ui, sans-serif; color: #111; margin: 0 auto; max-width: 800px; padding: 16px; }
    h1 { font-size: 18px; margin: 0 0 2px; } .muted { color: #555; font-size: 12px; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; } th, td { border: 1px solid #999; padding: 5px 7px; text-align: left; vertical-align: top; }
    th { background: #f1f1f1; font-size: 12px; } .r { text-align: right; font-variant-numeric: tabular-nums; } .b { font-weight: 700; }
    .head { display: flex; justify-content: space-between; gap: 16px; border-bottom: 2px solid #111; padding-bottom: 8px; }
    .two { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 10px; } .box { border: 1px solid #999; padding: 8px; }
    .sign { display: flex; justify-content: space-between; margin-top: 56px; } .sign span { border-top: 1px solid #111; padding-top: 4px; min-width: 180px; text-align: center; }
    .tools { margin-bottom: 12px; } @media print { .tools { display: none; } body { padding: 0; } }
</style>
</head>
<body>
<div class="tools"><button type="button" data-print-now>{{ __('platform.print.print') }}</button></div>
<script @nonce>document.querySelector('[data-print-now]').addEventListener('click', () => window.print());</script>
@php $S = \App\Core\Platform\Models\PlatformSetting::class; @endphp
<div class="head">
    <div><h1 data-page-title>{{ $S::get('seller_name') ?: config('app.name') }}</h1>
        <div class="muted">{{ $S::get('seller_address') }}</div>
        <div class="muted">@if ($S::get('seller_bin')) BIN: {{ $S::get('seller_bin') }} · @endif{{ $S::get('seller_phone') }} {{ $S::get('seller_email') }}</div></div>
    <div style="text-align:right"><div class="b">{{ $heading }}</div><div class="muted">{{ $sub ?? '' }}</div></div>
</div>
