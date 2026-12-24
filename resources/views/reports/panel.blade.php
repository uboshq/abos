{{--
    ⭐ মেনুর পাশের রিপোর্ট-প্যানেল — মালিক, ২৪ ডিসেম্বর ২০২৬ (পথ ক): মডিউলের "রিপোর্ট" চাপলে পাতা না বদলে বাঁ দিক থেকে
    একটা প্যানেল নামে — উপরে খোঁজার ঘর, নিচে এই মডিউলের রিপোর্ট ভাগ করে। ফোনে পুরো পর্দা।

    ⓘ কেবল টুকরো — [[report-finder.js]] `reportPanel()` এনে পাতায় বসায় ([[ReportCenterController::show()]] `?panel=1`)।
    ⓘ জাভাস্ক্রিপ্ট না চললে লিংকটা আগের মতো পুরো পাতা খোলে — কিছুই হারায় না।
    ⛔ "বাকি" লাইন এখানে নয় — প্যানেল কেবল যা খোলে।
--}}
<dialog data-report-panel aria-labelledby="report-panel-title">
    <header class="flex items-center gap-2 border-b border-(--color-border) bg-(--color-section-head) px-4 py-3">
        <h2 id="report-panel-title" class="min-w-0 flex-1 truncate text-base font-semibold">{{ $title }}</h2>
        <a href="{{ $full }}" data-report-panel-page class="shrink-0 text-sm text-(--color-link) hover:underline">{{ __('report_center.open_page') }}</a>
        <button type="button" data-closes aria-label="{{ __('report_center.close') }}"
                class="shrink-0 rounded-(--radius-field) px-2 text-xl leading-none text-(--color-ink-muted) hover:bg-(--color-surface-hover)">×</button>
    </header>

    <div class="border-b border-(--color-border) px-4 py-3">
        <label for="report-panel-find" class="sr-only">{{ __('report_center.search') }}</label>
        <input id="report-panel-find" type="search" autocomplete="off" data-report-finder autofocus
               placeholder="{{ __('report_center.search_hint') }}"
               class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2">
    </div>

    <div class="min-h-0 flex-1 overflow-y-auto px-2 py-3">
        <p class="px-2 text-sm text-(--color-ink-muted)" data-report-none hidden role="status">{{ __('report_center.no_match') }}</p>

        @foreach ($map->sections as $section)
            @php $open = array_values(array_filter($section['items'], fn (array $i): bool => $i['url'] !== null)); @endphp
            @if ($open !== [])
                <section data-map-section="{{ $section['code'] }}" class="mb-3">
                    <h2 class="px-2 pb-1 text-2xs font-semibold text-(--color-ink-muted)">{{ $section['title'] }}</h2>
                    <ul>
                        @foreach ($open as $item)
                            <li data-map-item>
                                <a href="{{ $item['url'] }}" data-map-done
                                   class="block rounded-(--radius-field) px-2 py-1.5 text-sm text-(--color-link) hover:bg-(--color-surface-hover)">{{ $item['label'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endforeach
    </div>
</dialog>
