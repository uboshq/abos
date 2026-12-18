{{-- ⭐ CRM তৃতীয় ফাঁক ১৩ — কাজের লক্ষ্য আর লিডারবোর্ড ([[GoalController]], [[ActivityGoals]]) --}}
@php
    $ym = $month->format('Y-m');
    $metrics = \App\Modules\Crm\Services\ActivityGoals::METRICS;
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::goal.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::goal.title') . ' · ' . $month->format('M Y')" :subtitle="__('crm::goal.title_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <x-ui.errors />

    <form method="GET" action="{{ route('crm.goal.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-ui.month name="month" :value="$ym" />
        <x-ui.button type="submit" tone="secondary">{{ __('crm::goal.show') }}</x-ui.button>
    </form>

    @if (! $canManage && $place['rank'] !== null)
        <p class="mb-3 text-sm" data-goal-place>{{ __('crm::goal.your_place', ['rank' => $place['rank'], 'of' => $place['of']]) }}</p>
    @endif

    <section data-boxed class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="ui-list w-full text-sm" data-goal-board>
            <thead>
                <tr>
                    <th scope="col" class="text-right">#</th>
                    <th scope="col" class="text-left">{{ __('crm::goal.person') }}</th>
                    @foreach ($metrics as $metric)
                        <th scope="col" class="text-right">{{ __('crm::goal.metrics.' . $metric) }}</th>
                    @endforeach
                    <th scope="col" class="text-right">{{ __('crm::goal.overall') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td class="text-right tabular-nums">{{ $row['rank'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        @foreach ($metrics as $metric)
                            <td class="text-right tabular-nums">{{ $row['actual'][$metric] }}@if ($row['target'][$metric] !== null)<span class="text-(--color-ink-muted)"> / {{ $row['target'][$metric] }}</span>@endif</td>
                        @endforeach
                        <td class="text-right tabular-nums">{{ $row['percent'] === null ? '—' : $row['percent'] . '%' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" colspan="2" class="text-left">{{ __('crm::goal.total') }}</th>
                    @foreach ($metrics as $metric)
                        <td class="text-right font-semibold tabular-nums">{{ $totals[$metric] }}</td>
                    @endforeach
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </section>

    @if ($canManage && $editable)
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 font-semibold">{{ __('crm::goal.set_title') }}</h2>
            <form method="POST" action="{{ route('crm.goal.set') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <input type="hidden" name="month" value="{{ $ym }}">
                <x-ui.select name="user_id" id="goal-user" :label="__('crm::goal.person')" :options="$people" />
                <x-ui.select name="metric" id="goal-metric" :label="__('crm::goal.metric')"
                             :options="collect($metrics)->mapWithKeys(fn ($m) => [$m => __('crm::goal.metrics.' . $m)])->all()" required />
                <x-ui.field name="target" id="goal-target" type="number" :label="__('crm::goal.target')" min="0" max="100000" required />
                <x-ui.button type="submit" tone="primary">{{ __('crm::goal.save') }}</x-ui.button>
            </form>
        </section>
    @endif
</x-layouts.app>
