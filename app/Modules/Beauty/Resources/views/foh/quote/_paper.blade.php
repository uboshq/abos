{{-- ⭐ বিউটি — কোটেশনের কাগজের দেহ (সারি 52): পর্দা আর ছাপা দুটোই এটা দেখায়; ⛔ গ্রাহকের ফোন কাগজে নয় --}}
<article data-quote-paper="{{ $quote->public_id }}" class="text-sm">
    <header class="mb-3 flex flex-wrap items-start justify-between gap-2">
        <div>
            <h2 class="text-lg font-semibold">{{ __('beauty::quote.paper_title') }}</h2>
            <p>{{ $branchName }}</p>
        </div>
        <dl class="grid grid-cols-[auto_auto] gap-x-3 text-end">
            <dt class="text-(--color-ink-muted)">{{ __('beauty::quote.number') }}</dt><dd class="font-mono" data-quote-number>{{ $quote->number }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('beauty::quote.date') }}</dt><dd>{{ $quote->created_at?->format('d/m/Y') }}</dd>
            <dt class="text-(--color-ink-muted)">{{ __('beauty::quote.valid_until') }}</dt><dd>{{ $quote->valid_until->format('d/m/Y') }}</dd>
        </dl>
    </header>
    <p class="mb-3">
        {{ __('beauty::quote.customer') }}: <strong>{{ $customer?->nameWithPoint() ?? '—' }}</strong>
        @if ($lines->isNotEmpty()) · {{ __('beauty::quote.event_on') }}: {{ $lines->first()['at']->format('d/m/Y') }} @endif
    </p>

    <table class="ui-list mb-3 w-full">
        <thead><tr><th>{{ __('beauty::quote.guest') }}</th><th>{{ __('beauty::quote.service') }}</th><th>{{ __('beauty::quote.when') }}</th><th>{{ __('beauty::quote.who') }}</th><th class="text-end">{{ __('beauty::quote.price') }}</th></tr></thead>
        <tbody>
            @foreach ($lines as $l)
                <tr>
                    <td>{{ $l['guest'] !== '' ? $l['guest'] : '—' }}</td>
                    <td>{{ $l['service'] }}</td>
                    <td class="tabular-nums">{{ $l['at']->format('d/m H:i') }}</td>
                    <td>{{ $l['pro'] ?? __('beauty::quote.any_pro') }}</td>
                    <td class="text-end tabular-nums">৳{{ \App\Core\Support\Money::format($l['price']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            @php($booked = $lines->reduce(fn (string $s, array $l) => bcadd($s, $l['price'], 4), '0'))
            <tr><th colspan="4" class="text-end">{{ __('beauty::quote.booking_total') }}</th><th class="text-end tabular-nums">৳{{ \App\Core\Support\Money::format($booked) }}</th></tr>
            @if (bccomp(bcsub($booked, (string) $quote->total, 4), '0', 4) > 0)
                <tr><th colspan="4" class="text-end">{{ __('beauty::quote.paid_before') }}</th><th class="text-end tabular-nums">৳{{ \App\Core\Support\Money::format(bcsub($booked, (string) $quote->total, 4)) }}</th></tr>
            @endif
            <tr><th colspan="4" class="text-end">{{ __('beauty::quote.total') }}</th><th class="text-end tabular-nums" data-quote-total>৳{{ \App\Core\Support\Money::format((string) $quote->total) }}</th></tr>
        </tfoot>
    </table>

    <h3 class="mb-1 font-semibold">{{ __('beauty::quote.schedule') }}</h3>
    <table class="ui-list mb-3 w-full" data-quote-schedule>
        <thead><tr><th>{{ __('beauty::quote.seq') }}</th><th>{{ __('beauty::quote.due_on') }}</th><th class="text-end">{{ __('beauty::quote.amount') }}</th><th>{{ __('beauty::quote.status') }}</th>@if ($canSend ?? false)<th></th>@endif</tr></thead>
        <tbody>
            @foreach ($rows as $r)
                <tr data-quote-installment="{{ $r['seq'] }}" data-status="{{ $r['status'] }}">
                    <td class="tabular-nums">{{ $r['seq'] }}</td>
                    <td>{{ $r['due_on']->format('d/m/Y') }}</td>
                    <td class="text-end tabular-nums">৳{{ \App\Core\Support\Money::format($r['amount']) }}</td>
                    <td>{{ __('beauty::quote.status_is.'.$r['status']) }}</td>
                    @if ($canSend ?? false)
                        <td>
                            @if (in_array($r['status'], ['due', 'overdue'], true))
                                <form method="POST" action="{{ route('beauty.quote.send', [$quote->public_id, $r['seq']]) }}" data-quote-send="{{ $r['seq'] }}">
                                    @csrf
                                    <x-ui.button type="submit" icon="sms">{{ __('beauty::quote.send') }}</x-ui.button>
                                </form>
                                <form method="POST" action="{{ route('beauty.quote.desk', [$quote->public_id, $r['seq']]) }}" class="mt-2 flex flex-wrap items-end gap-1" data-quote-desk="{{ $r['seq'] }}">
                                    @csrf
                                    <x-ui.select name="money_account_id" :id="'quote-money-'.$r['seq']" :label="__('beauty::quote.money_account')" :options="$accounts ?? []" required />
                                    <x-ui.button type="submit" icon="check">{{ __('beauty::quote.desk') }}</x-ui.button>
                                </form>
                            @endif
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (filled($quote->terms))
        <h3 class="mb-1 font-semibold">{{ __('beauty::quote.terms') }}</h3>
        <p class="mb-3 whitespace-pre-line">{{ $quote->terms }}</p>
    @endif
    <p class="text-xs text-(--color-ink-muted)">{{ __('beauty::quote.note_on_paper') }}</p>
</article>
