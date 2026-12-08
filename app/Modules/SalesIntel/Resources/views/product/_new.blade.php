{{--
    ⭐ নতুন পণ্য — নমুনা v7-এর পর্দা ২ (মালিক, ৮ ডিসেম্বর ২০২৬: "চেক করে ওকে করো"; সমন্বয়কের শেষ যাচাই)।

    ⓘ দুই ভাগ: পণ্য (মজুদের একই ঘর) · তিন দর আর কবে থেকে। নিচে বাতিল · রাখুন, আরেকটা · রাখুন।
    ⓘ ভুল এলে পাতা ফিরে এই পপআপ নিজে খোলে, লেখা ঘরগুলো ভরা থাকে ([[dialog-open.js]])।
--}}
@php
    $fields = ['code', 'name_en', 'name_bn', 'barcode', 'brand_id', 'category_id', 'unit_id', 'packs', 'packs.0.unit_id', 'packs.0.per_qty',
        'company_rate', 'distributor_rate', 'outlet_rate', 'effective_from', 'rates', 'effective_from'];
    $reopen = request()->boolean('new') || $errors->hasAny($fields);
    $input = 'h-10 w-full min-w-0 rounded-(--radius-field) border border-(--color-border-strong) bg-(--color-surface-card) px-3 text-sm text-(--color-ink)';
    $label = 'block text-sm font-semibold text-(--color-ink)';
    $hint = 'mt-1 block min-h-4 text-2xs text-(--color-ink-muted)';
    $err = fn (string $k) => $errors->first($k);
@endphp

