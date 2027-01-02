{{-- ⭐ চালানের মাল কুরিয়ারে (২ জানুয়ারি ২০২৭; [[ChallanParcels]]) — সুইচ বন্ধ আর পার্সেল না থাকলে কিছুই আঁকা হয় না। চাই: $challan --}}
@php
    $parcels = app(\App\Modules\Sales\Services\ChallanParcels::class);
    $rows = $parcels->of($challan);
    $mayShip = auth()->user()?->can('sales.challan.create') ?? false;
    $offer = $mayShip && $parcels->offeredFor($challan);
@endphp

@if ($rows->isNotEmpty() || $offer)
    <section data-boxed data-challan-parcels class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="text-base font-bold"><x-ui.icon name="supplier" :size="18" /> {{ __('sales::parcel.title') }}</h2>

        @foreach ($rows as $p)
            <div class="space-y-2 rounded-(--radius-field) border border-(--color-border) p-3 text-sm" data-parcel="{{ $p->status }}">
                <p>
                    {{ __('sales::parcel.courier.'.$p->courier) }} · <span class="num">{{ $p->consignment_id ?? $p->our_ref }}</span>
                    · <span class="font-semibold">{{ __('sales::parcel.status.'.$p->status) }}</span>
                    @if ($p->said) <span class="text-(--color-ink-muted)">({{ $p->said }})</span>@endif
                </p>
                <p class="text-xs text-(--color-ink-muted) tabular-nums">
                    {{ __('sales::parcel.cod') }}: {{ \App\Core\Support\Money::format($p->cod_amount, 2) }}
                    @if (bccomp($p->collected, '0', 4) > 0) · {{ __('sales::parcel.collected') }}: {{ \App\Core\Support\Money::format($p->collected, 2) }}@endif
                    @if ($p->courier_fee !== null) · {{ __('sales::parcel.fee') }}: {{ \App\Core\Support\Money::format($p->courier_fee, 2) }}@endif
                    @if ($p->checked_at) · {{ __('sales::parcel.checked_at', ['at' => \App\Core\Support\DateFormat::format($p->checked_at).' '.$p->checked_at->format('H:i')]) }}@endif
                </p>
                @if ($p->books_note)
                    <p class="text-xs text-(--color-badge-warning-ink)">{{ $p->books_note }}</p>
                @endif

                @if ($mayShip)
                    <div class="flex flex-wrap items-end gap-2">
                        @if ($p->isMoving() || (bccomp($p->collected, '0', 4) > 0 && $p->cod_voucher_id === null))
                            <form method="POST" action="{{ route('sales.challan.parcel.check', [$challan, $p->id]) }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('sales::parcel.check') }}</x-ui.button>
                            </form>
                        @endif
                        @if ($p->status === \App\Modules\Sales\Models\ChallanParcel::BOOKED)
                            <form method="POST" action="{{ route('sales.challan.parcel.cancel', [$challan, $p->id]) }}" data-confirm="{{ __('sales::parcel.cancel_sure') }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('sales::parcel.cancel') }}</x-ui.button>
                            </form>
                        @endif
                        @if ($p->status === \App\Modules\Sales\Models\ChallanParcel::SENDING)
                            <form method="POST" action="{{ route('sales.challan.parcel.record', [$challan, $p->id]) }}" class="flex flex-wrap items-end gap-2">
                                @csrf
                                <x-ui.field name="tracking" :id="'parcel-no-'.$p->id" :label="__('sales::parcel.record_no')" maxlength="80" required />
                                <x-ui.button type="submit" tone="secondary">{{ __('sales::parcel.record') }}</x-ui.button>
                            </form>
                        @endif
                        @if ($p->status === \App\Modules\Sales\Models\ChallanParcel::PARTIAL && bccomp($p->cod_amount, '0', 4) > 0 && bccomp($p->collected, '0', 4) <= 0)
                            <form method="POST" action="{{ route('sales.challan.parcel.collected', [$challan, $p->id]) }}" class="flex flex-wrap items-end gap-2">
                                @csrf
                                <x-ui.field name="collected" type="number" step="0.01" min="0.01" :max="$p->cod_amount" inputmode="decimal" :label="__('sales::parcel.collected_ask')" required />
                                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach

        @if ($offer)
            @php
                $couriers = app(\App\Core\Contracts\ParcelCouriers::class);
                $customer = $challan->customer;
                $waiting = $rows->firstWhere('status', \App\Modules\Sales\Models\ChallanParcel::SENDING);
            @endphp
            <form method="POST" action="{{ route('sales.challan.parcel.book', $challan) }}" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-parcel-book>
                @csrf
                <x-ui.select name="courier_id" :label="__('sales::parcel.courier_label')" required
                             :options="collect($couriers->choices())->mapWithKeys(fn ($c) => [$c['id'] => $c['name']])->all()" :selected="old('courier_id')" />
                <x-ui.select name="zone_id" :label="__('sales::parcel.zone_label')" placeholder="—" :options="$couriers->zones()"
                             :selected="old('zone_id', $couriers->zoneFor($customer?->location?->name()))" />
                <x-ui.field name="parcel_name" :label="__('sales::parcel.name')" :value="old('parcel_name', $customer?->name())" maxlength="100" required />
                <x-ui.field name="parcel_phone" type="tel" inputmode="tel" :label="__('sales::parcel.phone')" :value="old('parcel_phone', $customer?->phone)" maxlength="20" required />
                <x-ui.field name="parcel_address" :label="__('sales::parcel.address')" :value="old('parcel_address', $challan->ship_to ?: $customer?->address())" maxlength="220" required class="sm:col-span-2" />
                <x-ui.field name="weight_grams" type="number" min="1" max="100000" :label="__('sales::parcel.weight')" :value="old('weight_grams', '500')" required />
                <x-ui.select name="cod_invoice_id" :label="__('sales::parcel.cod_label')" :placeholder="__('sales::parcel.cod_none')"
                             :options="$parcels->billsToCollect($challan)->mapWithKeys(fn ($i) => [$i->id => $i->document_no.' · '.\App\Core\Support\Money::format($i->dueAmount(), 2)])->all()" :selected="old('cod_invoice_id')" />
                <x-ui.field name="parcel_note" :label="__('sales::parcel.note')" :value="old('parcel_note')" maxlength="200" class="sm:col-span-2" />
                @if ($waiting !== null)
                    <div role="alert" data-parcel-unsure class="space-y-1 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink) sm:col-span-2 xl:col-span-4">
                        <p>{{ __('sales::parcel.refuse.look_first', ['no' => $waiting->our_ref]) }}</p>
                        <label class="flex items-center gap-2"><input type="checkbox" name="not_there" value="1" class="size-4"> {{ __('sales::parcel.not_there') }}</label>
                    </div>
                @endif
                <div class="self-end"><x-ui.button type="submit" tone="primary">{{ __('sales::parcel.book') }}</x-ui.button></div>
            </form>
            <p class="text-xs text-(--color-ink-muted)">{{ __('sales::parcel.cod_hint') }}</p>
        @endif
    </section>
@endif
