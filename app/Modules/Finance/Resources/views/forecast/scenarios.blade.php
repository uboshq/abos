{{--
    ⭐ পূর্বাভাসের দৃশ্যপট — একই কাগজ, তিন রকম অনুমান, 13 সপ্তাহ (ফিন্যান্সের মানচিত্র §২৩; [[CashForecast::scenarios()]], ২ জানুয়ারি ২০২৭)।
--}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format($v);
    $names = array_keys($assumptions);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('finance::forecast.scenarios') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('finance::forecast.scenarios')" :subtitle="__('finance::forecast.scenarios_note')" />
    </x-slot:header>

    <x-ui.errors />

    <div class="mb-4 grid gap-3 lg:grid-cols-3">
        @foreach ($result['scenarios'] as $name => $one)
            <section data-boxed data-scenario="{{ $name }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="font-semibold">{{ __('finance::forecast.scenario_'.$name) }}</h2>
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('finance::forecast.lowest') }} · {{ \App\Core\Support\DateFormat::format($one['lowest']['to']) }}</p>
                <p class="text-lg">@include('finance::forecast.partials.closing', ['amount' => $one['lowest']['closing']])</p>
                <p data-scenario-needed class="text-xs">
                    {{ bccomp($one['needed'], '0', 2) > 0 ? __('finance::forecast.needed', ['amount' => $money($one['needed'])]) : __('finance::forecast.enough') }}
                </p>
            </section>
        @endforeach
    </div>

    <form method="GET" data-scenario-form class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 print-hide">
        <div class="mb-3 grid gap-3 lg:grid-cols-2">
            <x-ui.field name="monthly_costs" type="number" step="0.01" min="0" :label="__('finance::forecast.monthly_costs')" :hint="__('finance::forecast.monthly_costs_hint')" :value="$costs" />
            <x-ui.field name="monthly_sales" type="number" step="0.01" min="0" :label="__('finance::forecast.monthly_sales')" :hint="__('finance::forecast.monthly_sales_hint')" :value="$sales" />
        </div>
        <div class="overflow-x-auto">
            <table class="ui-grid w-full text-sm">
                <thead class="bg-(--color-section-head)">
                    <tr>
                        <th class="text-start font-semibold">{{ __('finance::forecast.assumption') }}</th>
                        @foreach ($names as $name)
                            <th class="text-end font-semibold">{{ __('finance::forecast.scenario_'.$name) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach (['on_time', 'overdue', 'late', 'cost'] as $what)
                        <tr class="border-t border-(--color-border)">
                            <th scope="row" class="text-start font-medium">{{ __('finance::forecast.'.$what) }}</th>
                            @foreach ($names as $name)
                                <td class="text-end">
                                    <x-ui.field :cell="true" :id="$what.'-'.$name" :name="$what.'['.$name.']'" :error-key="$what.'.'.$name" type="number" :step="$what === 'late' ? '1' : '0.01'"
                                        :label="__('finance::forecast.'.$what).' — '.__('finance::forecast.scenario_'.$name)" :value="$assumptions[$name][$what]" />
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-3"><x-ui.button type="submit" tone="secondary">{{ __('core.action.apply') }}</x-ui.button></div>
    </form>

    <section data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <h2 class="flex flex-wrap items-baseline justify-between gap-2 border-b border-(--color-border) bg-(--color-section-head) px-4 py-3 font-semibold">
            <span>{{ __('finance::forecast.opening') }}</span>
            <span class="num">{{ $money($result['opening']) }}</span>
        </h2>
        <div class="overflow-x-auto">
            <table class="ui-grid w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-start font-semibold">{{ __('finance::forecast.week') }}</th>
                        @foreach ($names as $name)
                            <th class="text-end font-semibold">{{ __('finance::forecast.scenario_'.$name) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($result['scenarios']['base']['weeks'] as $i => $week)
                        <tr data-scenario-week="{{ $i + 1 }}" class="border-t border-(--color-border)">
                            <th scope="row" class="text-start font-medium">{{ \App\Core\Support\DateFormat::format($week['from']) }} – {{ \App\Core\Support\DateFormat::format($week['to']) }}</th>
                            @foreach ($names as $name)
                                <td class="text-end">@include('finance::forecast.partials.closing', ['amount' => $result['scenarios'][$name]['weeks'][$i]['closing']])</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="border-t border-(--color-border) px-4 py-3 text-xs text-(--color-ink-muted)">{{ __('finance::forecast.scenarios_caveat') }}</p>
    </section>
</x-layouts.app>
