{{--
    ⭐ রিসেপশনের ক্যালেন্ডার — দিন ধরে, কর্মী ধরে কলাম (মালিকের নমুনা B0, ট্যাব ১)।
    ⓘ রঙের সঙ্গে লেখাও থাকে (অবস্থার নাম কার্ডে) — রং না দেখলেও বোঝা যায় (WCAG 1.4.1)।
--}}
@php
    $tone = ['requested' => 'pending', 'confirmed' => 'success', 'arrived' => 'success', 'in_service' => 'success', 'completed' => 'draft',
        'partly_done' => 'pending', 'no_show' => 'danger', 'cancelled' => 'danger', 'rescheduled' => 'draft'];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.calendar') }}</x-slot:title>

    @canany(['beauty.rota.manage', 'beauty.appointment.create'])
        <div class="mb-3 flex flex-wrap justify-end gap-2">
            @can('beauty.rota.manage')
                <x-ui.button :href="route('beauty.blocks')" tone="secondary" data-calendar-blocks>{{ __('beauty::desk.block.link') }}</x-ui.button>
            @endcan
            @can('beauty.appointment.create')
                {{-- ⭐ "নতুন বুকিং" মেনুর সারি থেকে এখানে আর "+" বোতামে (মালিক, ৩০ ডিসেম্বর ২০২৬) --}}
                <x-ui.button tone="primary" icon="plus" :href="route('beauty.booking.create')" data-calendar-new>{{ __('beauty::menu.new_booking') }}</x-ui.button>
            @endcan
        </div>
    @endcanany

    <x-ui.saved />
    <x-ui.page-header :title="__('beauty::menu.calendar')" :subtitle="$day->translatedFormat('l, j F Y')" />
    <x-ui.errors />

    <div class="mb-3 flex flex-wrap items-center gap-2" data-calendar-bar>
        <a href="{{ route('beauty.calendar', ['date' => $prev, 'by' => $by]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5 text-sm" rel="prev">‹ {{ __('beauty::calendar.prev') }}</a>
        <a href="{{ route('beauty.calendar', ['by' => $by]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5 text-sm">{{ __('beauty::calendar.today') }}</a>
        <a href="{{ route('beauty.calendar', ['date' => $next, 'by' => $by]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5 text-sm" rel="next">{{ __('beauty::calendar.next') }} ›</a>
        {{-- ⭐ দেখার ধরন (পরিকল্পনা §13 সারি ১) — কর্মী ধরে / রুম ধরে / সপ্তাহ / মাস --}}
        <nav class="flex flex-wrap gap-1 text-sm" aria-label="{{ __('beauty::calendar.views') }}" data-calendar-views>
            <a href="{{ route('beauty.calendar', ['date' => $day->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5" @if ($by === 'pro') aria-current="page" @endif>{{ __('beauty::calendar.by_pro') }}</a>
            <a href="{{ route('beauty.calendar', ['date' => $day->toDateString(), 'by' => 'room']) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5" @if ($by === 'room') aria-current="page" @endif>{{ __('beauty::calendar.by_room') }}</a>
            <a href="{{ route('beauty.calendar.range', ['span' => 'week', 'date' => $day->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5">{{ __('beauty::calendar.week') }}</a>
            <a href="{{ route('beauty.calendar.range', ['span' => 'month', 'date' => $day->toDateString()]) }}" class="rounded-(--radius-field) border border-(--color-border) px-3 py-1.5">{{ __('beauty::calendar.month') }}</a>
        </nav>
        <form method="GET" class="flex items-center gap-2">
            <label class="text-sm" for="calendar-date">{{ __('beauty::calendar.go_to') }}</label>
            <x-ui.date name="date" id="calendar-date" :value="$day->toDateString()" />
            @if ($by === 'room') <input type="hidden" name="by" value="room"> @endif
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::calendar.go') }}</x-ui.button>
        </form>
        <span class="ms-auto flex flex-wrap gap-2 text-sm" data-calendar-totals>
            <x-ui.badge tone="info">{{ __('beauty::calendar.bookings', ['n' => $count]) }}</x-ui.badge>
            @if ($unassigned > 0)
                <x-ui.badge tone="pending">{{ __('beauty::calendar.any_pro', ['n' => $unassigned]) }}</x-ui.badge>
            @endif
            @if ($revenue !== null)
                <x-ui.badge tone="success" data-calendar-revenue>{{ __('beauty::calendar.revenue') }}: <x-ui.amount :value="$revenue" /></x-ui.badge>
            @endif
        </span>
    </div>

    @if ($columns->isEmpty())
        <x-ui.empty-state :message="__($by === 'room' ? 'beauty::calendar.no_rooms' : 'beauty::calendar.no_staff')" />
    @else
        <div class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)" data-boxed>
            <div class="grid text-sm" data-calendar-grid
                 style="grid-template-columns: 4.5rem repeat({{ $columns->count() }}, minmax(11rem, 1fr)); grid-template-rows: auto repeat({{ $rows }}, 1.6rem);">
                <div class="sticky top-0 z-10 border-b border-(--color-border) bg-(--color-surface-card)" style="grid-column: 1; grid-row: 1;"></div>
                @foreach ($columns as $i => $col)
                    <div class="sticky top-0 z-10 border-b border-s border-(--color-border) bg-(--color-surface-card) px-2 py-1.5 font-semibold"
                         style="grid-column: {{ $i + 2 }}; grid-row: 1;" data-calendar-pro="{{ $col['id'] }}">
                        {{ $col['name'] }}
                        <span class="block text-xs font-normal text-(--color-ink-muted)">{{ $col['sub'] }}@unless ($col['working']) · {{ __('beauty::calendar.off_today') }}@endunless</span>
                    </div>
                @endforeach

                @foreach ($times as $r => $time)
                    <div class="border-t border-(--color-border) pe-2 text-end text-xs text-(--color-ink-muted)" style="grid-column: 1; grid-row: {{ $r + 2 }};">
                        @if (str_ends_with($time, ':00') || str_ends_with($time, ':30')) {{ $time }} @endif
                    </div>
                    @foreach ($columns as $i => $col)
                        <div class="border-s border-t border-(--color-border) {{ $col['working'] ? '' : 'bg-(--color-surface-muted)' }}" style="grid-column: {{ $i + 2 }}; grid-row: {{ $r + 2 }};"></div>
                    @endforeach
                @endforeach

                @foreach ($columns as $i => $col)
                    @foreach ($col['cards'] as $card)
                        @php($short = $card['span'] <= 2)
                        <article class="relative z-[1] m-0.5 overflow-hidden rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-1.5 text-xs shadow-sm"
                                 style="grid-column: {{ $i + 2 }}; grid-row: {{ $card['start'] }} / span {{ $card['span'] }};"
                                 data-calendar-card="{{ $card['id'] }}" data-state="{{ $card['state'] }}"
                                 title="{{ $card['time'] }} · {{ $card['customer'] }} · {{ $card['service'] }} · {{ __('beauty::calendar.state.'.$card['state']) }}">
                            {{-- ⓘ ১৫ মিনিটের বুকিংয়েও নাম আর সময় পড়া যায় — ছোট কার্ডে এক লাইন; সরানো/বাতিল ⋮ মেনুতে (ডেমো অডিট, CO ২০ ডিসেম্বর ২০২৬) --}}
                            <div class="flex items-start justify-between gap-1">
                                <div class="min-w-0 {{ $short ? 'truncate' : '' }}">
                                    <b>{{ $card['time'] }}</b>
                                    @if ($short)<span class="font-medium"> · {{ $card['customer'] }}</span><span class="sr-only"> · {{ __('beauty::calendar.state.'.$card['state']) }}</span>@endif
                                </div>
                                @if ($card['next'] !== [] && $canMove)
                                    <div class="shrink-0" data-calendar-move>
                                        @include('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::calendarCard($card, $canMove, $canCancel)])
                                    </div>
                                @endif
                            </div>
                            @unless ($short)
                                <x-ui.badge :tone="$tone[$card['state']] ?? 'draft'">{{ __('beauty::calendar.state.'.$card['state']) }}</x-ui.badge>
                                <div class="truncate font-medium">{{ $card['customer'] }}</div>
                                <div class="truncate text-(--color-ink-muted)">{{ $card['service'] }} · {{ __('beauty::calendar.channel.'.$card['channel']) }}</div>
                            @endunless
                        </article>
                    @endforeach
                @endforeach
            </div>
        </div>

        {{-- ⭐ "কারণসহ বদলান" — পাশের ড্রয়ার (`:target`), কার্ডের বাইরে, তাই কেটে যায় না; বন্ধ = "#" --}}
        @if ($canMove)
            @foreach ($columns as $col)
                @foreach ($col['cards'] as $card)
                    @continue ($card['next'] === [])
                    <aside id="move-{{ $card['id'] }}" role="dialog" aria-label="{{ __('beauty::calendar.with_reason') }} — {{ $card['customer'] }}"
                           class="fixed inset-y-0 end-0 z-50 hidden w-full max-w-sm overflow-y-auto border-s border-(--color-border) bg-(--color-surface-card) p-4 shadow-lg target:block" data-calendar-drawer>
                        <div class="mb-3 flex items-start justify-between gap-2">
                            <div>
                                <p class="font-semibold">{{ $card['customer'] }}</p>
                                <p class="text-sm text-(--color-ink-muted)">{{ $card['time'] }} · {{ $card['service'] }}</p>
                            </div>
                            <x-ui.button tone="secondary" href="#">{{ __('beauty::calendar.close') }}</x-ui.button>
                        </div>
                        <form method="POST" action="{{ route('beauty.appointment.move', ['appointment' => $card['id']]) }}" class="space-y-3">
                            @csrf
                            <x-ui.select name="to" :id="'to-'.$card['id']" :label="__('beauty::calendar.move_to')" required
                                :options="collect($card['next'])->reject(fn ($to) => in_array($to, ['cancelled', 'no_show'], true) && ! $canCancel)->mapWithKeys(fn ($to) => [$to => __('beauty::calendar.state.'.$to)])->all()" />
                            <x-ui.field name="reason" :id="'why-'.$card['id']" :label="__('beauty::calendar.reason')" maxlength="300" />
                            <x-ui.button type="submit" tone="primary">{{ __('beauty::calendar.go') }}</x-ui.button>
                        </form>
                    </aside>
                @endforeach
            @endforeach
        @endif

        <p class="mt-2 flex flex-wrap gap-2 text-xs text-(--color-ink-muted)" data-calendar-legend>
            @foreach ($states as $s)
                <x-ui.badge :tone="$tone[$s] ?? 'draft'">{{ __('beauty::calendar.state.'.$s) }}</x-ui.badge>
            @endforeach
        </p>
    @endif
</x-layouts.app>
