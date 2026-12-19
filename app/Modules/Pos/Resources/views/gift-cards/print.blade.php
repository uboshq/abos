{{--
    ⭐ ছাপার গিফট কার্ড (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[GiftCardController::print()]]) — ক্রেডিট-কার্ডের মাপে (৮৫.৬ × ৫৪ মিমি):
      দোকানের নাম, মূল্য, নম্বর, Code 128 বারকোড (কাউন্টারের স্ক্যানার পড়ে) আর QR, মেয়াদ, বার্তা।
    ⛔ গোপন কোড কখনো ছাপা হয় না (কেবল হ্যাশ রাখা)। ⓘ বারকোড SVG-র আয়ত — inline স্টাইল নেই, CSP ভাঙে না।
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('pos::gift.print_title') }} {{ $card->code }}</title>
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="bg-(--color-surface-card) text-(--color-ink)" data-gift-print-card="{{ $card->code }}">
    @include('pos::gift-cards.partials.card-face', ['card' => $card, 'pin' => null])
</body>
</html>
