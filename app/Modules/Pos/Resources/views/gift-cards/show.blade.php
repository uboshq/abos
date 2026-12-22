{{--
    ⭐ একটা গিফট কার্ডের পাতা (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[GiftCardController::show()]]) — Square/Shopify-র কার্ডের পাতার মতো:
      উপরে ব্যালান্স আর অবস্থা, পাশে কার্ডের খবর; নিচে নড়াচড়ার খাতা (দেওয়া, খরচ, আবার ভরা, ফেরত, সরানো, মেয়াদের আয়);
      কাজ — আবার ভরা, আটকানো/চালু, বন্ধ, কোড বদল, অন্য কার্ডে সরানো, ছাপা, SMS/মেইলে আবার পাঠানো।
    ⓘ প্রতিটা কাজ নিজের ফর্মে, চাবি দেখে; টাকার নিয়ম [[GiftCardService]]-এ।
--}}
@php
    use App\Modules\Pos\Models\GiftCard;
    use App\Modules\Pos\Models\GiftCardMove;

    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $state = $card->stateKey();
    $isGift = $card->kind === GiftCard::GIFT;
    $field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal';
    $label = 'flex flex-col gap-1 text-sm font-medium';
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $facts = array_filter([
        __('pos::gift.kind.'.$card->kind) => __('pos::gift.origin.'.(in_array($card->origin, ['sold', 'free', 'bulk'], true) ? $card->origin : 'none')),
        __('pos::gift.page.issued') => $money($card->amount),
        __('pos::gift.col2.holder') => $card->holderName(),
        __('pos::gift.buyer') => trim(implode(' · ', array_filter([$card->buyer_name, $card->buyer_mobile, $card->buyer_email]))),
        __('pos::gift.recipient') => trim(implode(' · ', array_filter([$card->recipient_name, $card->recipient_mobile, $card->recipient_email]))),
        __('pos::gift.message') => (string) $card->message,
        __('pos::gift.delivery') => $card->delivery ? __('pos::gift.deliveries.'.$card->delivery) : '',
        __('pos::gift.page.batch') => (string) $card->batch_no,
        __('pos::gift.reason') => (string) $card->reason,
        __('pos::gift.col.expires') => $card->expires_on ? __('pos::gift.expires', ['date' => $card->expires_on->format('d-m-Y')]) : __('pos::gift.no_expiry'),
        __('pos::gift.page.made') => (string) $card->created_at?->format('d-m-Y H:i'),
        __('pos::gift.note') => (string) $card->note,
    ], fn ($v) => $v !== '');
    $moveColumns = [
        ['key' => 'when', 'label' => __('pos::gift.mcol.when'), 'render' => fn ($m) => $m->created_at?->format('d-m-Y H:i')],
        ['key' => 'kind', 'label' => __('pos::gift.mcol.kind'), 'render' => fn ($m) => __('pos::gift.move.'.(in_array($m->kind, GiftCardMove::KINDS, true) ? $m->kind : 'issue'))],
        ['key' => 'amount', 'label' => __('pos::gift.mcol.amount'), 'numeric' => true,
            'render' => fn ($m) => (in_array($m->kind, GiftCardMove::ADDS, true) ? '+' : '−').$money($m->amount)],
        ['key' => 'after', 'label' => __('pos::gift.mcol.after'), 'numeric' => true, 'render' => fn ($m) => $money($m->balance_after)],
        ['key' => 'note', 'label' => __('pos::gift.mcol.note'), 'wrap' => true, 'render' => fn ($m) => (string) $m->note],
    ];
    $canReload = $isGift && $canSell && in_array($state, ['active', 'zero'], true);
    $live = in_array($state, ['active', 'zero', 'expired', 'blocked'], true);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $card->code }}</x-slot:title>

    <x-ui.page-header :title="$card->code" :subtitle="__('pos::gift.kind.'.$card->kind)" />

    <div class="space-y-4" data-gift-card="{{ $card->code }}">
        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif
        <a href="{{ route($isGift ? 'pos.gift_cards' : 'pos.store_credit') }}" class="text-sm font-medium text-(--color-link) hover:underline">← {{ __('pos::gift.back') }}</a>
        @if ($state === 'pending')
            <p class="rounded-(--radius-card) border border-(--color-warning) bg-(--color-surface-card) p-3 text-sm" data-gift-pending>{{ __('pos::gift.page.pending_note') }}</p>
        @endif

        <section class="grid gap-4 lg:grid-cols-3">
            <div class="{{ $box }}">
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::gift.balance') }}</p>
                <p class="text-3xl font-bold tabular-nums" data-gift-balance>{{ $money($card->balance) }}</p>
                <p class="mt-2">@include('pos::partials.gift-state', ['card' => $card])</p>
                @if ($card->printable())
                <div class="mt-3 flex flex-wrap gap-2">
                    <x-ui.button :href="route('pos.gift_cards.print', $card->public_id)" icon="printer" target="_blank" rel="noopener" data-gift-print>{{ __('pos::gift.page.print') }}</x-ui.button>
                </div>
                @endif
            </div>
            <div class="{{ $box }} lg:col-span-2">
                <h2 class="mb-2 text-base font-semibold">{{ __('pos::gift.page.facts') }}</h2>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2" data-gift-facts>
                    @foreach ($facts as $k => $v)
                        <div><dt class="text-(--color-ink-muted)">{{ $k }}</dt><dd class="font-medium">{{ $v }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </section>

        <section class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)" data-gift-moves>
            <h2 class="border-b border-(--color-border) px-4 py-3 text-base font-semibold">{{ __('pos::gift.page.moves') }}</h2>
            <x-ui.table :empty="__('pos::gift.page.no_moves')" :rows="$moves" :columns="$moveColumns" :totals="['after' => $money($card->balance)]" :totals-label="__('pos::gift.page.balance_now')" :row-attributes="fn ($m) => ['data-gift-move' => $m->kind]" />
            <x-ui.list-totals :rows="$moves" />
            <x-ui.pager :rows="$moves" />
        </section>

        @if ($live && ($canSell || $canManage))
            <section class="grid gap-4 lg:grid-cols-2" data-gift-actions>
                @if ($canReload)
                    <form id="reload" method="POST" action="{{ route('pos.gift_cards.reload', $card->public_id) }}" class="{{ $box }} space-y-3" data-gift-reload>
                        @csrf
                        <h2 class="text-base font-semibold">{{ __('pos::gift.page.reload') }}</h2>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="{{ $label }}">{{ __('pos::gift.amount') }}<input name="amount" required inputmode="decimal" class="{{ $field }} tabular-nums"></label>
                            <label class="{{ $label }}">{{ __('pos::gift.paid_into') }}
                                <select name="money_account_id" required class="{{ $field }}">
                                    @foreach ($moneyAccounts as $a)
                                        <option value="{{ $a->id }}">{{ $a->code }} · {{ $a->name() }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="{{ $label }}">{{ __('pos::gift.reference') }}<input name="instrument_no" maxlength="60" value="" autocomplete="off" class="{{ $field }}"></label>
                        </div>
                        <x-ui.button type="submit" tone="primary" icon="plus">{{ __('pos::gift.page.reload_btn') }}</x-ui.button>
                    </form>
                @endif

                @if ($canSell)
                    <form method="POST" action="{{ route('pos.gift_cards.resend', $card->public_id) }}" class="{{ $box }} space-y-3" data-gift-resend>
                        @csrf
                        <h2 class="text-base font-semibold">{{ __('pos::gift.page.resend') }}</h2>
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button type="submit" name="channel" value="sms" icon="messaging">{{ __('pos::gift.page.sms') }}</x-ui.button>
                            <x-ui.button type="submit" name="channel" value="email" icon="mail">{{ __('pos::gift.page.email') }}</x-ui.button>
                        </div>
                    </form>
                @endif

                @if ($canManage)
                    @if ($state === 'blocked')
                        <form method="POST" action="{{ route('pos.gift_cards.unblock', $card->public_id) }}" class="{{ $box }} space-y-3" data-gift-unblock>
                            @csrf
                            <h2 class="text-base font-semibold">{{ __('pos::gift.state.blocked') }}</h2>
                            <x-ui.button type="submit" tone="primary">{{ __('pos::gift.page.unblock_btn') }}</x-ui.button>
                        </form>
                    @else
                        <form id="block" method="POST" action="{{ route('pos.gift_cards.block', $card->public_id) }}" class="{{ $box }} space-y-3" data-gift-block>
                            @csrf
                            <h2 class="text-base font-semibold">{{ __('pos::gift.page.block') }}</h2>
                            <label class="{{ $label }}">{{ __('pos::gift.reason') }}<input name="reason" required maxlength="300" class="{{ $field }}"></label>
                            <x-ui.button type="submit" tone="danger">{{ __('pos::gift.page.block_btn') }}</x-ui.button>
                        </form>
                    @endif

                    @if ($state === 'active')
                        <form method="POST" action="{{ route('pos.gift_cards.transfer', $card->public_id) }}" class="{{ $box }} space-y-3" data-gift-transfer>
                            @csrf
                            <h2 class="text-base font-semibold">{{ __('pos::gift.page.move') }}</h2>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="{{ $label }}">{{ __('pos::gift.page.to_code') }}<input name="to_code" required maxlength="24" placeholder="0000-0000-0000-0000" class="{{ $field }} tabular-nums"></label>
                                <label class="{{ $label }}">{{ __('pos::gift.page.move_amount') }}<input name="amount" inputmode="decimal" class="{{ $field }} tabular-nums"></label>
                            </div>
                            <x-ui.button type="submit">{{ __('pos::gift.page.move_btn') }}</x-ui.button>
                        </form>
                    @endif

                    <form method="POST" action="{{ route('pos.gift_cards.pin', $card->public_id) }}" class="{{ $box }} space-y-3" data-gift-pin>
                        @csrf
                        <h2 class="text-base font-semibold">{{ __('pos::gift.page.pin') }}</h2>
                        <x-ui.button type="submit">{{ __('pos::gift.page.pin_btn') }}</x-ui.button>
                    </form>

                    <form method="POST" action="{{ route('pos.gift_cards.close', $card->public_id) }}" class="{{ $box }} space-y-3" data-gift-close>
                        @csrf
                        <h2 class="text-base font-semibold">{{ __('pos::gift.page.close') }}</h2>
                        <p class="text-sm text-(--color-ink-muted)">{{ __('pos::gift.page.close_note') }}</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="{{ $label }}">{{ __('pos::gift.reason') }}<input name="reason" required maxlength="300" class="{{ $field }}"></label>
                            @if ($isGift && bccomp((string) $card->balance, '0', 4) > 0)
                                <label class="{{ $label }}">{{ __('pos::gift.page.refund_into') }}
                                    <select name="money_account_id" required class="{{ $field }}">
                                        @foreach ($moneyAccounts as $a)
                                            <option value="{{ $a->id }}">{{ $a->code }} · {{ $a->name() }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="{{ $label }}">{{ __('pos::gift.reference') }}<input name="instrument_no" maxlength="60" value="" autocomplete="off" class="{{ $field }}"></label>
                            @endif
                        </div>
                        <x-ui.button type="submit" tone="danger">{{ __('pos::gift.page.close_btn') }}</x-ui.button>
                    </form>
                @endif
            </section>
        @endif
    </div>
</x-layouts.app>
