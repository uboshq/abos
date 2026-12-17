{{-- ⭐ D5চ (24 Dec 2026) — ফ্ল্যাশ সেলের খসড়া: দোকান, সময়, পণ্যপিছু সেলের দাম আর সীমা; তারপর সইয়ে ([[FlashSales::save()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $sale->exists ? 'FS-'.$sale->id.' · '.$sale->name : __('commerce::flash.new') }}</x-slot:title>

    <div class="max-w-screen-2xl space-y-4">
        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif

        <x-ui.errors />

        <form method="POST" action="{{ $sale->exists ? route('commerce.flash.update', $sale) : route('commerce.flash.store') }}" class="space-y-4">
            @csrf
            @if ($sale->exists)
                @method('PUT')
            @endif

            <section data-boxed class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.select name="storefront_id" :label="__('commerce::flash.shop')" :options="$shops" :selected="old('storefront_id', $sale->storefront_id)" required />
                <x-ui.field name="name" :label="__('commerce::flash.name')" :value="old('name', $sale->name)" required maxlength="120" />
                <x-ui.field name="starts_at" type="datetime-local" :label="__('commerce::flash.starts_at')" :value="old('starts_at', $sale->starts_at?->format('Y-m-d\TH:i'))" required />
                <x-ui.field name="ends_at" type="datetime-local" :label="__('commerce::flash.ends_at')" :value="old('ends_at', $sale->ends_at?->format('Y-m-d\TH:i'))" required />
            </section>

            <section data-boxed class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="mb-2 text-sm text-(--color-ink-muted)">{{ __('commerce::flash.lines_hint') }}</p>
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::flash.product') }}</th>
                            <th scope="col">{{ __('commerce::flash.price') }}</th>
                            <th scope="col">{{ __('commerce::flash.units_cap') }}</th>
                            <th scope="col">{{ __('commerce::flash.per_buyer') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php($existing = $sale->exists ? $sale->lines->values() : collect())
                        @for ($i = 0; $i < max(8, $existing->count() + 3); $i++)
                            @php($l = $existing->get($i))
                            @php($pid = (string) old('lines.'.$i.'.product_id', $l?->product_id))
                            <tr>
                                <td>
                                    <select name="lines[{{ $i }}][product_id]" aria-label="{{ __('commerce::flash.product') }}"
                                            class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
                                        <option value="">—</option>
                                        @foreach ($products as $id => $label)
                                            <option value="{{ $id }}" @selected($pid === (string) $id)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                @foreach (['price' => '0.01', 'units_cap' => '1', 'per_buyer' => '1'] as $col => $step)
                                    @php($was = $l?->{$col})
                                    <td>
                                        <input type="number" name="lines[{{ $i }}][{{ $col }}]" step="{{ $step }}" min="0" inputmode="decimal" aria-label="{{ __('commerce::flash.'.$col) }}"
                                               value="{{ old('lines.'.$i.'.'.$col, $was !== null ? rtrim(rtrim(\App\Core\Support\Money::round($was, 4), '0'), '.') : null) }}"
                                               class="w-28 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-end tabular-nums">
                                    </td>
                                @endforeach
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </section>

            <x-ui.button type="submit" tone="primary">{{ __('commerce::flash.save') }}</x-ui.button>
        </form>

        @if ($sale->exists && in_array($sale->status, ['draft', 'rejected'], true))
            <form method="POST" action="{{ route('commerce.flash.submit', $sale) }}">
                @csrf
                <x-ui.button type="submit" tone="secondary">{{ __('commerce::flash.submit') }}</x-ui.button>
                <span class="text-xs text-(--color-ink-muted)">{{ __('commerce::flash.submit_hint') }}</span>
            </form>
        @endif
    </div>
</x-layouts.app>
