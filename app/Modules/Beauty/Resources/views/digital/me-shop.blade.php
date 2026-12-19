{{-- Beauty digital (D5) — buy on the brand's site: packages, memberships, wallet loads (the Prepaid engine's price, VAT on the sale day) and gift cards; paid at the company gateway --}}
@extends('beauty::digital.layout')

@section('title', __('beauty::shop.title').' · '.$brand->name_en)

@section('page')
    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 class="text-base font-semibold">{{ __('beauty::shop.title') }}</h1>
        <x-ui.errors />

        @if ($branches->count() > 1)
            <form method="GET" action="{{ route('beauty.public.me.shop', $brand->booking_slug) }}" class="flex flex-wrap items-end gap-2">
                <label class="grid gap-1">
                    <span>{{ __('beauty::shop.branch') }}</span>
                    <select name="branch" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1.5">
                        @foreach ($branches as $row)
                            <option value="{{ $row['branch']->public_id }}" @selected($branch?->id === $row['branch']->id)>{{ $row['branch']->name() }}</option>
                        @endforeach
                    </select>
                </label>
                <x-ui.button type="submit" tone="secondary">{{ __('beauty::shop.show_for') }}</x-ui.button>
            </form>
        @endif

        @if ($plans === [] && $wallet === [] && (! $giftCards || $branch === null))
            <p class="text-(--color-ink-muted)" data-shop-closed>{{ __('beauty::shop.nothing') }}</p>
        @endif
    </section>

    @if ($plans !== [])
        <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm" data-plans>
            <h2 class="font-semibold">{{ __('beauty::shop.packages') }}</h2>
            <ul class="divide-y divide-(--color-border)">
                @foreach ($plans as $p)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-2" data-plan="{{ $p['kind'] }}:{{ $p['plan']->public_id }}">
                        <span>
                            <span class="block font-medium">{{ __('beauty::shop.kind.'.$p['kind']) }} · {{ app(\App\Modules\Beauty\Services\Digital\WebOrders::class)->planName($p['plan']) }}</span>
                            @if (bccomp($p['quote']['vat'], '0', 2) > 0)
                                <span class="text-xs text-(--color-ink-muted)">{{ __('beauty::shop.vat_incl', ['vat' => \App\Core\Support\Money::format($p['quote']['vat'], 2)]) }}</span>
                            @endif
                        </span>
                        <form method="POST" action="{{ route('beauty.public.me.shop.buy', $brand->booking_slug) }}" class="flex items-center gap-3">
                            @csrf
                            <input type="hidden" name="kind" value="{{ $p['kind'] }}">
                            <input type="hidden" name="plan" value="{{ $p['plan']->public_id }}">
                            <input type="hidden" name="branch" value="{{ $branch->public_id }}">
                            <span class="tabular-nums font-semibold">{{ \App\Core\Support\Money::format($p['quote']['total'], 2) }}</span>
                            <x-ui.button type="submit" tone="primary">{{ __('beauty::shop.buy_this') }}</x-ui.button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($wallet !== [])
        <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm" data-wallet>
            <h2 class="font-semibold">{{ __('beauty::shop.wallet') }}</h2>
            <p class="text-(--color-ink-muted)">{{ __('beauty::shop.wallet_note') }}</p>
            <form method="POST" action="{{ route('beauty.public.me.shop.buy', $brand->booking_slug) }}" class="flex flex-wrap gap-2">
                @csrf
                <input type="hidden" name="kind" value="wallet">
                <input type="hidden" name="branch" value="{{ $branch->public_id }}">
                @foreach ($wallet as $amount)
                    <x-ui.button type="submit" name="amount" value="{{ $amount }}" tone="secondary" data-wallet-amount="{{ $amount }}">{{ \App\Core\Support\Money::format($amount, 2) }}</x-ui.button>
                @endforeach
            </form>
        </section>
    @endif

    @if ($giftCards && $branch !== null)
        <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="font-semibold">{{ __('beauty::shop.gift_card') }}</h2>
            <p class="text-(--color-ink-muted)">{{ __('beauty::shop.gift_card_note') }}</p>
            <form method="POST" action="{{ route('beauty.public.me.shop.gift_card', $brand->booking_slug) }}" class="grid gap-3 sm:grid-cols-2" data-gift-card-form>
                @csrf
                <input type="hidden" name="branch" value="{{ $branch->public_id }}">
                <label class="grid gap-1">
                    <span>{{ __('beauty::shop.amount') }}</span>
                    <select name="amount" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1.5">
                        @foreach ($amounts as $amount)
                            <option value="{{ $amount }}" @selected(old('amount') === $amount)>{{ \App\Core\Support\Money::format($amount, 2) }}</option>
                        @endforeach
                    </select>
                </label>
                <x-ui.field name="recipient_name" :label="__('beauty::shop.recipient_name')" maxlength="120" autocomplete="off" :value="old('recipient_name')" />
                <x-ui.field name="recipient_phone" type="tel" :label="__('beauty::shop.recipient_phone')" inputmode="tel" maxlength="20" autocomplete="off" :value="old('recipient_phone')" :hint="__('beauty::shop.recipient_hint')" />
                <div class="sm:col-span-2"><x-ui.field name="message" :label="__('beauty::shop.message')" maxlength="200" :value="old('message')" /></div>
                <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
                <div class="sm:col-span-2">
                    <x-ui.button type="submit" tone="primary">{{ __('beauty::shop.buy') }}</x-ui.button>
                </div>
            </form>
        </section>
    @endif

    @if ($mine->isNotEmpty())
        <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm" data-my-orders>
            <h2 class="font-semibold">{{ __('beauty::shop.my_orders') }}</h2>
            <ul class="space-y-1">
                @foreach ($mine as $o)
                    <li class="flex justify-between gap-3" data-order="{{ $o->state }}">
                        <span>{{ $o->label }} · {{ __('beauty::shop.state.'.$o->state) }}</span>
                        <span class="tabular-nums">{{ \App\Core\Support\Money::format($o->total, 2) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <p class="text-sm"><a href="{{ route('beauty.public.me', $brand->booking_slug) }}" class="inline-flex min-h-6 items-center underline">{{ __('beauty::shop.back') }}</a></p>
@endsection
