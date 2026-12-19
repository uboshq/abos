{{--
    ⭐ ছাপার গিফট কার্ড (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[GiftCardController::print()]]) — ক্রেডিট-কার্ডের মাপে (৮৫.৬ × ৫৪ মিমি):
      দোকানের নাম, মূল্য, নম্বর, Code 128 বারকোড (কাউন্টারের স্ক্যানার পড়ে) আর QR, মেয়াদ, বার্তা।
    ⛔ গোপন কোড কখনো ছাপা হয় না (কেবল হ্যাশ রাখা)। ⓘ বারকোড SVG-র আয়ত — inline স্টাইল নেই, CSP ভাঙে না।
--}}
@php
    $bars = \App\Core\Support\Barcode::bars((string) $card->code);
    $x = 0.0;
    $rects = '';
    $black = true;
    foreach ($bars as $w) {
        if ($black) {
            $rects .= '<rect x="'.$x.'" y="0" width="'.$w.'" height="40"/>';
        }
        $x += $w;
        $black = ! $black;
    }
    $company = \App\Models\Company::query()->find(\App\Core\Support\CompanyContext::id());
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('pos::gift.print_title') }} {{ $card->code }}</title>
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="bg-(--color-surface-card) text-(--color-ink)" data-gift-print-card="{{ $card->code }}">
    <main class="mx-auto my-6 w-[85.6mm] rounded-(--radius-card) border border-(--color-border) p-[4mm]">
        <div class="flex items-start justify-between gap-2">
            <div>
                <p class="text-xs text-(--color-ink-muted)">{{ $company?->name_bn ?: $company?->name_en }}</p>
                <p class="text-base font-semibold">{{ __('pos::gift.print_title') }}</p>
                <p class="text-xs text-(--color-ink-muted)">{{ __('pos::gift.print_value') }}</p>
                <p class="text-2xl font-bold tabular-nums">৳{{ \App\Core\Support\Money::format((string) $card->amount, 2) }}</p>
            </div>
            <div class="w-[20mm] shrink-0">{!! \App\Core\Support\QrCode::svg((string) $card->code, scale: 3, quiet: 1, title: (string) $card->code) !!}</div>
        </div>
        <svg viewBox="0 0 {{ $x }} 40" class="mt-2 h-[9mm] w-full" preserveAspectRatio="none" role="img" aria-label="{{ $card->code }}">{!! $rects !!}</svg>
        <p class="text-center font-mono text-sm tracking-wider tabular-nums">{{ $card->code }}</p>
        <p class="mt-1 text-xs">{{ $card->expires_on ? __('pos::gift.expires', ['date' => $card->expires_on->format('d-m-Y')]) : __('pos::gift.no_expiry') }}</p>
        @if ((string) $card->recipient_name !== '')
            <p class="text-xs">{{ __('pos::gift.recipient') }}: {{ $card->recipient_name }}</p>
        @endif
        @if ((string) $card->message !== '')
            <p class="mt-1 text-xs italic">{{ $card->message }}</p>
        @endif
        <p class="mt-1 text-[9px] text-(--color-ink-muted)">{{ __('pos::gift.print_pin_note') }}</p>
    </main>
</body>
</html>
