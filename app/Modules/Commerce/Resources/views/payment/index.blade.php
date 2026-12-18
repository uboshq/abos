{{-- ⭐ D3-২ (17 Dec 2026) — অনলাইনে নেওয়া টাকা: গেটওয়ে ধরে মোট আর প্রতিটা চেষ্টা ([[PaymentController::index()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::payment.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <form method="GET" action="{{ route('commerce.payment.index') }}" class="flex flex-wrap items-end gap-3">
            <x-ui.select name="gateway" :label="__('commerce::payment.gateway_label')" placeholder="—" :selected="$filters['gateway'] ?? null"
                         :options="collect(\App\Modules\Commerce\Services\OnlinePayments::DRIVERS)->mapWithKeys(fn ($g) => [$g => __('commerce::payment.gateway.'.$g)])->all()" />
            <x-ui.select name="status" :label="__('commerce::payment.status_label')" placeholder="—" :selected="$filters['status'] ?? null"
                         :options="collect(\App\Modules\Commerce\Support\PaymentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => __('commerce::payment.status.'.$s->value)])->all()" />
            <x-ui.field name="from" type="date" :label="__('commerce::payment.from')" :value="$filters['from'] ?? null" />
            <x-ui.field name="to" type="date" :label="__('commerce::payment.to')" :value="$filters['to'] ?? null" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.show') }}</x-ui.button>
            @if ($canReconcile)
                <x-ui.button :href="route('commerce.payment.settle')" tone="primary">{{ __('commerce::payment.settle') }}</x-ui.button>
            @endif
        </form>

        @if ($totals->isNotEmpty())
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <table class="w-full text-sm">
                    <thead class="text-(--color-ink-muted)">
                        <tr>
                            <th class="py-1 text-start font-medium">{{ __('commerce::payment.gateway_label') }}</th>
                            <th class="py-1 text-end font-medium">{{ __('commerce::payment.count') }}</th>
                            <th class="py-1 text-end font-medium">{{ __('commerce::payment.taken') }}</th>
                            <th class="py-1 text-end font-medium">{{ __('commerce::payment.given_back') }}</th>
                            <th class="py-1 text-end font-medium">{{ __('commerce::payment.net') }}</th>
                            <th class="py-1 text-end font-medium">{{ __('commerce::payment.not_in_books') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--color-border) tabular-nums">
                        @foreach ($totals as $t)
                            <tr>
                                <td class="py-1">{{ __('commerce::payment.gateway.'.$t->gateway) }}</td>
                                <td class="py-1 text-end">{{ $t->n }}</td>
                                <td class="py-1 text-end">{{ \App\Core\Support\Money::format($t->taken, 2) }}</td>
                                <td class="py-1 text-end">{{ \App\Core\Support\Money::format($t->back, 2) }}</td>
                                <td class="py-1 text-end font-medium">{{ \App\Core\Support\Money::format(bcsub(\App\Core\Support\Money::of($t->taken), \App\Core\Support\Money::of($t->back), 4), 2) }}</td>
                                <td class="py-1 text-end">{{ $t->not_booked }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($payments->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::payment.none') }}</p>
            @else
                <table class="w-full text-sm">
                    <thead class="text-(--color-ink-muted)">
                        <tr>
                            <th class="py-1 text-start font-medium">{{ __('commerce::payment.when') }}</th>
                            <th class="py-1 text-start font-medium">{{ __('commerce::payment.order') }}</th>
                            <th class="py-1 text-start font-medium">{{ __('commerce::payment.gateway_label') }}</th>
                            <th class="py-1 text-start font-medium">{{ __('commerce::payment.gateway_ref') }}</th>
                            <th class="py-1 text-end font-medium">{{ __('commerce::payment.amount') }}</th>
                            <th class="py-1 text-end font-medium">{{ __('commerce::payment.given_back') }}</th>
                            <th class="py-1 text-start font-medium">{{ __('commerce::payment.status_label') }}</th>
                            <th class="py-1 text-start font-medium">{{ __('commerce::payment.books') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--color-border)">
                        @foreach ($payments as $p)
                            <tr>
                                <td class="py-1 whitespace-nowrap">{{ $p->created_at?->format('d M Y H:i') }}</td>
                                <td class="py-1">
                                    @if ($p->order)
                                        <a href="{{ route('commerce.order.show', $p->order) }}" class="underline">{{ $p->order->salesOrder?->document_no ?? '#'.$p->order->id }}</a>
                                    @endif
                                </td>
                                <td class="py-1">{{ __('commerce::payment.gateway.'.$p->gateway) }}</td>
                                <td class="py-1 font-mono text-xs">{{ $p->gateway_ref ?? $p->tran_id }}</td>
                                <td class="py-1 text-end tabular-nums">{{ \App\Core\Support\Money::format($p->amount, 2) }}</td>
                                <td class="py-1 text-end tabular-nums">{{ bccomp(\App\Core\Support\Money::of($p->refunded_amount), '0', 4) > 0 ? \App\Core\Support\Money::format($p->refunded_amount, 2) : '' }}</td>
                                <td class="py-1">{{ __('commerce::payment.status.'.$p->status->value) }}</td>
                                <td class="py-1">{{ $p->receipt_voucher_id ? __('commerce::payment.in_books') : ($p->failed_reason ?? '') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <x-ui.pager :rows="$payments" />
                <x-ui.list-totals :rows="$payments" />
            @endif
        </section>
    </div>
</x-layouts.app>
