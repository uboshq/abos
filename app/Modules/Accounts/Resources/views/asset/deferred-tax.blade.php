{{--
    ⭐ বিলম্বিত কর (IAS 12) — উপরে কোন আয়বর্ষ আর অব্যবহৃত লোকসান; মাঝে প্রতিটা পার্থক্য; নিচে খাতায় যা বসবে আর খসড়ার বোতাম
    ([[DeferredTaxController]], [[DeferredTaxService]]; ২ জানুয়ারি ২০২৭)।
--}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format($v);
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::day('as_of', __('accounts::deferred_tax.as_of'), (string) $position['as_of'])]);
    $note = 'mb-3 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('accounts::deferred_tax.title') }}</x-slot:title>

    <x-ui.errors />

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('accounts::deferred_tax.title')" :info="__('accounts::deferred_tax.subtitle')" :search="false" :export="false" :share="false" :facets="$facetPanel" />
            <div class="mb-3 flex flex-wrap items-end gap-3 print-hide">
                <x-ui.field name="tax_losses" type="number" step="0.01" min="0" :label="__('accounts::deferred_tax.losses')" :value="$losses" />
                <x-ui.button type="submit" tone="secondary">{{ __('core.action.apply') }}</x-ui.button>
            </div>
        </form>

        <p class="mb-3 text-sm text-(--color-ink-muted)">
            {{ __('accounts::deferred_tax.year_end', ['date' => \App\Core\Support\DateFormat::format($position['as_of']), 'rate' => $rate]) }}
            · {{ __('accounts::deferred_tax.first_depreciation') }}
        </p>

        @if ($rate === '0')
            <p data-deferred-off class="{{ $note }}">{{ __('accounts::deferred_tax.off') }}</p>
        @endif
        @if ($position['without_rate'] > 0)
            <p data-deferred-skipped class="{{ $note }}">{{ __('accounts::deferred_tax.without_rate', ['count' => $position['without_rate']]) }}</p>
        @endif
        @if (bccomp($position['not_taken'], '0', 2) > 0)
            <p data-deferred-not-taken class="{{ $note }}">{{ __('accounts::deferred_tax.not_taken', ['amount' => $money($position['not_taken'])]) }}</p>
        @endif

        <section data-boxed class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <table class="ui-grid w-full text-sm">
                <thead class="bg-(--color-section-head)">
                    <tr>
                        <th class="text-start font-semibold">{{ __('accounts::deferred_tax.item') }}</th>
                        @foreach (['book', 'tax_base', 'difference', 'tax'] as $head)
                            <th class="text-end font-semibold">{{ __('accounts::deferred_tax.'.$head) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($position['rows'] as $row)
                        <tr data-deferred-row="{{ $row['key'] }}" class="border-t border-(--color-border)">
                            <th scope="row" class="text-start font-medium">{{ __('accounts::deferred_tax.row.'.$row['key']) }}</th>
                            @foreach (['book', 'tax_base', 'difference', 'tax'] as $cell)
                                <td class="text-end tabular-nums">{{ $money($row[$cell]) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    <tr class="border-t-2 border-(--color-border) font-semibold">
                        <th scope="row" colspan="3" class="text-start">{{ __('accounts::deferred_tax.net') }}</th>
                        <td class="text-end tabular-nums">{{ $money($position['difference']) }}</td>
                        <td data-deferred-net class="text-end tabular-nums">{{ $money($position['net']) }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section data-boxed class="mb-4 overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <h2 class="px-3 py-2 font-semibold">{{ __('accounts::deferred_tax.booking') }}</h2>
            <table class="ui-grid w-full text-sm">
                <thead class="bg-(--color-section-head)">
                    <tr>
                        <th class="text-start font-semibold">{{ __('accounts::deferred_tax.account') }}</th>
                        @foreach (['target', 'held', 'change'] as $head)
                            <th class="text-end font-semibold">{{ __('accounts::deferred_tax.'.$head) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($position['change'] as $code => $change)
                        <tr data-deferred-account="{{ $code }}" class="border-t border-(--color-border)">
                            <th scope="row" class="text-start font-medium">{{ $code }} · {{ \App\Modules\Accounts\Services\StandardChart::find((string) $code)?->name() ?? '—' }}</th>
                            <td class="text-end tabular-nums">{{ isset($position['target'][$code]) ? $money($position['target'][$code]) : '—' }}</td>
                            <td class="text-end tabular-nums">{{ isset($position['target'][$code]) ? $money($position['held'][$code]) : '—' }}</td>
                            <td class="text-end tabular-nums">{{ $money($change) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="px-3 py-2 text-2xs text-(--color-ink-muted)">{{ __('accounts::deferred_tax.sign_note') }}</p>
        </section>

        @if ($position['nothing_to_book'])
            <p class="text-sm text-(--color-ink-muted)">{{ __('accounts::deferred_tax.nothing') }}</p>
        @elseif ($rate !== '0')
            @can('accounts.voucher.create')
                <form method="POST" action="{{ route('accounts.asset.deferred_tax.draft') }}" data-deferred-draft>
                    @csrf
                    <input type="hidden" name="as_of" value="{{ $position['as_of'] }}">
                    <input type="hidden" name="tax_losses" value="{{ $losses }}">
                    <x-ui.button type="submit" tone="primary">{{ __('accounts::deferred_tax.draft') }}</x-ui.button>
                </form>
            @endcan
        @endif
    </x-ui.filter-layout>
</x-layouts.app>
