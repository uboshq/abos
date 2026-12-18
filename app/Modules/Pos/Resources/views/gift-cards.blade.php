{{--
    ⭐ গিফট কার্ড / স্টোর ক্রেডিট — একই পাতা, দুই ধরন (মালিক, ১৮ ডিসেম্বর ২০২৬; [[GiftCardController]])।
    উপরে: নম্বরে ব্যালান্স খোঁজা · মোট দায় । মাঝে: বেচা (গিফট) বা ক্রেতার জমা কার্ডে তোলা (স্টোর ক্রেডিট) । নিচে: তালিকা।
--}}
@php($isGift = $kind === \App\Modules\Pos\Models\GiftCard::GIFT)
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2))
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __($isGift ? 'pos::menu.gift_cards' : 'pos::menu.store_credit') }}</x-slot:title>

    <div class="space-y-4" data-gift-cards="{{ $kind }}">
        <div>
            <h1 data-page-title class="text-xl font-semibold">{{ __($isGift ? 'pos::menu.gift_cards' : 'pos::menu.store_credit') }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ __($isGift ? 'pos::gift.lead_gift' : 'pos::gift.lead_credit') }}</p>
        </div>

        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <section class="grid gap-3 sm:grid-cols-3">
            <form method="GET" class="flex items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:col-span-2" data-gift-lookup>
                <label class="flex flex-1 flex-col gap-1 text-sm font-medium">{{ __('pos::gift.lookup') }}
                    <input name="code" value="{{ request('code') }}" placeholder="0000-0000-0000-0000" autocomplete="off" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
                </label>
                <x-ui.button type="submit">{{ __('pos::gift.find') }}</x-ui.button>
            </form>
            <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::gift.liability') }}</p>
                <p class="text-2xl font-bold tabular-nums">{{ $money($liability) }}</p>
            </div>
        </section>

        @if ($searched)
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-gift-found>
                @if ($found)
                    <p class="text-lg font-semibold tabular-nums">{{ $found->code }} · {{ __('pos::gift.kind.'.$found->kind) }}</p>
                    <p class="text-sm">{{ __('pos::gift.balance') }}: <b class="tabular-nums">{{ $money($found->balance) }}</b> / {{ $money($found->amount) }}
                        · {{ $found->customer?->name() ?? __('pos::gift.bearer') }}
                        · {{ $found->expires_on ? __('pos::gift.expires', ['date' => $found->expires_on->format('d-m-Y')]) : __('pos::gift.no_expiry') }}
                        @if ($found->isExpired()) · <b class="text-(--color-danger)">{{ __('pos::gift.expired') }}</b>@endif
                    </p>
                @else
                    <p class="text-sm text-(--color-danger)">{{ __('pos::gift.not_found') }}</p>
                @endif
            </section>
        @endif

        @if ($isGift)
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 text-base font-semibold">{{ __('pos::gift.sell') }}</h2>
                <form method="POST" action="{{ route('pos.gift_cards.sell') }}" class="grid items-end gap-3 sm:grid-cols-5" data-gift-sell>
                    @csrf
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.amount') }}
                        <input name="amount" value="{{ old('amount') }}" required inputmode="decimal" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.paid_into') }}
                        <select name="money_account_id" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                            @foreach ($moneyAccounts as $a)
                                <option value="{{ $a->id }}" @selected((int) old('money_account_id') === $a->id)>{{ $a->code }} · {{ $a->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.expires_on') }}
                        <input type="date" name="expires_on" value="{{ old('expires_on') }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.note') }}
                        <input name="note" value="{{ old('note') }}" maxlength="300" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                    </label>
                    <x-ui.button type="submit" tone="primary">{{ __('pos::gift.sell_btn') }}</x-ui.button>
                </form>
            </section>
        @elseif ($canCredit)
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-1 text-base font-semibold">{{ __('pos::gift.give_credit') }}</h2>
                <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('pos::gift.give_credit_note') }}</p>
                <form method="POST" action="{{ route('pos.store_credit.give') }}" class="grid items-end gap-3 sm:grid-cols-5" data-gift-credit>
                    @csrf
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.customer') }}
                        <select name="customer_id" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                            <option value="">{{ __('pos::gift.pick_customer') }}</option>
                            @foreach ($customers as $c)
                                <option value="{{ $c->id }}" @selected((int) old('customer_id') === $c->id)>{{ $c->code }} · {{ $c->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.amount') }}
                        <input name="amount" value="{{ old('amount') }}" required inputmode="decimal" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.expires_on') }}
                        <input type="date" name="expires_on" value="{{ old('expires_on') }}" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.reason') }}
                        <input name="note" value="{{ old('note') }}" required maxlength="300" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                    </label>
                    <x-ui.button type="submit" tone="primary">{{ __('pos::gift.give_btn') }}</x-ui.button>
                </form>
            </section>
        @endif

        <section class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            @if ($cards->isEmpty())
                <p class="p-6 text-center text-sm text-(--color-ink-muted)" data-gift-empty>{{ __('pos::gift.empty') }}</p>
            @else
                <table class="w-full text-sm">
                    <thead class="bg-(--color-surface-sunken) text-(--color-ink-muted)">
                        <tr>
                            @foreach (['code', 'when', 'customer', 'amount', 'balance', 'expires'] as $col)
                                <th scope="col" class="px-3 py-2 font-semibold {{ in_array($col, ['amount', 'balance'], true) ? 'text-end' : 'text-start' }}">{{ __('pos::gift.col.'.$col) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cards as $card)
                            <tr class="border-t border-(--color-border)">
                                <td class="px-3 py-2 tabular-nums font-medium">{{ $card->code }}</td>
                                <td class="px-3 py-2 tabular-nums">{{ $card->created_at?->format('d-m-Y H:i') }}</td>
                                <td class="px-3 py-2">{{ $card->customer?->name() ?? __('pos::gift.bearer') }}</td>
                                <td class="px-3 py-2 text-end tabular-nums">{{ $money($card->amount) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums font-semibold">{{ $money($card->balance) }}</td>
                                <td class="px-3 py-2 tabular-nums {{ $card->isExpired() ? 'text-(--color-danger)' : '' }}">{{ $card->expires_on?->format('d-m-Y') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
        <x-ui.list-totals :rows="$cards" />
        <x-ui.pager :rows="$cards" />
    </div>
</x-layouts.app>
