{{-- ⭐ আগাম বিক্রির দায়, শাখা ধরে, বাছা দিনের শেষে — খাতার ২১৫৭ আর ২১৫১-এর সাথে পাশাপাশি ([[\App\Modules\Beauty\Reports\BeautyPrepaidReports::liability()]]).
     ⓘ ফারাক ০ মানে খাতা আর আগাম-বইয়ের হিসাব এক; অন্য কিছু হলে লাল। --}}
<section data-boxed data-report-table="liability" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
    <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::report.liability_hint') }}</p>
    @if ($rows === [])
        <x-ui.empty-state :message="__('beauty::report.none')" />
    @else
        <table class="ui-list w-full">
            <thead><tr>
                <th scope="col" class="text-left">{{ __('beauty::report.branch') }}</th>
                @foreach (['package', 'membership', 'wallet', 'gift', 'open', 'ledger_packages', 'diff_packages', 'ledger_wallets', 'diff_wallets'] as $k)
                    <th scope="col" class="text-right">{{ __('beauty::report.'.$k) }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr data-report-row="{{ $r['branch_id'] }}">
                        <td>{{ $r['branch'] }}</td>
                        @foreach (['package', 'membership', 'wallet', 'gift', 'open', 'ledger_packages'] as $k)
                            <td class="text-right tabular-nums">{{ $money($r[$k]) }}</td>
                        @endforeach
                        <td class="text-right tabular-nums {{ bccomp($r['diff_packages'], '0', 2) === 0 ? '' : 'text-(--color-danger) font-semibold' }}" data-diff="packages">{{ $money($r['diff_packages']) }}</td>
                        <td class="text-right tabular-nums">{{ $money($r['ledger_wallets']) }}</td>
                        <td class="text-right tabular-nums {{ bccomp($r['diff_wallets'], '0', 2) === 0 ? '' : 'text-(--color-danger) font-semibold' }}" data-diff="wallets">{{ $money($r['diff_wallets']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="font-semibold">
                <td>{{ __('beauty::report.total') }}</td>
                @foreach (['package', 'membership', 'wallet', 'gift', 'open', 'ledger_packages', 'diff_packages', 'ledger_wallets', 'diff_wallets'] as $k)
                    <td class="text-right tabular-nums" data-total="{{ $k }}">{{ $money($totals[$k]) }}</td>
                @endforeach
            </tr></tfoot>
        </table>
        <x-ui.list-totals :rows="count($rows)" :totals="[
            ['label' => __('beauty::report.open'), 'value' => $money($totals['open'])],
            ['label' => __('beauty::report.diff_packages'), 'value' => $money($totals['diff_packages'])],
            ['label' => __('beauty::report.diff_wallets'), 'value' => $money($totals['diff_wallets'])],
        ]" />
    @endif
</section>
