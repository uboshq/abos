{{-- Beauty digital (D5) — buy on the brand's site (gift card now; packages, memberships and wallet top-ups once the Prepaid engine issues them); paid at the company gateway --}}
@extends('beauty::digital.layout')

@section('title', __('beauty::shop.title').' · '.$brand->name_en)

@section('page')
    <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 class="text-base font-semibold">{{ __('beauty::shop.title') }}</h1>
        <x-ui.errors />

        @if (! $giftCards || $branches->isEmpty())
            <p class="text-(--color-ink-muted)" data-shop-closed>{{ __('beauty::shop.nothing') }}</p>
        @else
            <h2 class="font-semibold">{{ __('beauty::shop.gift_card') }}</h2>
            <p class="text-(--color-ink-muted)">{{ __('beauty::shop.gift_card_note') }}</p>
            <form method="POST" action="{{ route('beauty.public.me.shop.gift_card', $brand->booking_slug) }}" class="grid gap-3 sm:grid-cols-2" data-gift-card-form>
                @csrf
                <label class="grid gap-1">
                    <span>{{ __('beauty::shop.amount') }}</span>
                    <select name="amount" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1.5">
                        @foreach ($amounts as $amount)
                            <option value="{{ $amount }}" @selected(old('amount') === $amount)>{{ \App\Core\Support\Money::format($amount, 2) }}</option>
                        @endforeach
                    </select>
                </label>
                @if ($branches->count() === 1)
                    <input type="hidden" name="branch" value="{{ $branches->first()['branch']->public_id }}">
                @else
                    <label class="grid gap-1">
                        <span>{{ __('beauty::shop.branch') }}</span>
                        <select name="branch" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1.5">
                            @foreach ($branches as $row)
                                <option value="{{ $row['branch']->public_id }}" @selected(old('branch') === (string) $row['branch']->public_id)>{{ $row['branch']->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <x-ui.field name="recipient_name" :label="__('beauty::shop.recipient_name')" maxlength="120" autocomplete="off" :value="old('recipient_name')" />
                <x-ui.field name="recipient_phone" type="tel" :label="__('beauty::shop.recipient_phone')" inputmode="tel" maxlength="20" autocomplete="off" :value="old('recipient_phone')" :hint="__('beauty::shop.recipient_hint')" />
                <div class="sm:col-span-2"><x-ui.field name="message" :label="__('beauty::shop.message')" maxlength="200" :value="old('message')" /></div>
                <div class="hidden" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
                <div class="sm:col-span-2">
                    <x-ui.button type="submit" tone="primary">{{ __('beauty::shop.buy') }}</x-ui.button>
                </div>
            </form>
        @endif
    </section>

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

    <p class="text-sm"><a href="{{ route('beauty.public.me', $brand->booking_slug) }}" class="underline">{{ __('beauty::shop.back') }}</a></p>
@endsection
