{{--
    ⭐ ডকুমেন্ট ইনবক্স (নমুনা "ডকুমেন্ট ইনবক্স", মালিক "ok", ১ ডিসেম্বর ২০২৬) — অনুমোদনের ইনবক্সের বোর্ড (নমুনা v5, মালিক "ok",
    ২৩ নভেম্বর ২০২৬) হুবহু: মাথার সারিতে রঙিন শিরোনাম · ট্যাব গোনাসহ · মান-বার; বাঁয়ে কাজ ধরে রঙিন বাক্স, ডানে বাছা কাগজ।

    ⓘ কাজের রং অনুমোদনের বোর্ডেরই: অনুমোদন চাই = বেগুনি (note), সই চাই = নীল (delivery), আমাকে শেয়ার করা = সবুজ-নীল (goods),
      মেয়াদের খবর = কমলা (expense)।
    ⓘ প্রতিটা নম্বর, নাম আর মানুষ লিংক (মালিক, ২৩ নভেম্বর ২০২৬); সারির # চাপলে ডানে খোলে (`?open=`)।
--}}
@php
    $tone = ['approve' => 'var(--color-inbox-note)', 'sign' => 'var(--color-inbox-delivery)', 'shared' => 'var(--color-inbox-goods)', 'expiry' => 'var(--color-inbox-expense)'];
    $wait = static function ($at): string {
        if ($at === null) {
            return '—';
        }
        $days = (int) $at->diffInDays(now());
        $hours = (int) $at->diffInHours(now());

        return $days >= 1 ? __('documents::inbox.days', ['count' => $days])
            : ($hours >= 1 ? __('documents::inbox.hours', ['count' => $hours]) : __('documents::inbox.now'));
    };
    $whenText = static function (array $i) use ($wait): string {
        if ($i['kind'] === 'expiry' && $i['due'] !== null) {
            $left = (int) now()->startOfDay()->diffInDays($i['due']->copy()->startOfDay(), false);

            return $left < 0 ? __('documents::inbox.expired_ago', ['count' => -$left]) : __('documents::inbox.days_left', ['count' => $left]);
        }

        return $wait($i['at']);
    };
    $openUrl = fn (array $i) => request()->fullUrlWithQuery(['open' => $i['key']]);
    $docUrl = fn ($d) => route('documents.show', $d);
    $link = fn (?string $text, ?string $url, string $cls = 'inbox-board-link') => $text === null || $text === ''
        ? '—' : ($url ? '<a href="'.e($url).'" class="'.$cls.'">'.e($text).'</a>' : e($text));
    $from = request()->getQueryString() ?? '';
    $serial = 0;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('documents::menu.inbox') }}</x-slot:title>

    <div data-page-kind="approval" data-inbox-board-page data-doc-inbox>
        @if (session('saved'))
            <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
                {{ session('saved') }}
            </div>
        @endif
        <x-ui.errors />

        <x-ui.filter-layout :filters="$facets" form="list-form">
        <div class="inbox-board-headrow" data-inbox-headrow>
            <h1 class="inbox-board-title" data-page-title>{{ __('documents::menu.inbox') }}</h1>
            {{-- ⓘ ছয়টা ট্যাব (অনুমোদনের বোর্ডে চারটা) — সরু পর্দায় দুই সারিতে ভাঙে, পাতা পাশে উপচায় না (gate, ৩৭৫ আর ৭৬৮) --}}
            <nav class="inbox-board-tabs" style="flex-wrap: wrap; max-width: 100%" aria-label="{{ __('documents::inbox.tabs') }}">
                @foreach (\App\Modules\Documents\Http\Controllers\DocumentInboxController::TABS as $key)
                    <a href="{{ route('documents.inbox', array_filter(['tab' => $key !== 'all' ? $key : null])) }}"
                       @class(['inbox-board-tab', 'is-on' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif data-list-tab="{{ $key }}">
                        {{ __('documents::inbox.tab_'.$key) }}
                        <span class="inbox-board-tabcount num">{{ $counts[$key] ?? 0 }}</span>
                    </a>
                @endforeach
            </nav>
            <form id="list-form" method="GET" action="{{ route('documents.inbox') }}" data-inbox-filters
                  class="block overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) inbox-board-filters">
                @if ($tab !== 'all')
                    <input type="hidden" name="tab" value="{{ $tab }}">
                @endif
                <x-ui.toolbar :quiet="['tab', 'open']" :facets="$facets" :export="false" :print="false"
                    :search-placeholder="__('documents::inbox.search')"
                    :sort="['due' => __('documents::inbox.sort_due'), 'newest' => __('core.list_sort.newest'), 'oldest' => __('core.list_sort.oldest')]">
                </x-ui.toolbar>
            </form>
        </div>

        <div class="grid gap-4 inbox-board lg:grid-cols-[minmax(0,1.08fr)_minmax(0,1fr)]" data-inbox-board>
            {{-- ── বাঁয়ে: কাজ ধরে বাক্স ───────────────────────────────── --}}
            <div @class(['min-w-0 inbox-board-left', 'max-lg:hidden' => $picked]) data-inbox-list>
                @if ($rows->isEmpty())
                    <p class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm text-(--color-ink-muted)">
                        {{ __($tab === 'done' ? 'documents::inbox.none_done' : 'documents::inbox.none') }}
                    </p>
                @else
                    <div data-inbox-board-list class="inbox-board-list">
                        <div class="inbox-board-scroll" data-board-scroll>
                            <table class="ui-list inbox-board-table">
                                <thead>
                                    <tr>
                                        <th scope="col" class="inbox-board-tick"><span aria-hidden="true">★</span><span class="sr-only">{{ __('documents::field.favourite') }}</span></th>
                                        <th scope="col" class="inbox-board-serial">#</th>
                                        <th scope="col">{{ __('documents::field.document_no') }}</th>
                                        <th scope="col">{{ __('documents::inbox.document') }}</th>
                                        <th scope="col">{{ __('documents::inbox.from') }}</th>
                                        <th scope="col">{{ __('documents::field.doc_type') }}</th>
                                        <th scope="col" class="text-end">{{ __('documents::field.version') }}</th>
                                        <th scope="col">{{ __('documents::inbox.waited') }}</th>
                                    </tr>
                                </thead>
                                @foreach ($groups as $kind => $items)
                                    <tbody class="inbox-board-group" style="--k: {{ $tone[$kind] }}; --kd: {{ $tone[$kind] }}" data-board-group="{{ $kind }}">
                                        <tr class="inbox-board-head">
                                            <th scope="rowgroup" colspan="8">
                                                <span class="inbox-board-headline">
                                                    <span class="inbox-board-kind">{{ __('documents::inbox.kind_'.$kind) }}</span>
                                                    <span class="inbox-board-count num">{{ __('documents::inbox.count', ['count' => $items->count()]) }}</span>
                                                </span>
                                            </th>
                                        </tr>
                                        @foreach ($items as $item)
                                            @php
                                                $serial++;
                                                $d = $item['document'];
                                                $isOpen = $open !== null && $open['key'] === $item['key'];
                                            @endphp
                                            <tr @class(['inbox-board-row', 'is-even' => $loop->even, 'is-open' => $isOpen]) data-inbox-card="{{ $item['key'] }}"
                                                data-board-open="{{ $openUrl($item) }}" @if ($isOpen) aria-current="true" @endif>
                                                <td class="inbox-board-tick">@include('documents::partials.star', ['document' => $d, 'on' => array_key_exists($d->id, $favourites)])</td>
                                                <td class="inbox-board-serial num"><a href="{{ $openUrl($item) }}" class="inbox-board-open" aria-label="{{ __('documents::inbox.open_row', ['no' => $d->document_no]) }}">{{ $serial }}</a></td>
                                                <td class="num font-semibold">{!! $link($d->document_no, $docUrl($d)) !!}</td>
                                                <td class="inbox-board-cut" title="{{ $d->name }}">{!! $link($d->name, $docUrl($d)) !!}</td>
                                                <td class="inbox-board-cut">{{ $item['from'] ?? __('documents::inbox.from_system') }}</td>
                                                <td class="inbox-board-cut">{{ $choices->typeName($d->doc_type) }}</td>
                                                <td class="num text-end">{{ $d->currentVersion ? 'v'.$d->currentVersion->label() : '—' }}</td>
                                                <td @class(['num', 'inbox-board-late' => $item['late']])>{{ $whenText($item) }}</td>
                                            </tr>
                                        @endforeach
                                        {{-- ⓘ উপমোটের সারি নেই — ডকুমেন্টে টাকা নেই, আর গোনাটা বাক্সের মাথাতেই; ঐ সারির রঙিন সংখ্যা
                                             AA-র নিচে ছিল (axe color-contrast, gate ১ ডিসেম্বর ২০২৬) --}}
                                    </tbody>
                                @endforeach
                            </table>
                        </div>
                        <div class="inbox-board-foot" data-inbox-totals>
                            <p class="inbox-board-total">
                                <span>{{ __($tab === 'done' ? 'documents::inbox.total_done' : 'documents::inbox.total', ['count' => $total]) }}</span>
                                <span class="num">{{ __('documents::inbox.late_count', ['count' => $lateTotal]) }}</span>
                            </p>
                        </div>
                        <x-ui.pager :rows="$page" />
                    </div>
                @endif
            </div>

            {{-- ── ডানে: বাছা কাগজ ─────────────────────────────────────── --}}
            <div @class(['min-w-0 inbox-board-right', 'max-lg:hidden' => ! $picked]) data-inbox-detail>
                @if ($open === null)
                    <p class="rounded-(--radius-card) border border-dashed border-(--color-border) p-6 text-center text-sm text-(--color-ink-muted)">{{ __('documents::inbox.pick') }}</p>
                @else
                    @include('documents::partials.inbox-detail', ['item' => $open, 'tone' => $tone[$open['kind']]])
                @endif
            </div>
        </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
