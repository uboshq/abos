{{--
    ⭐ D4 (20 Dec 2026) — অর্ডারের পার্সেল: কুরিয়ারে বুক (অর্ডার "তৈরি" হলে), ধাপ, "দেখো", আংশিক পৌঁছানোয় তোলা টাকা।
    ⓘ COD-এর অঙ্ক সার্ভারের হিসাব (বাকি) — ফর্মে অঙ্ক নেই ([[Shipments::book()]])।
--}}
@php($canShip = auth()->user()?->can('commerce.shipment.manage') ?? false)

@if ($order->fulfilment->needsAddress())
    <div class="space-y-2 border-t border-(--color-border) pt-3">
        <h3 class="text-sm font-semibold">{{ __('commerce::shipment.title') }}</h3>

        @foreach ($shipments as $s)
            <div class="space-y-1 rounded-(--radius-field) border border-(--color-border) p-2 text-sm">
                <p>
                    {{ __('commerce::shipment.courier.'.$s->courier) }} · <span class="font-mono text-xs">{{ $s->consignment_id }}</span>
                    · <span class="font-medium">{{ __('commerce::shipment.status.'.$s->status->value) }}</span>
                </p>
                <p class="text-xs text-(--color-ink-muted) tabular-nums">
                    {{ __('commerce::shipment.cod') }}: {{ \App\Core\Support\Money::format($s->cod_amount, 2) }}
                    @if (bccomp(\App\Core\Support\Money::of($s->collected), '0', 4) > 0) · {{ __('commerce::shipment.collected') }}: {{ \App\Core\Support\Money::format($s->collected, 2) }}@endif
                    @if ($s->courier_fee !== null) · {{ __('commerce::shipment.fee') }}: {{ \App\Core\Support\Money::format($s->courier_fee, 2) }}@endif
                    @if ($s->checked_at) · {{ __('commerce::shipment.checked_at', ['at' => $s->checked_at->format('d M H:i')]) }}@endif
                </p>
                @if ($s->books_note)
                    <p class="text-xs text-(--color-badge-warning-ink)">{{ $s->books_note }}</p>
                @endif

                @if ($canShip)
                    <div class="flex flex-wrap gap-2">
                        @unless ($s->status->isFinal())
                            <form method="POST" action="{{ route('commerce.shipment.check', $s) }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('commerce::shipment.check') }}</x-ui.button>
                            </form>
                        @endunless
                        @if ($s->status->value === 'booked' && in_array($s->courier, ['pathao', 'redx'], true))
                            <form method="POST" action="{{ route('commerce.shipment.cancel', $s) }}" data-confirm="{{ __('commerce::shipment.cancel_sure') }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('commerce::shipment.cancel') }}</x-ui.button>
                            </form>
                        @endif
                        @if ($s->status->value === 'cancelled' && $order->status->value === 'handed_over' && $loop->first)
                            <form method="POST" action="{{ route('commerce.shipment.take_back', $s) }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('commerce::shipment.take_back') }}</x-ui.button>
                            </form>
                        @endif
                        @if ($s->status->value !== 'cancelled')
                            <x-ui.button :href="route('commerce.shipment.labels.print', ['ids' => [$s->public_id]])" target="_blank" rel="noopener" tone="secondary">{{ __('commerce::shipment.label') }}</x-ui.button>
                        @endif
                        @if ($s->cod_voucher_id === null && bccomp(\App\Core\Support\Money::of($s->collected), '0', 4) > 0)
                            <form method="POST" action="{{ route('commerce.shipment.book_cod', $s) }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.book') }}</x-ui.button>
                            </form>
                        @endif
                    </div>
                    @if ($s->status->value === 'partial' && bccomp(\App\Core\Support\Money::of($s->collected), '0', 4) <= 0)
                        <form method="POST" action="{{ route('commerce.shipment.collected', $s) }}" class="space-y-2">
                            @csrf
                            <x-ui.field name="collected" type="number" step="0.01" min="0.01" :max="$s->cod_amount" inputmode="decimal"
                                        :label="__('commerce::shipment.collected_ask')" required />
                            <x-ui.button type="submit" tone="primary">{{ __('commerce::payment.save') }}</x-ui.button>
                        </form>
                    @endif
                @endif

                @if ($s->events->isNotEmpty())
                    <ul class="space-y-0.5 text-xs text-(--color-ink-muted)">
                        @foreach ($s->events->take(6) as $e)
                            <li>{{ $e->created_at?->format('d M H:i') }} · {{ __('commerce::shipment.status.'.$e->status) }}@if ($e->said) ({{ $e->said }})@endif · {{ __('commerce::shipment.via.'.$e->via) }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach

        @if ($canShip && $order->status->value === 'ready')
            @if ($couriers->isEmpty())
                <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::shipment.no_courier') }}</p>
            @else
                <form method="POST" action="{{ route('commerce.shipment.book', $order) }}" class="space-y-2">
                    @csrf
                    <x-ui.select name="courier_id" :label="__('commerce::shipment.courier_label')" required
                                 :options="$couriers->mapWithKeys(fn ($c) => [$c->id => __('commerce::shipment.courier.'.$c->courier).($c->sandbox ? ' · '.__('commerce::payment.sandbox') : '')])->all()"
                                 :selected="$guessedZone?->courier ? $couriers->firstWhere('courier', $guessedZone->courier)?->id : null" />
                    <x-ui.select name="zone_id" :label="__('commerce::shipment.zone_label')" placeholder="—"
                                 :options="$zones->mapWithKeys(fn ($z) => [$z->id => $z->name.' · '.\App\Core\Support\Money::format($z->charge, 2)])->all()" :selected="$guessedZone?->id" />
                    <x-ui.field name="weight_grams" type="number" min="1" max="100000" :label="__('commerce::shipment.weight')" value="500" required />
                    <x-ui.field name="note" :label="__('commerce::shipment.note')" maxlength="200" />
                    @if ($order->ship_unsure_at !== null)
                        {{-- ⛔ আগের বুকিংয়ের উত্তর আসেনি — পার্সেল হয়তো হয়ে গেছে; আগে মেলানো ([[Shipments::settleUnsure()]]) --}}
                        <div role="alert" data-ship-unsure class="space-y-1 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-(--color-badge-warning-ink)">
                            <p>{{ __('commerce::shipment.unsure_note', ['no' => $order->ship_unsure_invoice, 'at' => $order->ship_unsure_at->format('d M H:i')]) }}</p>
                            <label class="flex items-center gap-2"><input type="checkbox" name="not_there" value="1" class="size-4"> {{ __('commerce::shipment.not_there') }}</label>
                        </div>
                    @endif
                    <p class="text-xs text-(--color-ink-muted)">{{ $order->pay_mode === 'cod' ? __('commerce::shipment.cod_from_due') : __('commerce::shipment.prepaid_no_cod') }}</p>
                    <x-ui.button type="submit" tone="primary">{{ __('commerce::shipment.book') }}</x-ui.button>
                </form>
                @if ($order->ship_unsure_at !== null)
                    <form method="POST" action="{{ route('commerce.shipment.record', $order) }}" class="space-y-2 border-t border-(--color-border) pt-2">
                        @csrf
                        <input type="hidden" name="courier_id" value="{{ $order->ship_unsure_courier_id }}">
                        <x-ui.field name="tracking" id="ship-tracking" :label="__('commerce::shipment.record_no')" maxlength="80" required />
                        <x-ui.button type="submit" tone="secondary">{{ __('commerce::shipment.record') }}</x-ui.button>
                    </form>
                @endif
            @endif
        @endif
    </div>
@endif
