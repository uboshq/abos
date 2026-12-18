{{-- ⭐ গ্যাপ ৪২ — অর্ডারের সময়রেখা ([[OrderTimeline]]); কেবল পড়া --}}
@php($timeline = app(\App\Modules\Commerce\Services\OrderTimeline::class)->for($order))
@if ($timeline !== [])
    <section data-timeline aria-labelledby="timeline-title" class="space-y-2 border-t border-(--color-border) pt-3">
        <h2 id="timeline-title" class="text-sm font-semibold">{{ __('commerce::timeline.title') }}</h2>
        <ol class="space-y-1 text-sm">
            @foreach ($timeline as $row)
                <li class="flex gap-3" data-kind="{{ $row['kind'] }}">
                    <time datetime="{{ $row['at']->toIso8601String() }}" class="shrink-0 tabular-nums text-(--color-ink-muted)">{{ $row['at']->format('d M Y H:i') }}</time>
                    <span class="min-w-0">{{ $row['text'] }}</span>
                </li>
            @endforeach
        </ol>
    </section>
@endif
