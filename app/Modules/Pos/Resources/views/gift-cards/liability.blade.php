{{--
    ⭐ গিফট কার্ডের দায়ের হিসাব (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[GiftCardController::liability()]]) — IFRS 15 B44–B47:
      কার্ডের টাকা দায় (2151), খরচে আয়; মেয়াদ পেরোনো না-খরচ টাকা (breakage) আয়ে (4300)।
    ⓘ ধরন আর বয়স ধরে খোলা দায়, সময়ের ভেতরের নড়াচড়া, খাতার 2151-এর সাথে মিল, আর মেয়াদ পেরোনো বাকি আয়ে নেওয়ার বোতাম।
--}}
@php
    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)';
    $diff = bcsub($book, $cardsTotal, 4);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::gift.liab.title') }}</x-slot:title>

    <x-ui.page-header :title="__('pos::gift.liab.title')" :subtitle="__('pos::gift.liab.lead')" />

    <div class="space-y-4" data-gift-liability-report>
        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif
        <a href="{{ route('pos.gift_cards') }}" class="text-sm font-medium text-(--color-link) hover:underline">← {{ __('pos::gift.back') }}</a>

        <section class="grid gap-4 md:grid-cols-3">
            <div class="{{ $box }} p-4" data-liab-book>
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::gift.liab.cards_total') }}</p>
                <p class="text-2xl font-bold tabular-nums">{{ $money($cardsTotal) }}</p>
                <p class="mt-2 text-sm">{{ __('pos::gift.liab.book') }}: <b class="tabular-nums">{{ $money($book) }}</b></p>
                <p class="text-sm {{ bccomp($diff, '0', 2) === 0 ? 'text-(--color-success)' : 'text-(--color-danger) font-semibold' }}">{{ __('pos::gift.liab.diff') }}: {{ $money($diff) }}</p>
            </div>
            <div class="{{ $box }} p-4" data-liab-expired>
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::gift.liab.expired') }}</p>
                <p class="text-2xl font-bold tabular-nums">{{ $money($expiredBalance) }}</p>
                <p class="text-sm">{{ __('pos::gift.liab.cards') }}: {{ $expiredCount }}</p>
                @if ($canManage && $expiredCount > 0)
                    <form method="POST" action="{{ route('pos.gift_cards.breakage') }}" class="mt-3" data-liab-run>
                        @csrf
                        <x-ui.button type="submit" tone="primary" data-confirm="{{ __('pos::gift.liab.run_confirm') }}">{{ __('pos::gift.liab.run') }}</x-ui.button>
                    </form>
                @endif
                <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('pos::gift.liab.credit_note') }}</p>
            </div>
            <div class="{{ $box }} p-4">
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::gift.liab.rate') }}</p>
                <p class="text-2xl font-bold tabular-nums">{{ $breakageRate }}%</p>
            </div>
        </section>

        <section class="grid gap-4 lg:grid-cols-2">
            <div class="{{ $box }} overflow-hidden" data-liab-kind>
                <h2 class="border-b border-(--color-border) px-4 py-3 text-base font-semibold">{{ __('pos::gift.liab.by_kind') }}</h2>
                <x-ui.table :rows="array_map(fn ($k) => ['k' => $k] + $byKind[$k], array_keys($byKind))"
                    :totals="['count' => (string) array_sum(array_column($byKind, 'count')), 'balance' => $money(array_reduce(array_column($byKind, 'balance'), fn ($c, $v) => bcadd($c, (string) $v, 4), '0'))]" :totals-label="__('pos::gift.liab.total')" :columns="[
                    ['key' => 'k', 'label' => '', 'render' => fn ($r) => __('pos::gift.kind.'.$r['k'])],
                    ['key' => 'count', 'label' => __('pos::gift.liab.cards'), 'numeric' => true, 'render' => fn ($r) => $r['count']],
                    ['key' => 'balance', 'label' => __('pos::gift.liab.balance'), 'numeric' => true, 'render' => fn ($r) => $money($r['balance'])],
                ]" />
            </div>
            <div class="{{ $box }} overflow-hidden" data-liab-age>
                <h2 class="border-b border-(--color-border) px-4 py-3 text-base font-semibold">{{ __('pos::gift.liab.age') }}</h2>
                <x-ui.table :rows="$ageRows"
                    :totals="['count' => (string) array_sum(array_column($ageRows, 'count')), 'balance' => $money(array_reduce(array_column($ageRows, 'balance'), fn ($c, $v) => bcadd($c, (string) $v, 4), '0'))]" :totals-label="__('pos::gift.liab.total')" :columns="[
                    ['key' => 'key', 'label' => '', 'render' => fn ($r) => __('pos::gift.liab.ages.'.$r['key'])],
                    ['key' => 'count', 'label' => __('pos::gift.liab.cards'), 'numeric' => true, 'render' => fn ($r) => $r['count']],
                    ['key' => 'balance', 'label' => __('pos::gift.liab.balance'), 'numeric' => true, 'render' => fn ($r) => $money($r['balance'])],
                ]" />
            </div>
        </section>

        <section class="{{ $box }} overflow-hidden" data-liab-flow>
            <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-(--color-border) px-4 py-3">
                <h2 class="me-auto text-base font-semibold">{{ __('pos::gift.liab.flow') }}</h2>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.liab.from') }}<x-ui.date name="from" :value="$from" /></label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.liab.to') }}<x-ui.date name="to" :value="$to" /></label>
                <x-ui.button type="submit">{{ __('pos::gift.liab.show') }}</x-ui.button>
            </form>
            <x-ui.table :rows="array_map(fn ($k) => ['k' => $k, 'v' => $flow[$k]], array_keys($flow))"
                :totals="['v' => $money(bcsub(bcsub(bcsub((string) $flow['issued'], (string) $flow['spent'], 4), (string) $flow['refunded'], 4), (string) $flow['breakage'], 4))]" :totals-label="__('pos::gift.liab.net')" :columns="[
                ['key' => 'k', 'label' => '', 'render' => fn ($r) => __('pos::gift.liab.'.$r['k'])],
                ['key' => 'v', 'label' => __('pos::gift.mcol.amount'), 'numeric' => true, 'render' => fn ($r) => $money($r['v'])],
            ]" />
        </section>
    </div>
</x-layouts.app>
