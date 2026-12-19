{{--
    রেসিপির ফর্ম — খাবার, ধরন, ফলন, আর উপকরণের সারি।

    ── কেন ফলনের ঘরটা এত জোর দিয়ে ব্যাখ্যা করা ──────────────────────────
    এই ফর্মের সবচেয়ে সহজ ভুলটা হলো ফলন আর পরিমাণ গুলিয়ে ফেলা। "৫০ প্লেটের
    হাঁড়িতে ১০ কেজি চাল" লিখতে গিয়ে কেউ যদি ফলন ১ রেখে চাল ১০ লেখেন, তবে
    প্রতি প্লেটে ১০ কেজি চাল কমবে — এক দিনেই গুদাম শূন্য।

    ভুলটা নীরব: কোথাও লাল দেখায় না, বিল ছাপে, আর স্টক নামতে থাকে। তাই
    ঘরটার নিচে উদাহরণসহ কথাটা লেখা থাকে।

    ── কেন অপচয় আলাদা ঘর ────────────────────────────────────────────────
    এক কেজি আলুর খোসা ছাড়ালে ৮৫০ গ্রাম থাকে। রাঁধুনি জানেন "রান্নায় ৮৫০
    গ্রাম যায়", ক্রেতা জানেন "১ কেজি কিনতে হয়"। দুইটা আলাদা সংখ্যা, আর
    দুইটাই সত্যি — গুদাম থেকে বেরোয় বড়টা।
--}}
@php
    /*
     * সারিগুলোর শুরুর অবস্থা — এখানেই হিসাব করা, `@json()`-এর ভেতরে নয়।
     *
     * প্রথম খসড়ায় গোটা `map(fn ($l) => [...])` টা `@json()`-এর যুক্তি
     * হিসেবে লেখা হয়েছিল, আর Blade ওটার বন্ধনী গুনতে পারেনি — সংকলিত
     * ফাইলে `ParseError: Unclosed '['`, আর পাতাটা ৫০০।
     *
     * ব্লেডের নির্দেশগুলো যুক্তিটা রেগেক্স দিয়ে কাটে, তাই ভেতরে
     * arrow function বা বাসা-বাঁধা বন্ধনী থাকলে ভাঙে। জটিল কিছু
     * `@php`-তে হিসাব করে নাম দিয়ে পাঠানোই নিরাপদ।
     */
    $lines = old('lines', $recipe->exists
        ? $recipe->lines->map(function ($line) {
            return [
                'product_id' => (string) $line->product_id,
                'qty' => (string) $line->qty,
                'waste_pct' => (string) $line->waste_pct,
            ];
        })->values()->all()
        : []);

    // পণ্যের তালিকা — `x-ui.select` যে আকারে চায়: [আইডি => নাম]
    $productOptions = $products->mapWithKeys(function ($product) {
        return [$product->id => $product->name()];
    })->all();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:header>
        <x-ui.page-header
            :title="$recipe->exists ? $recipe->product?->name() : __('inventory::action.new_recipe')"
            :subtitle="__('inventory::message.recipe_subtitle')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    {{-- ভুলের তালিকা — প্রতিবেশী ফর্মগুলোর মতোই হাতে লেখা।

         প্রথম খসড়ায় `<x-ui.errors />` লেখা হয়েছিল, আর ওরকম কোনো
         কম্পোনেন্ট নেই — পাতাটা ৫০০ দিয়েছিল। এই প্রকল্পে ভুলের ব্লকটা
         প্রতিটা ফর্ম নিজে লেখে, আর সেটাই এখানকার রীতি। --}}
    @if ($errors->any())
        <div role="alert"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm
                    text-(--color-badge-danger-ink)">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          action="{{ $recipe->exists ? route('restaurant.recipe.update', $recipe) : route('restaurant.recipe.store') }}"
          x-data="recipeForm({ lines: @js($lines) })">
        @csrf
        @if ($recipe->exists) @method('PUT') @endif

        <section data-boxed
                 class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 font-semibold">{{ __('inventory::section.recipe_head') }}</h2>

            {{-- `x-ui.select` ও `x-ui.field` স্লট নেয় না, **তথ্য** নেয়:
                 নাম, লেবেল, বিকল্পের অ্যারে, আর বাছাই করা মান। প্রথম
                 খসড়ায় ভেতরে `<option>` লেখা হয়েছিল আর পাতাটা ৫০০
                 দিয়েছিল ("Undefined variable $label")। --}}
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.select name="product_id"
                             :label="__('inventory::field.dish')"
                             :options="$productOptions"
                             :selected="old('product_id', $recipe->product_id)"
                             placeholder="—"
                             required />

                <x-ui.select name="kind"
                             :label="__('inventory::field.recipe_kind')"
                             :options="$kinds"
                             :selected="old('kind', $recipe->kind)"
                             :hint="__('inventory::field.recipe_kind_hint')"
                             required />

                <x-ui.field name="yield_qty"
                            :label="__('inventory::field.yield')"
                            type="number"
                            numeric
                            :value="old('yield_qty', $recipe->yield_qty ?? '1')"
                            :hint="__('inventory::field.yield_hint')"
                            required />

                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1"
                           @checked(old('is_active', $recipe->is_active ?? true))
                           class="size-4 rounded-(--radius-field) border-(--color-border)">
                    {{ __('inventory::field.recipe_active_hint') }}
                </label>
            </div>
        </section>

        <section data-boxed
                 class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">{{ __('inventory::section.recipe_lines') }}</h2>

                <x-ui.button type="button" tone="secondary" x-on:click="addLine()">
                    {{ __('inventory::action.add_ingredient') }}
                </x-ui.button>
            </div>

            <p class="mb-3 max-w-(--spacing-prose-max) text-sm text-(--color-ink-muted)">
                {{ __('inventory::message.recipe_lines_note') }}
            </p>

            <div class="overflow-x-auto">
                {{-- ⭐ উপকরণের সারি — লাইন-এডিটর, তালিকা নয়: ঘরের CSS ছক (role=table), প্রতিটা ঘর x-ui.select / x-ui.field `cell`
                     (লেবেল sr-only, Alpine-এ বাঁধা id/নাম; বিউটির প্যাকেজ-সারির একই নিয়ম)। ঘরের মাপ থিমের টোকেন থেকে। --}}
                <div role="table" aria-label="{{ __('inventory::section.recipe_lines') }}" data-recipe-lines
                     class="grid min-w-[36rem] grid-cols-[minmax(12rem,2fr)_8rem_7rem_8rem_3rem] items-center gap-x-3 gap-y-2 text-sm">
                    <div role="row" class="contents text-2xs uppercase text-(--color-ink-muted)">
                        <div role="columnheader" class="text-start">{{ __('inventory::field.ingredient') }}</div>
                        <div role="columnheader" class="text-end">{{ __('inventory::field.qty_used') }}</div>
                        <div role="columnheader" class="text-end">{{ __('inventory::field.waste_pct') }}</div>
                        <div role="columnheader" class="text-end">{{ __('inventory::field.qty_from_store') }}</div>
                        <div role="columnheader"><span class="sr-only">{{ __('inventory::action.remove_ingredient') }}</span></div>
                    </div>

                    <template x-for="(line, i) in lines" :key="line.key">
                        <div role="row" class="contents">
                            <div role="cell">
                                <x-ui.select cell name="recipe_line_product" error-key="lines" :label="__('inventory::field.ingredient')" placeholder="—"
                                             :options="$products->mapWithKeys(fn ($product) => [$product->id => $product->name()])->all()"
                                             x-bind:id="'rc-' + i + '-product'" x-bind:name="'lines[' + i + '][product_id]'" x-model="line.product_id" required class="min-w-[12rem]" />
                            </div>
                            <div role="cell">
                                <x-ui.field cell numeric type="number" name="recipe_line_qty" error-key="lines" :label="__('inventory::field.qty_used')"
                                            x-bind:id="'rc-' + i + '-qty'" x-bind:name="'lines[' + i + '][qty]'" x-model="line.qty" step="0.0001" min="0.0001" required />
                            </div>
                            <div role="cell">
                                <x-ui.field cell numeric type="number" name="recipe_line_waste" error-key="lines" :label="__('inventory::field.waste_pct')"
                                            x-bind:id="'rc-' + i + '-waste_pct'" x-bind:name="'lines[' + i + '][waste_pct]'" x-model="line.waste_pct" step="0.01" min="0" max="99.99" />
                            </div>
                            {{-- গুদাম থেকে যতটা সত্যিই বেরোবে — অপচয়ের অঙ্কটা ভাগ, গুণ নয় (৮৫০ গ্রাম ১৫% অপচয়ে ১০০০); চোখের সামনে থাকলে ভুল ধরা পড়ে --}}
                            <div role="cell" class="num text-end text-(--color-ink-muted)" x-text="gross(line)"></div>
                            <div role="cell" class="text-end">
                                <button type="button" x-on:click="lines.splice(i, 1)"
                                        aria-label="{{ __('inventory::action.remove_ingredient') }}"
                                        class="grid size-8 place-items-center rounded-(--radius-field)
                                               text-(--color-ink-muted) hover:bg-(--color-surface-hover)
                                               hover:text-(--color-danger)">
                                    <x-ui.icon name="x" class="size-4" />
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- একটাও উপকরণ না থাকলে সেটা ভুল, আর কথাটা এখানেই বলা — সংরক্ষণ চেপে জানার আগেই। --}}
                <p x-show="lines.length === 0" class="mt-2 text-center text-sm text-(--color-danger)">
                    {{ __('inventory::validation.recipe_needs_lines') }}
                </p>
            </div>
        </section>

        <x-ui.form-actions :cancel="route('restaurant.recipe.index')" />
    </form>

</x-layouts.app>
