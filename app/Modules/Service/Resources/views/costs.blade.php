{{-- ⭐ সার্ভিসের ফাঁক ২০৭, ২০৮ — খাতায় তোলা বাকি খরচ ([[CostBookingController]]) --}}
@php
    use App\Modules\Service\Services\CostBooking;
    $sections = [
        'sublet' => ['rows' => $sublets, 'amount' => fn ($r) => (string) $r->cost,
            'what' => fn ($r) => ($r->job?->document_no ?? '').' · '.$r->vendor_name, 'when' => fn ($r) => $r->returned_at?->format('d/m/Y')],
        'payout' => ['rows' => $payouts, 'amount' => fn ($r) => (string) $r->amount,
            'what' => fn ($r) => (string) $r->technician?->name(), 'when' => fn ($r) => $r->period_from?->format('d/m/Y').' – '.$r->period_to?->format('d/m/Y')],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.costs_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.costs_title')" :subtitle="__('service::field.costs_hint')" />
    @error('ids')<p class="mb-3 text-sm text-(--color-danger)">{{ $message }}</p>@enderror

    @foreach ($sections as $kind => $s)
        <section data-boxed data-costs="{{ $kind }}" class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 font-semibold">{{ __('service::field.costs_is.'.$kind) }}</h2>
            @if ($s['rows']->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</p>
            @else
                <form method="POST" action="{{ route('service.costs.book') }}">
                    @csrf
                    <input type="hidden" name="kind" value="{{ $kind }}">
                    <table class="w-full text-sm">
                        <thead><tr class="text-xs text-(--color-ink-muted)">
                            <th class="w-8"></th>
                            <th class="text-start">{{ __('service::field.costs_what') }}</th>
                            <th class="text-start">{{ __('service::field.costs_when') }}</th>
                            <th class="text-start">{{ __('service::field.claim_voucher') }}</th>
                            <th class="text-end">{{ __('service::field.costs_amount') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($s['rows'] as $r)
                                @php($state = CostBooking::state($r->voucher, ($s['amount'])($r)))
                                <tr class="border-t border-(--color-border)" data-cost-row="{{ $kind }}-{{ $r->id }}" data-cost-state="{{ $state }}">
                                    <td>@if ($canBook && $state === 'unbooked')<input type="checkbox" name="ids[]" value="{{ $r->id }}" aria-label="{{ ($s['what'])($r) }}">@endif</td>
                                    <td>{{ ($s['what'])($r) }}</td>
                                    <td>{{ ($s['when'])($r) }}</td>
                                    <td>
                                        @if ($r->voucher)<a class="text-(--color-link) hover:underline" href="{{ route('accounts.voucher.show', ['voucher' => $r->voucher->id]) }}">{{ $r->voucher->document_no }}</a> · @endif
                                        <x-ui.badge :tone="$state === 'posted' ? 'success' : ($state === 'draft' ? 'pending' : ($state === 'mismatch' ? 'danger' : 'draft'))">{{ __('service::field.claim_books_state.'.$state) }}</x-ui.badge>
                                    </td>
                                    <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(($s['amount'])($r)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr class="border-t border-(--color-border) font-semibold">
                            <td></td>
                            <td colspan="3">{{ __('service::field.costs_unbooked', ['amount' => \App\Core\Support\Money::format((string) $s['rows']->filter(fn ($r) => CostBooking::state($r->voucher) === 'unbooked')->reduce(fn (string $t, $r) => bcadd($t, ($s['amount'])($r), 4), '0'))]) }}</td>
                            <td class="text-end tabular-nums" data-costs-total="{{ $kind }}">{{ \App\Core\Support\Money::format((string) $s['rows']->reduce(fn (string $t, $r) => bcadd($t, ($s['amount'])($r), 4), '0')) }}</td>
                        </tr></tfoot>
                    </table>
                    @if ($canBook)
                        <div class="mt-3 flex flex-wrap items-end gap-2">
                            <div class="w-64"><x-ui.select name="money_account_id" :id="'money-'.$kind" :label="__('service::field.costs_money')" :options="$moneyAccounts" placeholder="—" /></div>
                            <div class="w-64"><x-ui.select name="expense_account_id" :id="'expense-'.$kind" :label="__('service::field.costs_expense')" :options="$expenseAccounts" placeholder="—" /></div>
                            <x-ui.button type="submit" tone="secondary">{{ __('service::field.costs_book') }}</x-ui.button>
                        </div>
                    @endif
                </form>
            @endif
        </section>
    @endforeach
</x-layouts.app>
