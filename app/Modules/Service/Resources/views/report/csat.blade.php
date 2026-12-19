{{-- ⭐ সার্ভিসের ফাঁক 99 — গ্রাহকের মতামত আর অখুশিদের ফোন-ফেরত ([[CsatController]]) --}}
@php
    use Illuminate\Support\HtmlString;

    // ⭐ ফাঁক 167 — মাসে মাসে ধারা
    $trendColumns = [
        ['key' => 'month', 'label' => __('service::field.csat_month'), 'width' => '10rem', 'render' => fn ($m) => $m['month']->translatedFormat('F Y')],
        ['key' => 'count', 'label' => __('service::field.csat_count'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($m) => new HtmlString('<span data-csat-month-count>'.e((string) $m['count']).'</span>')],
        ['key' => 'avg', 'label' => __('service::field.csat_avg'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($m) => (string) ($m['avg'] ?? '—')],
        ['key' => 'score', 'label' => __('service::field.csat_score'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($m) => new HtmlString('<span data-csat-month-score>'.e((string) ($m['score'] ?? '—')).'</span>')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::dates(__('service::field.csat_title')),
        \App\Core\ListFilter\Facets::flag('open', __('service::field.csat_open_only')),
    ]);
    $trendMenu = fn ($m) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build(
        $m['month']->translatedFormat('F Y'), (string) ($m['score'] ?? '—'), null, null));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.csat_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.csat_title')" :subtitle="$from->format('d/m/Y').' – '.$to->format('d/m/Y')" />

    <section data-boxed data-csat class="grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-5">
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.csat_count') }}</div><div class="text-lg font-semibold tabular-nums">{{ $count }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.csat_avg') }}</div><div class="text-lg font-semibold tabular-nums">{{ $avg ?? '—' }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.csat_happy') }}</div><div class="text-lg font-semibold tabular-nums">{{ $happyPct === null ? '—' : $happyPct.'%' }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.csat_unhappy') }}</div><div class="text-lg font-semibold tabular-nums">{{ $unhappyPct === null ? '—' : $unhappyPct.'%' }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.csat_score') }}</div><div class="text-lg font-semibold tabular-nums" data-csat-score>{{ $score ?? '—' }}</div></div>
    </section>

    {{-- ⭐ ফাঁক ১৬৭ — মাসে মাসে ধারা --}}
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-csat-trend class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::field.csat_trend')" :count="(string) count($trend)" :columns="$trendColumns" />
        </form>
        <x-ui.table :row-menu="$trendMenu" :empty="__('service::message.no_rows')" :rows="collect($trend)" :compact="\App\Core\Support\Ui::compact()" :columns="$trendColumns"
                    :row-attributes="fn ($m) => ['data-csat-month' => $m['month']->format('Y-m')]" />
    </div>

    <section data-boxed class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.csat_follow_list') }}</h2>
        @if ($rows->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
        @else
            <ul class="divide-y divide-(--color-border) text-sm">
                @foreach ($rows as $j)
                    <li class="grid gap-2 py-2 lg:grid-cols-2" data-unhappy="{{ $j->id }}">
                        <div>
                            <a class="font-medium text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $j->id]) }}">{{ $j->document_no }}</a>
                            · {{ str_repeat('★', (int) $j->csat_score) }} · {{ $j->customer_name }} {{ $j->customer_phone }}
                            @if ($j->csat_note)<p class="text-(--color-ink-muted)">“{{ $j->csat_note }}”</p>@endif
                            <p class="text-xs text-(--color-ink-muted)">{{ $j->csat_at?->format('d/m H:i') }} · {{ $j->technician?->name() ?? '—' }}</p>
                        </div>
                        <div>
                            @if ($j->csat_followed_at)
                                <p><x-ui.badge tone="success">{{ __('service::field.csat_followed') }}</x-ui.badge> {{ $j->csat_followed_at->format('d/m H:i') }} · {{ $j->csatFollower?->name ?? '—' }} — {{ $j->csat_follow_note }}</p>
                            @endif
                            @can('update', $j)
                                <form method="POST" action="{{ route('service.csat.follow', ['job' => $j->id]) }}" class="mt-1 flex items-end gap-2">
                                    @csrf
                                    <div class="grow"><x-ui.field name="note" :id="'follow_'.$j->id" :label="__('service::field.csat_follow_note')" required /></div>
                                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.csat_follow_save') }}</x-ui.button>
                                </form>
                            @endcan
                        </div>
                    </li>
                @endforeach
            </ul>
            <x-ui.list-totals :rows="$rows" />
            <x-ui.pager :rows="$rows" />
        @endif
    </section>
    </x-ui.filter-layout>
</x-layouts.app>
