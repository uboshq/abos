{{--
    ⭐ CRM দ্বিতীয় ফাঁক ৮ — পণ্য ধরে পাইপলাইন আর পূর্বাভাস। নিয়ম [[Forecasts::byProduct()]]-এ; এখানে কেবল চেহারা।
--}}
@php($ym = $month->format('Y-m'))

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::forecast.products_title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::forecast.products_title') . ' · ' . $month->format('M Y')" :subtitle="__('crm::forecast.products_note')" />
    </x-slot:header>

    <form id="list-form" method="GET" action="{{ route('crm.forecast.products') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-ui.month name="month" :value="$ym" />
        @if ($canManage)
            <x-ui.select name="person" id="forecast-person" :label="__('crm::forecast.person')"
                         :options="['' => __('crm::forecast.everyone')] + $team->pluck('name', 'id')->all()" :selected="(string) ($person ?? '')" />
        @endif
        <x-ui.button type="submit" tone="secondary">{{ __('crm::forecast.show') }}</x-ui.button>
        <x-ui.button tone="secondary" :href="route('crm.forecast.index', ['month' => $ym])">{{ __('crm::forecast.back') }}</x-ui.button>
    </form>

    @if ($rows === [])
        <x-ui.empty-state :message="__('crm::forecast.none_products')" />
    @else
        <div class="overflow-x-auto">
            <table class="ui-list w-full text-sm" data-forecast-products>
                <thead>
                    <tr>
                        <th scope="col" class="text-start">{{ __('crm::forecast.product') }}</th>
                        <th scope="col" class="text-end">{{ __('crm::forecast.qty') }}</th>
                        <th scope="col" class="text-end">{{ __('crm::forecast.deals') }}</th>
                        @foreach ($cols as $col)
                            <th scope="col" class="text-end">{{ __('crm::forecast.col.' . $col) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $productId => $row)
                        <tr>
                            <td>{{ $productId === 0 ? __('crm::forecast.no_product') : ($names[$productId] ?? '-') }}</td>
                            <td class="text-end tabular-nums">{{ $productId === 0 ? '-' : rtrim(rtrim(number_format($row['qty'], 4, '.', ','), '0'), '.') }}</td>
                            <td class="text-end tabular-nums">{{ $row['deals'] }}</td>
                            @foreach ($cols as $col)
                                <td class="text-end"><x-ui.amount :value="$row[$col]" dash-on-zero /></td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th scope="row" colspan="3" class="text-start">{{ __('crm::forecast.total') }}</th>
                        @foreach ($cols as $col)
                            <td class="text-end font-semibold"><x-ui.amount :value="$totals[$col]" dash-on-zero /></td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</x-layouts.app>
