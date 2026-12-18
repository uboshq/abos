{{-- ⭐ সার্ভিসের ফাঁক ২৪৮ — মডেল ধরে যন্ত্রাংশের ব্যবহার ([[OpsReports::partsByModel()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.parts_by_model') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.parts_by_model')" :subtitle="__('service::field.parts_by_model_hint')" />

    <form method="GET" class="print-hide mb-4 flex flex-wrap items-end gap-2">
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">{{ __('service::field.from') }}</span><x-ui.date name="from" :value="$from->toDateString()" /></label>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">{{ __('service::field.to') }}</span><x-ui.date name="to" :value="$to->toDateString()" /></label>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        @error('from')<p class="w-full text-sm text-(--color-danger)">{{ $message }}</p>@enderror
    </form>

    <section data-boxed data-parts-by-model class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <table class="ui-list w-full text-sm">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.brand') }}</th><th class="text-start">{{ __('service::field.model') }}</th><th class="text-start">{{ __('service::field.parts_by_model_part') }}</th><th class="text-end">{{ __('service::field.kpi_t_jobs') }}</th><th class="text-end">{{ __('service::field.parts_by_model_qty') }}</th><th class="text-end">{{ __('service::field.parts_by_model_amount') }}</th></tr></thead>
            <tbody>
                @forelse ($usage['rows'] as $r)
                    <tr class="border-t border-(--color-border)" data-part-usage><td>{{ $r['brand'] }}</td><td>{{ $r['model'] }}</td><td>{{ $r['part'] }}</td><td class="text-end tabular-nums">{{ $r['jobs'] }}</td><td class="text-end tabular-nums">{{ rtrim(rtrim($r['qty'], '0'), '.') }}</td><td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($r['amount']) }}</td></tr>
                @empty
                    <tr><td colspan="6" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold"><td colspan="4">{{ __('service::field.kpi_travel_total') }}</td><td class="text-end tabular-nums">{{ rtrim(rtrim($usage['qty'], '0'), '.') }}</td><td class="text-end tabular-nums" data-parts-amount>{{ \App\Core\Support\Money::format($usage['amount']) }}</td></tr></tfoot>
        </table>
        <x-ui.list-totals :rows="$usage['rows']" />
    </section>
</x-layouts.app>
