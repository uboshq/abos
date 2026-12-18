{{-- ⭐ সার্ভিসের ফাঁক ২৭৪ — ব্যর্থ আর বাতিল ভিজিট ([[OpsReports::lostVisits()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.lost_visits') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.lost_visits')" :subtitle="__('service::field.lost_visits_hint', ['f' => $lost['failed'], 'c' => $lost['cancelled'], 'n' => $lost['charged']])" />

    <form method="GET" class="print-hide mb-4 flex flex-wrap items-end gap-2">
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">{{ __('service::field.from') }}</span><x-ui.date name="from" :value="$from->toDateString()" /></label>
        <label class="flex flex-col gap-1"><span class="text-sm font-medium">{{ __('service::field.to') }}</span><x-ui.date name="to" :value="$to->toDateString()" /></label>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
    </form>

    @if ($lost['codes'] !== [])
        <p class="mb-3 flex flex-wrap gap-2 text-sm" data-lost-codes>
            @foreach ($lost['codes'] as $code => $n)
                <x-ui.badge tone="pending">{{ __('service::field.fail_code_is.'.$code) }} · {{ $n }}</x-ui.badge>
            @endforeach
        </p>
    @endif

    <section data-boxed data-lost-techs class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <table class="ui-grid w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.technician') }}</th><th class="text-end">{{ __('service::field.lost_failed') }}</th><th class="text-end">{{ __('service::field.lost_cancelled') }}</th></tr></thead>
            <tbody>
                @forelse ($lost['techs'] as $t)
                    <tr class="border-t border-(--color-border)"><td>{{ $t['technician'] }}</td><td class="text-end tabular-nums">{{ $t['failed'] }}</td><td class="text-end tabular-nums">{{ $t['cancelled'] }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold"><td>{{ __('service::field.kpi_travel_total') }}</td><td class="text-end tabular-nums" data-lost-failed>{{ $lost['failed'] }}</td><td class="text-end tabular-nums" data-lost-cancelled>{{ $lost['cancelled'] }}</td></tr></tfoot>
        </table>
    </section>

    <section data-boxed data-lost-visits class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('service::field.moved_on') }}</th><th class="text-start">{{ __('service::field.technician') }}</th><th class="text-start">{{ __('service::field.kpi_variance_job') }}</th><th class="text-start">{{ __('service::field.status') }}</th><th class="text-start">{{ __('service::field.fail_reason') }}</th><th class="text-end">{{ __('service::field.lost_penalty') }}</th></tr></thead>
            <tbody>
                @forelse ($lost['rows'] as $v)
                    <tr class="border-t border-(--color-border)" data-lost-visit="{{ $v->id }}">
                        <td>{{ $v->finished_at?->format('d/m/Y') }}</td>
                        <td>{{ $v->technician?->name() }}</td>
                        <td><a class="text-(--color-link) underline" href="{{ route('service.field.show', ['visit' => $v->id]) }}">{{ $v->job?->document_no }}</a></td>
                        <td>{{ $v->state === \App\Modules\Service\Models\FieldVisit::FAILED ? __('service::field.lost_failed') : __('service::field.lost_cancelled') }}</td>
                        <td>{{ $v->fail_reason }}</td>
                        <td class="text-end tabular-nums">{{ $v->penalty !== null && bccomp((string) $v->penalty, '0', 4) > 0 ? \App\Core\Support\Money::format((string) $v->penalty) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr class="border-t border-(--color-border) font-semibold"><td colspan="5">{{ __('service::field.kpi_travel_total') }}</td><td class="text-end tabular-nums" data-lost-penalty>{{ \App\Core\Support\Money::format($lost['penalty']) }}</td></tr></tfoot>
        </table>
        <x-ui.list-totals :rows="$lost['rows']" />
    </section>
</x-layouts.app>
