{{-- ⭐ D6ঙ (28 Dec 2026) — দোকানের রিপোর্ট আর লাইভ ভিউ ([[ReportController::index()]]); টাকা বিক্রয় আদেশের মোট থেকে --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::report.title') }}</x-slot:title>

    <x-ui.page-header :title="__('commerce::report.title')" />

    <div class="max-w-screen-2xl space-y-4">
        <form method="GET" action="{{ route('commerce.report.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.select name="period" :label="__('commerce::report.period')" :selected="$period"
                         :options="collect(\App\Modules\Commerce\Http\Controllers\ReportController::PERIODS)->mapWithKeys(fn ($p) => [$p => __('commerce::report.periods.'.$p)])->all()" />
            <x-ui.field name="from" type="date" :label="__('commerce::report.from')" :value="$from->toDateString()" />
            <x-ui.field name="to" type="date" :label="__('commerce::report.to')" :value="$to->toDateString()" />
            <x-ui.select name="shop" :label="__('commerce::report.shop')" :placeholder="__('commerce::report.all_shops')" :selected="$shopId" :options="$shops" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::report.show') }}</x-ui.button>
        </form>

        {{-- লাইভ: এখন কতজন, আজকের অর্ডার --}}
        <section data-boxed aria-labelledby="live-h" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="live-h" class="text-base font-semibold">{{ __('commerce::report.live') }}</h2>
                <a href="{{ request()->fullUrl() }}" class="text-sm underline">{{ __('commerce::report.refresh') }}</a>
            </div>
            <dl class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <dt class="text-sm text-(--color-ink-muted)">{{ __('commerce::report.live_now') }}</dt>
                    <dd class="text-2xl font-semibold tabular-nums">{{ $live['now'] }}</dd>
                    <dd class="text-xs text-(--color-ink-muted)">{{ __('commerce::report.live_hint', ['m' => \App\Modules\Commerce\Services\ShopReports::LIVE_MINUTES]) }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-(--color-ink-muted)">{{ __('commerce::report.today_orders') }}</dt>
                    <dd class="text-2xl font-semibold tabular-nums">{{ $live['today_orders'] }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-(--color-ink-muted)">{{ __('commerce::report.today_gross') }}</dt>
                    <dd class="text-2xl font-semibold tabular-nums">{{ \App\Core\Support\Money::format($live['today_gross'], 2) }}</dd>
                </div>
            </dl>
            @if ($live['latest'] === [])
                <p class="mt-3 text-sm text-(--color-ink-muted)">{{ __('commerce::report.none_today') }}</p>
            @else
                <table class="ui-grid mt-3">
                    <caption class="sr-only">{{ __('commerce::report.latest') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::report.time') }}</th>
                            <th scope="col">{{ __('commerce::report.doc') }}</th>
                            <th scope="col">{{ __('commerce::report.shop') }}</th>
                            <th scope="col">{{ __('commerce::report.source') }}</th>
                            <th scope="col">{{ __('commerce::report.pay') }}</th>
                            <th scope="col" class="text-right">{{ __('commerce::report.value') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($live['latest'] as $o)
                            <tr>
                                <td class="tabular-nums">{{ \Illuminate\Support\Carbon::parse($o->created_at)->format('H:i') }}</td>
                                <td><a href="{{ route('commerce.order.show', $o->id) }}" class="underline">{{ $o->document_no }}</a></td>
                                <td>{{ $o->shop }}</td>
                                <td>{{ __('commerce::report.source_name.'.($o->source ?? $o->channel)) }}</td>
                                <td>{{ __('commerce::report.pay_name.'.$o->pay_mode) }}</td>
                                <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($o->total, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        {{-- সময়ের সারাংশ --}}
        <section data-boxed aria-label="{{ __('commerce::report.title') }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <dl class="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-6">
                <div><dt class="text-sm text-(--color-ink-muted)">{{ __('commerce::report.orders') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ $sum['orders'] }}</dd></div>
                <div><dt class="text-sm text-(--color-ink-muted)">{{ __('commerce::report.gross') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ \App\Core\Support\Money::format($sum['gross'], 2) }}</dd></div>
                <div><dt class="text-sm text-(--color-ink-muted)">{{ __('commerce::report.aov') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ \App\Core\Support\Money::format($sum['aov'], 2) }}</dd></div>
                <div><dt class="text-sm text-(--color-ink-muted)">{{ __('commerce::report.cancelled') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ $sum['cancelled'] }} ({{ $sum['cancel_rate'] }}%)</dd></div>
                <div><dt class="text-sm text-(--color-ink-muted)">{{ __('commerce::report.visitors') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ $sum['visitors'] }}</dd></div>
                <div><dt class="text-sm text-(--color-ink-muted)">{{ __('commerce::report.conversion') }}</dt><dd class="text-xl font-semibold tabular-nums">{{ $sum['conversion'] === null ? '—' : $sum['conversion'].'%' }}</dd></div>
            </dl>
        </section>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            @foreach (['by_source' => 'source_name', 'by_pay' => 'pay_name', 'by_shop' => null] as $key => $names)
                <section data-boxed aria-labelledby="h-{{ $key }}" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 id="h-{{ $key }}" class="text-base font-semibold">{{ __('commerce::report.'.$key) }}</h2>
                    @if ($sum[$key] === [])
                        <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('commerce::report.nothing') }}</p>
                    @else
                        <table class="ui-list mt-2">
                            <tbody>
                                @foreach ($sum[$key] as $row)
                                    <tr>
                                        <th scope="row" class="text-left font-normal">{{ $names ? __('commerce::report.'.$names.'.'.$row->k) : $row->k }}</th>
                                        <td class="text-right tabular-nums">{{ $row->n }}</td>
                                        <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($row->v, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            @endforeach
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <section data-boxed aria-labelledby="h-top" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 lg:col-span-2">
                <h2 id="h-top" class="text-base font-semibold">{{ __('commerce::report.top') }}</h2>
                @if ($sum['top'] === [])
                    <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('commerce::report.nothing') }}</p>
                @else
                    <table class="ui-grid mt-2">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('commerce::report.product') }}</th>
                                <th scope="col" class="text-right">{{ __('commerce::report.qty') }}</th>
                                <th scope="col" class="text-right">{{ __('commerce::report.value') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sum['top'] as $p)
                                <tr>
                                    <td>{{ $p->name }} <span class="text-xs text-(--color-ink-muted)">{{ $p->code }}</span></td>
                                    <td class="text-right tabular-nums">{{ rtrim(rtrim(\App\Core\Support\Money::round($p->qty, 4), '0'), '.') }}</td>
                                    <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($p->v, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
            <section data-boxed aria-labelledby="h-carts" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="h-carts" class="text-base font-semibold">{{ __('commerce::report.carts') }}</h2>
                <dl class="mt-2 space-y-1 text-sm">
                    @foreach (['open', 'converted', 'stopped', 'expired'] as $st)
                        <div class="flex justify-between"><dt>{{ __('commerce::report.cart_status.'.$st) }}</dt><dd class="tabular-nums">{{ $sum['carts'][$st] ?? 0 }}</dd></div>
                    @endforeach
                </dl>
                <h2 class="mt-4 text-base font-semibold">{{ __('commerce::report.reviews') }}</h2>
                <p class="mt-1 text-sm">{{ (int) ($sum['reviews']->n ?? 0) > 0 ? __('commerce::report.reviews_avg', ['a' => \App\Core\Support\Money::format($sum['reviews']->a, 1), 'n' => (int) $sum['reviews']->n]) : '—' }}</p>
            </section>
        </div>

        {{-- ⭐ গ্যাপ ৬৩ — দিনপিছু ধাপ: দর্শক → চেকআউট শুরু → অর্ডার → টাকা পাওয়া --}}
        <section data-boxed aria-labelledby="h-funnel" class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-funnel>
            <h2 id="h-funnel" class="text-base font-semibold">{{ __('commerce::report.funnel.title') }}</h2>
            <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('commerce::report.funnel.note') }}</p>
            @php($ft = $funnel['total'])
            <table class="ui-grid mt-2">
                <thead>
                    <tr>
                        <th scope="col">{{ __('commerce::report.funnel.day') }}</th>
                        <th scope="col" class="text-right">{{ __('commerce::report.funnel.visitors') }}</th>
                        <th scope="col" class="text-right">{{ __('commerce::report.funnel.checkouts') }}</th>
                        <th scope="col" class="text-right">{{ __('commerce::report.funnel.orders') }}</th>
                        <th scope="col" class="text-right">{{ __('commerce::report.funnel.paid') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($funnel['days'] as $fd)
                        <tr data-funnel-day="{{ $fd['day'] }}">
                            <td>{{ \Carbon\CarbonImmutable::parse($fd['day'])->translatedFormat('D, d M') }}</td>
                            <td class="text-right tabular-nums">{{ $fd['visitors'] }}</td>
                            <td class="text-right tabular-nums">{{ $fd['checkouts'] }}</td>
                            <td class="text-right tabular-nums">{{ $fd['orders'] }}</td>
                            <td class="text-right tabular-nums">{{ $fd['paid'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="font-semibold" data-funnel-total>
                        <th scope="row">{{ __('commerce::report.funnel.total') }}</th>
                        <td class="text-right tabular-nums">{{ $ft['visitors'] }}</td>
                        <td class="text-right tabular-nums">{{ $ft['checkouts'] }} <span class="text-xs font-normal text-(--color-ink-muted)">{{ \App\Modules\Commerce\Services\ShopReports::step($ft['visitors'], $ft['checkouts']) ?? '—' }}</span></td>
                        <td class="text-right tabular-nums">{{ $ft['orders'] }} <span class="text-xs font-normal text-(--color-ink-muted)">{{ \App\Modules\Commerce\Services\ShopReports::step($ft['checkouts'], $ft['orders']) ?? '—' }}</span></td>
                        <td class="text-right tabular-nums">{{ $ft['paid'] }} <span class="text-xs font-normal text-(--color-ink-muted)">{{ \App\Modules\Commerce\Services\ShopReports::step($ft['orders'], $ft['paid']) ?? '—' }}</span></td>
                    </tr>
                </tfoot>
            </table>
        </section>
    </div>
</x-layouts.app>
