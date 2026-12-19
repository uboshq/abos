{{-- ⭐ অতিথির জীবনভর মূল্য (পরিকল্পনার সারি ৭৯) — বাছা দিন পর্যন্ত, সবচেয়ে বেশি যিনি দিয়েছেন তিনি আগে
     ([[\App\Modules\Beauty\Reports\BeautyReports::guests()]]). --}}
<section data-boxed data-report-table="guests" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
    <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::report.guests_value_hint', ['n' => \App\Modules\Beauty\Reports\BeautyReports::GUEST_ROWS]) }}</p>
    @if ($rows === [])
        <x-ui.empty-state :message="__('beauty::report.none')" />
    @else
        <table class="ui-list w-full">
            <thead><tr>
                <th scope="col" class="text-left">{{ __('beauty::report.customer') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.visits') }}</th>
                <th scope="col" class="text-left">{{ __('beauty::report.first_visit') }}</th>
                <th scope="col" class="text-left">{{ __('beauty::report.last_visit') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.guest_bills') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.guest_returns') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.guest_prepaid') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.guest_value') }}</th>
                <th scope="col" class="text-right">{{ __('beauty::report.guest_average') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($rows as $r)
                    <tr data-report-row="{{ $r['customer_key'] ?? $r['customer_id'] }}">
                        <td>
                            @if ($r['customer_key'] !== null)
                                <a href="{{ route('beauty.customer.show', $r['customer_key']) }}" class="underline">{{ $r['customer'] }}</a>
                            @else
                                {{ $r['customer'] }}
                            @endif
                        </td>
                        <td class="text-right tabular-nums">{{ $r['visits'] }}</td>
                        <td>{{ $r['first'] !== null ? \Carbon\CarbonImmutable::parse($r['first'])->format('d/m/Y') : '—' }}</td>
                        <td>{{ $r['last'] !== null ? \Carbon\CarbonImmutable::parse($r['last'])->format('d/m/Y') : '—' }}</td>
                        <td class="text-right tabular-nums">{{ $money($r['bills']) }}</td>
                        <td class="text-right tabular-nums">{{ $money($r['returns']) }}</td>
                        <td class="text-right tabular-nums">{{ $money($r['prepaid']) }}</td>
                        <td class="text-right tabular-nums font-semibold" data-guest-value>{{ $money($r['value']) }}</td>
                        <td class="text-right tabular-nums">{{ $money($r['average']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="font-semibold">
                <td>{{ __('beauty::report.total') }}</td>
                <td class="text-right tabular-nums">{{ array_sum(array_column($rows, 'visits')) }}</td>
                <td></td>
                <td></td>
                <td class="text-right tabular-nums">{{ $money($totals['bills']) }}</td>
                <td class="text-right tabular-nums">{{ $money($totals['returns']) }}</td>
                <td class="text-right tabular-nums">{{ $money($totals['prepaid']) }}</td>
                <td class="text-right tabular-nums">{{ $money($totals['value']) }}</td>
                <td></td>
            </tr></tfoot>
        </table>
        <x-ui.list-totals :rows="count($rows)" :totals="collect($totals)->map(fn ($v, $k) => ['label' => __('beauty::report.guest_'.$k), 'value' => $money($v)])->values()->all()" />
    @endif
</section>
