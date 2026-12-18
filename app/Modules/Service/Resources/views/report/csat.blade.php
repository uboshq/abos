{{-- ⭐ সার্ভিসের ফাঁক ৯৯ — গ্রাহকের মতামত আর অখুশিদের ফোন-ফেরত ([[CsatController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.csat_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.csat_title')" :subtitle="$from->format('d/m/Y').' – '.$to->format('d/m/Y')" />

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div class="w-44"><x-ui.field name="from" type="date" :label="__('service::field.from')" :value="$from->toDateString()" /></div>
        <div class="w-44"><x-ui.field name="to" type="date" :label="__('service::field.to')" :value="$to->toDateString()" /></div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="open" value="1" @checked(request()->boolean('open'))> {{ __('service::field.csat_open_only') }}</label>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    <section data-boxed data-csat class="grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-5">
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.csat_count') }}</div><div class="text-lg font-semibold tabular-nums">{{ $count }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.csat_avg') }}</div><div class="text-lg font-semibold tabular-nums">{{ $avg ?? '—' }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.csat_happy') }}</div><div class="text-lg font-semibold tabular-nums">{{ $happyPct === null ? '—' : $happyPct.'%' }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.csat_unhappy') }}</div><div class="text-lg font-semibold tabular-nums">{{ $unhappyPct === null ? '—' : $unhappyPct.'%' }}</div></div>
        <div><div class="text-xs text-(--color-ink-muted)">{{ __('service::field.csat_score') }}</div><div class="text-lg font-semibold tabular-nums" data-csat-score>{{ $score ?? '—' }}</div></div>
    </section>

    {{-- ⭐ ফাঁক ১৬৭ — মাসে মাসে ধারা --}}
    <section data-boxed data-csat-trend class="mt-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('service::field.csat_trend') }}</h2>
        <table class="w-full text-sm">
            <thead><tr class="text-start text-xs text-(--color-ink-muted)">
                <th class="text-start">{{ __('service::field.csat_month') }}</th><th class="text-end">{{ __('service::field.csat_count') }}</th>
                <th class="text-end">{{ __('service::field.csat_avg') }}</th><th class="text-end">{{ __('service::field.csat_score') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($trend as $m)
                    <tr data-csat-month="{{ $m['month']->format('Y-m') }}" class="border-t border-(--color-border)">
                        <td>{{ $m['month']->translatedFormat('F Y') }}</td><td class="text-end tabular-nums" data-csat-month-count>{{ $m['count'] }}</td>
                        <td class="text-end tabular-nums">{{ $m['avg'] ?? '—' }}</td><td class="text-end tabular-nums" data-csat-month-score>{{ $m['score'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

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
</x-layouts.app>
