{{--
    ⭐ রিটেইল রিপোর্ট — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২, পর্দা ৫: "পৃথিবীতে যত টাইপের রিপোর্ট আছে সব")।
    দোকানের চোখে ভাগ, প্রতিটা ভাগ একটা কার্ড; প্রতিটা সারি খোলে।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::reports.title') }}</x-slot:title>

    <div data-retail-reports class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 data-page-title class="text-xl font-semibold">{{ __('pos::reports.title') }}</h1>
            <span data-retail-report-count class="rounded-full bg-(--color-brand-50) px-2.5 py-0.5 text-xs font-semibold text-(--color-brand-700)">{{ __('pos::reports.count', ['n' => $count]) }}</span>
            <form method="GET" action="{{ route('pos.reports') }}" role="search" class="flex min-w-64 flex-1 items-center gap-2">
                <label for="retail-report-q" class="sr-only">{{ __('pos::reports.search') }}</label>
                <input id="retail-report-q" type="search" name="q" value="{{ $search }}" placeholder="{{ __('pos::reports.search') }}"
                       class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5">
                <x-ui.button type="submit">{{ __('pos::reports.find') }}</x-ui.button>
            </form>
            <a href="{{ route('reports.center') }}" class="text-sm font-medium text-(--color-brand-700) underline">{{ __('pos::reports.center') }}</a>
        </div>

        @if ($groups === [])
            <p data-retail-reports-empty class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6 text-(--color-ink-muted)">
                {{ $search !== '' ? __('pos::reports.none_found', ['q' => $search]) : __('pos::reports.none') }}</p>
        @else
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($groups as $group)
                    <section data-report-group="{{ $group['key'] }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                        <h2 class="mb-2 flex items-center gap-2 text-base font-semibold">{{ $group['title'] }}
                            <span class="ms-auto text-xs font-medium text-(--color-ink-muted)">{{ count($group['items']) }}</span></h2>
                        <ul class="divide-y divide-dashed divide-(--color-border) text-sm">
                            @foreach ($group['items'] as $item)
                                <li class="flex items-center gap-2 py-1.5">
                                    <a href="{{ $item['url'] }}" data-report-link class="text-(--color-brand-700) hover:underline">{{ $item['label'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts.app>
