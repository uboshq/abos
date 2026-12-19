{{-- ⭐ কার্ড ও বিকাশের টাকা মেলানো — কাউন্টারের কার্ড/MFS রসিদ clearing থেকে ব্যাংকে (CO, ২১ ডিসেম্বর ২০২৬; [[CardSettleController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::card_settle.title') }}</x-slot:title>

    <x-ui.page-header :title="__('pos::card_settle.title')" />

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))<div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)" data-card-settle-saved>{{ session('saved') }}</div>@endif

        <p class="text-sm text-(--color-ink-muted)">{{ __('pos::card_settle.note') }}</p>

        @if ($methods === [])
            <p class="text-sm" data-card-settle-empty>{{ __('pos::card_settle.no_method') }}</p>
        @else
            <form method="GET" action="{{ route('pos.card_settle') }}" data-boxed
                  class="flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <x-ui.select name="method" :label="__('pos::card_settle.method')" :options="$methods" :selected="$method?->id" required />
                <x-ui.button type="submit" tone="secondary">{{ __('pos::card_settle.show') }}</x-ui.button>
            </form>

            @if ($method !== null)
                <form method="POST" action="{{ route('pos.card_settle.compare') }}" data-boxed
                      class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    @csrf
                    <input type="hidden" name="payment_method_id" value="{{ $method->id }}">
                    <label for="ta-report" class="block text-sm">
                        <span class="font-medium">{{ __('pos::card_settle.report') }}</span>
                        <textarea id="ta-report" name="report" rows="5" required maxlength="200000" class="mt-1 block w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-mono text-xs">{{ old('report', $report ?? '') }}</textarea>
                        <span class="mt-1 block text-xs text-(--color-ink-muted)">{{ __('pos::card_settle.report_hint') }}</span>
                    </label>
                    <x-ui.button type="submit" tone="secondary">{{ __('pos::card_settle.compare') }}</x-ui.button>
                </form>

                <form method="POST" action="{{ route('pos.card_settle.submit') }}" data-boxed
                      class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    @csrf
                    <input type="hidden" name="payment_method_id" value="{{ $method->id }}">
                    <h2 class="text-sm font-semibold">{{ __('pos::card_settle.waiting', ['n' => $waiting->count(), 'total' => \App\Core\Support\Money::format($total, 2)]) }}</h2>

                    @if ($waiting->isEmpty())
                        <p class="text-sm text-(--color-ink-muted)" data-card-settle-nothing>{{ __('pos::card_settle.nothing_waiting') }}</p>
                    @else
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs text-(--color-ink-muted)">
                                    <th class="w-8 py-1"><span class="sr-only">{{ __('pos::card_settle.pick') }}</span></th>
                                    <th class="py-1">{{ __('sales::card_settlement.col_receipt') }}</th>
                                    <th class="py-1">{{ __('sales::card_settlement.col_date') }}</th>
                                    <th class="py-1">{{ __('sales::card_settlement.col_reference') }}</th>
                                    <th class="py-1">{{ __('sales::card_settlement.col_cashier') }}</th>
                                    <th class="py-1 text-right">{{ __('sales::card_settlement.col_amount') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-(--color-border)">
                                @foreach ($waiting as $row)
                                    <tr>
                                        <td class="py-1"><input type="checkbox" name="receipts[]" value="{{ $row['receipt']->id }}" class="size-4" @checked(in_array((int) $row['receipt']->id, $checked, true)) aria-label="{{ $row['receipt']->document_no }}"></td>
                                        <td class="py-1 font-mono text-xs">{{ $row['receipt']->document_no }}</td>
                                        <td class="py-1">{{ \Illuminate\Support\Carbon::parse($row['receipt']->trx_date)->toDateString() }}</td>
                                        <td class="py-1 font-mono text-xs">{{ $row['receipt']->instrument_no }}</td>
                                        <td class="py-1">{{ $row['receipt']->creator?->name }}</td>
                                        <td class="py-1 text-right tabular-nums">{{ \App\Core\Support\Money::format($row['amount'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="font-semibold">
                                    <td colspan="5" class="py-1">{{ __('pos::card_settle.total') }}</td>
                                    <td class="py-1 text-right tabular-nums">{{ \App\Core\Support\Money::format($total, 2) }}</td>
                                </tr>
                            </tfoot>
                        </table>

                        @if ($result !== null)
                            @foreach (['amount_differs' => 'differs', 'not_in_bank' => 'not_in_report'] as $key => $word)
                                @if ($result[$key] !== [])
                                    <h3 class="text-sm font-semibold text-(--color-badge-warning-ink)">{{ __('pos::card_settle.'.$word, ['n' => count($result[$key])]) }}</h3>
                                    <ul class="divide-y divide-(--color-border) text-sm">
                                        @foreach ($result[$key] as $row)
                                            <li class="py-1">
                                                <span class="font-mono text-xs">{{ $row['receipt']->instrument_no }}</span> ·
                                                <span class="tabular-nums">{{ \App\Core\Support\Money::format($row['amount'], 2) }}</span>
                                                @isset($row['bank_amount']) · {{ __('pos::card_settle.report_says', ['amount' => $row['bank_amount']]) }} @endisset
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            @endforeach
                            @if ($result['bank_only'] !== [])
                                <h3 class="text-sm font-semibold text-(--color-badge-warning-ink)">{{ __('pos::card_settle.report_only', ['n' => count($result['bank_only'])]) }}</h3>
                                <ul class="divide-y divide-(--color-border) text-sm">
                                    @foreach ($result['bank_only'] as $i)
                                        <li class="py-1"><span class="font-mono text-xs">{{ $lines[$i]['reference'] ?? '' }}</span> · <span class="tabular-nums">{{ $lines[$i]['amount'] ?? '' }}</span></li>
                                    @endforeach
                                </ul>
                            @endif
                        @endif

                        @if ($refunds->isNotEmpty())
                            <h3 class="text-sm font-semibold">{{ __('sales::card_settlement.refunds') }}</h3>
                            <ul class="divide-y divide-(--color-border) text-sm">
                                @foreach ($refunds as $row)
                                    <li class="flex items-center gap-2 py-1">
                                        <input type="checkbox" name="refunds[]" value="{{ $row['receipt']->id }}" class="size-4" checked aria-label="{{ $row['receipt']->document_no }}">
                                        <span class="font-mono text-xs">{{ $row['receipt']->document_no }}</span>
                                        <span class="tabular-nums">−{{ \App\Core\Support\Money::format($row['amount'], 2) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        <div class="grid gap-3 sm:grid-cols-3">
                            <x-ui.field name="fee" type="number" step="0.01" min="0" inputmode="decimal" :label="__('sales::card_settlement.fee')" :value="old('fee', '0')" />
                            <x-ui.field name="bank_date" type="date" :label="__('sales::card_settlement.bank_date')" :value="old('bank_date', today()->toDateString())" required />
                            <x-ui.field name="bank_reference" :label="__('sales::card_settlement.bank_reference')" :value="old('bank_reference')" maxlength="80" />
                        </div>
                        <p class="text-xs text-(--color-ink-muted)" data-card-settle-signer>
                            {{ $signer === null ? __('pos::card_settle.posts_now') : __('pos::card_settle.goes_to', ['who' => $signer]) }}
                        </p>
                        <x-ui.button type="submit" tone="primary">{{ __('pos::card_settle.make') }}</x-ui.button>
                    @endif
                </form>
            @endif
        @endif
    </div>
</x-layouts.app>
