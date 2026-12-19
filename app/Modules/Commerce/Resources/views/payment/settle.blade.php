{{-- ⭐ D3-২ (17 Dec 2026) — গেটওয়ের settlement মিলানো: রিপোর্ট পেস্ট → মিল → এক কাগজ ([[CardSettlements]]-এর হুবহু) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::payment.settle') }}</x-slot:title>

    <x-ui.page-header :title="__('commerce::payment.settle')" />

    <div class="max-w-screen-2xl space-y-4">
        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::payment.settle_note') }}</p>

        <form method="POST" action="{{ route('commerce.payment.compare') }}" data-boxed
              class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @csrf
            <x-ui.select name="payment_method_id" :label="__('commerce::payment.method')" :options="$methods" :selected="old('payment_method_id', $method?->id)" required />
            <label for="ta-report" class="block text-sm">
                <span class="font-medium">{{ __('commerce::payment.report') }}</span>
                <textarea id="ta-report" name="report" rows="8" required maxlength="200000" class="mt-1 block w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-mono text-xs">{{ old('report', $report ?? '') }}</textarea>
                <span class="mt-1 block text-xs text-(--color-ink-muted)">{{ __('commerce::payment.report_hint') }}</span>
            </label>
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.compare') }}</x-ui.button>
        </form>

        @if ($result !== null)
            <form method="POST" action="{{ route('commerce.payment.submit') }}" data-boxed
                  class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                <input type="hidden" name="payment_method_id" value="{{ $method->id }}">
                <h2 class="text-sm font-semibold">{{ __('commerce::payment.matched', ['n' => count($result['matched'])]) }}</h2>
                <ul class="divide-y divide-(--color-border) text-sm">
                    @foreach ($result['matched'] as $row)
                        <li class="flex items-center gap-2 py-1">
                            <input type="checkbox" name="receipts[]" value="{{ $row['receipt']->id }}" class="size-4" checked aria-label="{{ $row['receipt']->instrument_no }}">
                            <span class="font-mono text-xs">{{ $row['receipt']->instrument_no }}</span>
                            <span class="tabular-nums">{{ \App\Core\Support\Money::format($row['amount'], 2) }}</span>
                        </li>
                    @endforeach
                </ul>

                @foreach (['amount_differs' => 'differs', 'not_in_bank' => 'not_in_gateway'] as $key => $word)
                    @if ($result[$key] !== [])
                        <h2 class="text-sm font-semibold text-(--color-badge-warning-ink)">{{ __('commerce::payment.'.$word, ['n' => count($result[$key])]) }}</h2>
                        <ul class="divide-y divide-(--color-border) text-sm">
                            @foreach ($result[$key] as $row)
                                <li class="py-1">
                                    <span class="font-mono text-xs">{{ $row['receipt']->instrument_no }}</span> ·
                                    <span class="tabular-nums">{{ \App\Core\Support\Money::format($row['amount'], 2) }}</span>
                                    @isset($row['bank_amount']) · {{ __('commerce::payment.gateway_says', ['amount' => $row['bank_amount']]) }} @endisset
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endforeach

                @if ($result['bank_only'] !== [])
                    <h2 class="text-sm font-semibold text-(--color-badge-warning-ink)">{{ __('commerce::payment.gateway_only', ['n' => count($result['bank_only'])]) }}</h2>
                    <ul class="divide-y divide-(--color-border) text-sm">
                        @foreach ($result['bank_only'] as $i)
                            <li class="py-1"><span class="font-mono text-xs">{{ $lines[$i]['reference'] ?? '' }}</span> · <span class="tabular-nums">{{ $lines[$i]['amount'] ?? '' }}</span></li>
                        @endforeach
                    </ul>
                @endif

                @if ($refunds->isNotEmpty())
                    <h2 class="text-sm font-semibold">{{ __('commerce::payment.refunds_this_day', ['n' => $refunds->count()]) }}</h2>
                    <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::payment.refunds_hint') }}</p>
                    <ul class="divide-y divide-(--color-border) text-sm">
                        @foreach ($refunds as $row)
                            <li class="flex items-center gap-2 py-1">
                                <input type="checkbox" name="refunds[]" value="{{ $row['receipt']->id }}" class="size-4" checked aria-label="{{ $row['receipt']->instrument_no }}">
                                <span class="font-mono text-xs">{{ $row['receipt']->instrument_no }}</span>
                                <span class="tabular-nums">−{{ \App\Core\Support\Money::format($row['amount'], 2) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($result['matched'] !== [])
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-ui.field name="fee" type="number" step="0.01" min="0" inputmode="decimal" :label="__('commerce::payment.fee')" :value="old('fee', ($expectedFee ?? ['0', 0])[0])" />
                        <x-ui.field name="bank_date" type="date" :label="__('commerce::payment.bank_date')" :value="old('bank_date', today()->toDateString())" required />
                        <x-ui.field name="bank_reference" :label="__('commerce::payment.bank_reference')" :value="old('bank_reference')" maxlength="80" />
                    </div>
                    @if (($expectedFee ?? ['0', 0])[1] > 0)
                        <p class="text-xs text-(--color-ink-muted)" data-expected-fee="{{ $expectedFee[0] }}">{{ __('commerce::payment.fee_expected', ['fee' => \App\Core\Support\Money::format($expectedFee[0], 2), 'n' => $expectedFee[1], 'of' => count($result['matched'])]) }}</p>
                    @endif
                    <x-ui.button type="submit" tone="primary">{{ __('commerce::payment.make_settlement') }}</x-ui.button>
                @endif
            </form>
        @endif
    </div>
</x-layouts.app>
