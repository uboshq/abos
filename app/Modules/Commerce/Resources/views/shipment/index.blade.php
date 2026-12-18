{{-- ⭐ D4 (20 Dec 2026) — কুরিয়ারের পার্সেল: কুরিয়ার ধরে কাছে পড়ে থাকা COD, আর প্রতিটা পার্সেল ([[ShipmentController::index()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::shipment.list_title') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        {{-- ⓘ খোঁজা (কনসাইনমেন্ট) শেয়ার্ড টুলবারের ঘরে (ToolbarTest; look19, ১৯ ডিসেম্বর ২০২৬) — `q` একই, টুলবার পাতার GET ফর্মের ভেতরে (টাইপ করলে ফর্মটাই জমা) --}}
        <form method="GET" action="{{ route('commerce.shipment.index') }}" class="flex flex-wrap items-end gap-3">
            <div class="w-full"><x-ui.toolbar :search-placeholder="__('commerce::shipment.consignment')" :filter="false" :export="false" :share="false" :print="false" :refresh="false" :density="false" /></div>
            <x-ui.select name="courier" :label="__('commerce::shipment.courier_label')" placeholder="—" :selected="$filters['courier'] ?? null"
                         :options="collect(\App\Modules\Commerce\Models\CourierAccount::COURIERS)->mapWithKeys(fn ($c) => [$c => __('commerce::shipment.courier.'.$c)])->all()" />
            <x-ui.select name="status" :label="__('commerce::shipment.status_label')" placeholder="—" :selected="$filters['status'] ?? null"
                         :options="collect(\App\Modules\Commerce\Support\ShipmentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => __('commerce::shipment.status.'.$s->value)])->all()" />
            <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.show') }}</x-ui.button>
            @can('commerce.payment.reconcile')
                <x-ui.button :href="route('commerce.payment.settle')" tone="primary">{{ __('commerce::shipment.settle') }}</x-ui.button>
            @endcan
        </form>

        @if ($owed->isNotEmpty())
            <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-2 text-sm font-semibold">{{ __('commerce::shipment.owed_title') }}</h2>
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::shipment.courier_label') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::payment.count') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::shipment.collected') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::shipment.fee') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::shipment.expected') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::payment.not_in_books') }}</th>
                        </tr>
                    </thead>
                    <tbody class="tabular-nums">
                        @foreach ($owed as $o)
                            <tr>
                                <td>{{ __('commerce::shipment.courier.'.$o->courier) }}</td>
                                <td class="text-end">{{ $o->n }}</td>
                                <td class="text-end">{{ \App\Core\Support\Money::format($o->collected, 2) }}</td>
                                <td class="text-end">{{ \App\Core\Support\Money::format($o->fees, 2) }}</td>
                                <td class="text-end font-medium">{{ \App\Core\Support\Money::format(bcsub(\App\Core\Support\Money::of($o->collected), \App\Core\Support\Money::of($o->fees), 4), 2) }}</td>
                                <td class="text-end">{{ $o->not_booked }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('commerce::shipment.owed_hint') }}</p>
            </section>
        @endif

        <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @if ($rows->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::shipment.none') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::payment.when') }}</th>
                            <th scope="col">{{ __('commerce::payment.order') }}</th>
                            <th scope="col">{{ __('commerce::shipment.courier_label') }}</th>
                            <th scope="col">{{ __('commerce::shipment.consignment') }}</th>
                            <th scope="col">{{ __('commerce::shipment.status_label') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::shipment.cod') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::shipment.collected') }}</th>
                            <th scope="col">{{ __('commerce::payment.books') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $s)
                            <tr>
                                <td class="whitespace-nowrap">{{ $s->created_at?->format('d M Y H:i') }}</td>
                                <td>
                                    @if ($s->order)
                                        <a href="{{ route('commerce.order.show', $s->order) }}" class="underline">{{ $s->order->salesOrder?->document_no ?? '#'.$s->order->id }}</a>
                                        {{-- ⭐ E7 --}}
                                        @if ($s->order->is_gift)
                                            <span title="{{ __('commerce::gift.mark') }}">🎁<span class="sr-only">{{ __('commerce::gift.mark') }}</span></span>
                                        @endif
                                    @endif
                                </td>
                                <td>{{ __('commerce::shipment.courier.'.$s->courier) }}</td>
                                <td class="font-mono text-xs">{{ $s->consignment_id }}</td>
                                <td>{{ __('commerce::shipment.status.'.$s->status->value) }}</td>
                                <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format($s->cod_amount, 2) }}</td>
                                <td class="text-end tabular-nums">{{ bccomp(\App\Core\Support\Money::of($s->collected), '0', 4) > 0 ? \App\Core\Support\Money::format($s->collected, 2) : '' }}</td>
                                <td>{{ $s->cod_voucher_id ? __('commerce::payment.in_books') : ($s->books_note ?? '') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <x-ui.pager :rows="$rows" />
                <x-ui.list-totals :rows="$rows" />
            @endif
        </section>
    </div>
</x-layouts.app>
