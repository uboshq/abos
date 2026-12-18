{{-- ⭐ S5 — সার্ভিসের রিপোর্ট ([[ReportController]], [[ServiceReports]]) --}}
@php
    use App\Core\Support\Money;
    use App\Modules\Service\Services\ServiceReports;

    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $th = 'px-2 py-1.5 text-start text-xs font-medium text-(--color-ink-muted)';
    $td = 'px-2 py-1.5 tabular-nums';
    $kpi = fn ($label, $value) => '<div><div class="text-xs text-(--color-ink-muted)">'.e($label).'</div><div class="text-lg font-semibold tabular-nums">'.e($value).'</div></div>';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.reports') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.reports')" :subtitle="$from->format('d/m/Y').' – '.$to->format('d/m/Y')" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="from" type="date" :label="__('service::field.from')" :value="$from->toDateString()" /></div>
        <div class="w-44"><x-ui.field name="to" type="date" :label="__('service::field.to')" :value="$to->toDateString()" /></div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    <section data-boxed class="{{ $box }} grid gap-4 sm:grid-cols-4">
        {!! $kpi(__('service::field.rep_paid_revenue').' ('.$money['paid_jobs'].')', '৳'.Money::format($money['paid_revenue'])) !!}
        {!! $kpi(__('service::field.rep_parts_cost'), '৳'.Money::format($money['parts_cost'])) !!}
        {!! $kpi(__('service::field.rep_warranty_jobs'), (string) $money['warranty_jobs']) !!}
        {!! $kpi(__('service::field.rep_claims_open'), '৳'.Money::format($money['claims_open'])) !!}
        {!! $kpi(__('service::field.rep_tat_avg'), $tat['avg_hours'] === null ? '—' : $tat['avg_hours'].' '.__('service::field.hours')) !!}
        {!! $kpi(__('service::field.rep_tat_median'), $tat['median_hours'] === null ? '—' : $tat['median_hours'].' '.__('service::field.hours')) !!}
        {!! $kpi(__('service::field.rep_on_time'), $tat['count'] === 0 ? '—' : $tat['within_promise'].'/'.$tat['count']) !!}
        {!! $kpi(__('service::field.rep_comeback'), $comeback['rate'] === null ? '—' : $comeback['rate'].'% ('.$comeback['comebacks'].')') !!}
        <div data-first-time-fix class="contents">{!! $kpi(__('service::field.rep_first_time_fix'), $ftf['rate'] === null ? '—' : $ftf['rate'].'% ('.$ftf['first_time'].'/'.$ftf['jobs'].')') !!}</div>
        {!! $kpi(__('service::field.rep_csat'), $money['csat'] === null ? '—' : $money['csat'].'/5 ('.$money['csat_count'].')') !!}
        {!! $kpi(__('service::field.rep_claims_settled'), '৳'.Money::format($money['claims_settled'])) !!}
    </section>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <section data-boxed class="{{ $box }} overflow-x-auto">
            <h2 class="mb-2 font-semibold">{{ __('service::field.rep_open_by_stage') }}</h2>
            <table class="w-full text-sm">
                <thead><tr>
                    <th class="{{ $th }}">{{ __('service::field.status') }}</th>
                    @foreach (array_keys(ServiceReports::AGE_BUCKETS) as $b)<th class="{{ $th }} text-end">{{ __('service::field.age_is.'.$b) }}</th>@endforeach
                    <th class="{{ $th }} text-end">{{ __('service::field.total') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.sla_breached') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($open as $r)
                        <tr class="border-t border-(--color-border)">
                            <td class="px-2 py-1.5"><a class="text-(--color-link) hover:underline" href="{{ route('service.job.index', ['state' => $r['state']]) }}">{{ __('service::field.state_is.'.$r['state']) }}</a></td>
                            @foreach ($r['buckets'] as $n)<td class="{{ $td }} text-end">{{ $n ?: '' }}</td>@endforeach
                            <td class="{{ $td }} text-end font-semibold">{{ $r['total'] }}</td>
                            <td class="{{ $td }} text-end {{ $r['breached'] ? 'font-semibold text-(--color-danger)' : '' }}">{{ $r['breached'] ?: '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-2 py-3 text-(--color-ink-muted)">{{ __('service::message.no_open_jobs') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section data-boxed class="{{ $box }} overflow-x-auto">
            <h2 class="mb-2 font-semibold">{{ __('service::field.rep_technicians') }}</h2>
            <table class="w-full text-sm">
                <thead><tr>
                    <th class="{{ $th }}">{{ __('service::field.technician') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_done') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_hours_worked') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_csat') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_comeback') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_avg_minutes') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_comeback_rate') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_labour') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_incentive') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($techs as $t)
                        <tr class="border-t border-(--color-border)">
                            <td class="px-2 py-1.5">{{ $t['technician'] }}</td>
                            <td class="{{ $td }} text-end">{{ $t['done'] }}</td>
                            <td class="{{ $td }} text-end">{{ round($t['minutes'] / 60, 1) }}</td>
                            <td class="{{ $td }} text-end">{{ $t['csat'] ?? '—' }}</td>
                            <td class="{{ $td }} text-end">{{ $t['comebacks'] ?: '' }}</td>
                            <td class="{{ $td }} text-end">{{ $t['avg_minutes'] ?? '—' }}</td>
                            <td class="{{ $td }} text-end">{{ $t['comeback_rate'] === null ? '—' : $t['comeback_rate'].'%' }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ Money::format($t['labour']) }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ Money::format($t['incentive']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-2 py-3 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{-- ⭐ ফাঁক ৫২ — আটকে থাকা কাজ, পুরনোটা আগে --}}
        <section data-boxed data-held-jobs class="{{ $box }} overflow-x-auto">
            <h2 class="mb-2 font-semibold">{{ __('service::field.rep_held') }}</h2>
            <table class="w-full text-sm">
                <thead><tr>
                    <th class="{{ $th }}">{{ __('service::field.document_no') }}</th>
                    <th class="{{ $th }}">{{ __('service::field.hold_reason') }}</th>
                    <th class="{{ $th }}">{{ __('service::field.status') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_days_held') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($held as $h)
                        <tr class="border-t border-(--color-border)">
                            <td class="{{ $td }}"><a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $h['id']]) }}">{{ $h['no'] }}</a> · {{ $h['device'] }}</td>
                            <td class="{{ $td }}">{{ $h['reason'] }}</td>
                            <td class="{{ $td }}">{{ __('service::field.state_is.'.$h['stage']) }}</td>
                            <td class="{{ $td }} text-end">{{ $h['days'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{-- ⭐ ফাঁক ৫৮ — ৯০ দিনে কোন যন্ত্রাংশ কত লাগল বনাম মজুদ (কম সপ্তাহ আগে) --}}
        <section data-boxed data-parts-demand class="{{ $box }} overflow-x-auto">
            <h2 class="mb-2 font-semibold">{{ __('service::field.rep_parts_demand') }}</h2>
            @php($canReorder = auth()->user()?->can('purchase.requisition.create') ?? false)
            <form method="POST" action="{{ route('service.report.reorder') }}" data-reorder>
            @csrf
            <table class="w-full text-sm">
                <thead><tr>
                    @if ($canReorder)<th class="{{ $th }}"></th>@endif
                    <th class="{{ $th }}">{{ __('service::field.rep_part') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_used_90') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_in_stock') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_weeks_left') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.reorder_suggest') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($demand as $d)
                        <tr class="border-t border-(--color-border)">
                            @if ($canReorder)<td class="{{ $td }}">@if (bccomp($d['suggest'], '0', 4) > 0)<input type="checkbox" name="product_ids[]" value="{{ $d['product_id'] }}" class="size-4" aria-label="{{ $d['part'] }}">@endif</td>@endif
                            <td class="{{ $td }}">{{ $d['part'] }}</td>
                            <td class="{{ $td }} text-end">{{ \App\Core\Support\Money::quantity($d['used']) }}</td>
                            <td class="{{ $td }} text-end">{{ \App\Core\Support\Money::quantity($d['available']) }}</td>
                            <td class="{{ $td }} text-end">
                                @if ($d['weeks'] !== null && $d['weeks'] < 2)<x-ui.badge tone="danger">{{ $d['weeks'] }}</x-ui.badge>@else{{ $d['weeks'] ?? '—' }}@endif
                            </td>
                            <td class="{{ $td }} text-end">{{ bccomp($d['suggest'], '0', 4) > 0 ? \App\Core\Support\Money::quantity($d['suggest']) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if ($canReorder && $demand->contains(fn ($d) => bccomp($d['suggest'], '0', 4) > 0))
                <div class="mt-2"><x-ui.button type="submit" tone="secondary">{{ __('service::field.reorder_make') }}</x-ui.button></div>
            @endif
            </form>
        </section>

        {{-- ⭐ ফাঁক ৫০ — কোটেশন বনাম সত্যিই লাগা যন্ত্রাংশ --}}
        <section data-boxed data-parts-variance class="{{ $box }} overflow-x-auto">
            <h2 class="mb-2 font-semibold">{{ __('service::field.rep_parts_variance') }}</h2>
            <table class="w-full text-sm">
                <thead><tr>
                    <th class="{{ $th }}">{{ __('service::field.rep_part') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_lines') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.quoted_qty') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.used_qty') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_less_value') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($variance as $v)
                        <tr class="border-t border-(--color-border)">
                            <td class="{{ $td }}">{{ $v['part'] }}</td>
                            <td class="{{ $td }} text-end">{{ $v['lines'] }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ \App\Core\Support\Money::quantity($v['quoted']) }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ \App\Core\Support\Money::quantity($v['used']) }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ Money::format($v['less_value']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{-- ⭐ ফাঁক ৭৬ — দোকানের কাজের KPI --}}
        <section data-boxed data-bench-kpis class="{{ $box }} grid gap-4 sm:grid-cols-3">
            <h2 class="font-semibold sm:col-span-3">{{ __('service::field.rep_kpis') }}</h2>
            @foreach (['first_time_fix', 'promise_kept', 'stages_on_time'] as $k)
                <div>
                    <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.kpi_is.'.$k) }}</p>
                    <p class="text-2xl font-semibold tabular-nums">{{ $kpis[$k] === null ? '—' : $kpis[$k].'%' }}</p>
                </div>
            @endforeach
            <div class="sm:col-span-3 grid gap-4 sm:grid-cols-2">
                <table class="w-full text-sm">
                    <thead><tr><th class="{{ $th }}">{{ __('service::field.device_type') }}</th><th class="{{ $th }} text-end">{{ __('service::field.rep_jobs') }}</th><th class="{{ $th }} text-end">{{ __('service::field.kpi_avg_hours') }}</th></tr></thead>
                    <tbody>
                        @forelse ($kpis['by_device'] as $d)
                            <tr class="border-t border-(--color-border)"><td class="{{ $td }}">{{ __('service::field.device_type_is.'.$d['device_type']) }}</td>
                                <td class="{{ $td }} text-end tabular-nums">{{ $d['jobs'] }}</td><td class="{{ $td }} text-end tabular-nums">{{ $d['avg_hours'] }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <table class="w-full text-sm">
                    <thead><tr><th class="{{ $th }}">{{ __('service::field.technician') }}</th><th class="{{ $th }} text-end">{{ __('service::field.kpi_clock_hours') }}</th><th class="{{ $th }} text-end">{{ __('service::field.kpi_utilisation') }}</th></tr></thead>
                    <tbody>
                        @forelse ($kpis['utilisation'] as $u)
                            <tr class="border-t border-(--color-border)"><td class="{{ $td }}">{{ $u['technician'] }}</td>
                                <td class="{{ $td }} text-end tabular-nums">{{ $u['hours'] }}</td><td class="{{ $td }} text-end tabular-nums">{{ $u['rate'] }}%</td></tr>
                        @empty
                            <tr><td colspan="3" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- ⭐ ফাঁক ৯০ — তালিকার নির্দিষ্ট সময় বনাম আসল সময় --}}
        <section data-boxed data-flat-rate class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.rep_flat_rate') }}</h2>
            <div class="grid gap-4 lg:grid-cols-2">
            <div>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-(--color-ink-muted)">
                            <th class="{{ $td }} text-start">{{ __('service::field.price_name') }}</th>
                            <th class="{{ $td }} text-end">{{ __('service::field.rep_jobs') }}</th>
                            <th class="{{ $td }} text-end">{{ __('service::field.flat_std_hours') }}</th>
                            <th class="{{ $td }} text-end">{{ __('service::field.flat_actual_hours') }}</th>
                            <th class="{{ $td }} text-end">{{ __('service::field.flat_efficiency') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse ($flat['jobs'] as $r)
                        <tr class="border-t border-(--color-border)">
                            <td class="{{ $td }}">{{ $r['name'] }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ $r['jobs'] }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ $r['std_hours'] }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ $r['actual_hours'] }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ $r['efficiency'] === null ? '—' : $r['efficiency'].'%' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-(--color-ink-muted)">
                            <th class="{{ $td }} text-start">{{ __('service::field.technician') }}</th>
                            <th class="{{ $td }} text-end">{{ __('service::field.rep_jobs') }}</th>
                            <th class="{{ $td }} text-end">{{ __('service::field.flat_std_hours') }}</th>
                            <th class="{{ $td }} text-end">{{ __('service::field.flat_actual_hours') }}</th>
                            <th class="{{ $td }} text-end">{{ __('service::field.flat_efficiency') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse ($flat['technicians'] as $r)
                        <tr class="border-t border-(--color-border)">
                            <td class="{{ $td }}">{{ $r['name'] }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ $r['jobs'] }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ $r['std_hours'] }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ $r['actual_hours'] }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ $r['efficiency'] === null ? '—' : $r['efficiency'].'%' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            </div>
            <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('service::field.flat_note') }}</p>
        </section>

        {{-- ⭐ ফাঁক ৮০ — ত্রুটির কোড ধরে কাজ, গড় সময়, আয় --}}
        <section data-boxed data-fault-codes class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.rep_fault_codes') }}</h2>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-(--color-ink-muted)">
                        <th class="{{ $td }} text-start">{{ __('service::field.fault_code') }}</th>
                        <th class="{{ $td }} text-end">{{ __('service::field.rep_jobs') }}</th>
                        <th class="{{ $td }} text-end">{{ __('service::field.rep_fault_hours') }}</th>
                        <th class="{{ $td }} text-end">{{ __('service::field.rep_fault_revenue') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($faults as $f)
                        <tr class="border-t border-(--color-border)">
                            <td class="{{ $td }}">{{ $f['code'] }}@if ($f['label'] && $f['label'] !== $f['code']) · {{ $f['label'] }}@endif</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ $f['jobs'] }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ $f['avg_hours'] ?? '—' }}</td>
                            <td class="{{ $td }} text-end tabular-nums">{{ \App\Core\Support\Money::format($f['revenue']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{-- ⭐ ফাঁক ১৩৭ — গ্রাহক কোথা থেকে চিনলেন --}}
        <section data-boxed data-heard-from class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.rep_heard_from') }}</h2>
            <table class="w-full text-sm">
                <thead><tr>
                    <th class="{{ $th }}">{{ __('service::field.heard_from') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_heard_jobs') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_heard_delivered') }}</th>
                    <th class="{{ $th }} text-end">{{ __('service::field.rep_heard_revenue') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($heard as $h)
                        <tr class="border-t border-(--color-border)" data-heard="{{ $h['source'] ?? 'none' }}">
                            <td class="{{ $td }}">{{ $h['source'] ? __('service::field.heard_from_is.'.$h['source']) : __('service::field.heard_from_missing') }}</td>
                            <td class="{{ $td }} text-end">{{ $h['jobs'] }}</td>
                            <td class="{{ $td }} text-end">{{ $h['delivered'] }}</td>
                            <td class="{{ $td }} text-end">{{ \App\Core\Support\Money::format($h['revenue']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{-- ⭐ ফাঁক ৭৪ — আমাদের মেরামতের পরে ফেরত: কারণ আর আগের টেকনিশিয়ান --}}
        <section data-boxed data-comeback-reasons class="{{ $box }} grid gap-4 sm:grid-cols-2">
            <div>
                <h2 class="mb-2 font-semibold">{{ __('service::field.rep_comeback_reasons') }}</h2>
                <table class="w-full text-sm">
                    <tbody>
                        @forelse ($comebacks['reasons'] as $r)
                            <tr class="border-t border-(--color-border)">
                                <td class="{{ $td }}">{{ $r['reason'] ? __('service::field.comeback_reason_is.'.$r['reason']) : __('service::field.comeback_reason_missing') }}</td>
                                <td class="{{ $td }} text-end tabular-nums">{{ $r['total'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div>
                <h2 class="mb-2 font-semibold">{{ __('service::field.rep_comeback_technicians') }}</h2>
                <table class="w-full text-sm">
                    <tbody>
                        @forelse ($comebacks['technicians'] as $t)
                            <tr class="border-t border-(--color-border)">
                                <td class="{{ $td }}">{{ $t['technician'] }}</td>
                                <td class="{{ $td }} text-end tabular-nums">{{ $t['total'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- ⭐ ফাঁক ১০৪ — কাজের লাভ: আয় − যন্ত্রাংশ − মজুরি − প্রণোদনা --}}
        <section data-boxed data-job-profit class="{{ $box }}">
            <h2 class="mb-1 font-semibold">{{ __('service::field.rep_profit') }}</h2>
            <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('service::field.profit_rate', ['rate' => Money::format($profit['rate'])]) }}</p>
            @foreach (['technicians' => 'profit_by_technician', 'types' => 'profit_by_type', 'jobs' => 'profit_lowest'] as $part => $title)
                <h3 class="mt-3 mb-1 text-sm font-semibold">{{ __('service::field.'.$title) }}</h3>
                <table class="w-full text-sm" data-profit-{{ $part }}>
                    <thead>
                        <tr class="text-(--color-ink-muted)">
                            <th class="{{ $td }} text-start">{{ $part === 'jobs' ? __('service::field.job_no') : '' }}</th>
                            @if ($part !== 'jobs')
                                <th class="{{ $td }} text-end">{{ __('service::field.rep_jobs') }}</th>
                            @endif
                            @foreach (['revenue', 'parts', 'labour', 'incentive', 'sublet', 'profit'] as $k)
                                <th class="{{ $td }} text-end">{{ __('service::field.profit_'.$k) }}</th>
                            @endforeach
                            @if ($part !== 'jobs')
                                <th class="{{ $td }} text-end">{{ __('service::field.profit_margin') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                    @forelse ($profit[$part] as $r)
                        <tr class="border-t border-(--color-border)">
                            @if ($part === 'jobs')
                                <td class="{{ $td }}"><a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $r['id']]) }}">{{ $r['no'] }}</a> · {{ $r['device'] }} · {{ $r['technician'] }}</td>
                            @else
                                <td class="{{ $td }}">{{ $r['name'] }}</td>
                                <td class="{{ $td }} text-end">{{ $r['jobs'] }}</td>
                            @endif
                            @foreach (['revenue', 'parts', 'labour', 'incentive', 'sublet', 'profit'] as $k)
                                <td class="{{ $td }} text-end {{ $k === 'profit' && bccomp($r[$k], '0', 4) < 0 ? 'text-(--color-danger)' : '' }}">{{ Money::format($r[$k]) }}</td>
                            @endforeach
                            @if ($part !== 'jobs')
                                <td class="{{ $td }} text-end">{{ $r['margin'] === null ? '—' : $r['margin'].'%' }}</td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="9" class="{{ $td }} text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            @endforeach
            <p class="mt-3 text-sm font-semibold" data-profit-total>{{ __('service::field.profit_profit') }}: ৳{{ Money::format($profit['total']['profit']) }}{{ $profit['total']['margin'] === null ? '' : ' ('.$profit['total']['margin'].'%)' }}</p>
        </section>
    </div>
</x-layouts.app>
