{{-- ⭐ সার্ভিসের ফাঁক ১৩৩ — টেকনিশিয়ানের কমিশনের হিসাব-পাতা আর "দেওয়া হয়েছে" ([[CommissionController]]) --}}
@php
    use App\Core\Support\Money;

    $columns = [
        ['key' => 'paid_at', 'label' => __('service::field.commission_paid_on'), 'width' => '9rem', 'render' => fn ($p) => $p->paid_at?->format('d/m/Y')],
        ['key' => 'technician_id', 'label' => __('service::field.technician'), 'width' => '12rem', 'render' => fn ($p) => $p->technician?->name() ?? '—'],
        ['key' => 'period_from', 'label' => __('service::field.commission_period'), 'width' => '12rem', 'render' => fn ($p) => $p->period_from?->format('d/m/Y').' – '.$p->period_to?->format('d/m/Y')],
        ['key' => 'jobs', 'label' => __('service::field.commission_jobs'), 'width' => '6rem', 'align' => 'end'],
        ['key' => 'amount', 'label' => __('service::field.rep_incentive'), 'width' => '8rem', 'align' => 'end', 'total' => 'money', 'render' => fn ($p) => Money::format((string) $p->amount)],
        ['key' => 'paid_by', 'label' => __('service::field.commission_paid_by'), 'width' => '10rem', 'render' => fn ($p) => $p->payer?->name ?? '—'],
        ['key' => 'note', 'label' => __('service::field.note'), 'width' => '14rem'],
    ];
    $total = (string) $rows->reduce(fn (string $s, array $r) => bcadd($s, $r['incentive'], 2), '0');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.commission_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.commission_title')" :subtitle="__('service::field.commission_page_hint')" />

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div class="w-64">
                <x-ui.select name="technician_id" :label="__('service::field.technician')">
                    <option value="">—</option>
                    @foreach ($technicians as $t)
                        <option value="{{ $t->id }}" @selected($chosen?->id === $t->id)>{{ $t->name() }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <div class="w-44"><x-ui.field name="from" type="date" :label="__('service::field.from')" :value="$from->toDateString()" /></div>
            <div class="w-44"><x-ui.field name="to" type="date" :label="__('service::field.to')" :value="$to->toDateString()" /></div>
            <x-ui.button type="submit" tone="secondary">{{ __('service::field.show') }}</x-ui.button>
        </form>
        <x-ui.errors />
    </section>

    @if ($chosen !== null)
        <section data-boxed data-commission-statement class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <table class="w-full text-sm">
                <thead><tr class="text-(--color-ink-muted)">
                    <th class="px-2 py-1 text-start">{{ __('service::field.job_no') }}</th>
                    <th class="px-2 py-1 text-start">{{ __('service::field.device') }}</th>
                    <th class="px-2 py-1 text-start">{{ __('service::field.commission_delivered') }}</th>
                    <th class="px-2 py-1 text-end">{{ __('service::field.rep_labour') }}</th>
                    <th class="px-2 py-1 text-end">{{ __('service::field.rep_incentive') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr class="border-t border-(--color-border)" data-commission-job="{{ $r['id'] }}">
                            <td class="px-2 py-1"><a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $r['id']]) }}">{{ $r['no'] }}</a></td>
                            <td class="px-2 py-1">{{ $r['device'] }}</td>
                            <td class="px-2 py-1">{{ $r['delivered_at'] }}</td>
                            <td class="px-2 py-1 text-end tabular-nums">{{ Money::format($r['labour']) }}</td>
                            <td class="px-2 py-1 text-end tabular-nums">
                                {{ Money::format($r['incentive']) }}
                                @if ($r['comeback'])
                                    <x-ui.badge tone="pending">{{ __('service::field.commission_comeback') }}</x-ui.badge>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-2 py-3 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</td></tr>
                    @endforelse
                </tbody>
                <tfoot><tr class="border-t border-(--color-border) font-semibold">
                    <td colspan="4" class="px-2 py-1 text-end">{{ __('service::field.total') }}</td>
                    <td class="px-2 py-1 text-end tabular-nums" data-commission-total>{{ Money::format($total) }}</td>
                </tr></tfoot>
            </table>
            @can('service.commission.pay')
                @if (bccomp($total, '0', 2) > 0)
                    <form method="POST" action="{{ route('service.report.commission.pay') }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        <input type="hidden" name="technician_id" value="{{ $chosen->id }}">
                        <input type="hidden" name="from" value="{{ $from->toDateString() }}">
                        <input type="hidden" name="to" value="{{ $to->toDateString() }}">
                        <div class="w-80"><x-ui.field name="note" :label="__('service::field.note')" maxlength="255" /></div>
                        <x-ui.button type="submit" tone="primary">{{ __('service::field.commission_mark_paid') }}</x-ui.button>
                    </form>
                @endif
            @endcan
        </section>
    @endif

    <div data-boxed data-commission-payouts class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.table :empty="__('service::message.no_rows')" :rows="$payouts" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []" />
        <x-ui.list-totals :rows="$payouts" :columns="$columns" />
        <x-ui.pager :rows="$payouts" />
    </div>
</x-layouts.app>
