{{-- ⭐ D3 (19 Dec 2026) — অনলাইন পেমেন্ট গেটওয়ে; ⛔ চাবি কখনো দেখানো হয় না, ফাঁকা রাখলে আগেরটাই --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::payment.gateways') }}</x-slot:title>

    <x-ui.page-header :title="__('commerce::payment.gateways')" />

    <div class="max-w-screen-2xl space-y-4">
        <x-ui.saved flush />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::payment.gateways_note') }}</p>

        @if ($methods === [])
            <p role="status" class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ __('commerce::payment.no_method') }}</p>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            @foreach (\App\Modules\Commerce\Services\OnlinePayments::DRIVERS as $gateway)
                @php($row = $gateways->get($gateway))
                <form method="POST" action="{{ route('commerce.gateway.save', $gateway) }}" data-boxed
                      class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    @csrf
                    @method('PUT')
                    <h2 class="text-sm font-semibold">
                        {{ __('commerce::payment.gateway.'.$gateway) }}
                        · {{ $row === null ? __('commerce::payment.not_set') : ($row->is_active ? __('commerce::payment.on') : __('commerce::payment.off')) }}
                    </h2>
                    <x-ui.select name="payment_method_id" :label="__('commerce::payment.method')" :options="$methods" :selected="$row?->payment_method_id" required />
                    @foreach ($fields[$gateway] as $field)
                        <x-ui.field name="credentials[{{ $field }}]" error-key="credentials.{{ $field }}" type="password" autocomplete="off"
                                    :label="__('commerce::payment.field.'.$field)" :hint="$row !== null ? __('commerce::payment.keep_hint') : null" />
                    @endforeach
                    <div class="flex flex-wrap gap-4 text-sm">
                        <label class="flex items-center gap-2"><input type="checkbox" name="sandbox" value="1" class="size-4" @checked($row?->sandbox ?? true)> {{ __('commerce::payment.sandbox') }}</label>
                        @if ($gateway === 'sslcommerz')
                            <label class="flex items-center gap-2"><input type="checkbox" name="emi" value="1" class="size-4" @checked($row?->emi)> {{ __('commerce::payment.emi') }}</label>
                        @endif
                        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="size-4" @checked($row?->is_active ?? true)> {{ __('commerce::payment.on') }}</label>
                    </div>
                    @include('commerce::partials.connection', ['of' => $gateway])
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::payment.save') }}</x-ui.button>
                        @if ($row !== null)
                            <x-ui.button type="submit" tone="secondary" form="check-{{ $gateway }}">{{ __('commerce::payment.connection.check') }}</x-ui.button>
                        @endif
                    </div>
                </form>
                @if ($row !== null)
                    <form method="POST" action="{{ route('commerce.gateway.check', $gateway) }}" id="check-{{ $gateway }}" class="hidden">@csrf</form>
                @endif
            @endforeach
        </div>
    </div>
</x-layouts.app>
