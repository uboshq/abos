{{-- ⭐ সার্ভিসের ফাঁক ২০৭, ২০৮ — খাতায় তোলা বাকি খরচ ([[CostBookingController]]) --}}
@php
    use App\Core\Support\Money;
    use App\Modules\Service\Services\CostBooking;
    use Illuminate\Support\HtmlString;

    $sections = [
        'sublet' => ['rows' => $sublets, 'amount' => fn ($r) => (string) $r->cost,
            'what' => fn ($r) => ($r->job?->document_no ?? '').' · '.$r->vendor_name, 'when' => fn ($r) => $r->returned_at?->format('d/m/Y')],
        'payout' => ['rows' => $payouts, 'amount' => fn ($r) => (string) $r->amount,
            'what' => fn ($r) => (string) $r->technician?->name(), 'when' => fn ($r) => $r->period_from?->format('d/m/Y').' – '.$r->period_to?->format('d/m/Y')],
    ];
    $toneOf = fn (string $state) => $state === 'posted' ? 'success' : ($state === 'draft' ? 'pending' : ($state === 'mismatch' ? 'danger' : 'draft'));
    // ⓘ এক ভাগের কলাম — টিক-বাক্স বইয়ে তোলার ফর্মের (`form="cost-book-{kind}"`), তালিকার ফর্মের নয়
    $columnsOf = fn (string $kind, array $s) => [
        ['key' => 'pick', 'label' => __('service::field.costs_book'), 'width' => '3rem',
         'render' => fn ($r) => $canBook && CostBooking::state($r->voucher, ($s['amount'])($r)) === 'unbooked'
             ? new HtmlString('<input type="checkbox" form="cost-book-'.e($kind).'" name="ids[]" value="'.e((string) $r->id).'" aria-label="'.e(($s['what'])($r)).'">')
             : null],
        ['key' => 'what', 'label' => __('service::field.costs_what'), 'width' => '16rem', 'render' => fn ($r) => ($s['what'])($r)],
        ['key' => 'when', 'label' => __('service::field.costs_when'), 'width' => '12rem', 'render' => fn ($r) => ($s['when'])($r)],
        ['key' => 'voucher', 'label' => __('service::field.claim_voucher'), 'width' => '14rem', 'render' => function ($r) use ($s, $toneOf) {
            $state = CostBooking::state($r->voucher, ($s['amount'])($r));
            $link = $r->voucher ? '<a class="text-(--color-link) hover:underline" href="'.e(route('accounts.voucher.show', ['voucher' => $r->voucher->id])).'">'.e($r->voucher->document_no).'</a> · ' : '';

            return new HtmlString($link.\Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$tone">{{ $text }}</x-ui.badge>', ['tone' => $toneOf($state), 'text' => __('service::field.claim_books_state.'.$state)]));
        }],
        ['key' => 'amount', 'label' => __('service::field.costs_amount'), 'width' => '9rem', 'align' => 'end', 'render' => fn ($r) => Money::format(($s['amount'])($r))],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $menuOf = fn (string $kind, array $s) => fn ($r) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build(
        ($s['what'])($r), __('service::field.claim_books_state.'.CostBooking::state($r->voucher, ($s['amount'])($r))),
        $r->voucher ? route('accounts.voucher.show', ['voucher' => $r->voucher->id]) : (isset($r->job) ? route('service.job.show', ['job' => $r->job->id]) : null),
        $r->voucher?->document_no));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.costs_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.costs_title')" :subtitle="__('service::field.costs_hint')" />
    @error('ids')<p class="mb-3 text-sm text-(--color-danger)">{{ $message }}</p>@enderror

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <form id="list-form" method="GET" class="contents"></form>
    @foreach ($sections as $kind => $s)
        @php
            $columns = $columnsOf($kind, $s);
            $sumAll = (string) $s['rows']->reduce(fn (string $t, $r) => bcadd($t, ($s['amount'])($r), 4), '0');
            $sumOpen = (string) $s['rows']->filter(fn ($r) => CostBooking::state($r->voucher) === 'unbooked')->reduce(fn (string $t, $r) => bcadd($t, ($s['amount'])($r), 4), '0');
            $totals = $s['rows']->isEmpty() ? [] : ['amount' => new HtmlString('<span data-costs-total="'.e($kind).'">'.e(Money::format($sumAll)).'</span>')];
        @endphp
        <div data-boxed data-costs="{{ $kind }}" class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::field.costs_is.'.$kind)" :count="(string) $s['rows']->count()" :columns="$columns" />
            <x-ui.table :row-menu="$menuOf($kind, $s)" :empty="__('service::message.no_rows')" :rows="$s['rows']" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                        :row-attributes="fn ($r) => ['data-cost-row' => $kind.'-'.$r->id, 'data-cost-state' => CostBooking::state($r->voucher, ($s['amount'])($r))]"
                        :totals="$totals" :totals-label="__('service::field.costs_unbooked', ['amount' => Money::format($sumOpen)])" />
            <x-ui.list-totals :rows="$s['rows']" />
            @if ($canBook && $s['rows']->isNotEmpty())
                <form id="cost-book-{{ $kind }}" method="POST" action="{{ route('service.costs.book') }}" class="flex flex-wrap items-end gap-2 p-4">
                    @csrf
                    <input type="hidden" name="kind" value="{{ $kind }}">
                    <div class="w-64"><x-ui.select name="money_account_id" :id="'money-'.$kind" :label="__('service::field.costs_money')" :options="$moneyAccounts" placeholder="—" /></div>
                    <div class="w-64"><x-ui.select name="expense_account_id" :id="'expense-'.$kind" :label="__('service::field.costs_expense')" :options="$expenseAccounts" placeholder="—" /></div>
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.costs_book') }}</x-ui.button>
                </form>
            @endif
        </div>
    @endforeach
    </x-ui.filter-layout>
</x-layouts.app>
