{{-- ⭐ সার্ভিসের ফাঁক 133 — টেকনিশিয়ানের কমিশনের হিসাব-পাতা আর "দেওয়া হয়েছে" ([[CommissionController]]) --}}
@php
    use App\Core\Support\Money;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'paid_at', 'label' => __('service::field.commission_paid_on'), 'width' => '9rem', 'render' => fn ($p) => $p->paid_at?->format('d/m/Y')],
        ['key' => 'technician_id', 'label' => __('service::field.technician'), 'width' => '12rem', 'render' => fn ($p) => $p->technician?->name() ?? '—'],
        ['key' => 'period_from', 'label' => __('service::field.commission_period'), 'width' => '12rem', 'render' => fn ($p) => $p->period_from?->format('d/m/Y').' – '.$p->period_to?->format('d/m/Y')],
        ['key' => 'jobs', 'label' => __('service::field.commission_jobs'), 'width' => '6rem', 'align' => 'end'],
        ['key' => 'amount', 'label' => __('service::field.rep_incentive'), 'width' => '8rem', 'align' => 'end', 'total' => 'money', 'render' => fn ($p) => Money::format((string) $p->amount)],
        ['key' => 'paid_by', 'label' => __('service::field.commission_paid_by'), 'width' => '10rem', 'render' => fn ($p) => $p->payer?->name ?? '—'],
        ['key' => 'note', 'label' => __('service::field.note'), 'width' => '14rem'],
    ];
    $jobColumns = [
        ['key' => 'no', 'label' => __('service::field.job_no'), 'width' => '9rem',
         'render' => fn ($r) => new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $r['id']])).'">'.e($r['no']).'</a>')],
        ['key' => 'device', 'label' => __('service::field.device'), 'width' => '13rem'],
        ['key' => 'delivered_at', 'label' => __('service::field.commission_delivered'), 'width' => '9rem'],
        ['key' => 'labour', 'label' => __('service::field.rep_labour'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($r) => Money::format($r['labour'])],
        ['key' => 'incentive', 'label' => __('service::field.rep_incentive'), 'width' => '11rem', 'align' => 'end',
         'render' => fn ($r) => new HtmlString(e(Money::format($r['incentive'])).($r['comeback']
             ? ' '.\Illuminate\Support\Facades\Blade::render('<x-ui.badge tone="pending">{{ $text }}</x-ui.badge>', ['text' => __('service::field.commission_comeback')]) : ''))],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('technician_id', __('service::field.technician'), $technicians->mapWithKeys(fn ($t) => [$t->id => $t->name()])->all(), '—'),
        \App\Core\ListFilter\Facets::dates(__('service::field.commission_period')),
    ]);
    $payoutMenu = fn ($p) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build(
        ($p->technician?->name() ?? '—').' · '.$p->period_from?->format('d/m/Y').' – '.$p->period_to?->format('d/m/Y'), Money::format((string) $p->amount), null, null, [
            isset($p->voucher) ? ['label' => __('service::field.claim_voucher'), 'icon' => 'eye', 'url' => route('accounts.voucher.show', ['voucher' => $p->voucher->id])] : null,
        ]));
    $total = (string) $rows->reduce(fn (string $s, array $r) => bcadd($s, $r['incentive'], 2), '0');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.commission_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.commission_title')" :subtitle="__('service::field.commission_page_hint')" />

    <x-ui.errors />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <form id="list-form" method="GET" class="contents"></form>
    @if ($chosen !== null)
        <div data-boxed data-commission-statement class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="$chosen->name()" :count="(string) $rows->count()" :columns="$jobColumns" />
            <x-ui.table :row-menu="fn ($r) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build((string) $r['no'], Money::format($r['incentive']), route('service.job.show', ['job' => $r['id']]), (string) $r['no']))"
                        :empty="__('service::message.no_rows')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$jobColumns"
                        :row-attributes="fn ($r) => ['data-commission-job' => $r['id']]"
                        :totals="['incentive' => new HtmlString('<span data-commission-total>'.e(Money::format($total)).'</span>')]" :totals-label="__('service::field.total')" />
            @can('service.commission.pay')
                @if (bccomp($total, '0', 2) > 0)
                    <form method="POST" action="{{ route('service.report.commission.pay') }}" class="flex flex-wrap items-end gap-3 p-4">
                        @csrf
                        <input type="hidden" name="technician_id" value="{{ $chosen->id }}">
                        <input type="hidden" name="from" value="{{ $from->toDateString() }}">
                        <input type="hidden" name="to" value="{{ $to->toDateString() }}">
                        <div class="w-80"><x-ui.field name="note" :label="__('service::field.note')" maxlength="255" /></div>
                        <x-ui.button type="submit" tone="primary">{{ __('service::field.commission_mark_paid') }}</x-ui.button>
                    </form>
                @endif
            @endcan
        </div>
    @endif

    <div data-boxed data-commission-payouts class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::field.commission_paid_on')" :count="(string) $payouts->total()" :columns="$columns" />
        <x-ui.table :row-menu="$payoutMenu" :empty="__('service::message.no_rows')" :rows="$payouts" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []" />
        <x-ui.list-totals :rows="$payouts" :columns="$columns" />
        <x-ui.pager :rows="$payouts" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
