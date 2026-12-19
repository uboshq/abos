{{--
    ⭐ গিফট কার্ড / স্টোর ক্রেডিট — একই পাতা, দুই ধরন (মালিক, ১৮ ডিসেম্বর ২০২৬; [[GiftCardController]])।
    ⭐ ২০ ডিসেম্বর ২০২৬ (CO/মালিক: Shopify POS / Square / Lightspeed / Toast-এর মান): ঘরের ছাঁচে — অবস্থার ছাঁকনি (চালু / শূন্য /
    মেয়াদ শেষ / আটকানো / বন্ধ / সইয়ের অপেক্ষা), খোঁজা (নম্বর, নাম, মোবাইল, ব্যাচ), x-ui.table, প্রতি সারিতে ⋮, "+ নতুন গিফট কার্ড",
    আর দায়ের হিসাবের পথ। বেচার ফর্ম এখন নতুন কার্ডের পাতায় ([[gift-cards.create]])।
    ⓘ `?code=` আগের মতোই — ঠিক নম্বরে কার্ড পেলে উপরে তার খবর আর পাতার পথ।
--}}
@php
    use App\Modules\Pos\Models\GiftCard;
    use Illuminate\Support\HtmlString;

    $isGift = $kind === GiftCard::GIFT;
    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $title = __($isGift ? 'pos::menu.gift_cards' : 'pos::menu.store_credit');
    $columns = [
        ['key' => 'code', 'label' => __('pos::gift.col.code'), 'render' => fn ($c) => new HtmlString('<a href="'.e(route('pos.gift_cards.show', $c->public_id)).'" class="font-medium tabular-nums text-(--color-link) hover:underline">'.e($c->code).'</a>')],
        ['key' => 'state', 'label' => __('pos::gift.col2.state'), 'render' => fn ($c) => view('pos::partials.gift-state', ['card' => $c])],
        ['key' => 'holder', 'label' => __('pos::gift.col2.holder'), 'render' => fn ($c) => $c->holderName()],
        ['key' => 'origin', 'label' => __('pos::gift.col2.origin'), 'render' => fn ($c) => __('pos::gift.origin.'.(in_array($c->origin, ['sold', 'free', 'bulk'], true) ? $c->origin : 'none'))],
        ['key' => 'when', 'label' => __('pos::gift.col.when'), 'render' => fn ($c) => $c->created_at?->format('d-m-Y H:i')],
        ['key' => 'amount', 'label' => __('pos::gift.col.amount'), 'numeric' => true, 'render' => fn ($c) => $money($c->amount)],
        ['key' => 'balance', 'label' => __('pos::gift.col.balance'), 'numeric' => true, 'total' => 'money', 'render' => fn ($c) => $money($c->balance)],
        ['key' => 'expires', 'label' => __('pos::gift.col.expires'), 'render' => fn ($c) => $c->expires_on?->format('d-m-Y') ?? '—'],
    ];
    $newUrl = $isGift ? ($canSell ? route('pos.gift_cards.create') : null) : ($canCredit ? route('pos.store_credit.create') : null);
    $bulkCards = session('bulk_cards');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-ui.page-header :title="$title" :subtitle="__($isGift ? 'pos::gift.lead_gift' : 'pos::gift.lead_credit')" />

    <div class="space-y-4" data-gift-cards="{{ $kind }}">
        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        @if (is_array($bulkCards) && $bulkCards !== [])
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-gift-bulk-list>
                <div class="mb-2 flex items-center justify-between gap-3">
                    <h2 class="text-base font-semibold">{{ __('pos::gift.bulk_list') }}</h2>
                    <x-ui.button type="button" icon="printer" data-action="print">{{ __('pos::gift.print_list') }}</x-ui.button>
                </div>
                <x-ui.table :rows="$bulkCards" :totals="['pin' => __('pos::gift.bulk_total', ['count' => count($bulkCards)])]" :columns="[
                    ['key' => 'code', 'label' => __('pos::gift.col.code'), 'render' => fn ($r) => $r['code']],
                    ['key' => 'pin', 'label' => __('pos::gift.pin'), 'render' => fn ($r) => $r['pin']],
                ]" />
            </section>
        @endif

        @if ($searched)
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-gift-found>
                @if ($found)
                    <p class="text-lg font-semibold tabular-nums">{{ $found->code }} · {{ __('pos::gift.kind.'.$found->kind) }} @include('pos::partials.gift-state', ['card' => $found])</p>
                    <p class="text-sm">{{ __('pos::gift.balance') }}: <b class="tabular-nums">{{ $money($found->balance) }}</b> / {{ $money($found->amount) }}
                        · {{ $found->holderName() }}
                        · {{ $found->expires_on ? __('pos::gift.expires', ['date' => $found->expires_on->format('d-m-Y')]) : __('pos::gift.no_expiry') }}
                    </p>
                    <a href="{{ route('pos.gift_cards.show', $found->public_id) }}" class="mt-2 inline-block text-sm font-medium text-(--color-link) hover:underline">{{ __('pos::gift.found_open') }}</a>
                @else
                    <p class="text-sm text-(--color-danger)">{{ __('pos::gift.not_found') }}</p>
                @endif
            </section>
        @endif

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('pos::gift.noun')">
            <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <form id="list-form" method="GET" class="contents">
                    <x-ui.toolbar :title="$title" :count="(string) $cards->total()" :columns="$columns" :search-placeholder="__('pos::gift.search')" :facets="$filters"
                        :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest', 'amount_high', 'amount_low', 'due_soon'])">
                        <x-slot:actions>
                            <span class="text-sm text-(--color-ink-muted)" data-gift-liability>{{ __('pos::gift.liability') }}: <b class="tabular-nums text-(--color-ink)">{{ $money($liability) }}</b></span>
                            @if ($isGift)
                                <x-ui.button :href="route('pos.gift_cards.liability')" icon="reports" data-gift-report>{{ __('pos::gift.report') }}</x-ui.button>
                            @endif
                            @if ($newUrl !== null)
                                <x-ui.button :href="$newUrl" tone="primary" icon="plus" data-gift-new>{{ __($isGift ? 'pos::gift.new' : 'pos::gift.new_credit') }}</x-ui.button>
                            @endif
                        </x-slot:actions>
                    </x-ui.toolbar>
                </form>
                <x-ui.table :empty="__('pos::gift.empty')" :rows="$cards" :columns="$columns" :compact="\App\Core\Support\Ui::compact()" :grand="$grand ?? []"
                    :view-url="fn ($c) => route('pos.gift_cards.show', $c->public_id)"
                    :row-attributes="fn ($c) => ['data-gift-row' => $c->code]"
                    :row-menu="fn ($c) => view('pos::partials.gift-menu', ['card' => $c])" />
                <x-ui.list-totals :rows="$cards" :grand="$grand ?? []" :columns="$columns" />
                <x-ui.pager :rows="$cards" />
            </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
