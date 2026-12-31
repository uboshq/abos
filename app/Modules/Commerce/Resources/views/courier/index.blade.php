{{-- ⭐ D4 (20 Dec 2026) — কুরিয়ার (Pathao, Steadfast, RedX) আর ডেলিভারির জোন; ⛔ চাবি কখনো দেখানো হয় না, ফাঁকা রাখলে আগেরটাই --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('commerce::shipment.couriers') }}</x-slot:title>

    <x-ui.page-header :title="__('commerce::shipment.couriers')" />

    <div class="max-w-screen-2xl space-y-4">
        <x-ui.saved flush />

        <x-ui.errors />

        <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::shipment.couriers_note') }}</p>

        @if ($methods === [])
            <p role="status" class="rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ __('commerce::payment.no_method') }}</p>
        @endif

        <div class="grid gap-4 lg:grid-cols-3">
            @foreach (\App\Modules\Commerce\Models\CourierAccount::COURIERS as $courier)
                @php($row = $couriers->get($courier))
                <form method="POST" action="{{ route('commerce.courier.save', $courier) }}" data-boxed
                      class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    @csrf
                    @method('PUT')
                    <h2 class="text-sm font-semibold">
                        {{ __('commerce::shipment.courier.'.$courier) }}
                        · {{ $row === null ? __('commerce::payment.not_set') : ($row->is_active ? __('commerce::payment.on') : __('commerce::payment.off')) }}
                    </h2>
                    <x-ui.select name="payment_method_id" :label="__('commerce::shipment.cod_method')" :options="$methods" :selected="$row?->payment_method_id" required />
                    @foreach ($fields[$courier] as $field)
                        <x-ui.field name="credentials[{{ $field }}]" error-key="credentials.{{ $field }}" type="password" autocomplete="off"
                                    :label="__('commerce::shipment.field.'.$field)" :hint="$row !== null ? __('commerce::payment.keep_hint') : null" />
                    @endforeach
                    @if ($courier === 'own')
                        <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::quick.own_courier_note') }}</p>
                    @endif
                    @if ($row !== null && $courier !== 'own')
                        <div class="space-y-1 text-xs">
                            <p class="text-(--color-ink-muted)">{{ __('commerce::shipment.hook_url') }}</p>
                            <p class="font-mono break-all">{{ route('api.commerce.courier.hook', [$courier, $row->hook_token]) }}</p>
                            @if ($courier === 'steadfast')
                                <p class="text-(--color-ink-muted)">{{ __('commerce::shipment.steadfast_bearer') }}</p>
                            @endif
                        </div>
                    @endif
                    <div class="flex flex-wrap gap-4 text-sm">
                        @if ($courier !== 'own')
                            <label class="flex items-center gap-2"><input type="checkbox" name="sandbox" value="1" class="size-4" @checked($row?->sandbox ?? true)> {{ __('commerce::payment.sandbox') }}</label>
                        @endif
                        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="size-4" @checked($row?->is_active ?? true)> {{ __('commerce::payment.on') }}</label>
                        @if ($row !== null && $courier !== 'own')
                            <label class="flex items-center gap-2"><input type="checkbox" name="new_hook" value="1" class="size-4"> {{ __('commerce::shipment.new_hook') }}</label>
                        @endif
                    </div>
                    @include('commerce::partials.connection', ['of' => $courier])
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::payment.save') }}</x-ui.button>
                        @if ($row !== null && $courier !== 'own')
                            <x-ui.button type="submit" tone="secondary" form="check-{{ $courier }}">{{ __('commerce::payment.connection.check') }}</x-ui.button>
                        @endif
                    </div>
                </form>
                @if ($row !== null && $courier !== 'own')
                    <form method="POST" action="{{ route('commerce.courier.check', $courier) }}" id="check-{{ $courier }}" class="hidden">@csrf</form>
                @endif
            @endforeach
        </div>

        {{-- Gap 80: a shop with its own merchant account at a courier; keys never shown back, blank = keep --}}
        @php($outside = collect(\App\Modules\Commerce\Models\CourierAccount::OUTSIDE)->filter(fn ($c) => $couriers->has($c))->values())
        @if ($shops->isNotEmpty() && $outside->isNotEmpty())
            <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-shop-keys>
                <h2 class="text-sm font-semibold">{{ __('commerce::shipment.shop_keys.title') }}</h2>
                <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::shipment.shop_keys.note') }}</p>
                @foreach ($shops as $shopRow)
                    @foreach ($outside as $courier)
                        @php($own = isset($shopKeys[$shopRow->id.'-'.$couriers->get($courier)->id]))
                        <details class="border-t border-(--color-border) pt-2">
                            <summary class="cursor-pointer text-sm">{{ $shopRow->name() }} · {{ __('commerce::shipment.courier.'.$courier) }} · {{ $own ? __('commerce::shipment.shop_keys.own') : __('commerce::shipment.shop_keys.company') }}</summary>
                            <form method="POST" action="{{ route('commerce.courier.shop_keys', [$courier, $shopRow->id]) }}" class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                @csrf
                                @method('PUT')
                                @foreach ($fields[$courier] as $field)
                                    <x-ui.field name="credentials[{{ $field }}]" error-key="credentials.{{ $field }}" type="password" autocomplete="off"
                                                :label="__('commerce::shipment.field.'.$field)" :hint="$own ? __('commerce::payment.keep_hint') : null" />
                                @endforeach
                                <div class="flex flex-wrap items-end gap-3 text-sm">
                                    @if ($own)
                                        <label class="flex items-center gap-2"><input type="checkbox" name="remove" value="1" class="size-4"> {{ __('commerce::shipment.shop_keys.remove') }}</label>
                                    @endif
                                    <x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.save') }}</x-ui.button>
                                </div>
                            </form>
                        </details>
                    @endforeach
                @endforeach
            </section>
        @endif

        <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="text-sm font-semibold">{{ __('commerce::shipment.zones') }}</h2>
            <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::shipment.zones_note') }}</p>

            @php($courierOptions = collect(\App\Modules\Commerce\Models\CourierAccount::OUTSIDE)->mapWithKeys(fn ($c) => [$c => __('commerce::shipment.courier.'.$c)])->all())

            @foreach ($zones as $zone)
                <form method="POST" action="{{ route('commerce.zone.update', $zone) }}" class="grid gap-3 border-t border-(--color-border) pt-3 sm:grid-cols-3 lg:grid-cols-6">
                    @csrf
                    @method('PUT')
                    @include('commerce::courier.partials.zone-fields', ['zone' => $zone, 'courierOptions' => $courierOptions])
                    <div class="flex items-end"><x-ui.button type="submit" tone="secondary">{{ __('commerce::payment.save') }}</x-ui.button></div>
                </form>
            @endforeach

            <form method="POST" action="{{ route('commerce.zone.store') }}" class="grid gap-3 border-t border-(--color-border) pt-3 sm:grid-cols-3 lg:grid-cols-6">
                @csrf
                @include('commerce::courier.partials.zone-fields', ['zone' => null, 'courierOptions' => $courierOptions])
                <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('commerce::shipment.zone_add') }}</x-ui.button></div>
            </form>
        </section>
    </div>
</x-layouts.app>
