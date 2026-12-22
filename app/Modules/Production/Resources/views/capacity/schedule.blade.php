{{--
    ⭐ সময়সূচি (Gantt) — [[CapacityController::schedule()]]; প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬।
    ⓘ সারি = খোলা আদেশ, ঘর = দিন; ধাপ যে দিনগুলোতে চলে সেখানে তার কাজের জায়গার রঙ আর কোড। এক বছরে শেষ না হলে সারির শেষে লাল।
    ⓘ রঙ তৈরি করা নয় — দলের ছয় ব্যাজের রঙ পালা করে (নতুন CSS নয়)।
--}}
@php
    use App\Core\Support\DateFormat;

    $palette = [
        'bg-(--color-badge-info-bg) text-(--color-badge-info-ink)',
        'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
        'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)',
        'bg-(--color-badge-pending-bg) text-(--color-badge-pending-ink)',
        'bg-(--color-badge-draft-bg) text-(--color-badge-draft-ink)',
    ];
    $colour = fn (string $code) => $palette[array_search($code, $codes, true) % count($palette)];
    $today = now()->toDateString();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('production::menu.schedule') }}</x-slot:title>

    <x-ui.page-header :title="__('production::menu.schedule')" :subtitle="__('production::message.gantt_lead')" />

    <div class="space-y-4" data-gantt>
        <nav class="flex flex-wrap items-center gap-2 text-sm" aria-label="{{ __('production::menu.schedule') }}">
            <a href="{{ route('production.capacity.schedule', ['weeks' => $weeks, 'from' => $prev->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5">‹ {{ __('production::field.cap_prev') }}</a>
            <a href="{{ route('production.capacity.schedule', ['weeks' => $weeks]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5">{{ __('production::field.cap_today') }}</a>
            <a href="{{ route('production.capacity.schedule', ['weeks' => $weeks, 'from' => $next->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5">{{ __('production::field.cap_next') }} ›</a>
            <span class="px-2 font-semibold">{{ DateFormat::format($days[0]) }} – {{ DateFormat::format(end($days)) }}</span>
            <span class="ms-auto inline-flex overflow-hidden rounded-(--radius-field) border border-(--color-border)">
                @foreach ([2, 4] as $w)
                    <a href="{{ route('production.capacity.schedule', ['weeks' => $w, 'from' => $from->toDateString()]) }}" @class(['px-3 py-1.5', 'bg-(--color-surface-muted) font-semibold' => $weeks === $w]) @if ($weeks === $w) aria-current="page" @endif>{{ __('production::field.gantt_weeks', ['n' => $w]) }}</a>
                @endforeach
            </span>
        </nav>

        @if ($codes !== [])
            <p class="flex flex-wrap items-center gap-2 text-xs" data-gantt-legend>
                <span class="text-(--color-ink-muted)">{{ __('production::field.gantt_legend') }}:</span>
                @foreach ($codes as $code)
                    <span class="rounded-(--radius-field) px-2 py-0.5 {{ $colour($code) }}">{{ $code }}</span>
                @endforeach
            </p>
        @endif

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            @if ($rows === [])
                <p class="p-4 text-sm text-(--color-ink-muted)">{{ __('production::message.gantt_none') }}</p>
            @else
                <div role="table" aria-label="{{ __('production::menu.schedule') }}" class="grid text-xs" style="grid-template-columns: 14rem repeat({{ count($days) }}, minmax(3rem, 1fr)) 9rem; min-width: 48rem">
                        <div role="row" class="contents">
                            <div role="columnheader" class="sticky start-0 bg-(--color-surface-card) px-3 py-2 text-start">{{ __('production::doc.order') }}</div>
                            @foreach ($days as $day)
                                <div role="columnheader" @class(['px-1 py-2 text-center font-medium', 'underline' => $day->toDateString() === $today])>
                                    {{ __('production::field.weekday_'.$day->dayOfWeekIso) }}<br>{{ $day->format('d') }}
                                </div>
                            @endforeach
                            <div role="columnheader" class="px-3 py-2 text-start">{{ __('production::field.cap_finish') }}</div>
                        </div>
                        @foreach ($rows as $r)
                            <div role="row" class="contents" data-gantt-row="{{ $r['order']->document_no }}">
                                <div role="rowheader" class="sticky start-0 bg-(--color-surface-card) px-3 py-2 text-start font-medium border-t border-(--color-border)">
                                    <a href="{{ route('production.order.show', $r['order']) }}" class="text-(--color-link) underline">{{ $r['order']->document_no }}</a>
                                    <span class="block font-normal text-(--color-ink-muted)">{{ $r['order']->product?->name() }} · {{ __('production::field.status_'.$r['order']->status) }}</span>
                                </div>
                                @foreach ($days as $day)
                                    @php
                                        $d = $day->toDateString();
                                        $on = array_values(array_filter($r['steps'], fn ($s) => $s['from'] !== null && $s['from'] <= $d && ($s['to'] ?? '9999-12-31') >= $d));
                                    @endphp
                                    <div role="cell" class="p-0.5 text-center border-t border-(--color-border)">
                                        @foreach ($on as $s)
                                            <span class="block rounded-(--radius-field) px-1 py-1 {{ $colour($s['code']) }}" data-gantt-cell="{{ $d }}" data-gantt-step="{{ $s['code'] }}">{{ $s['code'] }}</span>
                                        @endforeach
                                    </div>
                                @endforeach
                                <div role="cell" @class(['border-t border-(--color-border)', 'px-3 py-2', 'text-(--color-danger)' => $r['finish'] === null])>
                                    {{ $r['finish'] === null ? __('production::message.cap_not_in_year') : DateFormat::format($r['finish']) }}
                                </div>
                            </div>
                        @endforeach
                </div>
            @endif
        </section>
    </div>
</x-layouts.app>
