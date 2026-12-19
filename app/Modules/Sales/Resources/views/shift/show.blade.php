{{--
    Z-রিপোর্ট — একটা বন্ধ শিফটের হিসাব।

    ── পার্থক্যটা লুকানো হয় না ──────────────────────────────────────────
    কম পড়লে লাল, বেশি হলে অ্যাম্বার, মিললে সবুজ। ঘাটতিটা ছোট করে
    দেখালে বা "সমন্বয়" নামে চেপে দিলে ব্যবস্থাটার একমাত্র কাজটাই বাদ
    যেত: প্রশ্নটা তোলা।

    বেশি থাকাও সমস্যা, আর সেটা কম লোকে ভাবে — বেশি মানে সাধারণত একটা
    আদায় কোথাও লেখা হয়নি, অর্থাৎ কোনো গ্রাহকের খাতায় টাকাটা বসেনি।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::menu.shift') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('sales::menu.shift')"
                          :subtitle="$shift->till?->name().' · '.$shift->user?->name" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.errors />

    <div data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p class="mb-4 text-sm text-(--color-ink-muted)">
            {{ \App\Core\Support\DateFormat::format($shift->opened_at) }}
            · {{ $shift->opened_at?->format('H:i') }}–{{ $shift->closed_at?->format('H:i') }}
            · {{ __('sales::message.shift_bills') }}: <span class="num">{{ $figures['bills'] }}</span>
        </p>

        <table class="ui-grid is-flush w-full text-sm">
            <tbody>
                @foreach ([
                    'shift_opening' => $figures['opening'],
                    'shift_cash_in' => $figures['cash_in'],
                    'shift_cash_out' => $figures['cash_out'],
                ] as $label => $value)
                    <tr class="border-b border-(--color-border)">
                        <td>{{ __('sales::message.'.$label) }}</td>
                        <td class="num">{{ \App\Core\Support\Money::format($value) }}</td>
                    </tr>
                @endforeach

                <tr class="border-b border-(--color-border) font-medium">
                    <td>{{ __('sales::message.shift_expected') }}</td>
                    <td class="num">{{ \App\Core\Support\Money::format($figures['expected']) }}</td>
                </tr>

                <tr class="border-b border-(--color-border) font-medium">
                    <td>{{ __('sales::message.shift_counted') }}</td>
                    <td class="num">{{ \App\Core\Support\Money::format($figures['counted']) }}</td>
                </tr>
            </tbody>
        </table>

        @php
            // ঋণাত্মক = কম, ধনাত্মক = বেশি, শূন্য = মিলেছে
            $sign = bccomp((string) $figures['difference'], '0', 4);

            $tone = match (true) {
                $sign < 0 => ['bg' => 'danger', 'note' => 'shift_short'],
                $sign > 0 => ['bg' => 'pending', 'note' => 'shift_over'],
                default => ['bg' => 'success', 'note' => 'shift_matched'],
            };
        @endphp

        <div class="mt-4 rounded-(--radius-field) bg-(--color-badge-{{ $tone['bg'] }}-bg) px-3 py-3
                    text-(--color-badge-{{ $tone['bg'] }}-ink)">
            <div class="flex items-baseline justify-between">
                <span class="font-medium">{{ __('sales::message.shift_difference') }}</span>
                <span class="num text-xl font-semibold">
                    {{ \App\Core\Support\Money::format($figures['difference']) }}
                </span>
            </div>

            <p class="mt-1 text-2xs">{{ __('sales::message.'.$tone['note']) }}</p>
        </div>

        @if ($shift->narration)
            <p class="mt-3 text-sm text-(--color-ink-muted)">{{ $shift->narration }}</p>
        @endif
    </div>

    {{-- ⭐ Z-এর পরে ব্যাংকে জমা — মালিকের ok ১০ ডিসেম্বর ২০২৬ (নমুনা "Z-এর-পরে-ব্যাংকে-জমা", প্রস্তাব ক, হুবহু): গোনা / জমা / বাকি,
         জমার তালিকা, বোতাম কেবল এই শিফটের ক্যাশিয়ারের; পর্দা কাউন্টারের Alt+B পর্দার একই ঘর, বাকি টাকা আগে থেকে বসানো
         ([[ShiftMovements::bankDeposit()]] নিয়ম রাখে)। ⓘ ভুল পিন/স্লিপে পর্দা আবার খোলে, লেখা ভরা থাকে (`_dialog`)। --}}
    @include('sales::refund.partials.day-list', ['refundsToday' => $refundsToday ?? collect()])

    @if ($deposit)
        @php($depBack = old('_dialog') === 'deposit')
        @php($noneLeft = bccomp($deposit['left'], '0', 4) <= 0)
        <section data-z-deposit aria-labelledby="z-dep-h" x-data="{ open: {{ $depBack ? 'true' : 'false' }} }"
                 x-effect="open ? ($refs.dlg.open || $refs.dlg.showModal()) : ($refs.dlg.open && $refs.dlg.close())"
                 class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="mb-3 flex items-baseline justify-between gap-3">
                <h2 id="z-dep-h" class="text-lg font-semibold text-balance">{{ __('sales::counter.z_dep_head') }}</h2>
                <span class="text-sm text-(--color-ink-muted)">{{ __('sales::counter.z_dep_from') }}</span>
            </div>

            <dl class="mb-3 grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                <div class="rounded-(--radius-field) border border-(--color-border) px-3 py-2">
                    <dt class="text-sm text-(--color-ink-muted)">{{ __('sales::counter.z_dep_counted') }}</dt>
                    <dd class="num text-xl font-semibold" data-z-counted>৳{{ \App\Core\Support\Money::format($deposit['counted']) }}</dd>
                </div>
                <div class="rounded-(--radius-field) border border-(--color-border) px-3 py-2">
                    <dt class="text-sm text-(--color-ink-muted)">{{ __('sales::counter.z_dep_done') }}</dt>
                    <dd class="num text-xl font-semibold" data-z-deposited>৳{{ \App\Core\Support\Money::format($deposit['deposited']) }}</dd>
                </div>
                <div class="rounded-(--radius-field) border border-(--color-brand-500) bg-(--color-badge-info-bg) px-3 py-2">
                    <dt class="text-sm text-(--color-ink-muted)">{{ __('sales::counter.z_dep_left') }}</dt>
                    <dd class="num text-xl font-semibold text-(--color-badge-info-ink)" data-z-left>৳{{ \App\Core\Support\Money::format($deposit['left']) }}</dd>
                </div>
            </dl>

            @if ($deposit['rows']->isNotEmpty())
                {{-- ⓘ সরানো যায় এমন খোপ কি-বোর্ডেও পৌঁছায় (axe scrollable-region-focusable) --}}
                <div class="overflow-x-auto" tabindex="0" role="region" aria-labelledby="z-dep-h">
                    <table class="ui-grid w-full text-sm">
                        <thead>
                            <tr class="border-b border-(--color-border) text-(--color-ink-muted)">
                                <th scope="col" class="text-start font-semibold">{{ __('sales::counter.z_dep_time') }}</th>
                                <th scope="col" class="text-start font-semibold">{{ __('sales::counter.deposit_to') }}</th>
                                <th scope="col" class="text-start font-semibold">{{ __('sales::counter.z_dep_slip') }}</th>
                                <th scope="col" class="text-start font-semibold">{{ __('sales::counter.pickup_witness') }}</th>
                                <th scope="col" class="text-start font-semibold">{{ __('sales::counter.z_dep_voucher') }}</th>
                                <th scope="col" class="text-end font-semibold">{{ __('sales::counter.pickup_amount') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($deposit['rows'] as $row)
                                <tr class="border-b border-(--color-border)" data-z-dep-row>
                                    <td class="tabular">{{ $row->created_at?->format('H:i') }}</td>
                                    <td class="break-words">{{ $row->toAccount?->label() }}</td>
                                    <td><span class="whitespace-nowrap rounded-full bg-(--color-badge-info-bg) px-2 text-xs font-semibold text-(--color-badge-info-ink)" translate="no">{{ $row->reference }}</span></td>
                                    <td>{{ $row->witness?->name }}</td>
                                    <td translate="no">
                                        @if ($row->voucher && auth()->user()->can('accounts.voucher.show'))
                                            <a href="{{ route('accounts.voucher.show', $row->voucher) }}" class="text-(--color-link) underline-offset-2 hover:underline">{{ $row->voucher->document_no }}</a>
                                        @else
                                            {{ $row->voucher?->document_no }}
                                        @endif
                                    </td>
                                    <td class="num text-end">৳{{ \App\Core\Support\Money::format($row->amount) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($deposit['mine'])
                <p class="mt-3.5">
                    <x-ui.button type="button" tone="primary" @click="open = true" :disabled="$noneLeft" data-z-dep-open class="disabled:cursor-not-allowed disabled:opacity-55">
                        {{ __('sales::counter.deposit_go') }}
                    </x-ui.button>
                </p>
                @if ($noneLeft)
                    <p class="mt-2 text-sm text-(--color-ink-muted)" role="status">{{ __('sales::counter.z_dep_all') }}</p>
                @endif

                <dialog x-ref="dlg" @close="open = false" aria-labelledby="z-dep-dlg-h"
                        class="m-auto w-[min(560px,92vw)] rounded-(--radius-card) border-0 bg-(--color-surface-card) p-5 text-(--color-ink) shadow-xl
                               [overscroll-behavior:contain] backdrop:bg-black/45">
                    <form method="POST" action="{{ route('sales.pos.bank_deposit', ['shift' => $shift->id]) }}" class="grid gap-2.5">
                        @csrf
                        <input type="hidden" name="_dialog" value="deposit">
                        <h3 id="z-dep-dlg-h" class="text-lg font-bold">{{ __('sales::counter.deposit_title') }}</h3>
                        <p class="text-sm text-(--color-ink-muted)">{{ __('sales::counter.z_dep_hint', ['left' => '৳'.\App\Core\Support\Money::format($deposit['left'])]) }}</p>
                        @if ($depBack && $errors->any())
                            <p class="rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)" role="alert">{{ $errors->first() }}</p>
                        @endif
                        @if ($deposit['banks']->isEmpty())
                            <p class="rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)" role="status">{{ __('sales::counter.deposit_no_bank') }}</p>
                        @endif
                        @php($field = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border-strong) bg-(--color-surface-card) px-3 font-semibold text-(--color-ink)')
                        <label class="grid gap-1 text-sm font-semibold text-(--color-ink-muted)">{{ __('sales::counter.pickup_amount') }}
                            <input type="number" name="amount" step="0.01" min="0.01" max="{{ $deposit['left'] }}" inputmode="decimal" autocomplete="off" required autofocus
                                   value="{{ $depBack ? old('amount') : \App\Core\Support\Money::round($deposit['left'], 2) }}" class="num {{ $field }}">
                        </label>
                        <label class="grid gap-1 text-sm font-semibold text-(--color-ink-muted)">{{ __('sales::counter.deposit_to') }}
                            <select name="to_account_id" required class="{{ $field }}">
                                @foreach ($deposit['banks'] as $account)
                                    <option value="{{ $account->id }}" @selected($depBack && old('to_account_id') == $account->id)>{{ $account->label() }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm font-semibold text-(--color-ink-muted)">{{ __('sales::counter.deposit_slip') }}
                            <input type="text" name="reference" maxlength="60" required autocomplete="off" spellcheck="false" value="{{ $depBack ? old('reference') : '' }}" class="{{ $field }}">
                        </label>
                        <label class="grid gap-1 text-sm font-semibold text-(--color-ink-muted)">{{ __('sales::counter.pickup_witness') }}
                            <select name="witnessed_by" required class="{{ $field }}">
                                <option value="">{{ __('sales::counter.giver_pick') }}</option>
                                @foreach ($deposit['witnesses'] as $w)
                                    <option value="{{ $w->id }}" @selected($depBack && old('witnessed_by') == $w->id)>{{ $w->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm font-semibold text-(--color-ink-muted)">{{ __('sales::counter.pickup_pin') }}
                            <input type="password" name="witness_pin" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" required autocomplete="off" class="{{ $field }}">
                        </label>
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button type="submit" tone="primary" :disabled="$deposit['banks']->isEmpty()" class="disabled:cursor-not-allowed disabled:opacity-55">{{ __('sales::counter.deposit_go') }}</x-ui.button>
                            <x-ui.button type="button" @click="open = false">{{ __('core.action.cancel') }}</x-ui.button>
                        </div>
                    </form>
                </dialog>
            @endif
        </section>
    @endif
</x-layouts.app>
