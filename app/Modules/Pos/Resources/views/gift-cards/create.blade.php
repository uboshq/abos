{{--
    ⭐ নতুন গিফট কার্ড — তিন পথ (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[GiftCardController::create()]]):
      বেচা (টাকা কোন খাতে) · বিনামূল্যে (প্রচার/ক্ষতিপূরণ — কারণ আর সই) · একসাথে অনেক (কর্পোরেট — কয়টা × মূল্য → নম্বরের তালিকা)।
    ঘর: মূল্য (ঠিক করা ধাপ বা নিজের অঙ্ক), মেয়াদ, যিনি কিনলেন / যিনি পাবেন (নাম, মোবাইল, ইমেইল), বার্তা, ছাপা কার্ড না ই-গিফট।
    ⓘ স্টোর ক্রেডিটে একটাই পথ — ক্রেতার নিজের জমা থেকে (আগের ফর্ম, [[GiftCardController::credit()]])।
--}}
@php
    $isGift = $kind === \App\Modules\Pos\Models\GiftCard::GIFT;
    $field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal';
    $label = 'flex flex-col gap-1 text-sm font-medium';
    $ways = array_keys(array_filter(['sell' => $canSell, 'free' => $canManage, 'bulk' => $canSell]));
    $way = in_array($way, $ways, true) ? $way : ($ways[0] ?? 'sell');
    $title = __($isGift ? 'pos::gift.new' : 'pos::gift.new_credit');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-ui.page-header :title="$title" :subtitle="__($isGift ? 'pos::gift.way_note.'.$way : 'pos::gift.give_credit_note')" />

    <div class="space-y-4" data-gift-create="{{ $isGift ? $way : 'credit' }}">
        <x-ui.errors />
        <a href="{{ route($isGift ? 'pos.gift_cards' : 'pos.store_credit') }}" class="text-sm font-medium text-(--color-link) hover:underline">← {{ __('pos::gift.back') }}</a>

        @if ($isGift)
            <x-ui.list-tabs :label="$title" data-gift-ways :tabs="array_map(fn ($w) => ['key' => $w, 'label' => __('pos::gift.way.'.$w), 'url' => route('pos.gift_cards.create', ['way' => $w]), 'active' => $w === $way], $ways)" />

            <form method="POST" action="{{ route('pos.gift_cards.sell') }}" class="space-y-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-gift-sell="{{ $way }}">
                @csrf
                <input type="hidden" name="way" value="{{ $way }}">
                <datalist id="gift-steps">
                    @foreach ($steps as $s)
                        <option value="{{ $s }}"></option>
                    @endforeach
                </datalist>

                <div class="grid gap-3 sm:grid-cols-4">
                    @if ($way === 'bulk')
                        <label class="{{ $label }}">{{ __('pos::gift.count') }}
                            <input name="count" type="number" min="2" max="{{ $maxBulk }}" value="{{ old('count', 10) }}" required class="{{ $field }} tabular-nums">
                        </label>
                    @endif
                    <label class="{{ $label }}">{{ __('pos::gift.value') }} — {{ __('pos::gift.own_amount') }}
                        <input name="amount" list="gift-steps" value="{{ old('amount') }}" required inputmode="decimal" class="{{ $field }} tabular-nums">
                    </label>
                    @if ($way !== 'free')
                        <label class="{{ $label }}">{{ __('pos::gift.paid_into') }}
                            <select name="money_account_id" required class="{{ $field }}">
                                @foreach ($moneyAccounts as $a)
                                    <option value="{{ $a->id }}" @selected((int) old('money_account_id') === $a->id)>{{ $a->code }} · {{ $a->name() }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="{{ $label }}">{{ __('pos::gift.reference') }}<input name="instrument_no" maxlength="60" value="{{ old('instrument_no') }}" autocomplete="off" class="{{ $field }}"></label>
                    @endif
                    <label class="{{ $label }}">{{ __('pos::gift.expires_on') }}
                        <x-ui.date name="expires_on" :value="old('expires_on')" />
                    </label>
                    @if ($way === 'free')
                        <label class="{{ $label }} sm:col-span-2">{{ __('pos::gift.reason') }}
                            <input name="reason" value="{{ old('reason') }}" required maxlength="300" class="{{ $field }}">
                        </label>
                    @endif
                </div>

                <fieldset class="grid gap-3 sm:grid-cols-3">
                    <legend class="mb-1 text-sm font-semibold">{{ __('pos::gift.buyer') }}</legend>
                    @if ($way === 'sell' && $buyerOptions !== [])
                        <div class="sm:col-span-3">
                            <x-ui.party-search name="buyer_customer_id" id="gift-buyer" :label="__('pos::gift.buyer_pick')" :options="$buyerOptions" :selected="old('buyer_customer_id')" stacked />
                        </div>
                    @endif
                    <label class="{{ $label }}">{{ __('pos::gift.name') }}<input name="buyer_name" value="{{ old('buyer_name') }}" maxlength="120" class="{{ $field }}"></label>
                    <label class="{{ $label }}">{{ __('pos::gift.mobile') }}<input name="buyer_mobile" value="{{ old('buyer_mobile') }}" maxlength="20" inputmode="tel" class="{{ $field }}"></label>
                    <label class="{{ $label }}">{{ __('pos::gift.email') }}<input name="buyer_email" type="email" value="{{ old('buyer_email') }}" maxlength="160" class="{{ $field }}"></label>
                </fieldset>

                @if ($way !== 'bulk')
                    <fieldset class="grid gap-3 sm:grid-cols-3">
                        <legend class="mb-1 text-sm font-semibold">{{ __('pos::gift.recipient') }}</legend>
                        <label class="{{ $label }}">{{ __('pos::gift.name') }}<input name="recipient_name" value="{{ old('recipient_name') }}" maxlength="120" class="{{ $field }}"></label>
                        <label class="{{ $label }}">{{ __('pos::gift.mobile') }}<input name="recipient_mobile" value="{{ old('recipient_mobile') }}" maxlength="20" inputmode="tel" class="{{ $field }}"></label>
                        <label class="{{ $label }}">{{ __('pos::gift.email') }}<input name="recipient_email" type="email" value="{{ old('recipient_email') }}" maxlength="160" class="{{ $field }}"></label>
                    </fieldset>
                @endif

                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="{{ $label }} sm:col-span-2">{{ __('pos::gift.message') }}
                        <textarea name="message" rows="2" maxlength="500" class="{{ $field }}">{{ old('message') }}</textarea>
                    </label>
                    <label class="{{ $label }}">{{ __('pos::gift.delivery') }}
                        <select name="delivery" class="{{ $field }}">
                            @foreach (\App\Modules\Pos\Models\GiftCard::DELIVERIES as $d)
                                <option value="{{ $d }}" @selected(old('delivery', 'print') === $d)>{{ __('pos::gift.deliveries.'.$d) }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                @if ($way === 'sell')
                    <label class="{{ $label }}">{{ __('pos::gift.note') }}
                        <input name="note" value="{{ old('note') }}" maxlength="300" class="{{ $field }}">
                    </label>
                @endif

                <x-ui.button type="submit" tone="primary" icon="plus">{{ __('pos::gift.make') }}</x-ui.button>
            </form>
        @else
            <form method="POST" action="{{ route('pos.store_credit.give') }}" class="grid items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-5" data-gift-credit>
                @csrf
                <label class="{{ $label }}">{{ __('pos::gift.customer') }}
                    <select name="customer_id" required class="{{ $field }}">
                        <option value="">{{ __('pos::gift.pick_customer') }}</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}" @selected((int) old('customer_id') === $c->id)>{{ $c->code }} · {{ $c->name() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="{{ $label }}">{{ __('pos::gift.amount') }}
                    <input name="amount" value="{{ old('amount') }}" required inputmode="decimal" class="{{ $field }} tabular-nums">
                </label>
                <label class="{{ $label }}">{{ __('pos::gift.expires_on') }}
                    <x-ui.date name="expires_on" :value="old('expires_on')" />
                </label>
                <label class="{{ $label }}">{{ __('pos::gift.reason') }}
                    <input name="note" value="{{ old('note') }}" required maxlength="300" class="{{ $field }}">
                </label>
                <x-ui.button type="submit" tone="primary">{{ __('pos::gift.give_btn') }}</x-ui.button>
            </form>
        @endif
    </div>
</x-layouts.app>
