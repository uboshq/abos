{{-- ⭐ সার্ভিসের ফাঁক ২১৬ — KPI পাতা ([[KpiController]]) --}}
@php
    $money = ['revenue', 'avg_ticket'];
    $pct = ['promise_kept', 'stages_on_time', 'first_time_fix', 'field_ftf', 'comeback_rate'];
    $hours = ['tat_avg', 'tat_median'];
    $show = function (string $k, mixed $v) use ($money, $pct, $hours): string {
        if ($v === null) {
            return '—';
        }
        if (in_array($k, $money, true)) {
            return \App\Core\Support\Money::format((string) $v);
        }

        return in_array($k, $pct, true) ? $v.'%' : (in_array($k, $hours, true) ? __('service::field.kpi_hours', ['n' => $v]) : (string) $v);
    };
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.kpi_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.kpi_title')" :subtitle="__('service::field.kpi_vs', ['from' => $kpi['prev_from']->format('d/m/Y'), 'to' => $kpi['prev_to']->format('d/m/Y')])" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="from" type="date" :label="__('service::field.from')" :value="$from->toDateString()" /></div>
        <div class="w-44"><x-ui.field name="to" type="date" :label="__('service::field.to')" :value="$to->toDateString()" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        {{-- ⭐ ফাঁক ২২৭ — একই সময়কালের CSV --}}
        <x-ui.button tone="secondary" :href="route('service.report.kpi_csv', ['from' => $from->toDateString(), 'to' => $to->toDateString()])" data-kpi-csv>{{ __('service::kpix.csv') }}</x-ui.button>
        @error('from')<p class="w-full text-sm text-(--color-danger)">{{ $message }}</p>@enderror
    </form>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-kpi-tiles>
        @foreach ($kpi['now'] as $k => $v)
            @php($c = $kpi['change'][$k])
            <section data-boxed data-kpi="{{ $k }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="text-xs text-(--color-ink-muted)">{{ __('service::field.kpi_tile_is.'.$k) }}</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $show($k, $v) }}</p>
                <p class="mt-1 text-xs text-(--color-ink-muted)">
                    {{ __('service::field.kpi_before', ['v' => $show($k, $kpi['before'][$k] ?? null)]) }}
                    @if ($c['delta'] !== null && $c['good'] !== null)
                        <x-ui.badge :tone="$c['good'] ? 'success' : 'danger'">{{ bccomp($c['delta'], '0', 2) > 0 ? '▲' : '▼' }} {{ ltrim($c['delta'], '-') }}</x-ui.badge>
                    @endif
                </p>
                {{-- ⭐ ফাঁক ২২৫ — লক্ষ্য বসানো থাকলে পূরণ হলো কি না --}}
                @isset($targets[$k])
                    <p class="mt-1 text-xs" data-kpi-target="{{ $k }}" data-met="{{ $targets[$k]['met'] === null ? 'none' : ($targets[$k]['met'] ? 'yes' : 'no') }}">
                        <x-ui.badge :tone="$targets[$k]['met'] === null ? 'draft' : ($targets[$k]['met'] ? 'success' : 'danger')">{{ __('service::field.kpi_target', ['v' => $show($k, $targets[$k]['target'])]) }}</x-ui.badge>
                    </p>
                @endisset
            </section>
        @endforeach
    </div>

    {{-- ⭐ ফাঁক ২১৭ — টেকনিশিয়ানের স্কোরকার্ড --}}
    <section data-boxed data-kpi-techs class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_techs') }}</h2>
        @if ($techs->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.technician') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_t_jobs') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_t_revenue') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_t_profit') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_t_hours') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_t_per_hour') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_t_profit_hour') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_tile_is.comeback_rate') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_tile_is.csat') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_t_visit_rating') }}</th>{{-- ⭐ ফাঁক ৩৪৫ --}}
                    <th class="text-end">{{ __('service::field.kpi_t_recs') }}</th>{{-- ⭐ ফাঁক ৩৫৭ --}}
                </tr></thead>
                <tbody>
                    @foreach ($techs as $t)
                        <tr class="border-t border-(--color-border)" data-kpi-tech="{{ $t['name'] }}">
                            <td>{{ $t['name'] }}</td>
                            <td class="text-end tabular-nums">{{ $t['jobs'] }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($t['revenue']) }}</td>
                            <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($t['profit']) }}</td>
                            <td class="text-end tabular-nums">{{ $t['hours'] ?? '—' }}</td>
                            <td class="text-end tabular-nums">{{ $t['per_hour'] === null ? '—' : \App\Core\Support\Money::format($t['per_hour']) }}</td>
                            <td class="text-end tabular-nums">{{ $t['profit_per_hour'] === null ? '—' : \App\Core\Support\Money::format($t['profit_per_hour']) }}</td>
                            <td class="text-end tabular-nums">{{ $t['comeback_rate'] === null ? '—' : $t['comeback_rate'].'%' }}</td>
                            <td class="text-end tabular-nums">{{ $t['csat'] ?? '—' }}</td>
                            <td class="text-end tabular-nums" data-kpi-visit-rating>{{ $t['visit_rating'] === null ? '—' : $t['visit_rating'].' ('.$t['visit_rated'].')' }}</td>
                            <td class="text-end tabular-nums" data-kpi-recs>{{ ($t['recs'] ?? 0) === 0 ? '—' : $t['recs_won'].'/'.$t['recs'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td>{{ __('service::field.total') }}</td>
                    <td class="text-end tabular-nums">{{ $techs->sum('jobs') }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $techs->reduce(fn (string $s, array $t) => bcadd($s, $t['revenue'], 2), '0')) }}</td>
                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format((string) $techs->reduce(fn (string $s, array $t) => bcadd($s, $t['profit'], 2), '0')) }}</td>
                    <td class="text-end tabular-nums">{{ round((float) $techs->sum('hours'), 1) }}</td>
                    <td></td><td></td><td></td><td></td><td></td>
                    <td class="text-end tabular-nums">{{ $techs->sum('recs_won') }}/{{ $techs->sum('recs') }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ২১৮ — রোগনির্ণয় থেকে সম্মতি --}}
    <section data-boxed data-kpi-quotes class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_quotes') }}</h2>
        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-4">
            @foreach (['sent', 'approved', 'declined', 'waiting', 'rate', 'diagnose_hours', 'decide_hours'] as $k)
                <div data-kpi-quote="{{ $k }}">
                    <dt class="text-(--color-ink-muted)">{{ __('service::field.kpi_quote_is.'.$k) }}</dt>
                    <dd class="font-semibold tabular-nums">{{ $quotes[$k] === null ? '—' : ($k === 'rate' ? $quotes[$k].'%' : (str_ends_with($k, '_hours') ? __('service::field.kpi_hours', ['n' => $quotes[$k]]) : $quotes[$k])) }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    {{-- ⭐ ফাঁক ২৩৫ — প্রথম সাড়া --}}
    <section data-boxed data-kpi-first-response class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_first_response', ['h' => $firstResponse['target_hours']]) }}</h2>
        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-4">
            @foreach (['count', 'avg_hours', 'median_hours', 'within', 'rate', 'overdue_now'] as $k)
                <dt class="text-(--color-ink-muted)">{{ __('service::field.kpi_first_is.'.$k) }}</dt>
                <dd class="text-end tabular-nums" data-first-response="{{ $k }}">{{ $firstResponse[$k] === null ? '—' : (str_ends_with($k, '_hours') ? __('service::field.kpi_hours', ['n' => $firstResponse[$k]]) : ($k === 'rate' ? $firstResponse[$k].'%' : $firstResponse[$k])) }}</dd>
            @endforeach
        </dl>
    </section>

    {{-- ⭐ ফাঁক ২৩৯ — আনুমানিক বনাম আসল বিল --}}
    <section data-boxed data-kpi-variance class="mt-4 grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 lg:grid-cols-2">
        <div>
            <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_variance') }}</h2>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                @foreach (['jobs', 'estimate', 'actual', 'diff', 'pct', 'over', 'under', 'same'] as $k)
                    <dt class="text-(--color-ink-muted)">{{ __('service::field.kpi_variance_is.'.$k) }}</dt>
                    <dd class="text-end tabular-nums" data-variance="{{ $k }}">{{ $variance[$k] === null ? '—' : (in_array($k, ['estimate', 'actual', 'diff'], true) ? '৳'.\App\Core\Support\Money::format($variance[$k]) : ($k === 'pct' ? $variance[$k].'%' : $variance[$k])) }}</dd>
                @endforeach
            </dl>
        </div>
        <table class="w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.kpi_variance_job') }}</th><th class="text-end">{{ __('service::field.kpi_variance_is.estimate') }}</th><th class="text-end">{{ __('service::field.kpi_variance_is.actual') }}</th><th class="text-end">{{ __('service::field.kpi_variance_is.pct') }}</th></tr></thead>
            <tbody>
                @forelse ($variance['rows'] as $r)
                    <tr class="border-t border-(--color-border)"><td><a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $r['id']]) }}">{{ $r['no'] }}</a></td><td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['estimate']) }}</td><td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['actual']) }}</td><td class="text-end tabular-nums">{{ $r['pct'] }}%</td></tr>
                @empty
                    <tr><td colspan="4" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold"><td>{{ __('service::field.kpi_variance_is.jobs') }}: {{ $variance['jobs'] }}</td><td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($variance['estimate']) }}</td><td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($variance['actual']) }}</td><td class="text-end tabular-nums">{{ $variance['pct'] === null ? '—' : $variance['pct'].'%' }}</td></tr></tfoot>
        </table>
    </section>

    {{-- ⭐ ফাঁক ২৪১ — মাঠের যাওয়া-আসা --}}
    <section data-boxed data-kpi-travel class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_travel', ['logged' => $travel['logged'], 'visits' => $travel['visits']]) }}
            <a class="print-hide ms-2 text-sm font-normal text-(--color-link) underline" href="{{ route('service.report.travel_claims', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" data-travel-claims>{{ __('service::field.travel_claims_csv') }}</a></h2>
        <table class="w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.technician') }}</th><th class="text-end">{{ __('service::field.kpi_t_jobs') }}</th><th class="text-end">{{ __('service::field.travel_minutes') }}</th><th class="text-end">{{ __('service::field.travel_km') }}</th><th class="text-end">{{ __('service::field.kpi_travel_avg') }}</th>@if (bccomp($travel['rate'], '0', 4) > 0)<th class="text-end">{{ __('service::field.kpi_travel_allowance') }}</th>@endif<th class="text-end">{{ __('service::field.trip_expense') }}</th></tr></thead>
            <tbody>
                @forelse ($travel['techs'] as $t)
                    <tr class="border-t border-(--color-border)" data-travel-tech><td>{{ $t['technician'] }}</td><td class="text-end tabular-nums">{{ $t['visits'] }}</td><td class="text-end tabular-nums">{{ $t['minutes'] }}</td><td class="text-end tabular-nums">{{ $t['km'] }}</td><td class="text-end tabular-nums">{{ $t['avg_minutes'] }}</td>@if (bccomp($travel['rate'], '0', 4) > 0)<td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($t['allowance']) }}</td>@endif<td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($t['expense']) }}</td></tr>
                @empty
                    <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold"><td>{{ __('service::field.kpi_travel_total') }}</td><td class="text-end tabular-nums">{{ $travel['logged'] }}</td><td class="text-end tabular-nums">{{ $travel['minutes'] }}</td><td class="text-end tabular-nums" data-travel-km>{{ $travel['km'] }}</td><td></td>@if (bccomp($travel['rate'], '0', 4) > 0)<td class="text-end tabular-nums" data-travel-allowance>{{ \App\Core\Support\Money::format($travel['allowance']) }}</td>@endif<td class="text-end tabular-nums" data-travel-expense>{{ \App\Core\Support\Money::format($travel['expense']) }}</td></tr></tfoot>
        </table>
    </section>

    {{-- ⭐ ফাঁক ২৪২ — আবার যাওয়ার হার --}}
    <section data-boxed data-kpi-revisit class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_revisit', ['rate' => $revisit['rate'] ?? '—', 'n' => $revisit['revisited'], 'all' => $revisit['visits']]) }}</h2>
        <table class="w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.technician') }}</th><th class="text-end">{{ __('service::field.kpi_t_jobs') }}</th><th class="text-end">{{ __('service::field.kpi_revisit_n') }}</th><th class="text-end">%</th></tr></thead>
            <tbody>
                @forelse ($revisit['techs'] as $t)
                    <tr class="border-t border-(--color-border)" data-revisit-tech><td>{{ $t['technician'] }}</td><td class="text-end tabular-nums">{{ $t['visits'] }}</td><td class="text-end tabular-nums">{{ $t['revisited'] }}</td><td class="text-end tabular-nums">{{ $t['rate'] }}</td></tr>
                @empty
                    <tr><td colspan="4" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    {{-- ⭐ ফাঁক ২৪৯ — ভিজিটে আসল সময় বনাম ধরা সময় --}}
    <section data-boxed data-kpi-duration class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_duration', ['a' => $duration['actual_avg'] ?? '—', 'p' => $duration['planned_avg'] ?? '—', 'n' => $duration['overran'], 'all' => $duration['visits']]) }}</h2>
        <table class="w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.technician') }}</th><th class="text-end">{{ __('service::field.kpi_t_jobs') }}</th><th class="text-end">{{ __('service::field.kpi_duration_actual') }}</th><th class="text-end">{{ __('service::field.kpi_duration_planned') }}</th><th class="text-end">{{ __('service::field.kpi_duration_over') }}</th></tr></thead>
            <tbody>
                @forelse ($duration['techs'] as $t)
                    <tr class="border-t border-(--color-border)" data-duration-tech><td>{{ $t['technician'] }}</td><td class="text-end tabular-nums">{{ $t['visits'] }}</td><td class="text-end tabular-nums">{{ $t['actual_avg'] }}</td><td class="text-end tabular-nums">{{ $t['planned_avg'] }}</td><td class="text-end tabular-nums">{{ $t['overran'] }}</td></tr>
                @empty
                    <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    {{-- ⭐ ফাঁক ২৬০ — খরচে "না"-র কারণ --}}
    <section data-boxed data-kpi-declines class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_declines') }}</h2>
        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-4">
            @forelse ($declines as $code => $n)
                <dt class="text-(--color-ink-muted)">{{ __('service::field.decline_is.'.$code) }}</dt><dd class="text-end tabular-nums" data-decline="{{ $code }}">{{ $n }}</dd>
            @empty
                <dt class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</dt><dd></dd>
            @endforelse
        </dl>
    </section>

    {{-- ⭐ ফাঁক ২৭২ — বসানো যন্ত্রের সার্ভিস সময়মতো --}}
    <section data-boxed data-kpi-compliance class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_compliance') }}</h2>
        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-6">
            @foreach (['done', 'with_due', 'on_time', 'rate', 'late_avg_days', 'overdue_now'] as $k)
                <dt class="text-(--color-ink-muted)">{{ __('service::field.kpi_compliance_is.'.$k) }}</dt>
                <dd class="text-end tabular-nums" data-compliance="{{ $k }}">{{ $compliance[$k] === null ? '—' : ($k === 'rate' ? $compliance[$k].'%' : $compliance[$k]) }}</dd>
            @endforeach
        </dl>
    </section>

    {{-- ⭐ ফাঁক ২১৯ — যন্ত্রাংশের অপেক্ষা --}}
    <section data-boxed data-kpi-parts-wait class="mt-4 grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 lg:grid-cols-2">
        <div>
            <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_parts_wait') }}</h2>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                @foreach (['count', 'avg_hours', 'median_hours', 'max_hours', 'waiting_now'] as $k)
                    <dt class="text-(--color-ink-muted)">{{ __('service::field.kpi_wait_is.'.$k) }}</dt>
                    <dd class="text-end tabular-nums" data-parts-wait="{{ $k }}">{{ $partsWait[$k] === null ? '—' : (str_ends_with($k, '_hours') ? __('service::field.kpi_hours', ['n' => $partsWait[$k]]) : $partsWait[$k]) }}</dd>
                @endforeach
            </dl>
        </div>
        <table class="w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.brand') }}</th><th class="text-end">{{ __('service::field.kpi_t_jobs') }}</th><th class="text-end">{{ __('service::field.kpi_wait_is.avg_hours') }}</th></tr></thead>
            <tbody>
                @forelse ($partsWait['brands'] as $b)
                    <tr class="border-t border-(--color-border)"><td>{{ $b['brand'] }}</td><td class="text-end tabular-nums">{{ $b['jobs'] }}</td><td class="text-end tabular-nums">{{ __('service::field.kpi_hours', ['n' => $b['avg_hours']]) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    {{-- ⭐ ফাঁক ২২০ — SLA লঙ্ঘন, ধাপ ধরে --}}
    <section data-boxed data-kpi-sla class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_sla') }}</h2>
        @if ($sla->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.kpi_sla_none') }}</p>
        @else
            <table class="w-full text-sm">
                <thead><tr class="text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('service::field.kpi_sla_stage') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_sla_limit') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_sla_timed') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_sla_breached') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_sla_rate') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_sla_over') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($sla as $r)
                        <tr class="border-t border-(--color-border)" data-sla-stage="{{ $r['stage'] }}">
                            <td>{{ __('service::field.state_is.'.$r['stage']) }}</td>
                            <td class="text-end tabular-nums">{{ __('service::field.kpi_hours', ['n' => $r['limit_hours']]) }}</td>
                            <td class="text-end tabular-nums">{{ $r['timed'] }}</td>
                            <td class="text-end tabular-nums">{{ $r['breached'] }}</td>
                            <td class="text-end"><x-ui.badge :tone="$r['breached'] === 0 ? 'success' : 'danger'">{{ $r['rate'] }}%</x-ui.badge></td>
                            <td class="text-end tabular-nums">{{ $r['over_hours'] === null ? '—' : __('service::field.kpi_hours', ['n' => $r['over_hours']]) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="2">{{ __('service::field.total') }}</td>
                    <td class="text-end tabular-nums">{{ $sla->sum('timed') }}</td>
                    <td class="text-end tabular-nums" data-sla-breached-total>{{ $sla->sum('breached') }}</td>
                    <td></td><td></td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ২২১ — জমে থাকা কাজের ধারা (১২ সপ্তাহ) --}}
    <section data-boxed data-kpi-backlog class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_backlog') }}</h2>
        @php($peak = max(1, collect($backlog)->max('open')))
        <table class="w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)">
                <th class="text-start">{{ __('service::field.kpi_backlog_week') }}</th>
                <th class="text-end">{{ __('service::field.kpi_backlog_open') }}</th>
                <th class="text-end">{{ __('service::field.kpi_backlog_old') }}</th>
                <th class="w-1/2"></th>
            </tr></thead>
            <tbody>
                @foreach ($backlog as $w)
                    <tr class="border-t border-(--color-border)" data-backlog-week="{{ $w['week'] }}">
                        <td>{{ \Illuminate\Support\Carbon::parse($w['week'])->format('d/m') }}</td>
                        <td class="text-end tabular-nums">{{ $w['open'] }}</td>
                        <td class="text-end tabular-nums">{{ $w['old'] }}</td>
                        <td><span class="block h-2 rounded-full bg-(--color-badge-info-bg)" style="width: {{ round($w['open'] * 100 / $peak) }}%"></span></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold">
                <td>{{ __('service::field.kpi_backlog_now') }}</td>
                <td class="text-end tabular-nums">{{ collect($backlog)->last()['open'] ?? 0 }}</td>
                <td class="text-end tabular-nums">{{ collect($backlog)->last()['old'] ?? 0 }}</td>
                <td></td>
            </tr></tfoot>
        </table>
    </section>

    {{-- ⭐ ফাঁক ২২২ — গড় বিল আর যন্ত্রাংশ-মজুরির ভাগ --}}
    <section data-boxed data-kpi-ticket class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_ticket') }}</h2>
        <dl class="grid grid-cols-2 gap-3 text-sm md:grid-cols-4">
            @foreach (['jobs', 'avg', 'median', 'max', 'parts', 'labour', 'diagnosis'] as $k)
                <div data-ticket="{{ $k }}">
                    <dt class="text-xs text-(--color-ink-muted)">{{ __('service::field.kpi_ticket_is.'.$k) }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">{{ $ticket[$k] === null ? '—' : ($k === 'jobs' ? $ticket[$k] : \App\Core\Support\Money::format($ticket[$k])) }}</dd>
                </div>
            @endforeach
            <div data-ticket="mix">
                <dt class="text-xs text-(--color-ink-muted)">{{ __('service::field.kpi_ticket_is.mix') }}</dt>
                <dd class="text-lg font-semibold tabular-nums">{{ $ticket['parts_pct'] === null ? '—' : $ticket['parts_pct'].'% / '.$ticket['labour_pct'].'%' }}</dd>
            </div>
        </dl>
    </section>

    {{-- ⭐ ফাঁক ২২৩ — শাখা পাশাপাশি --}}
    <section data-boxed data-kpi-branches class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_branches') }}</h2>
        @if ($branches->count() < 2)
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.kpi_branches_one') }}</p>
        @endif
        <table class="ui-list w-full text-sm">
            <thead><tr>
                @foreach (['branch', 'received', 'delivered', 'open', 'avg_hours', 'revenue'] as $k)
                    <th class="{{ $k === 'branch' ? 'text-start' : 'text-end' }}">{{ __('service::field.kpi_branch_is.'.$k) }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @foreach ($branches as $b)
                    <tr data-kpi-branch>
                        <td>{{ $b['branch'] }}</td>
                        <td class="text-end tabular-nums">{{ $b['received'] }}</td>
                        <td class="text-end tabular-nums">{{ $b['delivered'] }}</td>
                        <td class="text-end tabular-nums">{{ $b['open'] }}</td>
                        <td class="text-end tabular-nums">{{ $b['avg_hours'] ?? '—' }}</td>
                        <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($b['revenue']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="font-semibold">
                <td>{{ __('service::field.kpi_branch_total') }}</td>
                <td class="text-end tabular-nums">{{ $branches->sum('received') }}</td>
                <td class="text-end tabular-nums">{{ $branches->sum('delivered') }}</td>
                <td class="text-end tabular-nums">{{ $branches->sum('open') }}</td>
                <td></td>
                <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($branches->reduce(fn ($s, $b) => bcadd($s, $b['revenue'], 2), '0')) }}</td>
            </tr></tfoot>
        </table>
    </section>

    {{-- ⭐ ফাঁক ২২৪ — বাড়ির ভিজিটে সময়মতো পৌঁছানো --}}
    <section data-boxed data-kpi-arrive class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('service::field.kpi_arrive') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('service::field.kpi_arrive_hint', ['n' => $arrive['grace']]) }}</p>
        <dl class="mb-3 grid grid-cols-2 gap-3 text-sm md:grid-cols-5">
            @foreach (['visits', 'on_time', 'rate', 'late_avg_minutes', 'failed'] as $k)
                <div data-arrive="{{ $k }}">
                    <dt class="text-xs text-(--color-ink-muted)">{{ __('service::field.kpi_arrive_is.'.$k) }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">{{ $arrive[$k] === null ? '—' : ($k === 'rate' ? $arrive[$k].'%' : $arrive[$k]) }}</dd>
                </div>
            @endforeach
        </dl>
        @if ($arrive['techs']->isNotEmpty())
            <table class="ui-list w-full text-sm">
                <thead><tr>
                    <th class="text-start">{{ __('service::field.technician') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_arrive_is.visits') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_arrive_is.on_time') }}</th>
                    <th class="text-end">{{ __('service::field.kpi_arrive_is.rate') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($arrive['techs'] as $t)
                        <tr data-arrive-tech>
                            <td>{{ $t['technician'] }}</td>
                            <td class="text-end tabular-nums">{{ $t['visits'] }}</td>
                            <td class="text-end tabular-nums">{{ $t['on_time'] }}</td>
                            <td class="text-end tabular-nums">{{ $t['rate'] }}%</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="font-semibold">
                    <td>{{ __('service::field.kpi_branch_total') }}</td>
                    <td class="text-end tabular-nums">{{ $arrive['visits'] }}</td>
                    <td class="text-end tabular-nums">{{ $arrive['on_time'] }}</td>
                    <td class="text-end tabular-nums">{{ $arrive['rate'] === null ? '—' : $arrive['rate'].'%' }}</td>
                </tr></tfoot>
            </table>
        @endif
    </section>

    {{-- ⭐ ফাঁক ২২৬ — ওয়ারেন্টির খরচ --}}
    <section data-boxed data-kpi-warranty class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_warranty') }}</h2>
        <dl class="grid grid-cols-2 gap-3 text-sm md:grid-cols-6">
            @foreach (['jobs', 'cost', 'recovered', 'net', 'revenue', 'pct'] as $k)
                <div data-warranty="{{ $k }}">
                    <dt class="text-xs text-(--color-ink-muted)">{{ __('service::field.kpi_warranty_is.'.$k) }}</dt>
                    <dd class="text-lg font-semibold tabular-nums">{{ $warranty[$k] === null ? '—' : ($k === 'jobs' ? $warranty[$k] : ($k === 'pct' ? $warranty[$k].'%' : \App\Core\Support\Money::format($warranty[$k]))) }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    {{-- ⭐ ফাঁক ৩১৬ — ভিজিট সরানোর হার --}}
    @if ($moves['visits'] > 0)
        <section data-boxed data-kpi-reschedule class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="font-semibold">{{ __('service::field.kpi_reschedule', ['rate' => $moves['rate'] ?? '—', 'moved' => $moves['moved'], 'all' => $moves['visits'], 'moves' => $moves['moves']]) }}</h2>
        </section>
    @endif

    {{-- ⭐ ফাঁক ৩৩৪ — মাঠের নিরাপত্তা আর দল --}}
    @if ($safety['arrived'] > 0)
        <section data-boxed data-kpi-safety class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="font-semibold">{{ __('service::field.kpi_safety', ['rate' => $safety['checked_rate'] ?? '—', 'checked' => $safety['checked'], 'all' => $safety['arrived']]) }}</h2>
            <p class="mt-1">{{ __('service::field.kpi_safety_more', ['hazards' => $safety['hazards'], 'crew' => $safety['crew']]) }}
                @if ($safety['hazards'] > 0)<a class="text-(--color-link) underline" href="{{ route('service.report.hazards', ['from' => request('from'), 'to' => request('to')]) }}">{{ __('service::menu.hazards') }}</a>@endif</p>
        </section>
    @endif

    {{-- ⭐ ফাঁক ৩৪১ — যন্ত্র বন্ধ থাকা --}}
    @if ($downtime['machines'] > 0)
        <section data-boxed data-kpi-downtime class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="font-semibold">{{ __('service::field.kpi_downtime', ['uptime' => $downtime['uptime'] ?? '—', 'hours' => $downtime['hours'], 'machines' => $downtime['machines']]) }}</h2>
            @if ($downtime['down_now'] > 0)<p class="mt-1"><a class="text-(--color-link) underline" href="{{ route('service.equipment.index', ['down' => 1]) }}">{{ __('service::field.kpi_down_now', ['n' => $downtime['down_now']]) }}</a></p>@endif
            @if (($downtime['critical_hours'] ?? 0) > 0 || ($downtime['critical_down_now'] ?? 0) > 0)<p class="mt-1" data-kpi-critical-down><a class="text-(--color-link) underline" href="{{ route('service.equipment.index', ['down' => 1, 'critical' => 1]) }}">{{ __('service::field.kpi_critical_down', ['hours' => $downtime['critical_hours'], 'n' => $downtime['critical_down_now']]) }}</a></p>@endif{{-- ⭐ ফাঁক ৩৫২ --}}
        </section>
    @endif

    {{-- ⭐ ফাঁক ৩৬৪ — বাসায় থাকার সময় বনাম ধরা সময় --}}
    @if (($onSite['visits'] ?? 0) > 0)
        <section data-boxed data-kpi-on-site class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="font-semibold">{{ __('service::field.kpi_on_site', ['on' => $onSite['avg_on_site'], 'plan' => $onSite['avg_planned'], 'n' => $onSite['visits']]) }}</h2>
            @if ($onSite['over'] > 0)<p class="mt-1"><x-ui.badge tone="pending">{{ __('service::field.kpi_on_site_over', ['n' => $onSite['over']]) }}</x-ui.badge></p>@endif
        </section>
    @endif

    {{-- ⭐ ফাঁক ৩০৪ — বসানো যন্ত্রের বহর আজ --}}
    @if ($fleet['active'] > 0)
        <section data-boxed data-kpi-fleet class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('service::field.kpi_fleet') }}</h2>
            <p>{{ __('service::field.kpi_fleet_line', ['active' => $fleet['active'], 'overdue' => $fleet['overdue'], 'due' => $fleet['due'], 'contract' => $fleet['contract'], 'rate' => $fleet['contract_rate'] ?? '—', 'warranty' => $fleet['warranty']]) }}</p>
        </section>
    @endif
</x-layouts.app>
