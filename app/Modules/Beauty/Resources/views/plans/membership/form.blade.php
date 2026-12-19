{{--
    ⭐ সদস্যপদ বানানো/সম্পাদনা (মালিক, CO ২০ ডিসেম্বর ২০২৬: "মেম্বারশিপ অ্যাড করার ব্যবস্থা") — মেয়াদকাল, ফি, ভর্তি ফি, ভ্যাট,
    নিজে নবায়ন, স্থগিতের সীমা, শাখা; সুবিধা: প্রতি মেয়াদের ফ্রি সেশন ("+ সারি", যত খুশি), সেবায় ছাড় %, পণ্যে ছাড় %।
    ⛔ চলতি সদস্যেরা বিক্রির দিনের সুবিধার snapshot-এ চলেন ([[MembershipBenefits::priceOf()]])।
--}}
@php
    $editing = $plan->exists;
    $list = fn (array $rows) => collect($rows)->map(fn ($r, $id) => ['id' => (string) $id, 'name' => $r['name'], 'price' => (string) $r['price']])->values()->all();
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $cell = 'min-h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) px-2 text-sm';
    $title = $editing ? __('beauty::plan.edit_membership', ['name' => $plan->name_en]) : __('beauty::plan.new_membership');
    $money = fn ($v) => $v !== null && $v !== '' ? bcadd((string) $v, '0', 2) : '';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-ui.page-header :title="$title" :subtitle="$editing ? __('beauty::plan.snapshot_note') : null" />
    <x-ui.errors />

    <form method="POST" data-membership-form
          action="{{ $editing ? route('beauty.membership_plan.update', $plan) : route('beauty.membership_plan.store') }}">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section data-boxed class="{{ $box }}">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::plan.section.basic') }}</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field name="name_en" :label="__('beauty::plan.field.name_en')" :value="old('name_en', $plan->name_en)" required />
                <x-ui.field name="name_bn" :label="__('beauty::plan.field.name_bn')" :value="old('name_bn', $plan->name_bn)" />
                <x-ui.select name="period" :label="__('beauty::plan.field.period')" :options="$periods" :selected="old('period', $plan->period)" required />
                <x-ui.field name="price" type="number" numeric step="0.01" min="0.01" :label="__('beauty::plan.field.fee')" :value="old('price', $money($plan->price))" required />
                <x-ui.field name="joining_fee" type="number" numeric step="0.01" min="0" :label="__('beauty::plan.field.joining_fee')" :value="old('joining_fee', $money($plan->joining_fee))" :hint="__('beauty::plan.field.joining_hint')" />
                <x-ui.select name="vat_rate_id" :label="__('beauty::plan.field.vat')" :options="$taxes" :selected="old('vat_rate_id', $plan->vat_rate_id)" :placeholder="__('beauty::plan.field.no_vat')" />
                <x-ui.field name="freeze_max_days" type="number" min="0" max="365" :label="__('beauty::plan.field.freeze_max_days')" :value="old('freeze_max_days', $plan->freeze_max_days ?? 0)" :hint="__('beauty::plan.field.freeze_hint')" />
            </div>
        </section>

        <section data-boxed class="mt-4 {{ $box }}">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::plan.section.benefits') }}</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field name="discount_percent" type="number" numeric step="0.01" min="0" max="100" :label="__('beauty::plan.field.discount_percent')" :value="old('discount_percent', $benefits['discount_percent'] ?? '')" />
                <x-ui.field name="product_discount_percent" type="number" numeric step="0.01" min="0" max="100" :label="__('beauty::plan.field.product_discount_percent')" :value="old('product_discount_percent', $benefits['product_discount_percent'] ?? '')" />
            </div>

            <div class="mt-4" data-plan-lines x-data="planLines({ rows: @js($rows), services: @js($list($services)), products: [], price: '', valued: false, max: {{ \App\Modules\Beauty\Prepaid\PlanBuilder::MAX_ROWS }} })">
                <h3 class="mb-2 text-sm font-semibold">{{ __('beauty::plan.section.free') }}</h3>
                @error('free') <p class="mb-2 text-sm text-(--color-danger)" role="alert">{{ $message }}</p> @enderror
                {{-- ⭐ সারির ছক — লাইন-এডিটর, তালিকা নয়: ঘরের CSS ছক (role=table); ঘরগুলো x-ui.field/select `cell` --}}
                {{-- ⓘ ফোনে (390px) ছক পাশে সরে, পাতা নয় — সারির ঘরগুলো চওড়া --}}
                <div class="relative -mx-1 overflow-x-auto px-1" data-lines-scroll>
                <div role="table" aria-label="{{ __('beauty::plan.section.free') }}" class="grid min-w-[36rem] grid-cols-[3rem_minmax(14rem,2fr)_8rem_3rem] items-center gap-x-3 gap-y-2 text-sm">
                        <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                            <div role="columnheader" class="text-end">{{ __('beauty::plan.line.serial') }}</div>
                            <div role="columnheader" class="text-start">{{ __('beauty::plan.line.service') }}</div>
                            <div role="columnheader" class="text-end">{{ __('beauty::plan.line.free_qty') }}</div>
                            <div role="columnheader"><span class="sr-only">{{ __('beauty::plan.line.remove') }}</span></div>
                        </div>
                        <template x-for="(line, i) in rows" :key="line.key">
                            <div role="row" class="contents" data-plan-row>
                                <div role="cell" class="num text-end text-(--color-ink-muted)" data-label="{{ __('beauty::plan.line.serial') }}" x-text="serial(i)"></div>
                                {{-- ⓘ সারির ঘরগুলো x-ui.select / x-ui.field `cell` — লেবেল sr-only আর Alpine-এ বাঁধা id ধরে; নাম, id, মান সব সারির (House-Rules, CO ২০ ডিসেম্বর) --}}
                                <div role="cell" data-label="{{ __('beauty::plan.line.service') }}">
                                    <input type="hidden" :name="freeField(i, 'type')" value="service">
                                    <x-ui.select cell name="plan_row_item" error-key="plan_row_cell" :label="__('beauty::plan.line.service')" :placeholder="__('beauty::plan.line.pick')"
                                                 x-bind:id="rowId(i, 'id')" x-bind:name="freeField(i, 'id')" x-model="line.id" class="min-w-[14rem]">
                                        <template x-for="o in options(line)" :key="o.id">
                                            <option :value="o.id" x-text="o.name" :selected="picked(line, o)"></option>
                                        </template>
                                    </x-ui.select>
                                </div>
                                <div role="cell" data-label="{{ __('beauty::plan.line.free_qty') }}">
                                    <x-ui.field cell numeric type="number" name="plan_row_qty" error-key="plan_row_cell" :label="__('beauty::plan.line.free_qty')"
                                                x-bind:id="rowId(i, 'qty')" x-bind:name="freeField(i, 'qty')" x-model="line.qty" min="1" max="999" step="1" class="w-24" />
                                </div>
                                <div role="cell" class="text-end">
                                    <button type="button" x-on:click="remove(line)" aria-label="{{ __('beauty::plan.line.remove') }}" data-remove-row
                                            class="grid size-8 place-items-center rounded-(--radius-field) text-(--color-ink-muted) hover:bg-(--color-surface-hover) hover:text-(--color-danger)">
                                        <x-ui.icon name="trash" class="size-4" />
                                    </button>
                                </div>
                            </div>
                        </template>
                </div>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-4">
                    <x-ui.button type="button" icon="plus" x-on:click="add()" x-bind:disabled="full()" data-add-row>{{ __('beauty::plan.line.add') }}</x-ui.button>
                    <p class="text-sm" aria-live="polite">{{ __('beauty::plan.line.sessions') }}: <span class="num font-semibold" x-text="sessions()"></span></p>
                </div>
            </div>
        </section>

        <section data-boxed class="mt-4 {{ $box }}">
            <h2 class="mb-1 text-sm font-semibold">{{ __('beauty::plan.section.rules') }}</h2>
            @include('beauty::plans.partials.branches', ['branches' => $branches, 'selected' => $plan->branches])
            @include('beauty::plans.partials.flags', ['record' => $plan, 'flags' => array_filter([
                'auto_renew' => __('beauty::plan.field.auto_renew'),
                'priority_booking' => __('beauty::plan.field.priority_booking'),
                'sell_online' => __('beauty::plan.field.sell_online'),
                'is_active' => $editing ? __('beauty::plan.field.is_active') : null,
            ])])
            <label for="description" class="mt-3 block text-sm font-medium">{{ __('beauty::plan.field.description') }}</label>
            <textarea id="description" name="description" rows="3" maxlength="2000" class="mt-1 w-full {{ $cell }} py-2">{{ old('description', $plan->description) }}</textarea>
        </section>

        <x-ui.form-actions :cancel="$editing ? route('beauty.membership_plan.show', $plan) : route('beauty.membership_plan.index')" />
    </form>

    @if ($editing)
        <x-audit.last-change :subject="$plan" />
    @endif
</x-layouts.app>
