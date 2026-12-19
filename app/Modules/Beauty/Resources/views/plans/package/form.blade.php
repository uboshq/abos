{{--
    ⭐ প্যাকেজ বানানো/সম্পাদনা — "+ সারি যোগ করুন", যত খুশি সারি (মালিক, CO ২০ ডিসেম্বর ২০২৬: "৩টা লাইনে প্যাকেজ হবে না")।
    ⓘ সারি = সেবা বা পণ্য · সেশন/সংখ্যা · মূল্যমান; নিচে মোট মূল্যমান, দাম আর গ্রাহকের ছাড় % ([[planLines]])।
    ⛔ আসল অঙ্ক সার্ভারে bcmath-এ ([[PlanBuilder]]); বিক্রি হওয়া প্যাকেজ নিজের snapshot-এ — এখানের বদল নতুন বিক্রিতে।
--}}
@php
    $editing = $plan->exists;
    $list = fn (array $rows) => collect($rows)->map(fn ($r, $id) => ['id' => (string) $id, 'name' => $r['name'], 'price' => (string) $r['price']])->values()->all();
    $price = (string) old('price', $plan->price !== null ? bcadd((string) $plan->price, '0', 2) : '');
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $cell = 'min-h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) px-2 text-sm';
    $title = $editing ? __('beauty::plan.edit_package', ['name' => $plan->name_en]) : __('beauty::plan.new_package');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $title }}</x-slot:title>

    <x-ui.page-header :title="$title" :subtitle="$editing ? __('beauty::plan.snapshot_note') : null" />
    <x-ui.errors />

    <form method="POST" enctype="multipart/form-data" data-package-form
          action="{{ $editing ? route('beauty.package_plan.update', $plan) : route('beauty.package_plan.store') }}">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div x-data="planLines({ rows: @js($rows), services: @js($list($services)), products: @js($list($products)), price: @js($price), valued: true, max: {{ \App\Modules\Beauty\Prepaid\PlanBuilder::MAX_ROWS }} })">
            <section data-boxed class="{{ $box }}">
                <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::plan.section.basic') }}</h2>
                <div class="grid gap-3 sm:grid-cols-3">
                    <x-ui.field name="name_en" :label="__('beauty::plan.field.name_en')" :value="old('name_en', $plan->name_en)" required />
                    <x-ui.field name="name_bn" :label="__('beauty::plan.field.name_bn')" :value="old('name_bn', $plan->name_bn)" />
                    <x-ui.field name="price" type="number" numeric step="0.01" min="0.01" :label="__('beauty::plan.field.price')" :value="$price" x-model="price" required />
                    <x-ui.select name="vat_rate_id" :label="__('beauty::plan.field.vat')" :options="$taxes" :selected="old('vat_rate_id', $plan->vat_rate_id)" :placeholder="__('beauty::plan.field.no_vat')" />
                    <x-ui.field name="validity_days" type="number" min="1" max="1825" :label="__('beauty::plan.field.validity_days')" :value="old('validity_days', $plan->validity_days)" :hint="__('beauty::plan.field.validity_hint')" />
                </div>
            </section>

            <section data-boxed class="mt-4 {{ $box }}" data-plan-lines>
                <h2 class="mb-1 text-sm font-semibold">{{ __('beauty::plan.section.lines') }}</h2>
                <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::plan.line.value_hint') }}</p>
                @error('items') <p class="mb-2 text-sm text-(--color-danger)" role="alert">{{ $message }}</p> @enderror

                {{-- ⭐ সারির ছক — লাইন-এডিটর, তালিকা নয়: ঘরের CSS ছক (role=table); ঘরগুলো x-ui.field/select `cell` --}}
                {{-- ⓘ ফোনে (390px) ছক পাশে সরে, পাতা নয় — সারির ঘরগুলো চওড়া --}}
                <div class="relative -mx-1 overflow-x-auto px-1" data-lines-scroll>
                <div role="table" aria-label="{{ __('beauty::plan.section.lines') }}" class="grid min-w-[36rem] grid-cols-[3rem_8rem_minmax(14rem,2fr)_6rem_8rem_8rem_3rem] items-center gap-x-3 gap-y-2 text-sm">
                        <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                            <div role="columnheader" class="text-end">{{ __('beauty::plan.line.serial') }}</div>
                            <div role="columnheader" class="text-start">{{ __('beauty::plan.line.type') }}</div>
                            <div role="columnheader" class="text-start">{{ __('beauty::plan.line.item') }}</div>
                            <div role="columnheader" class="text-end">{{ __('beauty::plan.line.qty') }}</div>
                            <div role="columnheader" class="text-end">{{ __('beauty::plan.line.unit') }}</div>
                            <div role="columnheader" class="text-end">{{ __('beauty::plan.line.value') }}</div>
                            <div role="columnheader"><span class="sr-only">{{ __('beauty::plan.line.remove') }}</span></div>
                        </div>
                        <template x-for="(line, i) in rows" :key="line.key">
                            <div role="row" class="contents" data-plan-row>
                                <div role="cell" class="num text-end text-(--color-ink-muted)" data-label="{{ __('beauty::plan.line.serial') }}" x-text="serial(i)"></div>
                                {{-- ⓘ সারির ঘরগুলো x-ui.select / x-ui.field `cell` — লেবেল sr-only আর Alpine-এ বাঁধা id ধরে; নাম, id, মান সব সারির (House-Rules, CO ২০ ডিসেম্বর) --}}
                                <div role="cell" data-label="{{ __('beauty::plan.line.type') }}">
                                    <x-ui.select cell name="plan_row_type" error-key="plan_row_cell" :label="__('beauty::plan.line.type')"
                                                 :options="['service' => __('beauty::plan.types.service'), 'product' => __('beauty::plan.types.product')]"
                                                 x-bind:id="rowId(i, 'type')" x-bind:name="field(i, 'type')" x-model="line.type" x-on:change="retype(line)" class="min-w-[6rem]" />
                                </div>
                                <div role="cell" data-label="{{ __('beauty::plan.line.item') }}">
                                    <x-ui.select cell name="plan_row_item" error-key="plan_row_cell" :label="__('beauty::plan.line.item')" :placeholder="__('beauty::plan.line.pick')"
                                                 x-bind:id="rowId(i, 'id')" x-bind:name="field(i, 'id')" x-model="line.id" x-on:change="suggest(line)" class="min-w-[14rem]">
                                        <template x-for="o in options(line)" :key="o.id">
                                            <option :value="o.id" x-text="o.name" :selected="picked(line, o)"></option>
                                        </template>
                                    </x-ui.select>
                                </div>
                                <div role="cell" data-label="{{ __('beauty::plan.line.qty') }}">
                                    <x-ui.field cell numeric type="number" name="plan_row_qty" error-key="plan_row_cell" :label="__('beauty::plan.line.qty')"
                                                x-bind:id="rowId(i, 'qty')" x-bind:name="field(i, 'qty')" x-model="line.qty" min="1" max="999" step="1" class="w-24" />
                                </div>
                                <div role="cell" data-label="{{ __('beauty::plan.line.unit') }}">
                                    <x-ui.field cell numeric type="number" name="plan_row_unit" error-key="plan_row_cell" :label="__('beauty::plan.line.unit')"
                                                x-bind:id="rowId(i, 'unit')" x-bind:name="field(i, 'unit')" x-model="line.unit" min="0" step="0.01" class="w-32" />
                                </div>
                                <div role="cell" class="num text-end font-medium" data-label="{{ __('beauty::plan.line.value') }}" data-line-value x-text="lineValue(line)"></div>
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

                <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
                    <x-ui.button type="button" icon="plus" x-on:click="add()" x-bind:disabled="full()" data-add-row>{{ __('beauty::plan.line.add') }}</x-ui.button>

                    <dl class="grid grid-cols-2 gap-x-6 gap-y-1 text-sm" data-plan-totals aria-live="polite">
                        <dt class="text-(--color-ink-muted)">{{ __('beauty::plan.line.filled') }}</dt><dd class="num text-end" x-text="filled()"></dd>
                        <dt class="text-(--color-ink-muted)">{{ __('beauty::plan.line.sessions') }}</dt><dd class="num text-end" x-text="sessions()"></dd>
                        <dt class="text-(--color-ink-muted)">{{ __('beauty::plan.line.total_value') }}</dt><dd class="num text-end" x-text="total()"></dd>
                        <dt class="text-(--color-ink-muted)">{{ __('beauty::plan.line.package_price') }}</dt><dd class="num text-end" x-text="priceShown()"></dd>
                        <dt class="font-semibold">{{ __('beauty::plan.line.saving') }}</dt><dd class="num text-end font-semibold" x-bind:class="overPriced() ? 'text-(--color-danger)' : ''" data-plan-saving x-text="saving()"></dd>
                    </dl>
                </div>
                <p x-show="overPriced()" x-cloak class="mt-2 text-sm text-(--color-danger)" role="alert">{{ __('beauty::plan.line.over_priced') }}</p>
            </section>
        </div>

        <section data-boxed class="mt-4 {{ $box }}">
            <h2 class="mb-1 text-sm font-semibold">{{ __('beauty::plan.section.rules') }}</h2>
            @include('beauty::plans.partials.branches', ['branches' => $branches, 'selected' => $plan->branches])
            @include('beauty::plans.partials.flags', ['record' => $plan, 'flags' => array_filter([
                'transferable' => __('beauty::plan.field.transferable'),
                'sell_online' => __('beauty::plan.field.sell_online'),
                'is_active' => $editing ? __('beauty::plan.field.is_active') : null,
            ])])
        </section>

        <section data-boxed class="mt-4 {{ $box }}">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::plan.section.more') }}</h2>
            <label for="description" class="text-sm font-medium">{{ __('beauty::plan.field.description') }}</label>
            <textarea id="description" name="description" rows="3" maxlength="2000" class="mt-1 w-full {{ $cell }} py-2">{{ old('description', $plan->description) }}</textarea>

            <div class="mt-3 flex flex-wrap items-end gap-4">
                @if ($plan->image_path)
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($plan->image_path) }}" alt="{{ $plan->name_en }}" class="h-20 w-20 rounded-(--radius-field) object-cover" data-plan-image>
                    <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                        <input type="checkbox" name="remove_image" value="1" class="size-4"> {{ __('beauty::plan.field.remove_image') }}
                    </label>
                @endif
                <div>
                    <label for="image" class="text-sm font-medium">{{ __('beauty::plan.field.image') }}</label>
                    <x-ui.file-input name="image" accept="image/jpeg,image/png,image/webp" :max-bytes="2048 * 1024" />
                </div>
            </div>
        </section>

        <x-ui.form-actions :cancel="$editing ? route('beauty.package_plan.show', $plan) : route('beauty.package_plan.index')" />
    </form>

    @if ($editing)
        <x-audit.last-change :subject="$plan" />
    @endif
</x-layouts.app>
