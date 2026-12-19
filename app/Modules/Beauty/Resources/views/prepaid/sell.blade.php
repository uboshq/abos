{{-- ⭐ বিউটি — ডেস্কে প্যাকেজ, সদস্যপদ বেচা আর ওয়ালেটে টাকা ভরা ([[PrepaidSaleController]]); প্রতিটা জিনিস নিজের ফর্মে, দাম খাতার (ভ্যাটসহ) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::prepaid.sell_title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::prepaid.sell_title').' · '.$customer->nameWithPoint()" :subtitle="__('beauty::prepaid.sell_hint')" />
    <x-ui.errors />

    @if ($accounts === [])
        <x-ui.empty-state :message="__('beauty::prepaid.no_money_account')" />
    @else
        <div class="grid gap-3 md:grid-cols-2">
            @foreach ([['packages', $packages], ['memberships', $memberships]] as [$group, $items])
                <section data-boxed data-sell-{{ $group }} class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
                    <h2 class="mb-2 font-semibold">{{ __('beauty::prepaid.'.$group) }}</h2>
                    <ul class="divide-y divide-(--color-border)">
                        @forelse ($items as $item => $o)
                            <li class="py-2" data-sell-item="{{ $item }}">
                                <form method="POST" action="{{ route('beauty.prepaid.sell.store', $customer) }}" class="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end">
                                    @csrf
                                    <input type="hidden" name="item" value="{{ $item }}">
                                    <input type="hidden" name="total" value="{{ $o['quote']['total'] }}">
                                    <input type="hidden" name="sale_key" value="{{ $saleKey }}">
                                    <div>
                                        <b>{{ $o['name'] }}</b>
                                        <span class="block text-xs text-(--color-ink-muted)">{{ __('beauty::prepaid.price_line', ['net' => \App\Core\Support\Money::format($o['quote']['net']), 'vat' => \App\Core\Support\Money::format($o['quote']['vat']), 'total' => \App\Core\Support\Money::format($o['quote']['total'])]) }}</span>
                                        <x-ui.select name="money_account_id" :id="'acc-'.str_replace(':', '-', $item)" :label="__('beauty::prepaid.paid_into')" :options="$accounts" required />
                                    </div>
                                    <x-ui.button type="submit" tone="primary">{{ __('beauty::prepaid.sell') }}</x-ui.button>
                                </form>
                            </li>
                        @empty
                            <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::prepaid.no_plans') }}</li>
                        @endforelse
                    </ul>
                </section>
            @endforeach

            @if ($wallet)
                <section data-boxed data-sell-wallet class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
                    <h2 class="mb-2 font-semibold">{{ __('beauty::guest.kind.wallet') }}</h2>
                    <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::prepaid.wallet_hint') }}</p>
                    <form method="POST" action="{{ route('beauty.prepaid.sell.store', $customer) }}" class="grid gap-2 sm:grid-cols-3 sm:items-end">
                        @csrf
                        <input type="hidden" name="item" value="wallet">
                        <input type="hidden" name="sale_key" value="{{ $saleKey }}">
                        <x-ui.field name="amount" :label="__('beauty::prepaid.amount')" numeric required />
                        <x-ui.select name="money_account_id" id="acc-wallet" :label="__('beauty::prepaid.paid_into')" :options="$accounts" required />
                        {{-- ⓘ সেভ-বার (House-Rules, CO ২০ ডিসেম্বর): বাতিল → অতিথির পাতা · ভরুন --}}
                        <x-ui.form-actions class="sm:col-span-3" :cancel="route('beauty.customer.show', $customer)" :save="__('beauty::prepaid.load')" />
                    </form>
                </section>
            @endif
        </div>
    @endif
</x-layouts.app>
