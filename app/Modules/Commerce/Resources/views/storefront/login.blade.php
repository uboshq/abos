{{-- ⭐ D5খ (22 Dec 2026) — ক্রেতার লগইন: ফোন → কোড; ⓘ কোনো inline JS নেই, দুই সাধারণ ফর্ম ([[BuyerAccountController]]) --}}
@extends('commerce::storefront.layout')

@section('page')
    <section data-boxed class="space-y-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h1 data-page-title class="text-base font-semibold">{{ __('commerce::account.login_title') }}</h1>

        @if (session('saved'))
            <p role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)">{{ session('saved') }}</p>
        @endif

        <form method="POST" action="{{ route('commerce.account.code', $shop->public_id) }}" class="space-y-2">
            @csrf
            <x-ui.field name="phone" type="tel" :label="__('commerce::checkout.phone')" :value="$phone" required maxlength="20" autocomplete="tel" inputmode="tel" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::account.send_code') }}</x-ui.button>
        </form>

        @if ($phone !== '')
            <form method="POST" action="{{ route('commerce.account.enter', $shop->public_id) }}" class="space-y-2 border-t border-(--color-border) pt-3">
                @csrf
                <input type="hidden" name="phone" value="{{ $phone }}">
                <x-ui.field name="code" :label="__('commerce::account.code')" required maxlength="6" inputmode="numeric" autocomplete="one-time-code" />
                <x-ui.button type="submit" tone="primary">{{ __('commerce::account.enter') }}</x-ui.button>
            </form>
        @endif

        <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::account.login_note') }}</p>
    </section>
@endsection
