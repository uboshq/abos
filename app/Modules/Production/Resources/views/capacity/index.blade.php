{{--
    ⭐ ধারণক্ষমতার ক্যালেন্ডার ([[CapacityController]], [[CapacityPlan]]; প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ৩, ২৩ ডিসেম্বর ২০২৬)।
    ⓘ তিন ভাগ: কাজের জায়গা × দিনের ঘর (সপ্তাহ বা মাস; ভরা ≥১০০% লাল, ≥৮৫% হলুদ, বন্ধ ধূসর) · খোলা আদেশ কবে শেষ · বন্ধের দিন।
--}}
@php
    use App\Core\Support\DateFormat;
    use App\Core\Support\Money;

    $noFilters = ['sections' => [], 'count' => 0, 'counted' => false];

    $hours = fn (string $minutes) => Money::quantity(bcdiv($minutes, '60', 4), 1);
    // ⓘ শতাংশ — bcmath-এ অর্ধেক উপরে গোল, float নয়
    $pct = fn (array $c) => bccomp($c['capacity'], '0', 2) > 0 ? (int) bcadd(bcdiv(bcmul($c['used'], '100', 4), $c['capacity'], 4), '0.5', 0) : null;
    $tone = function (array $c) use ($pct): string {
        if ($c['closed']) {
            return bccomp($c['used'], '0', 2) > 0 ? 'full' : 'closed';
        }
        $p = $pct($c) ?? 0;

        return $p >= 100 ? 'full' : ($p >= 85 ? 'busy' : ($p > 0 ? 'some' : 'free'));
    };
    $toneClass = [
        'full' => 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)',
        'busy' => 'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)',
        'some' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
        'free' => 'text-(--color-ink-muted)',
        'closed' => 'bg-(--color-surface-muted) text-(--color-ink-muted)',
    ];
    $today = now()->toDateString();

    $orderColumns = [
        ['key' => 'no', 'label' => __('production::doc.order'), 'width' => '9rem', 'render' => fn ($r) => $r['order']->document_no],
        ['key' => 'product', 'label' => __('production::field.product'), 'width' => '14rem', 'render' => fn ($r) => $r['order']->product?->name()],
        ['key' => 'qty', 'label' => __('production::field.planned_qty'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => Money::quantity((string) $r['order']->planned_qty, 3)],
        ['key' => 'status', 'label' => __('production::field.state'), 'width' => '8rem', 'render' => fn ($r) => __('production::field.status_'.$r['order']->status)],
        ['key' => 'start', 'label' => __('production::field.cap_start'), 'width' => '8rem', 'render' => fn ($r) => DateFormat::format($r['start'])],
        ['key' => 'finish', 'label' => __('production::field.cap_finish'), 'width' => '10rem',
         'render' => fn ($r) => $r['finish'] === null ? __('production::message.cap_not_in_year') : DateFormat::format($r['finish'])],
    ];

    $closureColumns = [
        ['key' => 'on', 'label' => __('production::field.cap_closed_on'), 'width' => '9rem', 'render' => fn ($c) => DateFormat::format($c->closed_on)],
        ['key' => 'center', 'label' => __('production::field.cap_center'), 'width' => '14rem',
         'render' => fn ($c) => $c->work_center_id === null ? __('production::field.cap_whole_factory') : ($c->workCenter?->code.' · '.$c->workCenter?->name())],
        ['key' => 'note', 'label' => __('production::field.note'), 'width' => '16rem', 'render' => fn ($c) => (string) $c->note],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.capacity') }}</x-slot:title>

    <x-ui.page-header :title="__('production::menu.capacity')" :subtitle="__('production::message.cap_lead')" />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <div class="space-y-4" data-capacity>
        {{-- ⓘ সপ্তাহ/মাস আর আগে-পরে --}}
        <nav class="flex flex-wrap items-center gap-2 text-sm" aria-label="{{ __('production::section.cap_grid') }}">
            <a href="{{ route('production.capacity.index', ['view' => $view, 'from' => $prev->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5" data-cap-prev>‹ {{ __('production::field.cap_prev') }}</a>
            <a href="{{ route('production.capacity.index', ['view' => $view]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5">{{ __('production::field.cap_today') }}</a>
            <a href="{{ route('production.capacity.index', ['view' => $view, 'from' => $next->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5" data-cap-next>{{ __('production::field.cap_next') }} ›</a>
            <span class="px-2 font-semibold">{{ DateFormat::format($days[0]) }} – {{ DateFormat::format(end($days)) }}</span>
            <span class="ms-auto inline-flex overflow-hidden rounded-(--radius-field) border border-(--color-border)">
                <a href="{{ route('production.capacity.index', ['view' => 'week', 'from' => $from->toDateString()]) }}" @class(['px-3 py-1.5', 'bg-(--color-surface-muted) font-semibold' => $view === 'week']) @if ($view === 'week') aria-current="page" @endif>{{ __('production::field.cap_week') }}</a>
                <a href="{{ route('production.capacity.index', ['view' => 'month', 'from' => $from->toDateString()]) }}" @class(['px-3 py-1.5', 'bg-(--color-surface-muted) font-semibold' => $view === 'month']) @if ($view === 'month') aria-current="page" @endif>{{ __('production::field.cap_month') }}</a>
            </span>
        </nav>

        <section data-boxed data-cap-grid class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            @if ($rows === [])
                <p class="p-4 text-sm text-(--color-ink-muted)">{{ __('production::message.cap_no_centers') }}</p>
            @else
                <div role="table" aria-label="{{ __('production::section.cap_grid') }}" class="grid text-xs" style="grid-template-columns: 14rem repeat({{ count($days) }}, minmax(4.5rem, 1fr)) 7rem; min-width: 48rem">
                        <div role="row" class="contents">
                            <div role="columnheader" class="sticky start-0 bg-(--color-surface-card) px-3 py-2 text-start">{{ __('production::field.cap_center') }}</div>
                            @foreach ($days as $day)
                                <div role="columnheader" @class(['px-2 py-2 text-center font-medium', 'underline' => $day->toDateString() === $today])>
                                    {{ __('production::field.weekday_'.$day->dayOfWeekIso) }}<br>{{ $day->format('d') }}
                                </div>
                            @endforeach
                            <div role="columnheader" class="px-3 py-2 text-end">{{ __('production::field.cap_total') }}</div>
                        </div>
                        @foreach ($rows as $id => $row)
                            @php
                                $usedSum = array_reduce($row['cells'], fn ($s, $c) => bcadd($s, $c['used'], 2), '0');
                                $capSum = array_reduce($row['cells'], fn ($s, $c) => bcadd($s, $c['capacity'], 2), '0');
                            @endphp
                            <div role="row" class="contents" data-cap-row="{{ $row['center']->code }}">
                                <div role="rowheader" class="sticky start-0 bg-(--color-surface-card) px-3 py-2 text-start font-medium border-t border-(--color-border)">
                                    {{ $row['center']->code }} · {{ $row['center']->name() }}
                                    <span class="block font-normal text-(--color-ink-muted)">{{ $hours($row['center']->minutesOn(now()->startOfWeek()->next(\Carbon\CarbonInterface::MONDAY))) }}h {{ __('production::field.cap_day') }}</span>
                                </div>
                                @foreach ($row['cells'] as $d => $cell)
                                    @php
                                        $t = $tone($cell);
                                        $p = $pct($cell);
                                        $tip = collect($cell['orders'])->map(fn ($m, $no) => (isset($visibleNos[$no]) ? $no : __('production::field.cap_other_branch')).': '.$hours($m).'h')->implode(' · ');
                                    @endphp
                                    <div role="cell" class="p-1 text-center border-t border-(--color-border)">
                                        <div class="rounded-(--radius-field) px-1 py-1.5 {{ $toneClass[$t] }}" data-cap-cell="{{ $d }}" data-cap-tone="{{ $t }}"
                                             title="{{ $tip }}">
                                            @if ($cell['closed'] && bccomp($cell['used'], '0', 2) <= 0)
                                                {{ __('production::field.cap_closed') }}
                                            @else
                                                {{ $hours($cell['used']) }}/{{ $hours($cell['capacity']) }}h
                                                @if ($p !== null)<span class="block opacity-80">{{ $p }}%</span>@endif
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                                <div role="cell" class="px-3 py-2 text-end tabular-nums border-t border-(--color-border)">{{ $hours($usedSum) }}/{{ $hours($capSum) }}h</div>
                            </div>
                        @endforeach
                </div>
                <p class="px-3 py-2 text-xs text-(--color-ink-muted)">{{ __('production::message.cap_past_note') }}</p>
            @endif
        </section>

        {{-- ⓘ বাড়ির তালিকার ফ্রেম (EveryProductionListHasItsFilterBarAndActionMenuTest) — ছাঁকনির কিছু নেই, জানালা উপরের ক্যালেন্ডারেই --}}
        <x-ui.filter-layout :filters="$noFilters" form="cap-orders" :noun="__('production::section.cap_orders')">
        <div data-boxed data-cap-orders class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :title="__('production::section.cap_orders')" :count="(string) count($orders)" :columns="$orderColumns" :search="false" :filter="false" />
            <x-ui.table :rows="$orders" :columns="$orderColumns" :empty="__('production::message.cap_no_orders')"
                        :row-menu="fn ($r) => view('production::partials.row-menu', ['items' => \App\Modules\Production\Support\ProductionRowMenu::order($r['order'])])" />
        </div>
        </x-ui.filter-layout>

        <x-ui.filter-layout :filters="$noFilters" form="cap-closures" :noun="__('production::section.cap_closures')">
        <div data-boxed data-cap-closures class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :title="__('production::section.cap_closures')" :count="(string) $closures->count()" :columns="$closureColumns" :search="false" :filter="false" />
            <x-ui.table :rows="$closures" :columns="$closureColumns" :empty="__('production::message.cap_no_closures')"
                        :row-menu="fn ($c) => view('production::partials.row-menu', ['items' => \App\Modules\Production\Support\ProductionRowMenu::closure($c)])" />
            @can('production.bom.manage')
                <form method="POST" action="{{ route('production.capacity.close') }}" class="grid gap-3 border-t border-(--color-border) p-4 sm:grid-cols-4" data-cap-close-form>
                    @csrf
                    <input type="hidden" name="view" value="{{ $view }}">
                    <input type="hidden" name="from" value="{{ $from->toDateString() }}">
                    <x-ui.field name="closed_on" type="date" :label="__('production::field.cap_closed_on')" :value="old('closed_on')" :min="$today" required />
                    <x-ui.select name="work_center_id" :label="__('production::field.cap_center')"
                                 :options="['' => __('production::field.cap_whole_factory')] + $centers->mapWithKeys(fn ($c) => [$c->id => $c->code.' · '.$c->name()])->all()"
                                 :selected="old('work_center_id', '')" />
                    <x-ui.field name="note" :label="__('production::field.note')" :value="old('note')" maxlength="200" />
                    <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('production::action.cap_close_day') }}</x-ui.button></div>
                </form>
            @endcan
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
