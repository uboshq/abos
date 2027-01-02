{{--
    ⭐ এক ভাড়ার চুক্তির ইজারা (IFRS 16) — আগে অঙ্ক দেখা, তারপর ধরা; চালু হলে এখনকার অঙ্ক, মাসের ছক, আর তিন কাজ:
    নতুন করে মাপা, শেষ করা, জাবেদায় যাওয়া (২ জানুয়ারি ২০২৭; [[LeaseController]], [[LeaseService]])।
--}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format($v);
    $box = 'mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $running = $lease?->isActive() ?? false;
    $monthClass = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) px-2';
    $rows = $plan !== null ? collect($plan['months']) : ($lease?->months ?? collect());
    $payOptions = ['start' => __('finance::lease.pays.start'), 'end' => __('finance::lease.pays.end')];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('finance::lease.title') }} — {{ $contract->counterparty }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('finance::lease.title').' — '.$contract->counterparty" :subtitle="trim($contract->document_no.' · '.$contract->subject, ' ·')" />
    </x-slot:header>

    <x-ui.saved />
    <x-ui.errors />

    <p class="mb-4 text-sm"><a href="{{ route('finance.rental.show', $contract) }}" class="text-(--color-brand-500) underline-offset-2 hover:underline">{{ __('finance::lease.to_contract') }}</a></p>

    @unless ($on)
        <p data-lease-off class="mb-4 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ __('finance::lease.off_note') }}</p>
    @endunless

    @if ($lease !== null)
        <section data-lease-facts class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                [__('finance::lease.liability_now'), $money($lease->liabilityNow())],
                [__('finance::lease.within_year'), $money($lease->dueWithinAYear())],
                [__('finance::lease.asset_now'), $money($lease->assetNow())],
                [$running ? __('finance::field.rental_ends_on') : __('finance::lease.ended_on'), \App\Core\Support\DateFormat::format($lease->ended_on ?? $lease->ends_on)],
            ] as [$label, $value])
                <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3">
                    <span class="block text-2xs text-(--color-ink-muted)">{{ $label }}</span>
                    <span class="num text-lg font-semibold">{{ $value }}</span>
                </div>
            @endforeach
        </section>
        <p class="mb-4 text-sm text-(--color-ink-muted)">
            {{ __('finance::lease.terms_line', ['rate' => rtrim(rtrim((string) $lease->annual_rate, '0'), '.'), 'pays' => $payOptions[$lease->pays_at] ?? '', 'from' => $lease->starts_on->translatedFormat('F Y')]) }}
            @if ($lease->voucher)
                <a href="{{ route('accounts.voucher.show', $lease->voucher) }}" class="text-(--color-brand-500) underline-offset-2 hover:underline">{{ $lease->voucher->document_no }}</a>
            @endif
        </p>
    @endif

    @if ($on && ! $running && $contract->isActive())
        @can('finance.rental.close')
            <section data-boxed class="{{ $box }}">
                <h2 class="mb-1 font-semibold">{{ __('finance::lease.start_title') }}</h2>
                <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('finance::lease.start_note') }}</p>
                @if (bccomp((string) $contract->increase_percent, '0', 4) > 0)
                    <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('finance::lease.increase_note', ['percent' => rtrim(rtrim((string) $contract->increase_percent, '0'), '.')]) }}</p>
                @endif
                <form method="GET" data-lease-look class="grid items-start gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label class="grid gap-1">
                        <span class="text-2xs text-(--color-ink-muted)">{{ __('finance::lease.from') }}</span>
                        <x-ui.month name="lease_from" required :value="$ask['lease_from'] ?? now()->format('Y-m')" :max="now()->format('Y-m')" class="{{ $monthClass }}" />
                    </label>
                    <x-ui.field name="annual_rate" type="number" step="0.0001" min="0" max="100" required :label="__('finance::lease.rate')" :hint="__('finance::lease.rate_hint')" :value="$ask['annual_rate'] ?? ''" />
                    <x-ui.select name="pays_at" :label="__('finance::lease.pays_at')" :options="$payOptions" :selected="$ask['pays_at'] ?? 'start'" />
                    <div class="self-end"><x-ui.button type="submit" tone="secondary">{{ __('finance::lease.look') }}</x-ui.button></div>
                </form>

                @if ($plan !== null)
                    <form method="POST" action="{{ route('finance.lease.recognise', $contract) }}" data-lease-start class="mt-4 flex flex-wrap items-center gap-3 border-t border-(--color-border) pt-4">
                        @csrf
                        <input type="hidden" name="lease_from" value="{{ $ask['lease_from'] }}">
                        <input type="hidden" name="annual_rate" value="{{ $ask['annual_rate'] }}">
                        <input type="hidden" name="pays_at" value="{{ $ask['pays_at'] ?? 'start' }}">
                        <p class="text-sm">{{ __('finance::lease.plan_line', ['amount' => $money($plan['liability']), 'count' => count($plan['months'])]) }}</p>
                        <x-ui.button type="submit">{{ __('finance::lease.start') }}</x-ui.button>
                    </form>
                @endif
            </section>
        @endcan
    @endif

    @if ($running)
        <div class="mb-4 grid gap-4 lg:grid-cols-3">
            @can('finance.rental.create')
                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="mb-1 font-semibold">{{ __('finance::lease.run') }}</h2>
                    <p class="mb-3 text-2xs text-(--color-ink-muted)">{{ __('finance::lease.run_note') }}</p>
                    <form method="POST" action="{{ route('finance.lease.run') }}" class="grid gap-3">
                        @csrf
                        <x-ui.month name="month" required :value="now()->subMonthNoOverflow()->format('Y-m')" :max="now()->subMonthNoOverflow()->format('Y-m')" :aria-label="__('finance::lease.run_month')" class="{{ $monthClass }}" />
                        <x-ui.button type="submit">{{ __('finance::lease.run') }}</x-ui.button>
                    </form>
                </section>
            @endcan
            @can('finance.rental.close')
                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="mb-1 font-semibold">{{ __('finance::lease.remeasure') }}</h2>
                    <p class="mb-3 text-2xs text-(--color-ink-muted)">{{ __('finance::lease.remeasure_note') }}</p>
                    <form method="POST" action="{{ route('finance.lease.remeasure', $contract) }}" data-lease-remeasure class="grid gap-3">
                        @csrf
                        <x-ui.month name="from" required :value="($next?->for_month ?? now())->format('Y-m')" :aria-label="__('finance::lease.from')" class="{{ $monthClass }}" />
                        <x-ui.field name="annual_rate" type="number" step="0.0001" min="0" max="100" required :label="__('finance::lease.rate')" :value="old('annual_rate', rtrim(rtrim((string) $lease->annual_rate, '0'), '.'))" />
                        <x-ui.button type="submit" tone="secondary">{{ __('finance::lease.remeasure') }}</x-ui.button>
                    </form>
                </section>
                <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="mb-1 font-semibold">{{ __('finance::lease.end') }}</h2>
                    <p class="mb-3 text-2xs text-(--color-ink-muted)">{{ __('finance::lease.end_note') }}</p>
                    <form method="POST" action="{{ route('finance.lease.end', $contract) }}" data-lease-end class="grid gap-3">
                        @csrf
                        <x-ui.date name="ended_on" :value="old('ended_on', now()->toDateString())" :aria-label="__('finance::lease.ended_on')" required />
                        <x-ui.button type="submit" tone="secondary">{{ __('finance::lease.end') }}</x-ui.button>
                    </form>
                </section>
            @endcan
        </div>
    @endif

    @if ($rows->isNotEmpty())
        <section data-boxed data-lease-months class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <h2 class="p-4 pb-2 font-semibold">{{ $plan !== null ? __('finance::lease.months_planned') : __('finance::lease.months') }}</h2>
            <div class="overflow-x-auto">
                <table class="ui-list w-full text-sm">
                    <thead>
                        <tr class="text-2xs text-(--color-ink-muted)">
                            <th class="text-start">{{ __('finance::lease.month') }}</th>
                            @foreach (['opening', 'rent', 'interest', 'closing', 'depreciation'] as $column)
                                <th class="text-end">{{ __('finance::lease.column.'.$column) }}</th>
                            @endforeach
                            <th class="text-start">{{ __('finance::field.rental_voucher') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="border-t border-(--color-border)">
                                <td>{{ \Illuminate\Support\Carbon::parse($row['for_month'])->translatedFormat('F Y') }}</td>
                                @foreach (['opening', 'rent', 'interest', 'closing', 'depreciation'] as $column)
                                    <td class="num text-end">{{ $money($row[$column]) }}</td>
                                @endforeach
                                <td>
                                    @if ($plan === null && $row->isBooked())
                                        <a href="{{ route('accounts.voucher.show', $row->voucher) }}" class="text-(--color-brand-500) underline-offset-2 hover:underline">{{ $row->voucher->document_no }}</a>
                                    @else
                                        <span class="text-(--color-ink-muted)">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="border-t border-(--color-border) font-semibold">
                            <td>{{ __('core.print.total') }}</td>
                            <td></td>
                            @foreach (['rent', 'interest', null, 'depreciation'] as $column)
                                <td class="num text-end">{{ $column === null ? '' : $money($rows->reduce(fn ($sum, $r) => bcadd($sum, (string) $r[$column], 2), '0')) }}</td>
                            @endforeach
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    @endif
</x-layouts.app>
