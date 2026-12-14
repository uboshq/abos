{{-- ⭐ প্ল্যাটফর্ম › বিল ও আদায় — মাসিক বিলের তালিকা, ছাঁকনি, এই মাসের বিল বানানো (১৫ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.bill.title') }}</x-slot:title>
    @include('platform._nav')

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <h1 data-page-title class="text-xl font-semibold">{{ __('platform.bill.title') }}</h1>
        @can('platform.plans')
            <form method="POST" action="{{ route('platform.billing.run') }}" class="ms-auto">@csrf<x-ui.button type="submit" data-platform-bill-run>{{ __('platform.bill.run') }}</x-ui.button></form>
        @endcan
    </div>
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ __('platform.bill.note') }}</p>

    <div class="mb-4 grid gap-3 sm:grid-cols-3" data-platform-bill-kpis>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.bill.this_month') }}</p><p class="text-2xl font-bold"><x-ui.amount :value="$thisMonth" /></p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.bill.due_total') }}</p><p class="text-2xl font-bold"><x-ui.amount :value="$due" /></p></div>
        <div class="{{ $card }}"><p class="text-xs text-(--color-ink-muted)">{{ __('platform.bill.overdue_count') }}</p><p @class(['text-2xl font-bold tabular-nums', 'text-(--color-danger)' => $overdueCount > 0])>{{ $overdueCount }}</p></div>
    </div>

    <section class="{{ $card }}" data-platform-bills>
        <form method="GET" class="mb-3 flex flex-wrap gap-2">
            <select name="status" aria-label="{{ __('platform.bill.status') }}" class="{{ $field }}">
                <option value="">{{ __('platform.bill.all') }}</option>
                @foreach (['open', 'partly', 'overdue', 'paid', 'void'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('platform.bill.status_'.$s) }}</option>@endforeach
            </select>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('platform.bill.search') }}" aria-label="{{ __('platform.bill.search') }}" class="{{ $field }} w-64">
            <x-ui.button tone="secondary" type="submit">{{ __('platform.activity.filter') }}</x-ui.button>
        </form>
        @if ($invoices->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('platform.bill.none') }}</p>
        @else
            <div class="overflow-x-auto"><table class="ui-grid w-full">
                <thead><tr><th class="{{ $th }}">{{ __('platform.bill.no') }}</th><th class="{{ $th }}">{{ __('platform.bill.company') }}</th><th class="{{ $th }}">{{ __('platform.bill.period') }}</th><th class="{{ $th }}">{{ __('platform.bill.due_on') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.total') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.paid') }}</th><th class="{{ $th }} text-right">{{ __('platform.bill.due') }}</th><th class="{{ $th }}">{{ __('platform.bill.status') }}</th></tr></thead>
                <tbody>
                @foreach ($invoices as $inv)
                    @include('platform._bill-row', ['inv' => $inv, 'withCompany' => true])
                @endforeach
                </tbody>
            </table></div>
            <x-ui.pager :rows="$invoices" />
        @endif
    </section>
    @include('platform._audit', ['actions' => ['invoice', 'payment', 'invoice_void', 'dunning']])
</x-layouts.app>
