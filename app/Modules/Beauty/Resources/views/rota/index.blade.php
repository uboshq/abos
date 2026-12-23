{{-- ⭐ বিউটি রোস্টার — শাখার সপ্তাহ, কর্মী × দিন ([[RotaController::index()]]); ঘরে চাপলে নিচের ফর্মে সেই কর্মী আর দিন বসে --}}
@php
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $hours = fn (int $m) => intdiv($m, 60).':'.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::rota.title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::rota.title').' · '.($branches[$branchId] ?? '')" :subtitle="__('beauty::rota.week_of', ['date' => $monday->format('d/m/Y')])" />

    <x-ui.errors />
    @can('beauty.rota.manage')
        {{-- ⓘ নকলের ফর্ম টুলবারের বাইরে — টুলবারের ছাঁকনির ফর্মের ভেতরে ফর্ম বসে না; বোতামটা `form=` দিয়ে এটাকেই জমা দেয় --}}
        <form id="rota-copy" method="POST" action="{{ route('beauty.rota.copy') }}" data-rota-copy>@csrf <input type="hidden" name="week" value="{{ $monday->toDateString() }}"></form>
    @endcan

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-rota-week class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::rota.week_of', ['date' => $monday->format('d/m/Y')])" :count="(string) count($grid['people'])" :search="false" :facets="$filters" :density="false" :export="false" :print="false">
                <x-slot:actions>
                    <x-ui.button tone="secondary" :href="route('beauty.rota.index', ['week' => $monday->subWeek()->toDateString()])">{{ __('beauty::rota.prev') }}</x-ui.button>
                    <x-ui.button tone="secondary" :href="route('beauty.rota.index', ['week' => $monday->addWeek()->toDateString()])">{{ __('beauty::rota.next') }}</x-ui.button>
                    @can('beauty.rota.manage')
                        <x-ui.button type="submit" form="rota-copy" tone="secondary">{{ __('beauty::rota.copy') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        @if ($grid['people'] === [])
            <p class="p-4 text-sm text-(--color-ink-muted)">{{ __('beauty::rota.empty') }}</p>
        @else
            {{-- ⓘ সপ্তাহের ছক (কর্মী × দিন), তালিকা নয় — প্রতিটা ঘর নিজেই কাজ: চাপলে নিচের ফর্মে সেই কর্মী আর দিন বসে --}}
            {{-- ⓘ সপ্তাহ সোম থেকে রবি, সবসময় ৭ দিন — কলামের মাপ থিমের ক্লাসে, inline style নয় --}}
            <div class="relative overflow-x-auto" data-rota-scroll>
            <div role="table" aria-label="{{ __('beauty::rota.title') }}" class="grid min-w-[56rem] grid-cols-[minmax(10rem,1.4fr)_repeat(7,minmax(6rem,1fr))_5rem] text-sm">
                <div role="row" class="contents">
                    <div role="columnheader" class="border-b border-(--color-border) px-3 py-2 text-start font-medium">{{ __('beauty::rota.f.professional') }}</div>
                    @foreach ($grid['days'] as $d)
                        <div role="columnheader" class="border-b border-(--color-border) px-3 py-2 text-start font-medium">{{ \Carbon\CarbonImmutable::parse($d)->translatedFormat('D d/m') }}</div>
                    @endforeach
                    <div role="columnheader" class="border-b border-(--color-border) px-3 py-2 text-end font-medium">{{ __('beauty::rota.hours') }}</div>
                </div>
                @foreach ($grid['people'] as $p)
                    <div role="row" class="contents" data-rota-person="{{ $p['id'] }}">
                        <div role="rowheader" class="border-b border-(--color-border) px-3 py-2 font-medium">{{ $p['name'] }}
                            @if ($p['home_branch_id'] !== null && $p['home_branch_id'] !== $branchId)<x-ui.badge tone="info">{{ __('beauty::rota.transfer') }}</x-ui.badge>@endif
                        </div>
                        @foreach ($grid['days'] as $d)
                            @php($cell = $p['cells'][$d])
                            <div role="cell" class="border-b border-(--color-border) px-3 py-2" data-rota-cell="{{ $cell['kind'] }}">
                                <a class="block hover:underline" href="{{ route('beauty.rota.index', ['week' => $monday->toDateString(), 'professional_id' => $p['id'], 'date' => $d]) }}#rota-edit">
                                    @if ($cell['kind'] === 'shift')
                                        <span class="tabular-nums">{{ $cell['start'] }}–{{ $cell['end'] }}</span>
                                        @foreach ($cell['breaks'] as $b)<span class="block text-xs text-(--color-ink-muted)">⏸ {{ $b[0] }}–{{ $b[1] }}</span>@endforeach
                                    @elseif ($cell['kind'] === 'leave')
                                        <x-ui.badge tone="pending">{{ __('beauty::rota.leave') }}</x-ui.badge>
                                    @elseif ($cell['kind'] === 'elsewhere')
                                        <x-ui.badge tone="info">{{ __('beauty::rota.elsewhere') }}</x-ui.badge>
                                    @else
                                        <span class="text-(--color-ink-muted)">{{ __('beauty::rota.off') }}</span>
                                    @endif
                                </a>
                            </div>
                        @endforeach
                        <div role="cell" class="border-b border-(--color-border) px-3 py-2 text-end tabular-nums">{{ $hours($p['minutes']) }}</div>
                    </div>
                @endforeach
            </div>
            </div>
        @endif
    </div>

    </x-ui.filter-layout>

    @can('beauty.rota.manage')
        <section id="rota-edit" data-boxed data-rota-edit class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('beauty::rota.edit') }}</h2>
            <form method="POST" action="{{ route('beauty.rota.save') }}" class="grid gap-3 sm:grid-cols-3" id="rota-form">
                @csrf
                <x-ui.select name="professional_id" :label="__('beauty::rota.f.professional')" :options="$professionals" :selected="old('professional_id', $pick)" required />
                <x-ui.select name="branch_id" :label="__('beauty::rota.f.branch')" :options="$branches" :selected="old('branch_id', $branchId)" required />
                <x-ui.field type="date" name="date" required :value="old('date', $day)" :label="__('beauty::rota.f.date')" />
                <x-ui.field type="time" name="start" required :value="old('start', '10:00')" :label="__('beauty::rota.f.start')" />
                <x-ui.field type="time" name="end" required :value="old('end', '20:00')" :label="__('beauty::rota.f.end')" />
                <x-ui.field name="breaks" maxlength="200" :value="old('breaks')" :label="__('beauty::rota.f.breaks')" :hint="__('beauty::rota.h.breaks')" />
                <p class="text-xs text-(--color-ink-muted) sm:col-span-3">{{ __('beauty::rota.h.transfer') }}</p>
                <div class="flex flex-wrap gap-2 sm:col-span-3">
                    <x-ui.button type="submit" tone="primary">{{ __('beauty::rota.save') }}</x-ui.button>
                    <x-ui.button type="submit" tone="danger" formaction="{{ route('beauty.rota.remove') }}" data-rota-remove>{{ __('beauty::rota.remove') }}</x-ui.button>
                </div>
            </form>
        </section>
    @endcan
</x-layouts.app>
