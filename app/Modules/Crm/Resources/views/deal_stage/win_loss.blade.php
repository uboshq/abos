{{--
    হার-জিত — সময়ের ভিতরে বন্ধ হওয়া সুযোগ, হারের কারণ, ধাপে গড় দিন ([[StageGates]]); দেখার দেয়াল মেনে।
--}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::stage.win_loss') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::stage.win_loss')" :subtitle="__('crm::stage.win_loss_note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="GET" action="{{ route('crm.deal_stage.win_loss') }}" class="mb-4 flex flex-wrap items-end gap-3">
        <x-ui.field name="from" type="date" :label="__('crm::stage.period_from')" :value="$from->toDateString()" />
        <x-ui.field name="to" type="date" :label="__('crm::stage.period_to')" :value="$to->toDateString()" />
        <x-ui.button type="submit" tone="secondary">{{ __('crm::stage.show') }}</x-ui.button>
        @can('crm.stage_rule.manage')
            <x-ui.button tone="secondary" :href="route('crm.deal_stage.rules')">{{ __('crm::stage.rules') }}</x-ui.button>
        @endcan
    </form>

    <section data-boxed data-win-loss class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::stage.won') }}</p>
            <p class="font-semibold tabular-nums" data-won>{{ $report['won'] }} · {{ $fieldGuard->money($report['won_value']) }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::stage.lost') }}</p>
            <p class="font-semibold tabular-nums" data-lost>{{ $report['lost'] }} · {{ $fieldGuard->money($report['lost_value']) }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::stage.rate') }}</p>
            <p class="font-semibold tabular-nums" data-rate>{{ $report['rate'] === null ? '—' : $report['rate'] . '%' }}</p>
        </div>
    </section>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::stage.reasons') }}</h2>
        @if ($report['reasons'] === [])
            <x-ui.empty-state :message="__('crm::stage.reasons_none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::stage.reason') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::stage.count') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::stage.value') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['reasons'] as $row)
                        <tr data-reason>
                            <td>{{ $row['reason'] }}</td>
                            <td class="text-right tabular-nums">{{ $row['count'] }}</td>
                            <td class="text-right tabular-nums">{{ $fieldGuard->money($row['value']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::stage.days_by_stage') }}</h2>
        @if ($report['stages'] === [])
            <x-ui.empty-state :message="__('crm::stage.days_none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::stage.stage') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::stage.moves') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::stage.avg_days') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['stages'] as $row)
                        <tr>
                            <td>{{ $row['stage'] }}</td>
                            <td class="text-right tabular-nums">{{ $row['moves'] }}</td>
                            <td class="text-right tabular-nums">{{ $row['days'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</x-layouts.app>
