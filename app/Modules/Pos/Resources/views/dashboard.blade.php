{{--
    ⭐ রিটেইল ড্যাশবোর্ড — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২ "ওকে, শুরু করো কাজ", পর্দা ১)।
    "ফুল এইচডি স্ক্রিনটার মধ্যে গ্রাফ থাকবে শুধু … উপর দিয়ে … আজ রবিবার মিরপুর শাখা, এটা থাকবে না … ড্যাশবোর্ডের পাশে আজ এই সপ্তাহে এই মাস"।
    তাই: শিরোনাম আর সময়ের ট্যাব এক লাইনে (উপশিরোনাম নেই), তারপর ১২টা চার্ট (মডিউল-ড্যাশবোর্ডের একই বোর্ড, [[dashboard.viz-board]]),
    স্ক্রল করলে সংখ্যার ঘর। ⓘ ট্যাব সাধারণ লিংক (`?period=`), ক্যাশিয়ার সাধারণ ফর্ম (GET) — JS লাগে না, বুকমার্ক হয়।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::dashboard.title') }}</x-slot:title>

    <div data-retail-dashboard class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 data-page-title class="text-xl font-semibold">{{ __('pos::dashboard.title') }}</h1>

            <nav data-retail-periods aria-label="{{ __('pos::dashboard.periods') }}"
                 class="flex gap-0.5 rounded-(--radius-control) border border-(--color-border) bg-(--color-surface-card) p-0.5 text-sm">
                @foreach (\App\Modules\Pos\Dashboard\RetailDashboard::PERIODS as $p)
                    <a href="{{ route('pos.dashboard', array_filter(['period' => $p, 'cashier' => $cashier])) }}" data-period="{{ $p }}"
                       @if ($p === $period) aria-current="page" @endif
                       @class(['rounded-(--radius-control) px-3 py-1 font-medium whitespace-nowrap',
                           'bg-(--color-brand-600) text-white' => $p === $period,
                           'text-(--color-ink-muted) hover:text-(--color-ink)' => $p !== $period])>{{ __('pos::dashboard.period_'.$p) }}</a>
                @endforeach
            </nav>

            @if ($cashiers->isNotEmpty())
                <form method="GET" action="{{ route('pos.dashboard') }}" data-retail-cashier class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="period" value="{{ $period }}">
                    <label for="retail-cashier" class="text-(--color-ink-muted)">{{ __('pos::dashboard.by_cashier_pick') }}</label>
                    <select id="retail-cashier" name="cashier"
                            class="rounded-(--radius-control) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
                        <option value="">{{ __('pos::dashboard.all_cashiers') }}</option>
                        @foreach ($cashiers as $id => $name)
                            <option value="{{ $id }}" @selected($cashier === $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                    <x-ui.button type="submit" data-retail-cashier-apply>{{ __('pos::dashboard.show') }}</x-ui.button>
                </form>
            @endif
        </div>

        @if ($cards === [])
            <p data-retail-empty class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6 text-(--color-ink-muted)">
                {{ __('pos::dashboard.no_key') }}</p>
        @else
            @include('dashboard.viz-board', ['vizCards' => $cards])
        @endif

        @if ($stats !== [])
            <div data-stat-grid data-retail-kpis class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                @foreach ($stats as $stat)
                    <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4 py-3">
                        <div class="text-xs text-(--color-ink-muted)">{{ $stat->label }}</div>
                        <div @class(['mt-1 text-xl font-semibold tabular-nums',
                            'text-(--color-badge-success-ink)' => $stat->tone === \App\Core\Engines\Dashboard\Stat::GOOD,
                            'text-(--color-badge-warning-ink)' => $stat->tone === \App\Core\Engines\Dashboard\Stat::WARN,
                            'text-(--color-badge-danger-ink)' => $stat->tone === \App\Core\Engines\Dashboard\Stat::BAD])>{{ $stat->value ?? '—' }}</div>
                        <div class="mt-1 text-2xs text-(--color-ink-muted)">{{ $stat->hint }}</div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts.app>