<dialog id="si-new-product" aria-labelledby="si-new-product-title" @if ($reopen) data-open-now @endif
        class="m-auto w-[min(860px,calc(100vw-32px))] rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-0 text-(--color-ink) shadow-2xl backdrop:bg-black/45">
    <form method="POST" action="{{ route('sales_intel.products.store') }}" class="flex max-h-[min(920px,calc(100dvh-32px))] flex-col">
        @csrf
        <header class="flex items-center gap-3 border-b border-(--color-border) px-5 py-4">
            <h2 id="si-new-product-title" class="text-lg font-bold text-(--color-link)">{{ __('sales_intel::product.new.title') }}</h2>
            <span class="hidden text-sm text-(--color-ink-muted) md:inline">{{ __('sales_intel::product.new.note') }}</span>
            <button type="button" data-closes class="ms-auto grid size-9 place-items-center rounded-(--radius-field) border border-(--color-border) text-lg" aria-label="{{ __('sales_intel::product.new.close') }}">
                <span aria-hidden="true">✕</span>
            </button>
        </header>

        <div class="grid gap-4 overflow-y-auto px-5 py-4">
            <fieldset class="rounded-(--radius-card) border border-(--color-border) px-4 pt-2 pb-4">
                <legend class="px-1 text-sm font-bold text-(--color-link)">{{ __('sales_intel::product.new.part_product') }}</legend>
                <div class="grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
                    <label class="min-w-0"><span class="{{ $label }}">{{ __('sales_intel::product.new.code') }}</span>
                        <input name="code" value="{{ old('code') }}" maxlength="32" autocomplete="off" spellcheck="false" translate="no" class="{{ $input }} mt-1" placeholder="{{ __('sales_intel::product.new.code_auto') }}" @error('code') aria-invalid="true" @enderror>
                        <span class="{{ $hint }} @error('code') text-(--color-danger) @enderror">{{ $err('code') ?: __('sales_intel::product.new.code_hint') }}</span></label>
                    <label class="min-w-0"><span class="{{ $label }}">{{ __('sales_intel::product.new.name_en') }} <span class="text-(--color-danger)" aria-hidden="true">*</span></span>
                        <input name="name_en" value="{{ old('name_en') }}" required maxlength="191" autocomplete="off" class="{{ $input }} mt-1" @error('name_en') aria-invalid="true" @enderror>
                        <span class="{{ $hint }} text-(--color-danger)">{{ $err('name_en') }}</span></label>
                    <label class="min-w-0"><span class="{{ $label }}">{{ __('sales_intel::product.new.name_bn') }}</span>
                        <input name="name_bn" value="{{ old('name_bn') }}" maxlength="191" autocomplete="off" class="{{ $input }} mt-1">
                        <span class="{{ $hint }} text-(--color-danger)">{{ $err('name_bn') }}</span></label>

                    <label class="min-w-0"><span class="{{ $label }}">{{ __('sales_intel::product.new.unit') }} <span class="text-(--color-danger)" aria-hidden="true">*</span></span>
                        <select name="unit_id" required class="{{ $input }} mt-1" @error('unit_id') aria-invalid="true" @enderror>
                            @foreach ($form['units'] as $id => $name)
                                <option value="{{ $id }}" @selected((int) old('unit_id', $form['unit']) === (int) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        <span class="{{ $hint }} text-(--color-danger)">{{ $err('unit_id') }}</span></label>
                    <label class="min-w-0"><span class="{{ $label }}">{{ __('sales_intel::product.new.brand') }}</span>
                        <select name="brand_id" class="{{ $input }} mt-1">
                            <option value="">—</option>
                            @foreach ($form['brands'] as $id => $name)
                                <option value="{{ $id }}" @selected((int) old('brand_id') === (int) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        <span class="{{ $hint }} text-(--color-danger)">{{ $err('brand_id') }}</span></label>
                    <label class="min-w-0"><span class="{{ $label }}">{{ __('sales_intel::product.new.category') }}</span>
                        <select name="category_id" class="{{ $input }} mt-1">
                            <option value="">—</option>
                            @foreach ($form['categories'] as $id => $name)
                                <option value="{{ $id }}" @selected((int) old('category_id') === (int) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        <span class="{{ $hint }} text-(--color-danger)">{{ $err('category_id') }}</span></label>

                    <label class="min-w-0"><span class="{{ $label }}">{{ __('sales_intel::product.new.barcode') }}</span>
                        <input name="barcode" value="{{ old('barcode') }}" maxlength="64" inputmode="numeric" autocomplete="off" spellcheck="false" translate="no" class="{{ $input }} mt-1" @error('barcode') aria-invalid="true" @enderror>
                        <span class="{{ $hint }} text-(--color-danger)">{{ $err('barcode') }}</span></label>
                    {{-- ⓘ বড় প্যাক — মজুদের প্যাকের টেবিলের প্রথম সারি ([[ProductPackService]]); খালি রাখলে প্যাক হয় না --}}
                    <label class="min-w-0"><span class="{{ $label }}">{{ __('sales_intel::product.new.pack') }}</span>
                        <select name="packs[0][unit_id]" class="{{ $input }} mt-1">
                            <option value="">—</option>
                            @foreach ($form['units'] as $id => $name)
                                <option value="{{ $id }}" @selected((int) old('packs.0.unit_id', $form['carton']) === (int) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                        <span class="{{ $hint }} text-(--color-danger)">{{ $err('packs.0.unit_id') }}</span></label>
                    <label class="min-w-0"><span class="{{ $label }}">{{ __('sales_intel::product.new.per_qty') }}</span>
                        <input name="packs[0][per_qty]" value="{{ old('packs.0.per_qty') }}" inputmode="decimal" autocomplete="off" class="{{ $input }} mt-1 text-end tabular-nums" @error('packs.0.per_qty') aria-invalid="true" @enderror>
                        <span class="{{ $hint }} @error('packs.0.per_qty') text-(--color-danger) @enderror">{{ $err('packs.0.per_qty') ?: __('sales_intel::product.new.per_qty_hint') }}</span></label>
                </div>
            </fieldset>

            <fieldset class="rounded-(--radius-card) border border-(--color-border) px-4 pt-2 pb-4">
                <legend class="px-1 text-sm font-bold text-(--color-link)">{{ __('sales_intel::product.new.part_rates') }}</legend>
                <div class="grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach (['company_rate', 'distributor_rate', 'outlet_rate'] as $r)
                        <label class="min-w-0"><span class="{{ $label }}">{{ __('sales_intel::product.col_'.$r) }}</span>
                            <input name="{{ $r }}" value="{{ old($r) }}" inputmode="decimal" autocomplete="off" class="{{ $input }} mt-1 text-end tabular-nums" @error($r) aria-invalid="true" @enderror>
                            <span class="{{ $hint }} text-(--color-danger)">{{ $err($r) }}</span></label>
                    @endforeach
                    <label class="min-w-0"><span class="{{ $label }}">{{ __('sales_intel::product.col_from') }}</span>
                        <span class="mt-1 block"><x-ui.date name="effective_from" :value="old('effective_from', now()->toDateString())" :has-error="$errors->has('effective_from')" /></span>
                        <span class="{{ $hint }} text-(--color-danger)">{{ $err('effective_from') ?: $err('rates') }}</span></label>
                </div>
            </fieldset>

            <p class="flex gap-2 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-sm text-(--color-badge-pending-ink)">
                <span aria-hidden="true">ⓘ</span><span>{{ __('sales_intel::product.new.rules') }}</span>
            </p>
        </div>

        <footer class="flex flex-wrap items-center gap-3 border-t border-(--color-border) px-5 py-3">
            <span class="text-xs text-(--color-ink-muted)"><span class="text-(--color-danger)" aria-hidden="true">*</span> {{ __('sales_intel::product.new.required') }}</span>
            <div class="ms-auto flex flex-wrap gap-2">
                <x-ui.button type="button" tone="secondary" data-closes>{{ __('sales_intel::product.new.cancel') }}</x-ui.button>
                <x-ui.button type="submit" tone="secondary" name="another" value="1">{{ __('sales_intel::product.new.save_another') }}</x-ui.button>
                <x-ui.button type="submit" tone="primary">{{ __('sales_intel::product.new.save') }}</x-ui.button>
            </div>
        </footer>
    </form>
</dialog>
