{{-- ⭐ ক্যালেন্ডারের সপ্তাহ আর মাস (পরিকল্পনা §13 সারি ১) — দিনে চাপলে সেই দিনের ক্যালেন্ডার --}}
@php
    $weekColumns = [['key' => 'name', 'label' => __('beauty::calendar.professional'), 'render' => fn ($r) => $r['name']]];
    foreach ($days as $i => $d) {
        $weekColumns[] = ['key' => 'd'.$i, 'label' => $d->translatedFormat('D j'), 'numeric' => true,
            'render' => fn ($r) => new \Illuminate\Support\HtmlString($r['cells'][$i]['busy'] === null
                ? '<span class="text-(--color-ink-muted)" data-calendar-cell="'.e($r['cells'][$i]['date']).'">'.e(__('beauty::calendar.off')).'</span>'
                : '<span class="block" data-calendar-cell="'.e($r['cells'][$i]['date']).'">'.e(__('beauty::calendar.n_bookings', ['n' => $r['cells'][$i]['count']])).'</span>'
                    .'<span class="block text-xs '.($r['cells'][$i]['busy'] >= 85 ? 'text-(--color-danger)' : 'text-(--color-ink-muted)').'">'.e(__('beauty::calendar.busy', ['p' => $r['cells'][$i]['busy']])).'</span>')];
    }
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.calendar') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::menu.calendar')"
        :subtitle="$span === 'week' ? __('beauty::calendar.week_title', ['from' => $first->translatedFormat('j M'), 'to' => $last->translatedFormat('j M Y')]) : $first->translatedFormat('F Y')" />

    <div class="mb-3 flex flex-wrap items-center gap-2" data-calendar-bar>
        <a href="{{ route('beauty.calendar.range', ['span' => $span, 'date' => $prev]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5 text-sm" rel="prev">‹ {{ __($span === 'week' ? 'beauty::calendar.prev_week' : 'beauty::calendar.prev_month') }}</a>
        <a href="{{ route('beauty.calendar.range', ['span' => $span]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5 text-sm">{{ __('beauty::calendar.today') }}</a>
        <a href="{{ route('beauty.calendar.range', ['span' => $span, 'date' => $next]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5 text-sm" rel="next">{{ __($span === 'week' ? 'beauty::calendar.next_week' : 'beauty::calendar.next_month') }} ›</a>
        <nav class="flex flex-wrap gap-1 text-sm" aria-label="{{ __('beauty::calendar.views') }}" data-calendar-views>
            <a href="{{ route('beauty.calendar', ['date' => $first->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5">{{ __('beauty::calendar.by_pro') }}</a>
            <a href="{{ route('beauty.calendar', ['date' => $first->toDateString(), 'by' => 'room']) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5">{{ __('beauty::calendar.by_room') }}</a>
            <a href="{{ route('beauty.calendar.range', ['span' => 'week', 'date' => $first->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5" @if ($span === 'week') aria-current="page" @endif>{{ __('beauty::calendar.week') }}</a>
            <a href="{{ route('beauty.calendar.range', ['span' => 'month', 'date' => $first->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5" @if ($span === 'month') aria-current="page" @endif>{{ __('beauty::calendar.month') }}</a>
        </nav>
    </div>

    {{-- ⭐ মালিক ১৯ ডিসেম্বর: নিয়মের তালিকা — ছাঁকনি-বার, টুলবার, ডানে "অ্যাকশন" ⋮, যোগফলের পট্টি --}}
    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::calendar.professional')">
        <form id="list-form" method="GET" class="contents">
            <input type="hidden" name="span" value="{{ $span }}">
            <input type="hidden" name="date" value="{{ $first->toDateString() }}">
            <x-ui.toolbar :title="__('beauty::menu.calendar')" :count="(string) ($span === 'week' ? count($rows) : collect($totals)->sum())"
                :columns="$span === 'week' ? $weekColumns : []" :search-placeholder="__('beauty::calendar.professional')" :facets="$filters" />
        </form>
        @if ($span === 'week')
            <div data-calendar-week>
                <x-ui.table :empty="__('beauty::calendar.no_people')" :rows="$rows" :columns="$weekColumns" :compact="\App\Core\Support\Ui::compact()"
                    :row-menu="fn ($r) => view('beauty::partials.calendar-pro-menu', ['r' => $r, 'first' => $first])" />
            </div>
            <x-ui.list-totals :rows="count($rows)" :totals="collect($days)->map(fn ($d) => ['label' => $d->translatedFormat('D j'), 'value' => (string) $totals[$d->toDateString()]])->all()" />
    @else
        <div class="grid grid-cols-7 gap-1 text-sm" data-calendar-month>
            @foreach (array_slice($days, 0, 7) as $d)
                <div class="px-1 text-center text-xs font-semibold text-(--color-ink-muted)" aria-hidden="true">{{ $d->startOfWeek(\Carbon\CarbonImmutable::SATURDAY)->addDays($loop->index)->translatedFormat('D') }}</div>
            @endforeach
            @for ($pad = 0; $pad < $first->diffInDays($first->startOfWeek(\Carbon\CarbonImmutable::SATURDAY), true); $pad++)
                <div aria-hidden="true"></div>
            @endfor
            @foreach ($days as $d)
                <a href="{{ route('beauty.calendar', ['date' => $d->toDateString()]) }}" data-calendar-day="{{ $d->toDateString() }}"
                   class="flex min-h-16 flex-col rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-1.5 {{ $d->isToday() ? 'ring-2 ring-(--color-brand-600)' : '' }}">
                    <span class="font-semibold">{{ $d->format('j') }}</span>
                    @if ($totals[$d->toDateString()] > 0)
                        <span class="mt-auto text-xs">{{ __('beauty::calendar.n_bookings', ['n' => $totals[$d->toDateString()]]) }}</span>
                    @endif
                </a>
            @endforeach
        </div>
            <x-ui.list-totals :rows="collect($totals)->sum()" />
        @endif
    </x-ui.filter-layout>
</x-layouts.app>
