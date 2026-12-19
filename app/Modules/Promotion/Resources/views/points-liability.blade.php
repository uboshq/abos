{{--
    ⭐ পয়েন্টের দায় — IFRS 15 (রিওয়ার্ড পয়েন্ট P2, CO/মালিক ২০ ডিসেম্বর ২০২৬; [[PromotionPointsLiabilityController]]):
      খোলা পয়েন্ট × মূল্য × আশা করা খরচের হার = যতটা দায় থাকা উচিত; খাতার ২১৬৩-এর সাথে ফারাক, আর মেলানোর বোতাম।
--}}
@php
    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $pts = fn ($v) => \App\Core\Support\Money::format((string) $v, 0);
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)';
    $moves = ['earned', 'redeemed', 'expired', 'reversed'];
    $net = bcsub(bcsub(bcadd((string) $figures['earned'], (string) $figures['reversed'], 4), (string) $figures['redeemed'], 4), (string) $figures['expired'], 4);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('promotion::points.liability.title') }}</x-slot:title>

    <x-ui.page-header :title="__('promotion::points.liability.title')" :subtitle="__('promotion::points.liability.lead')" />

    <div class="space-y-4" data-points-liability>
        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status" data-points-liability-status>{{ session('status') }}</p>
        @endif
        @unless ($figures['on'])
            <p data-points-liability-off class="rounded-(--radius-card) border border-(--color-border) bg-(--color-badge-info-bg) p-3 text-sm text-(--color-badge-info-ink)">{{ __('promotion::points.liability.off') }}</p>
        @endunless

        <section class="grid gap-4 md:grid-cols-3">
            <div class="{{ $box }} p-4" data-points-liability-open>
                <p class="text-sm text-(--color-ink-muted)">{{ __('promotion::points.liability.open_points') }}</p>
                <p class="text-2xl font-bold tabular-nums">{{ $pts($figures['open_points']) }}</p>
                <p class="mt-2 text-sm">{{ __('promotion::points.liability.point_value') }}: <b class="tabular-nums">{{ $money($figures['point_value']) }}</b></p>
                <p class="text-sm">{{ __('promotion::points.liability.redemption_rate') }}: <b class="tabular-nums">{{ $figures['redemption_rate'] }}%</b></p>
            </div>
            <div class="{{ $box }} p-4" data-points-liability-target>
                <p class="text-sm text-(--color-ink-muted)">{{ __('promotion::points.liability.target') }}</p>
                <p class="text-2xl font-bold tabular-nums">{{ $money($figures['target']) }}</p>
                <p class="mt-2 text-sm">{{ __('promotion::points.liability.book') }}: <b class="tabular-nums">{{ $money($figures['book']) }}</b></p>
                <p class="text-sm {{ bccomp((string) $figures['difference'], '0', 2) === 0 ? 'text-(--color-success)' : 'text-(--color-danger) font-semibold' }}" data-points-liability-difference>{{ __('promotion::points.liability.difference') }}: {{ $money($figures['difference']) }}</p>
            </div>
            <div class="{{ $box }} p-4">
                @if ($figures['on'] && $canPost)
                    <form method="POST" action="{{ route('promotion.points.liability.true_up') }}" data-points-liability-run>
                        @csrf
                        <x-ui.button type="submit" tone="primary">{{ __('promotion::points.liability.true_up') }}</x-ui.button>
                    </form>
                @endif
                <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('promotion::points.hint.defer') }}</p>
            </div>
        </section>

        <section class="{{ $box }} overflow-hidden" data-points-liability-moves>
            <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-(--color-border) px-4 py-3">
                <h2 class="me-auto text-base font-semibold">{{ __('promotion::points.liability.moves') }}</h2>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('promotion::points.liability.from') }}<x-ui.date name="from" :value="$from" /></label>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('promotion::points.liability.to') }}<x-ui.date name="to" :value="$to" /></label>
                <x-ui.button type="submit">{{ __('promotion::points.liability.show') }}</x-ui.button>
            </form>
            <x-ui.table :rows="array_map(fn ($k) => ['k' => $k, 'v' => $figures[$k]], $moves)"
                :totals="['v' => $pts($net)]" :totals-label="__('promotion::points.liability.net')" :columns="[
                ['key' => 'k', 'label' => __('promotion::points.liability.kind'), 'render' => fn ($r) => __('promotion::points.liability.'.$r['k'])],
                ['key' => 'v', 'label' => __('promotion::points.liability.points'), 'numeric' => true, 'render' => fn ($r) => $pts($r['v'])],
            ]" />
        </section>
    </div>
</x-layouts.app>
