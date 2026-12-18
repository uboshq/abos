{{-- ⭐ সার্ভিসের ফাঁক ২১৫ — মাস শেষের মেলানোর তালিকা ([[MonthEndController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.month_end_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.month_end_title')" :subtitle="__('service::field.month_end_hint')" />

    <section data-boxed data-month-end class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)">
                <th class="text-start">{{ __('service::field.month_end_item') }}</th>
                <th class="text-end">{{ __('service::field.month_end_count') }}</th>
                <th class="text-end">{{ __('service::field.costs_amount') }}</th>
                <th class="text-start">{{ __('service::field.month_end_state') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($items as $it)
                    <tr class="border-t border-(--color-border)" data-month-end-item="{{ $it['key'] }}" data-open="{{ $it['count'] }}">
                        <td>@if (\Illuminate\Support\Facades\Route::has($it['route']))<a class="text-(--color-link) hover:underline" href="{{ route($it['route']) }}">{{ __('service::field.month_end_is.'.$it['key']) }}</a>@else{{ __('service::field.month_end_is.'.$it['key']) }}@endif</td>
                        <td class="text-end tabular-nums">{{ $it['count'] }}</td>
                        <td class="text-end tabular-nums">{{ $it['amount'] === null ? '' : \App\Core\Support\Money::format($it['amount']) }}</td>
                        <td><x-ui.badge :tone="$it['count'] === 0 ? 'success' : 'danger'">{{ $it['count'] === 0 ? __('service::field.month_end_clear') : __('service::field.month_end_open') }}</x-ui.badge></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold">
                <td>{{ __('service::field.total') }}</td>
                <td class="text-end tabular-nums" data-month-end-open>{{ collect($items)->filter(fn ($it) => $it['count'] > 0)->count() }} / {{ count($items) }}</td>
                <td></td><td></td>
            </tr></tfoot>
        </table>
    </section>
</x-layouts.app>
