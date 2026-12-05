{{--
    ⭐ সেকেন্ডারি (IMS) / প্রাইমারি এন্ট্রি — নমুনা v2-এর পর্দা ২ ও ৩ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।

    ⓘ মাথার সারি: শিরোনাম + পথের ট্যাব (পণ্য ধরে / শুধু মোট টাকায়) + অবস্থা — এক সারিতে, নিচে বর্ণনার লাইন নেই (মালিক, ১৯ নভেম্বর)।
    ⓘ মালিকের সুইচ চালু থাকলে "শুধু মোট টাকায়" ট্যাব নিষ্ক্রিয় ([[EntryRules::modesFor()]])।
    ⓘ হিসাব [[siEntry]]-এ (CSP Alpine) — এখানে কেবল মেথডের নাম।
--}}
@php
    $isNew = $entry === null;
    $sale = in_array($kind, ['secondary', 'primary'], true);
    $title = __('sales_intel::message.entry_kind.'.$kind).' '.__('sales_intel::message.entry_word');
    $state = [
        'products' => $products,
        'kind' => $kind,
        'modes' => $modes,
        'mode' => old('mode', $entry?->mode),
        'gross' => old('gross', $entry && $entry->mode === 'value' ? $entry->gross_amount : ''),
        'ret' => old('return', $entry && $entry->mode === 'value' ? $entry->return_amount : ''),
        'discount' => old('discount', $entry?->discount_amount !== null && bccomp((string) $entry->discount_amount, '0', 4) > 0 ? $entry->discount_amount : ''),
        'lines' => $entry?->lines->map(fn ($l) => ['product_id' => $l->product_id, 'qty' => $l->qty, 'qty_returned' => $l->qty_returned, 'qty_free' => $l->qty_free, 'qty_reached' => $l->qty_reached, 'reason' => $l->reason, 'rate' => $l->rate])->all() ?? [],
    ];
    $cell = 'h-9 w-16 rounded-(--radius-field) border border-(--color-border-strong) bg-(--color-surface-app) px-2 text-end num';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <form method="POST" action="{{ $isNew ? route('sales_intel.entries.store', $kind) : route('sales_intel.entries.update', $entry) }}"
          x-data="siEntry" data-si-entry='@json($state)' data-si-entry-form class="space-y-4">
        @csrf
        @unless ($isNew) @method('PUT') @endunless
        <input type="hidden" name="mode" x-bind:value="mode">

        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-xl font-bold text-(--color-page-title,var(--color-ink))">{{ $title }}</h1>
            {{-- ⓘ পথের ট্যাব কেবল প্রাইমারি/সেকেন্ডারিতে — ডেলিভারি আর ফেরত সবসময় পণ্য ধরে (নমুনা v3) --}}
            <div role="tablist" class="flex gap-1 {{ $sale ? '' : 'hidden' }}" aria-label="{{ __('sales_intel::message.entry_way') }}">
                <button type="button" role="tab" class="rounded-(--radius-field) px-3 py-1.5 text-sm hover:bg-(--color-surface-card)"
                        x-bind:aria-selected="onProduct" x-bind:class="tabClass('product')"
                        x-bind:disabled="modeClosed('product')" x-on:click="pickProduct">{{ __('sales_intel::message.by_product') }}</button>
                <button type="button" role="tab" class="rounded-(--radius-field) px-3 py-1.5 text-sm hover:bg-(--color-surface-card) disabled:cursor-not-allowed disabled:opacity-45"
                        x-bind:aria-selected="onValue" x-bind:class="tabClass('value')"
                        x-bind:disabled="modeClosed('value')" x-on:click="pickValue"
                        @if (! in_array('value', $modes, true)) title="{{ __('sales_intel::message.value_closed_hint') }}" @endif>{{ __('sales_intel::message.by_value') }}</button>
            </div>
            <span class="ms-auto rounded-full bg-(--color-surface-sunken) px-3 py-1 text-xs font-semibold">
                {{ __('sales_intel::message.status.'.($entry?->status ?? 'draft')) }}
            </span>
        </div>

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif
        <x-ui.errors />

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <x-ui.field name="entry_date" type="date" :label="__('sales_intel::field.date')" :value="old('entry_date', $entry?->entry_date?->toDateString() ?? now()->toDateString())" required />
                <x-ui.select name="distributor_id" :label="__('sales_intel::field.distributor')" :options="$distributors" :selected="old('distributor_id', $entry?->distributor_id)" placeholder="—" required />
                @if ($kind === 'secondary')
                    <x-ui.select name="sr_member_id" :label="__('sales_intel::field.sr')" :options="$srs" :selected="old('sr_member_id', $entry?->sr_member_id)" placeholder="—" />
                    <x-ui.select name="route_id" :label="__('sales_intel::field.route')" :options="$routes" :selected="old('route_id', $entry?->route_id)" placeholder="—" />
                @elseif (! $sale)
                    <x-ui.select name="outlet_id" :label="__('sales_intel::field.outlet')" :options="$outlets" :selected="old('outlet_id', $entry?->outlet_id)" placeholder="—" />
                    <x-ui.select name="sr_member_id" :label="__('sales_intel::field.sr')" :options="$srs" :selected="old('sr_member_id', $entry?->sr_member_id)" placeholder="—" />
                    @if ($kind === 'delivery')
                        <x-ui.field name="reference" spellcheck="false" :label="__('sales_intel::field.bill_no')" :value="old('reference', $entry?->reference)" />
                    @endif
                @else
                    <x-ui.field name="reference" :label="__('sales_intel::field.invoice_no')" :value="old('reference', $entry?->reference)" />
                @endif
                <x-ui.field name="note" :label="__('sales_intel::field.note')" :value="old('note', $entry?->note)" />
            </div>
        </section>

        {{-- ── পণ্য ধরে ── --}}
        <section x-show="onProduct" data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <div class="relative border-b border-(--color-border) p-3">
                <label class="sr-only" for="si-find">{{ __('sales_intel::message.add_product') }}</label>
                <input id="si-find" type="search" x-model="term" x-on:keydown.enter.prevent="addFirst" autocomplete="off"
                       placeholder="{{ __('sales_intel::message.add_product') }}"
                       class="h-10 w-full rounded-(--radius-field) border border-(--color-border) px-3">
                <ul x-show="hasFound" class="absolute inset-x-3 top-full z-20 max-h-72 overflow-auto rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) shadow-lg" role="listbox">
                    <template x-for="p in found" :key="p.id">
                        <li role="option"><button type="button" class="w-full px-3 py-2 text-start hover:bg-(--color-surface-sunken)" x-on:click="add(p)">
                            <span class="text-(--color-ink-muted)" x-text="p.code"></span> <span x-text="p.name"></span>
                        </button></li>
                    </template>
                </ul>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-(--color-surface-sunken) text-xs text-(--color-ink-muted)">
                        <tr>
                            <th class="px-3 py-2 text-start">{{ __('sales_intel::field.product') }}</th>
                            <th class="px-3 py-2 text-end">{{ $kind === 'primary' ? __('sales_intel::field.rate_dp') : __('sales_intel::field.rate_tp') }}</th>
                            <th class="px-3 py-2 text-end">{{ match ($kind) { 'primary' => __('sales_intel::field.lifted'), 'delivery' => __('sales_intel::field.sent'), 'return' => __('sales_intel::field.lifted'), default => __('sales_intel::field.went') } }}<br><span class="font-normal">{{ __('sales_intel::field.ctn_pcs') }}</span></th>
                            @if ($kind === 'delivery')
                                <th class="px-3 py-2 text-end">{{ __('sales_intel::field.reached') }}<br><span class="font-normal">{{ __('sales_intel::field.ctn_pcs') }}</span></th>
                                <th class="px-3 py-2 text-end">{{ __('sales_intel::field.short') }}</th>
                            @endif
                            @if ($kind === 'return')
                                <th class="px-3 py-2 text-start">{{ __('sales_intel::field.reason') }}</th>
                            @else
                                <th class="px-3 py-2 text-end">{{ __('sales_intel::field.returned') }}<br><span class="font-normal">{{ __('sales_intel::field.ctn_pcs') }}</span></th>
                            @endif
                            @if ($sale)
                                <th class="px-3 py-2 text-end">{{ __('sales_intel::field.free') }}<br><span class="font-normal">{{ __('sales_intel::field.ctn_pcs') }}</span></th>
                                <th class="px-3 py-2 text-end">{{ __('sales_intel::field.sold') }}</th>
                            @endif
                            <th class="px-3 py-2 text-end">{{ __('sales_intel::field.amount') }}</th>
                            <th class="px-3 py-2 text-start">{{ __('sales_intel::field.action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, i) in rows" :key="row.productId">
                            <tr class="border-t border-(--color-border)">
                                <td class="px-3 py-2"><span x-text="row.name"></span> <span class="text-xs text-(--color-ink-muted)" x-text="cartonNote(row)"></span>
                                    <input type="hidden" x-bind:name="lineName(i, 'product_id')" x-bind:value="row.productId">
                                    <input type="hidden" x-bind:name="lineName(i, 'qty')" x-bind:value="qtyOf(row)">
                                    <input type="hidden" x-bind:name="lineName(i, 'qty_returned')" x-bind:value="returnedOf(row)">
                                    <input type="hidden" x-bind:name="lineName(i, 'qty_free')" x-bind:value="freeOf(row)">
                                    @if ($kind === 'delivery')<input type="hidden" x-bind:name="lineName(i, 'qty_reached')" x-bind:value="reachedOf(row)">@endif
                                </td>
                                <td class="px-3 py-2 text-end"><input class="{{ $cell }} w-24" x-model="row.rate" x-bind:name="lineName(i, 'rate')" inputmode="decimal" aria-label="{{ __('sales_intel::field.rate') }}"></td>
                                <td class="px-3 py-2 text-end whitespace-nowrap"><input class="{{ $cell }}" x-model="row.ctn" inputmode="numeric" aria-label="{{ __('sales_intel::field.ctn') }}"> <input class="{{ $cell }}" x-model="row.pcs" inputmode="decimal" aria-label="{{ __('sales_intel::field.pcs') }}"></td>
                                @if ($kind === 'delivery')
                                    <td class="px-3 py-2 text-end whitespace-nowrap"><input class="{{ $cell }}" x-model="row.ectn" inputmode="numeric" aria-label="{{ __('sales_intel::field.reached') }} {{ __('sales_intel::field.ctn') }}"> <input class="{{ $cell }}" x-model="row.epcs" inputmode="decimal" aria-label="{{ __('sales_intel::field.reached') }} {{ __('sales_intel::field.pcs') }}"></td>
                                    <td class="px-3 py-2 text-end font-semibold num" x-text="shortText(row)" x-bind:class="soldClass(row)"></td>
                                @endif
                                @if ($kind === 'return')
                                    <td class="px-3 py-2">
                                        <select x-model="row.reason" x-bind:name="lineName(i, 'reason')" aria-label="{{ __('sales_intel::field.reason') }}" x-bind:class="soldClass(row)"
                                                class="h-9 rounded-(--radius-field) border border-(--color-border-strong) bg-(--color-surface-app) px-2 text-(--color-ink)">
                                            <option value="">{{ __('sales_intel::message.pick_reason') }}</option>
                                            @foreach (\App\Modules\SalesIntel\Services\EntryCalculator::REASONS as $r)
                                                <option value="{{ $r }}">{{ __('sales_intel::message.reason.'.$r) }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                @else
                                    <td class="px-3 py-2 text-end whitespace-nowrap"><input class="{{ $cell }}" x-model="row.rctn" inputmode="numeric" aria-label="{{ __('sales_intel::field.returned') }} {{ __('sales_intel::field.ctn') }}"> <input class="{{ $cell }}" x-model="row.rpcs" inputmode="decimal" aria-label="{{ __('sales_intel::field.returned') }} {{ __('sales_intel::field.pcs') }}"></td>
                                @endif
                                @if ($sale)
                                    <td class="px-3 py-2 text-end whitespace-nowrap"><input class="{{ $cell }}" x-model="row.fctn" inputmode="numeric" aria-label="{{ __('sales_intel::field.free') }} {{ __('sales_intel::field.ctn') }}"> <input class="{{ $cell }}" x-model="row.fpcs" inputmode="decimal" aria-label="{{ __('sales_intel::field.free') }} {{ __('sales_intel::field.pcs') }}"></td>
                                    <td class="px-3 py-2 text-end font-semibold num" x-text="soldText(row)" x-bind:class="soldClass(row)"></td>
                                @endif
                                <td class="px-3 py-2 text-end font-semibold num" x-text="amountText(row)"></td>
                                {{-- ⓘ সারির কাজ কেবল ⋯ (মালিক, ১৬ নভেম্বর) — খুললে "সারি সরান"; সরাসরি মুছে ফেলা নয় (ধ্বংসাত্মক কাজে এক ধাপ থামা) --}}
                                <td class="px-3 py-2"><details class="relative">
                                    <summary class="cursor-pointer list-none rounded px-2 text-lg text-(--color-ink-muted) hover:bg-(--color-surface-sunken)" aria-label="{{ __('sales_intel::field.action') }}">⋯</summary>
                                    <button type="button" class="absolute end-0 z-20 mt-1 whitespace-nowrap rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm text-(--color-danger) shadow-lg hover:bg-(--color-surface-sunken)"
                                            x-on:click="remove(i)">{{ __('sales_intel::action.remove_line') }}</button>
                                </details></td>
                            </tr>
                        </template>
                        <tr x-show="noRows"><td colspan="9" class="px-3 py-6 text-center text-(--color-ink-muted)">{{ __('sales_intel::message.no_lines') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        {{-- ── শুধু মোট টাকায় ── --}}
        <section x-show="onValue" x-cloak data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <label class="flex flex-col gap-1 text-sm"><span class="font-medium">{{ $kind === 'secondary' ? __('sales_intel::field.total_went') : __('sales_intel::field.invoice_total') }}</span>
                    <input name="gross" x-model="gross" inputmode="decimal" class="h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) px-2 text-end num"></label>
                <label class="flex flex-col gap-1 text-sm"><span class="font-medium">{{ __('sales_intel::field.total_returned') }}</span>
                    <input name="return" x-model="ret" inputmode="decimal" class="h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) px-2 text-end num"></label>
                @if ($kind === 'secondary')
                    <x-ui.field name="outlet_count" type="number" numeric :label="__('sales_intel::field.outlet_count_optional')" :value="old('outlet_count', $entry?->outlet_count)" />
                @endif
            </div>
            <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('sales_intel::message.value_goes_unallocated') }}</p>
        </section>

        <div class="flex flex-wrap items-center gap-6 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4 py-3">
            @if ($kind !== 'return')
                <div><div class="text-xs text-(--color-ink-muted)">{{ match ($kind) { 'secondary' => __('sales_intel::field.went'), 'delivery' => __('sales_intel::field.bill_amount'), default => __('sales_intel::field.invoice') } }}</div><div class="text-lg font-bold num" x-text="grossText"></div></div>
                <div><div class="text-xs text-(--color-ink-muted)">{{ $kind === 'delivery' ? __('sales_intel::field.short_and_returned') : __('sales_intel::field.returned') }}</div><div class="text-lg font-bold text-(--color-danger) num" x-text="returnText"></div></div>
            @endif
            @if ($kind === 'primary')
                <label class="text-xs text-(--color-ink-muted)">{{ __('sales_intel::field.discount') }}
                    <input name="discount" x-model="discount" inputmode="decimal" class="mt-1 block h-9 w-32 rounded-(--radius-field) border border-(--color-border) px-2 text-end num"></label>
            @endif
            <div><div class="text-xs text-(--color-ink-muted)">{{ match ($kind) { 'secondary' => __('sales_intel::field.net_secondary'), 'delivery' => __('sales_intel::field.net_delivery'), 'return' => __('sales_intel::field.total_return'), default => __('sales_intel::field.net_lifting') } }}</div>
                <div class="text-2xl font-bold text-(--color-link) num" x-text="netText" x-bind:class="netClass"></div></div>
            <div class="ms-auto flex gap-2">
                <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::action.keep_draft') }}</x-ui.button>
                <x-ui.button type="submit" tone="primary" name="submit" value="1">{{ __('sales_intel::action.submit') }} →</x-ui.button>
            </div>
        </div>
    </form>
</x-layouts.app>
