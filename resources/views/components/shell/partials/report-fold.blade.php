{{--
    ⭐ মডিউলের মেনুর শেষে এক ভাঁজ করা "রিপোর্ট" — মালিক, ৩০ ডিসেম্বর ২০২৬: "শুধুমাত্র রিপোর্ট লিখে … ভিতরে এটা ফোল্ড করা থাকবে"।
    ⓘ চলক সাইডবারের: $fold ([[ReportFold::of()]])। দলের ঘরের গড়ন বাকি দলের মতোই ([[menu-fold.js]] মাথা আর সারি চেনে); প্রথম সারি রিপোর্ট সেন্টার,
      তারপর ভাগের ছোট নাম আর তার রিপোর্ট। ⓘ সারিতে আলাদা চিহ্ন নেই: এক মডিউলে ৮০টা পর্যন্ত, চিহ্ন দিলে প্রতিটা পাতা ভারী হত।
--}}
@php
    $foldColour = \App\Core\Navigation\MenuLook::data()['kinds']['reports'][1] ?? \App\Core\Navigation\MenuLook::NEUTRAL;
    $foldShut = ! $fold['active'];
    $foldRow = fn (bool $on): string => 'rail-item flex min-h-(--rail-item-h) items-center gap-2 px-2.5 text-(length:--rail-item-font) transition-colors '
        .($on ? 'bg-(--rail-item-on-bg) font-semibold text-(--rail-item-on-ink)' : 'text-(--color-ink-body) hover:bg-(--color-surface-hover)');
@endphp
<div class="menu-fold-grp" data-menu-fold-grp="all-reports" data-report-fold>
    <button type="button" class="menu-kind-head menu-fold-head" data-menu-kind="all-reports" data-mc="{{ ltrim($foldColour, '#') }}"
            data-menu-fold="all-reports" @unless ($foldShut) data-menu-fold-here @endunless
            aria-expanded="{{ $foldShut ? 'false' : 'true' }}" x-show="filter === ''">
        <span class="menu-fold-icon" data-menu-fold-tile="{{ $foldColour }}" style="background: {{ $foldColour }}" aria-hidden="true"><x-ui.licon name="chart-column" :size="15" /></span>
        <span class="menu-fold-name">{{ __('report_center.fold') }}</span>
        <svg class="menu-fold-chev" data-menu-fold-chev width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>
    <div class="menu-fold-items" data-menu-fold-items="all-reports">
        @if ($fold['url'] !== null)
            <a href="{{ $fold['url'] }}" x-show="filter === ''" class="{{ $foldRow($fold['here']) }}" data-menu-fold-row="all-reports"
               @if ($fold['here']) aria-current="page" @endif @if ($foldShut) hidden @endif><span class="line-clamp-2 min-w-0 py-1 leading-snug">{{ __('report_center.fold_all') }}</span></a>
        @endif
        @foreach ($fold['sections'] as $section)
            @if (count($fold['sections']) > 1)
                <p class="menu-fold-sub" data-report-fold-section="{{ $section['code'] }}" x-show="filter === ''">{{ $section['title'] }}</p>
            @endif
            @foreach ($section['rows'] as $row)
                <a href="{{ $row['url'] }}" x-show="shows(@js(mb_strtolower($row['label'])))" class="{{ $foldRow((bool) ($row['active'] ?? false)) }}" data-menu-fold-row="all-reports"
                   @if ($row['active'] ?? false) aria-current="page" @endif @if ($foldShut) hidden @endif><span class="line-clamp-2 min-w-0 py-1 leading-snug" title="{{ $row['label'] }}">{{ $row['label'] }}</span></a>
            @endforeach
        @endforeach
    </div>
</div>
