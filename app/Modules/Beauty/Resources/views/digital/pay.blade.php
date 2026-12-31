{{-- Beauty digital (D3, D5) — pay a link (deposit, balance or a web order) at the company's gateway; or the result of one try. The amount is ours, never the page's --}}
@extends('beauty::digital.layout')

@section('title', __('beauty::pay.title').' · '.$brand->name_en)

@section('page')
    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 data-page-title class="text-base font-semibold">{{ __('beauty::pay.title') }} · {{ $branch->name() }}</h1>
        <ul class="space-y-1">
            @foreach ($lines as $l)
                <li class="flex justify-between gap-3">
                    <span>{{ \Carbon\CarbonImmutable::parse((string) $l->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz)->translatedFormat('D d M H:i') }} · {{ $names[$l->service_id]?->name_en }}</span>
                    <span class="tabular-nums">{{ \App\Core\Support\Money::format($l->price, 2) }}</span>
                </li>
            @endforeach
            @if ($order !== null)
                <li class="flex justify-between gap-3" data-order-label><span>{{ $order->label }}</span><span class="tabular-nums">{{ \App\Core\Support\Money::format($order->net, 2) }}</span></li>
                @if (bccomp((string) $order->vat, '0', 2) > 0)
                    <li class="flex justify-between gap-3" data-order-vat><span>{{ __('beauty::pay.vat') }}</span><span class="tabular-nums">{{ \App\Core\Support\Money::format($order->vat, 2) }}</span></li>
                @endif
            @endif
        </ul>
        <p class="flex justify-between gap-3 border-t border-(--color-border) pt-2 font-semibold" data-pay-amount="{{ \App\Core\Support\Money::format($link->amount, 2) }}">
            <span>{{ __('beauty::pay.purpose.'.$link->purpose) }}</span>
            <span class="tabular-nums">{{ $link->currency }} {{ \App\Core\Support\Money::format($link->amount, 2) }}</span>
        </p>

        @if ($last !== null)
            @if ($last->status === \App\Modules\Beauty\Models\WebPayment::PAID)
                <p class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)" data-paid>{{ __('beauty::pay.paid_note') }}</p>
                @if ($order !== null)
                    <p data-order-state="{{ $order->state }}">{{ __('beauty::shop.state.'.$order->state) }}</p>
                @else
                    <p data-state="{{ $appointment->state }}">{{ __('beauty::booking.state.'.$appointment->state) }}</p>
                @endif
            @elseif ($last->status === \App\Modules\Beauty\Models\WebPayment::STARTED)
                <p role="status" class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-(--color-badge-warning-ink)" data-payment-waiting>{{ __('beauty::pay.waiting_note') }}</p>
            @else
                <p class="rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-(--color-badge-danger-ink)" data-not-paid>{{ __('beauty::pay.not_paid_note') }}</p>
            @endif
        @elseif ($link->paid_at !== null)
            <p class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)" data-paid>{{ __('beauty::pay.paid_note') }}</p>
        @elseif (! $link->isOpen())
            <p class="text-(--color-ink-muted)" data-closed>{{ __('beauty::pay.closed_note') }}</p>
        @elseif ($choices === [])
            <p class="text-(--color-ink-muted)" data-closed>{{ __('beauty::pay.refuse.no_gateway') }}</p>
        @else
            <x-ui.errors />
            <form method="POST" action="{{ route('beauty.public.pay.start', $token) }}" class="flex flex-wrap gap-2">
                @csrf
                @foreach ($choices as $g)
                    <x-ui.button type="submit" name="gateway" value="{{ $g['id'] }}" tone="primary" data-gateway="{{ $g['gateway'] }}">{{ __('beauty::pay.gateway.'.$g['gateway']) }}</x-ui.button>
                @endforeach
            </form>
            <p class="text-xs text-(--color-ink-muted)">{{ __('beauty::pay.note') }}</p>
        @endif
    </section>
@endsection
