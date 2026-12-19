{{-- ⭐ মেয়াদ — বাছা দিনের পরের ৩০ দিনে যা শেষ হবে, আর সেই মাসে এ পর্যন্ত মেয়াদ পেরিয়ে আয়ে যাওয়া
     ([[\App\Modules\Beauty\Reports\BeautyPrepaidReports::expiry()]]). --}}
@foreach (['soon' => $soon, 'gone' => $gone] as $part => $list)
    <section data-boxed data-report-table="expiry-{{ $part }}" class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-1 font-semibold">{{ __('beauty::report.'.$part) }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::report.'.$part.'_hint') }}</p>
        @if ($list === [])
            <x-ui.empty-state :message="__('beauty::report.none')" />
        @else
            <table class="ui-list w-full">
                <thead><tr>
                    <th scope="col" class="text-left">{{ __('beauty::report.kind') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::report.what') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::report.customer') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::report.branch') }}</th>
                    <th scope="col" class="text-left">{{ __('beauty::report.day') }}</th>
                    <th scope="col" class="text-right">{{ __('beauty::report.units_left') }}</th>
                    <th scope="col" class="text-right">{{ __('beauty::report.left') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($list as $r)
                        <tr data-report-row="{{ $r['public_id'] }}">
                            <td>{{ __('beauty::report.kinds.'.$r['kind']) }}</td>
                            <td>{{ $r['what'] }}</td>
                            <td>
                                @if ($r['customer_key'] !== null)
                                    <a href="{{ route('beauty.customer.show', $r['customer_key']) }}" class="underline">{{ $r['customer'] }}</a>
                                @else
                                    {{ $r['customer'] }}
                                @endif
                            </td>
                            <td>{{ $r['branch'] }}</td>
                            <td class="tabular-nums">{{ \Carbon\CarbonImmutable::parse($r['day'])->format('d/m/Y') }}</td>
                            <td class="text-right tabular-nums">{{ $r['units'] ?? '—' }}</td>
                            <td class="text-right tabular-nums">{{ $money($r['left']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="font-semibold">
                    <td colspan="6">{{ __('beauty::report.total') }}</td>
                    <td class="text-right tabular-nums" data-total="{{ $part }}">{{ $money($totals[$part]) }}</td>
                </tr></tfoot>
            </table>
            <x-ui.list-totals :rows="count($list)" :totals="[['label' => __('beauty::report.left'), 'value' => $money($totals[$part])]]" />
        @endif
    </section>
@endforeach
