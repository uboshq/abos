{{-- ⭐ CRM চতুর্থ ফাঁক ৩০ — CRM-এর রপ্তানির খাতা ([[CrmExportLogController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::exports.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::exports.title')" :subtitle="__('crm::exports.title_note', ['max' => $max])" />
    </x-slot:header>

    <p data-exports-totals class="mb-3 text-sm">{{ __('crm::exports.totals', $totals) }}</p>

    @if ($rows->isEmpty())
        <x-ui.empty-state :message="__('crm::exports.none')" />
    @else
        <table class="ui-list w-full text-sm">
            <thead>
                <tr>
                    <th scope="col" class="text-left">{{ __('crm::exports.when') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::exports.who') }}</th>
                    <th scope="col" class="text-left">{{ __('crm::exports.page') }}</th>
                    <th scope="col" class="text-right">{{ __('crm::exports.rows') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr data-export-row>
                        <td class="tabular-nums">{{ $row->created_at?->format('d M Y, H:i') }}</td>
                        <td>{{ $row->who() }}</td>
                        <td>{{ $row->route }}<span class="block text-xs text-(--color-ink-muted)">{{ $row->filterSummary() }}</span></td>
                        <td class="text-right tabular-nums">{{ $row->row_count }}@if (isset($row->filters['_capped_at'])) <x-ui.badge tone="pending">{{ __('crm::exports.capped') }}</x-ui.badge>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <x-ui.pager :rows="$rows" />
    @endif
</x-layouts.app>
