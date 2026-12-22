{{-- ⭐ মজুদ ধরে রাখা — মজুদের তালিকার সারির মেনু থেকে পপআপে (মালিক, MRG, ২০ ডিসেম্বর ২০২৬; [[CustomerHoldController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::customer_hold.title') }}</x-slot:title>

    <div data-boxed class="grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <div>
            <h1 data-page-title class="text-lg font-semibold">{{ __('sales::customer_hold.title') }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ $product->code }} · {{ $product->name() }}</p>
        </div>

        <section>
            <h2 class="mb-2 font-semibold">{{ __('sales::customer_hold.open_title') }}</h2>
            @if ($open->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('sales::customer_hold.none_open') }}</p>
            @else
                <ul class="grid gap-2 text-sm">
                    @foreach ($open as $hold)
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-(--color-border) p-2">
                            <span class="font-medium">{{ $hold->customer?->nameWithPoint() }}</span>
                            <span>{{ $hold->warehouse?->name() }}@if ($hold->batch) · {{ __('sales::customer_hold.lot') }} {{ $hold->batch->batch_no }}@endif</span>
                            <span class="tabular-nums">{{ __('sales::customer_hold.qty') }} {{ rtrim(rtrim((string) $hold->qty, '0'), '.') }}</span>
                            <span>{{ __('sales::customer_hold.keep_until') }} {{ $hold->keep_until?->format('d-m-Y') }}</span>
                            <span class="text-(--color-ink-muted)">{{ $hold->note }}</span>
                            @if ($mayHold)
                                <form method="POST" action="{{ route('sales.customer_hold.release', $hold) }}" class="ms-auto">
                                    @csrf
                                    <x-ui.button type="submit" tone="secondary">{{ __('sales::customer_hold.release') }}</x-ui.button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($mayHold)
            <section>
                <h2 class="mb-2 font-semibold">{{ __('sales::customer_hold.new_title') }}</h2>
                @if ($warehouses->isEmpty())
                    <p class="text-sm text-(--color-ink-muted)">{{ __('sales::customer_hold.nothing_free') }}</p>
                @else
                    <form method="POST" action="{{ route('sales.customer_hold.store', $product) }}" class="grid gap-3 sm:grid-cols-2">
                        @csrf
                        <div class="sm:col-span-2">
                            <x-ui.party-search name="customer_id" id="ch-customer" :label="__('sales::customer_hold.customer')"
                                               :options="$customers" :selected="old('customer_id')" required stacked />
                        </div>
                        <x-ui.select name="warehouse_id" id="ch-warehouse" :label="__('sales::customer_hold.warehouse')" required
                                     :options="$warehouses->mapWithKeys(fn ($r) => [$r['warehouse']->id => $r['warehouse']->name().' · '.__('sales::customer_hold.free_n', ['n' => rtrim(rtrim($r['available'], '0'), '.')])])->all()"
                                     :selected="old('warehouse_id', $warehouses->first()['warehouse']->id)" />
                        @if ($lots->isNotEmpty())
                            <x-ui.select name="batch_id" id="ch-lot" :label="__('sales::customer_hold.lot')" :placeholder="__('sales::customer_hold.lot_any')"
                                         :options="$lots->mapWithKeys(fn ($l) => [$l->batch_id => $l->batch_no.($l->expiry_date ? ' · '.\Illuminate\Support\Carbon::parse($l->expiry_date)->format('d-m-Y') : '').' · '.rtrim(rtrim((string) $l->qty, '0'), '.')])->all()"
                                         :selected="old('batch_id')" />
                        @endif
                        <x-ui.field name="qty" id="ch-qty" type="number" step="0.0001" min="0" inputmode="decimal" :label="__('sales::customer_hold.qty')"
                                    :value="old('qty', '1')" required numeric />
                        <x-ui.field name="keep_until" id="ch-until" type="date" :label="__('sales::customer_hold.keep_until')"
                                    :value="old('keep_until', today()->addDays(3)->toDateString())" required />
                        <div class="sm:col-span-2">
                            <x-ui.field name="note" id="ch-note" :label="__('sales::customer_hold.note')" :value="old('note')" required
                                        :hint="__('sales::customer_hold.note_hint')" />
                        </div>
                        <div class="sm:col-span-2">
                            <x-ui.button type="submit" tone="primary">{{ __('sales::customer_hold.keep') }}</x-ui.button>
                        </div>
                    </form>
                @endif
                <p class="mt-2 text-2xs text-(--color-ink-muted)">{{ __('sales::customer_hold.rule') }}</p>
            </section>
        @endif
    </div>
</x-layouts.app>
