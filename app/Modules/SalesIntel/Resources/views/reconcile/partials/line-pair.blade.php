{{--
    ⓘ ব্যাংকের এক সারির "জোড়া" ঘর — ✓ ডিস্ট্রিবিউটর · এই মডিউলের নয় (ফিরিয়ে আনুন) · "নিশ্চিত করুন" (প্রস্তাব) · "হাতে জোড়া…"।
    ⛔ আলাদা ব্লেড, যাতে প্রতিটা POST ফর্ম আসল `@csrf` পায় — `_token`-এর সাথে দ্বৈত-জমার `_once` আর শাখার `_branch`;
      PHP-লেখায় `csrf_field()` কেবল প্রথমটা বসাত ([[EveryFormCarriesItsOwnTokenTest]])।
--}}
@php
    $chip = fn (string $tone, string $text) => '<span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" style="'.$tint[$tone].'">'.e($text).'</span>';
@endphp
@if ($line->status === 'matched')
    {!! $chip('success', '✓ '.($line->entry?->distributor?->name ?? __('sales_intel::reconcile.matched'))) !!}
@elseif ($line->status === 'not_ours')
    {!! $chip('draft', __('sales_intel::reconcile.not_ours')) !!}
    @if ($canMatch)
        <form method="POST" action="{{ route('sales_intel.reconcile.ours', $line) }}" class="inline">
            @csrf
            <input type="hidden" name="ours" value="1">
            <button type="submit" class="ms-1 text-2xs text-(--color-link) hover:underline">{{ __('sales_intel::reconcile.reopen') }}</button>
        </form>
    @endif
@elseif (! $canMatch)
    {!! $chip('draft', __('sales_intel::reconcile.open')) !!}
@elseif (isset($proposals[$line->id]))
    <form method="POST" action="{{ route('sales_intel.reconcile.confirm', $line) }}" data-confirm-pair>
        @csrf
        <input type="hidden" name="entry_id" value="{{ (int) $proposals[$line->id] }}">
        <button type="submit" class="rounded-(--radius-field) bg-(--color-brand-600) px-2.5 py-1 text-xs font-semibold text-(--color-brand-ink) hover:bg-(--color-brand-700)">{{ __('sales_intel::reconcile.confirm') }}</button>
    </form>
@else
    @php
        $same = $openClaims->filter(fn ($e) => bccomp((string) $e->net_amount, (string) $line->amount, 4) === 0);
    @endphp
    <details class="relative" data-hand-pair>
        <summary class="cursor-pointer list-none rounded-(--radius-field) border border-(--color-border) px-2.5 py-1 text-xs font-semibold hover:bg-(--color-surface-sunken)">{{ __('sales_intel::reconcile.hand_pair') }}</summary>
        <div class="absolute end-0 z-20 mt-1 w-72 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 shadow-lg">
            @if ($same->isEmpty())
                <p class="text-2xs text-(--color-ink-muted)">{{ __('sales_intel::reconcile.no_same_amount') }}</p>
            @else
                <form method="POST" action="{{ route('sales_intel.reconcile.confirm', $line) }}" class="space-y-1">
                    @csrf
                    <label class="block text-2xs text-(--color-ink-muted)" for="pick-{{ (int) $line->id }}">{{ __('sales_intel::reconcile.pick_claim') }}</label>
                    <select id="pick-{{ (int) $line->id }}" name="entry_id" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) text-sm text-(--color-ink)">
                        @foreach ($same as $e)
                            <option value="{{ (int) $e->id }}">{{ $e->entry_date->format('d-m').' · '.($e->distributor?->name ?? '').' · '.($e->reference ?: '—') }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="rounded-(--radius-field) bg-(--color-brand-600) px-2.5 py-1 text-xs font-semibold text-(--color-brand-ink) hover:bg-(--color-brand-700)">{{ __('sales_intel::reconcile.confirm') }}</button>
                </form>
            @endif
            <form method="POST" action="{{ route('sales_intel.reconcile.ours', $line) }}" class="mt-2">
                @csrf
                <input type="hidden" name="ours" value="0">
                <button type="submit" class="text-2xs text-(--color-link) hover:underline">{{ __('sales_intel::reconcile.mark_not_ours') }}</button>
            </form>
        </div>
    </details>
@endif
