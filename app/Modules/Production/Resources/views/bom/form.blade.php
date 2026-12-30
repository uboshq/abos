{{--
    ⭐ BOM-এর ফর্ম — তৈরি পণ্য, কত বানালে (ফলন), আর সারি: কাঁচামাল বা সাথে বেরোনো উপজাত, পরিমাণ, অপচয় %।

    ⓘ অপচয় এখানে গুণ (SAP PP-র component scrap): ১০০ কেজি লাগার কথা, ৫% অপচয় → গুদাম থেকে ১০৫ কেজি বেরোয়
      ([[BomLine::grossQty()]]) — শেষ ঘরে সেই সংখ্যাটাই চোখের সামনে।
--}}
@php
    $lines = old('lines', $bom->exists
        ? $bom->lines->map(function ($line) {
            return [
                'product_id' => (string) $line->product_id,
                'kind' => (string) $line->kind,
                'qty' => (string) $line->qty,
                'scrap_percent' => (string) $line->scrap_percent,
                'cost_share' => (string) $line->cost_share,
                'substitute_product_id' => (string) $line->substitute_product_id,
                'substitute_ratio' => (string) ($line->substitute_ratio ?? '1'),
            ];
        })->values()->all()
        : []);

    $steps = old('steps', $bom->exists
        ? $bom->steps->map(function ($step) {
            return [
                'work_center_id' => (string) $step->work_center_id,
                'name' => (string) $step->name,
                'minutes' => (string) $step->minutes,
                'setup_minutes' => (string) $step->setup_minutes,
                'qc_spec_id' => (string) $step->qc_spec_id,
            ];
        })->values()->all()
        : []);

    $specOptions = ($specs ?? collect())->mapWithKeys(function ($spec) {
        return [$spec->id => $spec->code.' · '.$spec->name];
    })->all();

    $centerOptions = $centers->mapWithKeys(function ($center) {
        return [$center->id => $center->code.' · '.$center->name()];
    })->all();

    $productOptions = $products->mapWithKeys(function ($product) {
        return [$product->id => $product->name()];
    })->all();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:header>
        <x-ui.page-header
            :title="$bom->exists ? $bom->code.' · v'.$bom->version : __('production::action.new_bom')"
            :subtitle="__('production::message.bom_subtitle')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="POST"
          action="{{ $bom->exists ? route('production.bom.update', $bom) : route('production.bom.store') }}"
          x-data="bomForm({ lines: @js($lines), steps: @js($steps) })">
        @csrf
        @if ($bom->exists) @method('PUT') @endif

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold">{{ __('production::section.bom_head') }}</h2>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @if (! $bom->exists)
                    <x-ui.field name="code" :label="__('production::field.code')" :value="old('code')" maxlength="30"
                                :hint="__('production::field.code_hint')" required />
                @endif

                <x-ui.select name="product_id" :label="__('production::field.product')" :options="$productOptions"
                             :selected="old('product_id', $bom->product_id)" placeholder="—" required />

                <x-ui.field name="yield_qty" :label="__('production::field.yield_qty')" type="number" numeric step="0.0001" min="0.0001"
                            :value="old('yield_qty', $bom->yield_qty ?? '1')" :hint="__('production::field.yield_hint')" required />

                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $bom->is_active ?? true))
                           class="size-4 rounded-(--radius-field) border-(--color-border)">
                    {{ __('production::field.active') }}
                </label>

                {{-- ⭐ ধরন — সাধারণ বা পুনর্কাজ (দ্বিতীয় ভাগ) --}}
                <x-ui.select name="purpose" :label="__('production::field.purpose')" :hint="__('production::field.purpose_hint')"
                             :options="['make' => __('production::field.purpose_make'), 'rework' => __('production::field.purpose_rework')]"
                             :selected="old('purpose', $bom->purpose ?? 'make')" />

                {{-- ⭐ Backflush — তৈরি মাল নিলে কাঁচামাল নিজে কাটে (দ্বিতীয় ভাগ) --}}
                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm" title="{{ __('production::field.backflush_hint') }}">
                    <input type="checkbox" name="backflush" value="1" @checked(old('backflush', $bom->backflush ?? false))
                           class="size-4 rounded-(--radius-field) border-(--color-border)">
                    {{ __('production::field.backflush') }}
                </label>

                <div class="sm:col-span-2 lg:col-span-4">
                    <x-ui.field name="note" :label="__('production::field.note')" :value="old('note', $bom->note)" maxlength="300" />
                </div>
            </div>
        </section>

        <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">{{ __('production::section.bom_lines') }}</h2>
                <x-ui.button type="button" tone="secondary" icon="plus" x-on:click="addLine()">
                    {{ __('production::action.add_line') }}
                </x-ui.button>
            </div>

            <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">
                {{ __('production::message.bom_lines_note') }}
            </p>

            <div class="overflow-x-auto">
                {{-- ⭐ সারির লাইন-এডিটর — ঘরের CSS ছক (role=table), প্রতিটা ঘর x-ui.select / x-ui.field `cell` (রেসিপির একই নিয়ম) --}}
                <div role="table" aria-label="{{ __('production::section.bom_lines') }}" data-bom-lines
                     class="grid min-w-[44rem] grid-cols-[minmax(12rem,2fr)_9rem_8rem_7rem_8rem_3rem] items-center gap-x-3 gap-y-2 text-sm">
                    <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                        <div role="columnheader" class="text-start">{{ __('production::field.line_product') }}</div>
                        <div role="columnheader" class="text-start">{{ __('production::field.kind') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.qty') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.scrap_or_share') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.gross_qty') }}</div>
                        <div role="columnheader"><span class="sr-only">{{ __('production::action.remove_line') }}</span></div>
                    </div>

                    <template x-for="(line, i) in lines" :key="line.key">
                        <div role="row" class="contents">
                            <div role="cell">
                                <x-ui.select cell name="bom_line_product" error-key="lines" :label="__('production::field.line_product')" placeholder="—"
                                             :options="$productOptions"
                                             x-bind:id="'bl-' + i + '-product'" x-bind:name="'lines[' + i + '][product_id]'" x-model="line.product_id" required class="min-w-[12rem]" />
                                {{-- ⭐ বিকল্প কাঁচামাল — মূলটা না থাকলে যেটা দেওয়া যায়, আর মূল ১ এককের বদলে কত একক (৩০ ডিসেম্বর ২০২৬) --}}
                                <div x-show="line.kind === 'input'" class="mt-1 grid grid-cols-[minmax(8rem,2fr)_6rem] gap-2" data-bom-substitute>
                                    <x-ui.select cell name="bom_line_substitute" error-key="lines" :label="__('production::field.substitute')" :placeholder="__('production::field.substitute_none')"
                                                 :options="$productOptions"
                                                 x-bind:id="'bl-' + i + '-substitute'" x-bind:name="'lines[' + i + '][substitute_product_id]'" x-model="line.substitute_product_id" />
                                    <div x-show="line.substitute_product_id">
                                        <x-ui.field cell numeric type="number" name="bom_line_ratio" error-key="lines" :label="__('production::field.substitute_ratio')"
                                                    x-bind:id="'bl-' + i + '-ratio'" x-bind:name="'lines[' + i + '][substitute_ratio]'" x-model="line.substitute_ratio" step="0.0001" min="0.0001" :title="__('production::field.substitute_ratio')" />
                                    </div>
                                </div>
                            </div>
                            <div role="cell">
                                <x-ui.select cell name="bom_line_kind" error-key="lines" :label="__('production::field.kind')" :options="$kinds"
                                             x-bind:id="'bl-' + i + '-kind'" x-bind:name="'lines[' + i + '][kind]'" x-model="line.kind" required />
                            </div>
                            <div role="cell">
                                <x-ui.field cell numeric type="number" name="bom_line_qty" error-key="lines" :label="__('production::field.qty')"
                                            x-bind:id="'bl-' + i + '-qty'" x-bind:name="'lines[' + i + '][qty]'" x-model="line.qty" step="0.0001" min="0.0001" required />
                            </div>
                            {{-- ⓘ এক ঘরে দুই কথা: কাঁচামালে অপচয় %, উপজাত সারিতে আদেশের খরচের ভাগ % (সহ-পণ্য, ২৩ ডিসেম্বর ২০২৬) --}}
                            <div role="cell">
                                <div x-show="line.kind === 'input'">
                                    <x-ui.field cell numeric type="number" name="bom_line_scrap" error-key="lines" :label="__('production::field.scrap_percent')"
                                                x-bind:id="'bl-' + i + '-scrap'" x-bind:name="'lines[' + i + '][scrap_percent]'" x-model="line.scrap_percent" step="0.01" min="0" max="99.99" />
                                </div>
                                <div x-show="line.kind === 'by_product'" x-cloak data-bom-cost-share>
                                    <x-ui.field cell numeric type="number" name="bom_line_share" error-key="lines" :label="__('production::field.cost_share')"
                                                x-bind:id="'bl-' + i + '-share'" x-bind:name="'lines[' + i + '][cost_share]'" x-model="line.cost_share" step="0.01" min="0" max="99.99" />
                                </div>
                            </div>
                            <div role="cell" class="num text-end text-(--color-ink-muted)" x-text="gross(line)"></div>
                            <div role="cell" class="text-end">
                                <button type="button" x-on:click="removeLine(i)" aria-label="{{ __('production::action.remove_line') }}"
                                        class="grid size-8 place-items-center rounded-(--radius-field) text-(--color-ink-muted) hover:bg-(--color-surface-hover) hover:text-(--color-danger)">
                                    <x-ui.icon name="x" class="size-4" />
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <p x-show="lines.length === 0" class="mt-2 text-center text-sm text-(--color-danger)">
                    {{ __('production::message.bom_needs_lines') }}
                </p>
            </div>
        </section>

        {{-- ⭐ ধাপ (ধাপ ৪) — কোন কাজের জায়গায়, এক ফলনে কত মিনিট; প্রস্তুতির মিনিট আদেশপ্রতি একবার। শ্রম-মেশিনের আদর্শ খরচ এখান থেকে --}}
        <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">{{ __('production::section.bom_steps') }}</h2>
                @if ($centers->isNotEmpty())
                    <x-ui.button type="button" tone="secondary" icon="plus" x-on:click="addStep()">
                        {{ __('production::action.add_step') }}
                    </x-ui.button>
                @endif
            </div>

            <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">
                {{ $centers->isEmpty() ? __('production::message.no_work_centers') : __('production::message.bom_steps_note') }}
            </p>

            <div class="overflow-x-auto" x-show="steps.length > 0">
                <div role="table" aria-label="{{ __('production::section.bom_steps') }}" data-bom-steps
                     class="grid min-w-[40rem] grid-cols-[minmax(10rem,1.5fr)_minmax(10rem,1.5fr)_8rem_8rem_3rem] items-center gap-x-3 gap-y-2 text-sm">
                    <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                        <div role="columnheader">{{ __('production::field.work_center') }}</div>
                        <div role="columnheader">{{ __('production::field.step_name') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.minutes') }}</div>
                        <div role="columnheader" class="text-end">{{ __('production::field.setup_minutes') }}</div>
                        <div role="columnheader"><span class="sr-only">{{ __('production::action.remove_line') }}</span></div>
                    </div>

                    <template x-for="(step, i) in steps" :key="step.key">
                        <div role="row" class="contents">
                            <div role="cell">
                                <x-ui.select cell name="bom_step_center" error-key="steps" :label="__('production::field.work_center')" placeholder="—" :options="$centerOptions"
                                             x-bind:id="'bs-' + i + '-center'" x-bind:name="'steps[' + i + '][work_center_id]'" x-model="step.work_center_id" required />
                            </div>
                            <div role="cell">
                                <x-ui.field cell name="bom_step_name" error-key="steps" :label="__('production::field.step_name')" maxlength="120"
                                            x-bind:id="'bs-' + i + '-name'" x-bind:name="'steps[' + i + '][name]'" x-model="step.name" required />
                                {{-- ⭐ পরিদর্শন-বিন্দু — এই ধাপে এই ছক ধরে মাপা হয় (ঐচ্ছিক) --}}
                                @if ($specOptions !== [])
                                    <div class="mt-1">
                                        <x-ui.select cell name="bom_step_spec" error-key="steps" :label="__('production::field.qc_point')" :placeholder="__('production::field.qc_point_none')" :options="$specOptions"
                                                     x-bind:id="'bs-' + i + '-spec'" x-bind:name="'steps[' + i + '][qc_spec_id]'" x-model="step.qc_spec_id" />
                                    </div>
                                @endif
                            </div>
                            <div role="cell">
                                <x-ui.field cell numeric type="number" name="bom_step_minutes" error-key="steps" :label="__('production::field.minutes')"
                                            x-bind:id="'bs-' + i + '-minutes'" x-bind:name="'steps[' + i + '][minutes]'" x-model="step.minutes" step="0.01" min="0" required />
                            </div>
                            <div role="cell">
                                <x-ui.field cell numeric type="number" name="bom_step_setup" error-key="steps" :label="__('production::field.setup_minutes')"
                                            x-bind:id="'bs-' + i + '-setup'" x-bind:name="'steps[' + i + '][setup_minutes]'" x-model="step.setup_minutes" step="0.01" min="0" />
                            </div>
                            <div role="cell" class="text-end">
                                <button type="button" x-on:click="removeStep(i)" aria-label="{{ __('production::action.remove_line') }}"
                                        class="grid size-8 place-items-center rounded-(--radius-field) text-(--color-ink-muted) hover:bg-(--color-surface-hover) hover:text-(--color-danger)">
                                    <x-ui.icon name="x" class="size-4" />
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </section>

        <x-ui.form-actions :cancel="$bom->exists ? route('production.bom.show', $bom) : route('production.bom.index')" />
    </form>
</x-layouts.app>
