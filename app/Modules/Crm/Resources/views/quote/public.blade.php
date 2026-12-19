{{--
    ⭐ C7 — গ্রাহকের কোটেশন-পাতা ([[QuoteAnswerController]])। ⛔ কেবল কাগজটা: ভেতরের টীকা, খরচ, লাভ দেখানো হয় না।
--}}
<x-auth.plain :title="__('crm::quote.page_title')" :lead="($company?->name() ?? '') . ' · ' . $quotation->document_no">
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <dl class="grid grid-cols-2 gap-2 text-sm">
        <div><dt class="text-(--color-ink-muted)">{{ __('crm::quote.for') }}</dt><dd>{{ $quotation->customer?->name() ?? '-' }}</dd></div>
        <div><dt class="text-(--color-ink-muted)">{{ __('crm::quote.date') }}</dt><dd>{{ $quotation->trx_date?->format('d/m/Y') }}</dd></div>
        <div><dt class="text-(--color-ink-muted)">{{ __('crm::quote.valid_until') }}</dt><dd>{{ $quotation->valid_until?->format('d/m/Y') }}</dd></div>
    </dl>

    <table class="ui-list mt-4 w-full text-sm">
        <thead>
            <tr>
                <th scope="col" class="text-left">{{ __('crm::quote.item') }}</th>
                <th scope="col" class="text-right">{{ __('crm::quote.qty') }}</th>
                <th scope="col" class="text-right">{{ __('crm::quote.rate') }}</th>
                <th scope="col" class="text-right">{{ __('crm::quote.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($quotation->lines as $line)
                <tr>
                    <td>{{ $line->product?->name() ?? '-' }}</td>
                    <td class="text-right tabular-nums">{{ rtrim(rtrim(\App\Core\Support\Money::round($line->qty, 4), '0'), '.') }}</td>
                    <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($line->rate) }}</td>
                    <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($line->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            @if (bccomp(\App\Core\Support\Money::of($quotation->tax), '0', 4) !== 0)
                <tr><th scope="row" colspan="3" class="text-right font-normal">{{ __('crm::quote.tax') }}</th>
                    <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($quotation->tax) }}</td></tr>
            @endif
            <tr><th scope="row" colspan="3" class="text-right">{{ __('crm::quote.total') }}</th>
                <td class="text-right font-semibold tabular-nums">{{ \App\Core\Support\Money::format($quotation->total) }}</td></tr>
        </tfoot>
    </table>

    @if ($link->answered_at)
        <p class="mt-4 text-sm font-semibold">{{ $link->answer === 'accepted' ? __('crm::quote.said_yes', ['name' => $link->signer_name]) : __('crm::quote.said_no', ['name' => $link->signer_name]) }}</p>
    @elseif ($live)
        <form method="POST" action="{{ route('crm.quote.answer', $token) }}" class="mt-4 grid gap-3">
            @csrf
            <x-ui.field name="name" :label="__('crm::quote.your_name')" required :value="old('name')" autocomplete="name" />
            <div class="block">
                <label for="crm-quote-public-note" class="mb-1 block text-sm font-medium">{{ __('crm::quote.note') }}</label>
                <textarea id="crm-quote-public-note" name="note" rows="2" maxlength="1000"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('note') }}</textarea>
                <span class="mt-1 block text-xs text-(--color-ink-muted)">{{ __('crm::quote.note_hint') }}</span>
            </div>
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="agree" value="1" @checked(old('agree'))>
                {{ __('crm::quote.agree') }}
            </label>
            <div class="flex flex-wrap gap-2">
                <x-ui.button type="submit" name="answer" value="accept" tone="primary">{{ __('crm::quote.accept') }}</x-ui.button>
                <x-ui.button type="submit" name="answer" value="reject" tone="secondary">{{ __('crm::quote.reject') }}</x-ui.button>
            </div>
        </form>
    @else
        <p class="mt-4 text-sm text-(--color-ink-muted)">{{ __('crm::quote.closed') }}</p>
    @endif

    {{-- ⭐ দ্বিতীয় ফাঁক ৭ — পাতা খোলা থাকার সময় ([[DocViews::beat()]]) --}}
    @isset($view)
        <span hidden data-doc-beat="{{ route('crm.quote.beat', $token) }}" data-view="{{ $view->public_id }}" data-csrf="{{ csrf_token() }}"></span>
        <script src="{{ asset('crm-doc-beat.js') }}" nonce="{{ \App\Core\Support\Csp::nonce() }}" defer></script>
    @endisset
</x-auth.plain>
