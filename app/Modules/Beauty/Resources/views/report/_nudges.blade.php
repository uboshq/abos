{{-- ⭐ B4 — তাগিদের ফল: কোন ধরনে কতজনকে গেল আর কতজন ফিরলেন ([[\App\Modules\Beauty\Reports\BeautyReports::nudges()]]). --}}
<section data-boxed data-report-table="nudges" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
    <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::report.nudges_hint', ['days' => \App\Modules\Beauty\Reports\BeautyReports::NUDGE_RETURN_DAYS]) }}</p>
    @if ($rows === [])
        <x-ui.empty-state :message="__('beauty::report.none')" />
    @else
        <table class="ui-list w-full">
            <thead><tr>
                <th scope="col" class="text-left">{{ __('beauty::report.nudge_kind') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.nudge_sent') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.nudge_no_consent') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.nudge_skipped') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.nudge_guests') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.nudge_came_back') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.nudge_rate') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr data-report-row="{{ $r['kind'] }}">
                        <td>{{ __('beauty::retention.kind.'.$r['kind']) }}</td>
                        <td class="text-right tabular-nums">{{ $r['sent'] }}</td>
                        <td class="text-right tabular-nums">{{ $r['no_consent'] }}</td>
                        <td class="text-right tabular-nums">{{ $r['skipped'] }}</td>
                        <td class="text-right tabular-nums">{{ $r['guests'] }}</td>
                        <td class="text-right tabular-nums font-semibold" data-nudge-came-back>{{ $r['came_back'] }}</td>
                        <td class="text-right tabular-nums">{{ $r['rate'] }}%</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="font-semibold">
                <td>{{ __('beauty::report.total') }}</td>
                <td class="text-right tabular-nums">{{ $totals['sent'] }}</td>
                <td class="text-right tabular-nums">{{ $totals['no_consent'] }}</td>
                <td class="text-right tabular-nums">{{ $totals['skipped'] }}</td>
                <td class="text-right tabular-nums">{{ $totals['guests'] }}</td>
                <td class="text-right tabular-nums">{{ $totals['came_back'] }}</td>
                <td class="text-right tabular-nums">{{ \App\Modules\Beauty\Reports\BeautyReports::percent($totals['came_back'], $totals['guests']) }}%</td>
            </tr></tfoot>
        </table>
        <x-ui.list-totals :rows="count($rows)" :totals="collect($totals)->map(fn ($v, $k) => ['label' => __('beauty::report.nudge_'.$k), 'value' => (string) $v])->values()->all()" />
    @endif
</section>
