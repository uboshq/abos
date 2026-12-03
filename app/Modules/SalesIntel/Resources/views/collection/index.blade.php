{{--
    ⭐ আদায় ও জমা — নমুনা v3-এর পর্দা ৯ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
    ⓘ মাথার সারি: শিরোনাম + ট্যাব (সংখ্যাসহ) + "নতুন জমা" — এক সারিতে; সারির কাজ কেবল ⋯ (মেলানো/মেলেনি, কারণসহ)।
    ⓘ "মেলানোর অপেক্ষায়" তিন দিনের বেশি হলে লাল, কত দিন লেখা।
--}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format($v);
    $chip = ['claimed' => 'bg-(--color-badge-pending-bg) text-(--color-badge-pending-ink)', 'matched' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)', 'unmatched' => 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)'];
    $canMatch = auth()->user()?->can('sales_intel.collection.match');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.collection') }}</x-slot:title>

    @php $adding = request()->boolean('add') || $errors->any(); @endphp
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-xl font-bold text-(--color-page-title,var(--color-ink))">{{ __('sales_intel::menu.collection') }}</h1>
            <nav class="flex gap-1" aria-label="{{ __('sales_intel::menu.collection') }}">
                @foreach (\App\Modules\SalesIntel\Http\Controllers\CollectionController::TABS as $t)
                    <a href="{{ route('sales_intel.collections.index', array_filter(['tab' => $t, 'q' => request('q')])) }}" @if ($tab === $t) aria-current="page" @endif
                       class="rounded-(--radius-field) px-3 py-1.5 text-sm hover:bg-(--color-surface-card) {{ $tab === $t ? 'bg-(--color-surface-card) font-bold shadow-sm' : 'text-(--color-ink-muted)' }}">
                        {{ __('sales_intel::message.collection_tab.'.$t) }} · <span class="num">{{ $counts[$t] }}</span>
                    </a>
                @endforeach
            </nav>
            @can('sales_intel.entry.create')
                <div class="ms-auto"><x-ui.button tone="primary" icon="plus" :href="route('sales_intel.collections.index', ['tab' => $tab, 'add' => 1])">{{ __('sales_intel::action.new_collection') }}</x-ui.button></div>
            @endcan
        </div>

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif
        <x-ui.errors />

        @if ($adding && auth()->user()?->can('sales_intel.entry.create'))
            <form method="POST" action="{{ route('sales_intel.collections.store') }}" data-boxed
                  class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-7">
                    <x-ui.field name="entry_date" type="date" :label="__('sales_intel::field.date')" :value="old('entry_date', now()->toDateString())" required />
                    <x-ui.select name="distributor_id" :label="__('sales_intel::field.distributor')" :options="$distributors" :selected="old('distributor_id')" placeholder="—" required />
                    <x-ui.select name="sr_member_id" :label="__('sales_intel::field.sr')" :options="$srs" :selected="old('sr_member_id')" placeholder="—" />
                    <x-ui.field name="amount" type="number" numeric :label="__('sales_intel::field.amount')" :value="old('amount')" required />
                    <x-ui.select name="method" :label="__('sales_intel::field.method')" :options="__('sales_intel::message.method')" :selected="old('method')" placeholder="—" required />
                    <x-ui.field name="reference" spellcheck="false" autocomplete="off" :label="__('sales_intel::field.reference')" :value="old('reference')" />
                    <x-ui.field name="bank_name" :label="__('sales_intel::field.bank')" :value="old('bank_name')" />
                </div>
                <div class="mt-3"><x-ui.button type="submit" tone="primary">{{ __('sales_intel::action.submit') }}</x-ui.button></div>
            </form>
        @endif

        <form method="GET" class="flex items-center gap-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="sr-only" for="col-q">{{ __('sales_intel::message.collection_search') }}</label>
            <input id="col-q" type="search" name="q" value="{{ request('q') }}" autocomplete="off" placeholder="{{ __('sales_intel::message.collection_search') }}"
                   class="h-9 flex-1 rounded-(--radius-field) border border-(--color-border) px-3">
            <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::action.show') }}</x-ui.button>
        </form>

        <div data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <table class="w-full text-sm">
                <thead class="bg-(--color-surface-sunken) text-xs text-(--color-ink-muted)"><tr>
                    <th class="px-3 py-2 text-start">{{ __('sales_intel::field.date') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('sales_intel::field.distributor') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('sales_intel::field.method') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('sales_intel::field.reference') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('sales_intel::field.bank') }}</th>
                    <th class="px-3 py-2 text-end">{{ __('sales_intel::field.amount') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('sales_intel::field.match') }}</th>
                    <th class="px-3 py-2 text-start">{{ __('sales_intel::field.action') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($rows as $e)
                        @php
                            $status = (string) $e->getAttribute('match_status');
                            $days = (int) $e->entry_date->diffInDays(now()->startOfDay());
                            $late = $status === 'claimed' && $days > \App\Modules\SalesIntel\Http\Controllers\CollectionController::LATE_AFTER_DAYS;
                        @endphp
                        <tr class="border-t border-(--color-border) align-top">
                            <td class="px-3 py-2 tabular-nums">{{ $e->entry_date->format('d-m-Y') }}</td>
                            <td class="px-3 py-2">{{ $e->distributor?->name }}</td>
                            <td class="px-3 py-2">{{ __('sales_intel::message.method.'.$e->getAttribute('method')) }}</td>
                            <td class="px-3 py-2" translate="no">{{ $e->reference ?? '—' }}</td>
                            <td class="px-3 py-2">{{ $e->getAttribute('bank_name') ?? '—' }}</td>
                            <td class="px-3 py-2 text-end font-semibold num">{{ $money($e->net_amount) }}</td>
                            <td class="px-3 py-2">
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $late ? $chip['unmatched'] : ($chip[$status] ?? '') }}">
                                    {{ __('sales_intel::message.match.'.$status) }}@if ($late) · {{ __('sales_intel::message.days', ['n' => $days]) }}@endif
                                </span>
                                @if ($e->decision_note && $status === 'unmatched')<div class="mt-1 text-xs text-(--color-ink-muted)">{{ $e->decision_note }}</div>@endif
                            </td>
                            <td class="px-3 py-2">
                                @if ($canMatch && $status !== 'matched')
                                    <details class="relative">
                                        <summary class="cursor-pointer list-none rounded px-2 text-lg text-(--color-ink-muted) hover:bg-(--color-surface-sunken)" aria-label="{{ __('sales_intel::field.action') }}">⋯</summary>
                                        <form method="POST" action="{{ route('sales_intel.collections.match', $e) }}"
                                              class="absolute end-0 z-20 mt-1 w-72 space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 shadow-lg">
                                            @csrf
                                            <label class="block text-xs text-(--color-ink-muted)" for="mnote-{{ $e->id }}">{{ __('sales_intel::message.reason_for_unmatched') }}</label>
                                            <textarea id="mnote-{{ $e->id }}" name="decision_note" rows="2" class="w-full rounded-(--radius-field) border border-(--color-border) p-2 text-sm"></textarea>
                                            <div class="flex gap-2">
                                                <x-ui.button type="submit" tone="primary" name="outcome" value="matched">{{ __('sales_intel::action.matched') }}</x-ui.button>
                                                <x-ui.button type="submit" tone="danger" name="outcome" value="unmatched">{{ __('sales_intel::action.unmatched') }}</x-ui.button>
                                            </div>
                                        </form>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-3 py-6 text-center text-(--color-ink-muted)">{{ __('sales_intel::message.nothing_here') }}</td></tr>
                    @endforelse
                </tbody>
                <tfoot class="bg-(--color-surface-sunken) font-bold"><tr>
                    <td class="px-3 py-2" colspan="5">{{ __('sales_intel::message.collection_total', ['count' => $counts['all'], 'matched' => $money($sums['matched']), 'claimed' => $money($sums['claimed']), 'unmatched' => $money($sums['unmatched'])]) }}</td>
                    <td class="px-3 py-2 text-end num">{{ $money($sums['all']) }}</td><td colspan="2"></td>
                </tr></tfoot>
            </table>
        </div>
        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" />
    </div>
</x-layouts.app>
