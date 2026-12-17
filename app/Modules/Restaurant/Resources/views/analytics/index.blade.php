{{-- ⭐ রেস্টুরেন্ট বিশ্লেষণ ([[AnalyticsController]]) — রান্নাঘরের টিকিট থেকে; দণ্ডগুলো <progress>, তাই ইনলাইন স্টাইল লাগে না (CSP) --}}
@php
    $dayMax = max(1, ...array_values($byDay));
    $hourMax = max(1, ...$byHour);
    $min = fn ($v) => $v === null ? '—' : __('restaurant::screen.an_minutes', ['n' => $v]);
    $tiles = [
        [__('restaurant::screen.an_tickets'), (string) $count],
        [__('restaurant::screen.an_served'), (string) $served],
        [__('restaurant::screen.an_cook_avg'), $min($cookAvg)],
        [__('restaurant::screen.an_cook_p90'), $min($cookP90)],
        [__('restaurant::screen.an_pass_avg'), $min($passAvg)],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('restaurant::menu.analytics') }}</x-slot:title>
    <x-ui.page-header :title="__('restaurant::menu.analytics')">
        <x-slot:actions>
            <nav class="flex gap-1" aria-label="{{ __('restaurant::menu.analytics') }}">
                @foreach ([7, 30, 90] as $n)
                    <x-ui.button :tone="$n === $days ? 'primary' : 'secondary'" :href="route('restaurant.analytics.index', ['days' => $n])">{{ __('restaurant::screen.an_days', ['n' => $n]) }}</x-ui.button>
                @endforeach
            </nav>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($count === 0)
        <x-ui.empty-state :message="__('restaurant::screen.an_none')" />
    @else
        <div class="mb-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach ($tiles as [$label, $value])
                <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <div class="text-xs text-(--color-text-muted)">{{ $label }}</div>
                    <div class="mt-1 text-2xl font-semibold tabular-nums">{{ $value }}</div>
                </div>
            @endforeach
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('restaurant::screen.an_top') }}</h2>
                <ol class="space-y-2 text-sm">
                    @foreach ($top as $row)
                        <li class="flex justify-between gap-3"><span>{{ $loop->iteration }}. {{ $row['name'] }}</span><span class="tabular-nums">{{ rtrim(rtrim(number_format($row['qty'], 2, '.', ''), '0'), '.') }}</span></li>
                    @endforeach
                </ol>
            </section>

            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('restaurant::screen.an_by_hour') }}</h2>
                <ul class="space-y-1 text-xs">
                    @foreach ($byHour as $h => $n)
                        @continue($n === 0)
                        <li class="grid grid-cols-[3rem_1fr_2.5rem] items-center gap-2">
                            <span class="tabular-nums">{{ str_pad((string) $h, 2, '0', STR_PAD_LEFT) }}:00</span>
                            <progress class="h-2 w-full" value="{{ $n }}" max="{{ $hourMax }}">{{ $n }}</progress>
                            <span class="text-end tabular-nums">{{ $n }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 font-semibold">{{ __('restaurant::screen.an_by_day') }}</h2>
                <ul class="max-h-96 space-y-1 overflow-y-auto text-xs">
                    @foreach (array_reverse($byDay, true) as $d => $n)
                        <li class="grid grid-cols-[4rem_1fr_2.5rem] items-center gap-2">
                            <span class="tabular-nums">{{ \Carbon\CarbonImmutable::parse($d)->format('d/m') }}</span>
                            <progress class="h-2 w-full" value="{{ $n }}" max="{{ $dayMax }}">{{ $n }}</progress>
                            <span class="text-end tabular-nums">{{ $n }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    @endif
</x-layouts.app>
