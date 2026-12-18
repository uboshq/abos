{{-- ⭐ সার্ভিসের ফাঁক ৩২৪ — একটা যন্ত্রের পাতা: ধারের খাতা আর ক্যালিব্রেশনের খাতা ([[ToolController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $tool->code }} · {{ $tool->name }}</x-slot:title>

    <x-ui.page-header :title="$tool->code.' · '.$tool->name" :subtitle="$tool->note">
        <x-slot:actions>
            <x-ui.button tone="secondary" :href="route('service.tool.index')">{{ __('service::menu.tools') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <section data-boxed data-tool-loans class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('service::field.tool_loan_history') }}</h2>
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.technician') }}</th><th class="text-start">{{ __('service::field.tool_out_at') }}</th><th class="text-start">{{ __('service::field.tool_back_at') }}</th><th class="text-end">{{ __('service::field.tool_days_out') }}</th><th class="text-start">{{ __('service::field.note') }}</th></tr></thead>
            <tbody>
                @forelse ($loans as $l)
                    <tr class="border-t border-(--color-border)" data-tool-loan="{{ $l->id }}">
                        <td>{{ $l->technician?->name() ?? '—' }}</td>
                        <td>{{ $l->out_at->format('d/m/Y') }}</td>
                        <td>@if ($l->back_at){{ $l->back_at->format('d/m/Y') }}@else<x-ui.badge tone="pending">{{ __('service::field.tool_still_out') }}</x-ui.badge>@endif</td>
                        <td class="text-end tabular-nums">{{ (int) $l->out_at->diffInDays($l->back_at ?? now()) }}</td>
                        <td>@if ($l->damaged)<x-ui.badge tone="danger">{{ __('service::field.tool_damaged') }}</x-ui.badge>@endif {{ $l->back_note }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$loans" />
        <div class="mt-3">{{ $loans->links() }}</div>
    </section>

    <section data-boxed data-tool-calibrations class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('service::field.tool_calibration_history') }}</h2>
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.tool_cal_on') }}</th><th class="text-start">{{ __('service::field.tool_cal_lab') }}</th><th class="text-start">{{ __('service::field.tool_cal_cert') }}</th><th class="text-start">{{ __('service::field.tool_cal_next') }}</th><th class="text-start">{{ __('service::field.equipment_service_by') }}</th><th class="text-start">{{ __('service::field.note') }}</th></tr></thead>
            <tbody>
                @forelse ($calibrations as $c)
                    <tr class="border-t border-(--color-border)" data-tool-cal="{{ $c->id }}">
                        <td>{{ $c->calibrated_on->format('d/m/Y') }}</td>
                        <td>{{ $c->lab ?? '—' }}</td>
                        <td class="font-mono">{{ $c->cert_no ?? '—' }}</td>
                        <td>{{ $c->next_due?->format('d/m/Y') ?? '—' }}</td>
                        <td>{{ $c->user?->name ?? '—' }}</td>
                        <td>{{ $c->note }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <x-ui.list-totals :rows="$calibrations" />
        <div class="mt-3">{{ $calibrations->links() }}</div>
    </section>
</x-layouts.app>
