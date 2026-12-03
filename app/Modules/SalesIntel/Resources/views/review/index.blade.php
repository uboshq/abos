{{--
    ⭐ Area Manager-এর দৈনিক যাচাই — নমুনা v2-এর পর্দা ৪ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।

    ⓘ মাথার সারি: শিরোনাম + ট্যাব (সংখ্যাসহ) + "বেছে নেওয়াগুলো অনুমোদন" — এক সারিতে।
    ⓘ সারির কাজ কেবল ⋯ — খুললে অনুমোদন / সংশোধনে ফেরত / বাতিল (ফেরত আর বাতিলে কারণ লাগে)।
    ⓘ প্রতিটা টাকা উৎসে নামে (এন্ট্রির পাতা) — মালিক, ২৩ নভেম্বর: প্রতিটা সংখ্যা লিংক।
--}}
@php
    $money = fn ($v) => \App\Core\Support\Money::format($v);
    $tabUrl = fn (string $t) => route('sales_intel.review.index', array_filter(['tab' => $t, 'date' => $date->toDateString(), 'kind' => request('kind')]));
    $chip = ['submitted' => 'bg-(--color-badge-pending-bg) text-(--color-badge-pending-ink)', 'approved' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
             'returned' => 'bg-(--color-badge-warning-bg) text-(--color-badge-warning-ink)', 'rejected' => 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)'];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.waiting') }}</x-slot:title>

    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-xl font-bold text-(--color-page-title,var(--color-ink))">{{ __('sales_intel::message.review_title') }}</h1>
            <nav class="flex gap-1" aria-label="{{ __('sales_intel::message.review_title') }}">
                @foreach (\App\Modules\SalesIntel\Http\Controllers\ReviewController::TABS as $t)
                    <a href="{{ $tabUrl($t) }}" @if ($tab === $t) aria-current="page" @endif
                       class="rounded-(--radius-field) px-3 py-1.5 text-sm {{ $tab === $t ? 'bg-(--color-surface-card) font-bold shadow-sm' : 'text-(--color-ink-muted)' }}">
                        {{ __('sales_intel::message.review_tab.'.$t) }} · <span class="num">{{ $counts[$t] }}</span>
                    </a>
                @endforeach
            </nav>
            <form method="GET" class="ms-auto flex items-center gap-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="sr-only" for="review-date">{{ __('sales_intel::field.date') }}</label>
                {{-- ⓘ ABOS-এর নিজের তারিখের ঘর (dd-mm-yyyy) — ব্রাউজারের কাঁচা ঘর নয় (গেট, ২ ডিসেম্বর ২০২৬) --}}
                <x-ui.date id="review-date" name="date" :value="$date->toDateString()" />

                <label class="sr-only" for="review-kind">{{ __('sales_intel::field.kind') }}</label>
                <select id="review-kind" name="kind" class="h-9 rounded-(--radius-field) border border-(--color-border) px-2">
                    <option value="">{{ __('sales_intel::message.all_kinds') }}</option>
                    @foreach (\App\Modules\SalesIntel\Models\Entry::KINDS as $k)
                        <option value="{{ $k }}" @selected(request('kind') === $k)>{{ __('sales_intel::message.entry_kind.'.$k) }}</option>
                    @endforeach
                </select>
                <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::action.show') }}</x-ui.button>
            </form>
            @if ($tab === 'waiting' && $counts['waiting'] > 0)
                <x-ui.button type="submit" tone="primary" form="approve-many">{{ __('sales_intel::action.approve_picked') }}</x-ui.button>
            @endif
        </div>

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif
        <x-ui.errors />

        <div data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            @if ($tab === 'missing')
                <table class="w-full text-sm">
                    <thead class="bg-(--color-surface-sunken) text-xs text-(--color-ink-muted)"><tr>
                        <th class="px-3 py-2 text-start">{{ __('sales_intel::field.code') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('sales_intel::field.sr') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('sales_intel::field.phone') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('sales_intel::field.boss') }}</th>
                    </tr></thead>
                    <tbody>
                        @forelse ($rows as $m)
                            <tr class="border-t border-(--color-border)">
                                <td class="px-3 py-2">{{ $m->code }}</td><td class="px-3 py-2 font-semibold">{{ $m->name }}</td>
                                <td class="px-3 py-2">{{ $m->phone ?? '—' }}</td><td class="px-3 py-2">{{ $m->boss?->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-3 py-6 text-center text-(--color-ink-muted)">{{ __('sales_intel::message.everyone_reported') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @else
                <form id="approve-many" method="POST" action="{{ route('sales_intel.review.approve_many') }}" class="contents">@csrf</form>
                <table class="w-full text-sm">
                    <thead class="bg-(--color-surface-sunken) text-xs text-(--color-ink-muted)"><tr>
                        @if ($tab === 'waiting')<th class="px-3 py-2 text-start"><span class="sr-only">{{ __('sales_intel::action.pick') }}</span></th>@endif
                        <th class="px-3 py-2 text-start">{{ __('sales_intel::field.date') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('sales_intel::field.sr') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('sales_intel::field.distributor') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('sales_intel::field.kind') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('sales_intel::field.way') }}</th>
                        <th class="px-3 py-2 text-end">{{ __('sales_intel::field.net') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('sales_intel::field.status') }}</th>
                        <th class="px-3 py-2 text-start">{{ __('sales_intel::field.action') }}</th>
                    </tr></thead>
                    <tbody>
                        @forelse ($rows as $e)
                            <tr class="border-t border-(--color-border) align-top">
                                @if ($tab === 'waiting')
                                    <td class="px-3 py-2"><input type="checkbox" name="ids[]" value="{{ $e->id }}" form="approve-many" class="size-4" aria-label="{{ __('sales_intel::action.pick') }} {{ $e->distributor?->name }}"></td>
                                @endif
                                <td class="px-3 py-2 tabular-nums">{{ $e->entry_date->format('d-m-Y') }}</td>
                                <td class="px-3 py-2">{{ $e->sr?->name ?? '—' }}</td>
                                <td class="px-3 py-2">{{ $e->distributor?->name }}</td>
                                <td class="px-3 py-2">{{ __('sales_intel::message.entry_kind.'.$e->kind) }}</td>
                                <td class="px-3 py-2">{{ __('sales_intel::message.by_'.$e->mode) }}</td>
                                <td class="px-3 py-2 text-end font-semibold num">
                                    @if (in_array($e->kind, \App\Modules\SalesIntel\Http\Controllers\EntryController::SCREEN_KINDS, true))
                                        <a class="text-(--color-link) hover:underline" href="{{ route('sales_intel.entries.edit', $e) }}">{{ $money($e->net_amount) }}</a>
                                    @else
                                        {{ $money($e->net_amount) }}
                                    @endif
                                </td>
                                <td class="px-3 py-2"><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $chip[$e->status] ?? '' }}">{{ __('sales_intel::message.status.'.$e->status) }}</span>
                                    @if ($e->decision_note)<div class="mt-1 text-xs text-(--color-ink-muted)">{{ $e->decision_note }}</div>@endif
                                </td>
                                <td class="px-3 py-2">
                                    @if ($e->status === 'submitted')
                                        <details class="relative">
                                            <summary class="cursor-pointer list-none rounded px-2 text-lg text-(--color-ink-muted)" aria-label="{{ __('sales_intel::field.action') }}">⋯</summary>
                                            <form method="POST" action="{{ route('sales_intel.review.decide', $e) }}"
                                                  class="absolute end-0 z-20 mt-1 w-72 space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 shadow-lg">
                                                @csrf
                                                <label class="block text-xs text-(--color-ink-muted)" for="note-{{ $e->id }}">{{ __('sales_intel::message.reason_for_back') }}</label>
                                                <textarea id="note-{{ $e->id }}" name="decision_note" rows="2" class="w-full rounded-(--radius-field) border border-(--color-border) p-2 text-sm"></textarea>
                                                <div class="flex flex-wrap gap-2">
                                                    <x-ui.button type="submit" tone="primary" name="outcome" value="approved">{{ __('sales_intel::action.approve') }}</x-ui.button>
                                                    <x-ui.button type="submit" tone="secondary" name="outcome" value="returned">{{ __('sales_intel::action.send_back') }}</x-ui.button>
                                                    <x-ui.button type="submit" tone="danger" name="outcome" value="rejected">{{ __('sales_intel::action.reject') }}</x-ui.button>
                                                </div>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-3 py-6 text-center text-(--color-ink-muted)">{{ __('sales_intel::message.nothing_here') }}</td></tr>
                        @endforelse
                    </tbody>
                    @if ($tab === 'waiting' && $counts['waiting'] > 0)
                        <tfoot class="bg-(--color-surface-sunken) font-bold"><tr>
                            <td class="px-3 py-2" colspan="6">{{ __('sales_intel::message.waiting_total', ['count' => $counts['waiting']]) }}</td>
                            <td class="px-3 py-2 text-end num">{{ $money($waitingTotal) }}</td><td colspan="2"></td>
                        </tr></tfoot>
                    @endif
                </table>
            @endif
        </div>

        <x-ui.pager :rows="$rows" />
        <x-ui.list-totals :rows="$rows" />
    </div>
</x-layouts.app>
