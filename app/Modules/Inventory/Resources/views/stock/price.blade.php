{{-- ⭐ দাম সম্পাদনা — মজুদের তালিকার সারির মেনু থেকে পপআপে (মালিক, MRG, ২০ ডিসেম্বর ২০২৬; [[StockPriceController]]) --}}
@php
    // ⓘ দাম দুই দশমিকে — পণ্যের ফর্মের একই নিয়ম (মালিক, ১৯ ডিসেম্বর ২০২৬: "0.0000 কেন"; mgo-তে এখানে "61000.0000" দেখা গেল, ২০ ডিসেম্বর):
    //   চার দশমিকে আসল অংশ থাকলে তবেই চার দশমিক, কিছু হারায় না
    $money2 = static fn ($v) => $v === null || $v === '' ? null
        : (bccomp(bcadd((string) $v, '0', 2), (string) $v, 4) === 0 ? bcadd((string) $v, '0', 2) : (string) $v);
    $qty = fn ($v) => rtrim(rtrim((string) $v, '0'), '.') ?: '0';
    // ⛔ কেনা দাম — চাবির সাথে ঘরের নিজের পাহারাও ([[FieldSecurity]]), পণ্যের ফর্মের একই নিয়ম
    $showCost = ($showCost ?? false) && \App\Core\Security\FieldSecurity::visible($product, 'purchase_price');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('inventory::stock_price.title') }}</x-slot:title>

    <div data-boxed class="grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <div>
            <h1 data-page-title class="text-lg font-semibold">{{ __('inventory::stock_price.title') }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ $product->code }} · {{ $product->name() }}</p>
        </div>

        {{-- ⓘ লট ধরে মজুদ — লট-ছাড়া মালও এক সারিতে; লটের গায়ের দাম (MRP) লটের নিজের দরজায়, কারণসহ --}}
        <section>
            <h2 class="mb-2 font-semibold">{{ __('inventory::stock_price.by_lot') }}</h2>
            @if ($lots->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('inventory::stock_price.no_stock') }}</p>
            @else
                <ul class="grid gap-2 text-sm">
                    @foreach ($lots as $lot)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-(--color-border) p-2">
                            <span class="font-medium">{{ $lot->batch_no ?? __('inventory::stock_price.no_lot') }}</span>
                            <span>{{ app()->getLocale() === 'bn' && $lot->name_bn ? $lot->name_bn : $lot->name_en }}</span>
                            @if ($lot->expiry_date)
                                <span>{{ __('inventory::stock_price.expiry') }} {{ \Illuminate\Support\Carbon::parse($lot->expiry_date)->format('d-m-Y') }}</span>
                            @endif
                            <span class="tabular-nums">{{ __('inventory::stock_price.on_hand') }} {{ $qty($lot->on_hand) }}</span>
                            @if (bccomp((string) $lot->held, '0', 4) !== 0)
                                <span class="tabular-nums text-(--color-ink-muted)">{{ __('inventory::stock_price.held') }} {{ $qty($lot->held) }}</span>
                            @endif
                            @if ($lot->batch_id !== null)
                                <span class="tabular-nums">MRP {{ $lot->mrp !== null ? \App\Core\Support\Money::format((string) $lot->mrp) : '-' }}</span>
                                @if ($mayReprice)
                                    <form method="POST" action="{{ route('inventory.batch.reprice', $lot->batch_id) }}" class="ms-auto flex flex-wrap items-end gap-2">
                                        @csrf
                                        @method('PUT')
                                        <x-ui.field name="mrp" id="sp-mrp-{{ $lot->batch_id }}" type="number" step="0.01" min="0" inputmode="decimal"
                                                    :label="__('inventory::stock_price.lot_mrp')" :value="$lot->mrp" numeric />
                                        <x-ui.field name="reason" id="sp-why-{{ $lot->batch_id }}" :label="__('inventory::stock_price.lot_reason')" required />
                                        <x-ui.button type="submit" tone="secondary">{{ __('inventory::stock_price.lot_save') }}</x-ui.button>
                                    </form>
                                @endif
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($product->track_serial)
            <section>
                <h2 class="mb-2 font-semibold">{{ __('inventory::stock_price.by_piece', ['kind' => $product->serial_kind === 'imei' ? 'IMEI' : __('inventory::field.serials_short')]) }}</h2>
                @if ($pieces->isEmpty())
                    <p class="text-sm text-(--color-ink-muted)">{{ __('inventory::stock_price.no_piece') }}</p>
                @else
                    <ul class="grid gap-1 text-sm sm:grid-cols-2">
                        @foreach ($pieces as $piece)
                            <li class="flex flex-wrap gap-x-3 rounded-lg border border-(--color-border) px-2 py-1">
                                <span class="font-medium tabular-nums">{{ $piece->serial_no }}</span>
                                <span>{{ $piece->warehouse?->name() }}</span>
                                <span class="tabular-nums">{{ $piece->sale_price !== null ? \App\Core\Support\Money::format((string) $piece->sale_price) : __('inventory::stock_price.product_price') }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-1 text-2xs text-(--color-ink-muted)">{{ __('inventory::stock_price.piece_rule') }}</p>
                @endif
            </section>
        @endif

        <section>
            <h2 class="mb-2 font-semibold">{{ __('inventory::stock_price.product_prices') }}</h2>
            <form method="POST" action="{{ route('inventory.stock.price.update', $product) }}"
                  @if ($showCost)
                  x-data="productPricing({
                      cost: @js((string) old('purchase_price', $money2($product->purchase_price))),
                      sale: @js((string) old('sale_price', $money2($product->sale_price))),
                      wsale: @js((string) old('wholesale_price', $money2($product->wholesale_price))),
                  })"
                  @endif
                  class="grid gap-3 sm:grid-cols-3">
                @csrf
                @if ($showCost)
                    <x-ui.field name="purchase_price" id="sp-cost" type="number" step="0.0001" min="0" inputmode="decimal"
                                :label="__('inventory::field.purchase_price')" :value="old('purchase_price', $money2($product->purchase_price))"
                                x-model="cost" @input="fromPrices()" numeric />
                    <div class="sm:col-span-2 self-end text-2xs text-(--color-ink-muted)">{{ __('inventory::stock_price.cost_rule') }}</div>

                    <x-ui.field name="sale_price" id="sp-sale" type="number" step="0.0001" min="0" inputmode="decimal"
                                :label="__('inventory::field.sale_price')" :value="old('sale_price', $money2($product->sale_price))"
                                x-model="sale" @input="fromPrices()" required numeric />
                    <x-ui.field name="markup_pct" id="sp-markup" type="number" step="any" inputmode="decimal"
                                :label="__('inventory::field.markup')" x-model="markup" @input="fromMarkup()" numeric />
                    <x-ui.field name="margin_pct" id="sp-margin" type="number" step="any" inputmode="decimal"
                                :label="__('inventory::field.margin')" x-model="margin" @input="fromMargin()" numeric />

                    <x-ui.field name="wholesale_price" id="sp-wsale" type="number" step="0.0001" min="0" inputmode="decimal"
                                :label="__('inventory::field.wholesale_price')" :value="old('wholesale_price', $money2($product->wholesale_price))"
                                x-model="wsale" @input="fromWPrices()" numeric />
                    <x-ui.field name="wholesale_markup_pct" id="sp-wmarkup" type="number" step="any" inputmode="decimal"
                                :label="__('inventory::field.wholesale_markup')" x-model="wmarkup" @input="fromWMarkup()" numeric />
                    <x-ui.field name="wholesale_margin_pct" id="sp-wmargin" type="number" step="any" inputmode="decimal"
                                :label="__('inventory::field.wholesale_margin')" x-model="wmargin" @input="fromWMargin()" numeric />
                @else
                    <x-ui.field name="sale_price" id="sp-sale" type="number" step="0.0001" min="0" inputmode="decimal"
                                :label="__('inventory::field.sale_price')" :value="old('sale_price', $money2($product->sale_price))" required numeric />
                    <x-ui.field name="wholesale_price" id="sp-wsale" type="number" step="0.0001" min="0" inputmode="decimal"
                                :label="__('inventory::field.wholesale_price')" :value="old('wholesale_price', $money2($product->wholesale_price))" numeric />
                @endif
                <div class="sm:col-span-3">
                    <x-ui.button type="submit" tone="primary">{{ __('inventory::stock_price.save') }}</x-ui.button>
                </div>
            </form>
            <p class="mt-2 text-2xs text-(--color-ink-muted)">{{ __('inventory::stock_price.audit_rule') }}</p>
        </section>
    </div>
</x-layouts.app>
