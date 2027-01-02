{{-- ⭐ গ্রাহকের পরিশোধের পাতা, লগইন ছাড়া (২ জানুয়ারি ২০২৭) — কেবল কোম্পানি, বিলের নম্বর আর বাকি; অঙ্ক আমাদের, পাতার নয় --}}
@php
    $paid = $last?->status === \App\Modules\Sales\Models\InvoiceWebPayment::PAID;
    $money = fn (string $v): string => '৳ '.\App\Core\Support\Money::format($v, 2);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>{{ __('sales::online_pay.title') }} · {{ $company->name() }}</title>
    <x-view-transition-quiet />
    @vite(['resources/css/base.css', 'resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-(--color-surface-app) text-(--color-ink)">
    <main id="main" class="mx-auto max-w-md space-y-4 px-4 py-8">
        <section data-boxed class="space-y-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div>
                <p class="text-sm text-(--color-ink-muted)">{{ $company->name() }}</p>
                <h1 data-page-title class="text-lg font-semibold">{{ __('sales::online_pay.title') }}</h1>
            </div>
            <dl class="space-y-1 text-sm">
                <div class="flex justify-between gap-3"><dt>{{ __('sales::online_pay.bill') }}</dt><dd class="font-medium">{{ $invoice->document_no }}</dd></div>
                <div class="flex justify-between gap-3 text-base font-semibold">
                    <dt>{{ __($paid ? 'sales::online_pay.paid_now' : 'sales::online_pay.owed') }}</dt>
                    <dd class="tabular-nums" data-pay-amount>{{ $money($last !== null ? (string) $last->amount : $payable) }}</dd>
                </div>
            </dl>

            @if ($paid)
                <p role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)" data-paid>{{ __('sales::online_pay.paid_note') }}</p>
            @elseif ($last?->status === \App\Modules\Sales\Models\InvoiceWebPayment::STARTED)
                <p role="status" class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)" data-waiting>{{ __('sales::online_pay.waiting_note') }}</p>
            @elseif ($last !== null)
                <p role="alert" class="rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)" data-not-paid>{{ __('sales::online_pay.not_paid_note') }}</p>
            @elseif ($choices === [])
                <p class="text-sm text-(--color-ink-muted)" data-closed>{{ __('sales::online_pay.refuse.nothing_owed') }}</p>
            @else
                <x-ui.errors />
                <form method="POST" action="{{ route('sales.bill_pay.start', $token) }}" class="grid gap-2">
                    @csrf
                    @foreach ($choices as $g)
                        <x-ui.button type="submit" name="gateway" value="{{ $g['id'] }}" tone="primary" data-gateway="{{ $g['gateway'] }}">{{ __('sales::online_pay.gateway.'.$g['gateway']) }}</x-ui.button>
                    @endforeach
                </form>
                <p class="text-xs text-(--color-ink-muted)">{{ __('sales::online_pay.note') }}</p>
            @endif
        </section>
    </main>
</body>
</html>
