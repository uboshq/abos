{{-- ⭐ CRM পঞ্চম ফাঁক ৩৪ — কোহর্ট রিপোর্ট ([[CohortController]], [[Cohort]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::cohort.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::cohort.title')" :subtitle="__('crm::cohort.title_note')" />
    </x-slot:header>

    <nav class="mb-4 flex flex-wrap gap-4 text-sm" aria-label="{{ __('crm::cohort.span') }}">
        @foreach (\App\Modules\Crm\Services\Cohort::SPANS as $s)
            <a href="{{ route('crm.cohort.index', ['months' => $s]) }}" @class(['underline', 'font-semibold' => $s === $span]) @if ($s === $span) aria-current="page" @endif>{{ __('crm::cohort.months', ['n' => $s]) }}</a>
        @endforeach
    </nav>

    @if (! $report['on'])
        <x-ui.empty-state :message="__('crm::cohort.sales_off')" />
    @else
        <section data-boxed data-cohort-totals class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::cohort.new_customers') }}</p><p class="font-semibold tabular-nums">{{ $report['totals']['customers'] }}</p></div>
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::cohort.came_back') }}</p><p class="font-semibold tabular-nums">{{ $report['totals']['came_back'] }}</p></div>
            <div><p class="text-xs text-(--color-ink-muted)">{{ __('crm::cohort.came_back_pct') }}</p><p class="font-semibold tabular-nums">{{ $report['totals']['pct'] }}%</p></div>
        </section>

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($report['totals']['customers'] === 0)
                <x-ui.empty-state :message="__('crm::cohort.none')" />
            @else
                <table class="ui-grid w-full text-sm">
                    <thead>
                        <tr>
                            <th scope="col" class="text-left">{{ __('crm::cohort.first_month') }}</th>
                            <th scope="col" class="text-right">{{ __('crm::cohort.size') }}</th>
                            @for ($k = 1; $k < $span; $k++)
                                <th scope="col" class="text-right">{{ __('crm::cohort.after', ['n' => $k]) }}</th>
                            @endfor
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['rows'] as $row)
                            <tr data-cohort-row="{{ $row['month'] }}">
                                <th scope="row" class="text-left">{{ $row['month'] }}</th>
                                <td class="text-right tabular-nums">{{ $row['size'] }}</td>
                                @foreach (array_slice($row['cells'], 1) as $cell)
                                    <td class="text-right tabular-nums">
                                        @if ($cell !== null && $row['size'] > 0)
                                            <span title="{{ $cell['n'] }}">{{ $cell['pct'] }}%</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endif
</x-layouts.app>
