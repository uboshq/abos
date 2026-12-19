{{--
    ⭐ বিলে বেচা গিফট কার্ডের স্লিপ — কাউন্টারে বিলের পরে, প্রতিটা কার্ড একটা মুখে; গোপন কোড কেবল প্রথমবার (রসিদে আগে না এসে থাকলে)
    (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[GiftCardController::billSlip()]], [[CounterGiftCards::receiptCards()]])।
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('pos::gift.print_title') }} {{ $invoice->document_no }}</title>
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css'])
</head>
<body class="bg-(--color-surface-card) text-(--color-ink)" data-gift-bill-slip="{{ $invoice->document_no }}">
    @php
        $company = \App\Models\Company::query()->find(\App\Core\Support\CompanyContext::id());
    @endphp
    @forelse ($cards as $row)
        @include('pos::gift-cards.partials.card-face', ['card' => $row['card'], 'pin' => $row['pin'], 'company' => $company])
    @empty
        <p class="m-6 text-sm text-(--color-ink-muted)">{{ __('pos::gift.slip_none') }}</p>
    @endforelse
</body>
</html>
