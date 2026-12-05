{{--
    ⭐ ইনসেনটিভের নিয়ম — নতুন বা বদল (নমুনা v3 পর্দা ১১)।

    ⓘ তিন ধরন এক ফর্মে: পরিমাণ ধরে (গুচ্ছের পিস + হার), কার্টন ধরে (কার্টনের পিস — পণ্যের সবচেয়ে বড় প্যাক থেকে আগে বসানো — + হার),
      লক্ষ্যের % (ধাপ: কত %-এ কত টাকা)। ⓘ জাভাস্ক্রিপ্ট ছাড়া সব ঘর দেখা যায়; যে ধরন বাছা তার ঘরই নেওয়া হয় ([[IncentiveController::validated()]])।
    ⓘ কে পাবে — একাধিক টিক (SR, AM, ডিস্ট্রিবিউটর); সময় আর সর্বোচ্চ সীমা।
--}}
@php
    $isNew = ! $rule->exists;
    $steps = old('steps', collect((array) $rule->steps)->map(fn ($s) => ['at' => $s[0] ?? '', 'amount' => $s[1] ?? ''])->all());
    $steps = [...array_values($steps), ...array_fill(0, max(0, 4 - count($steps)), ['at' => '', 'amount' => ''])];
    $payees = (array) old('payees', (array) $rule->payees);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $isNew ? __('sales_intel::incentive.new') : $rule->name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$isNew ? __('sales_intel::incentive.new_title') : $rule->name" />
    </x-slot:header>

    <form method="POST" action="{{ $isNew ? route('sales_intel.incentives.store') : route('sales_intel.incentives.update', $rule) }}" class="max-w-screen-2xl space-y-4">
        @csrf
        @unless ($isNew) @method('PUT') @endunless
        <x-ui.errors />

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="sm:col-span-2">
                    <x-ui.field name="name" :label="__('sales_intel::incentive.field_name')" :value="old('name', $rule->name)" required autocomplete="off" />
                </div>
                <x-ui.select name="type" :label="__('sales_intel::incentive.col_type')" :options="__('sales_intel::incentive.type')" :selected="old('type', $rule->type)" required />
                <x-ui.select name="base" :label="__('sales_intel::incentive.col_base')" :options="__('sales_intel::incentive.base')" :selected="old('base', $rule->base)" required />
                <div class="sm:col-span-2">
                    <x-ui.select name="product_id" :label="__('sales_intel::incentive.col_product')" :options="$products" :selected="old('product_id', $rule->product_id)"
                                 :placeholder="__('sales_intel::incentive.all_products')" />
                </div>
                <x-ui.field name="starts_on" type="date" :label="__('sales_intel::incentive.field_from')" :value="old('starts_on', $rule->starts_on?->format('Y-m-d'))" required />
                <x-ui.field name="ends_on" type="date" :label="__('sales_intel::incentive.field_to')" :value="old('ends_on', $rule->ends_on?->format('Y-m-d'))" required />
            </div>

            <fieldset class="mt-4">
                <legend class="mb-1 text-sm font-medium">{{ __('sales_intel::incentive.field_payees') }}</legend>
                <div class="flex flex-wrap gap-6">
                    @foreach (\App\Modules\SalesIntel\Models\IncentiveRule::PAYEES as $p)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="payees[]" value="{{ $p }}" class="size-4" @checked(in_array($p, $payees, true))>
                            {{ __('sales_intel::incentive.payee.'.$p) }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
        </section>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 text-base font-semibold">{{ __('sales_intel::incentive.type.per_pieces') }} / {{ __('sales_intel::incentive.type.per_carton') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field name="group_size" type="number" numeric :label="__('sales_intel::incentive.field_group').' / '.__('sales_intel::incentive.field_carton')"
                            :value="old('group_size', $rule->group_size === null ? '' : rtrim(rtrim((string) $rule->group_size, '0'), '.'))"
                            :hint="__('sales_intel::incentive.carton_hint')" data-carton-size />
                <x-ui.field name="rate" type="number" numeric :label="__('sales_intel::incentive.field_rate')" :value="old('rate', $rule->rate)" />
            </div>
            @if ($cartons !== [])
                {{-- ⓘ কার্টনের মাপ — পণ্য ধরে, জাভাস্ক্রিপ্ট ছাড়াই দেখা যায় --}}
                <details class="mt-2 text-2xs text-(--color-ink-muted)">
                    <summary>{{ __('sales_intel::incentive.field_carton') }}</summary>
                    <ul class="mt-1 grid gap-x-6 sm:grid-cols-3">
                        @foreach ($cartons as $pid => $size)
                            <li>{{ $products[$pid] ?? $pid }} — <b class="num">{{ $size }}</b></li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 text-base font-semibold">{{ __('sales_intel::incentive.field_steps') }}</h2>
            <p class="mb-2 text-2xs text-(--color-ink-muted)">{{ __('sales_intel::incentive.steps_hint') }}</p>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($steps as $i => $s)
                    <div class="flex items-center gap-2">
                        <label class="sr-only" for="s{{ $i }}at">{{ __('sales_intel::incentive.step_at') }}</label>
                        <input id="s{{ $i }}at" type="number" step="0.01" min="0" name="steps[{{ $i }}][at]" value="{{ $s['at'] }}" placeholder="%" class="h-(--spacing-field) w-20 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm num text-end">
                        <span class="whitespace-nowrap text-sm" aria-hidden="true">% →</span>
                        <label class="sr-only" for="s{{ $i }}amt">{{ __('sales_intel::incentive.step_amount') }}</label>
                        <input id="s{{ $i }}amt" type="number" step="0.01" min="0" name="steps[{{ $i }}][amount]" value="{{ $s['amount'] }}" placeholder="৳" class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm num text-end">
                    </div>
                @endforeach
            </div>
        </section>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field name="cap" type="number" numeric :label="__('sales_intel::incentive.field_cap')" :value="old('cap', $rule->cap)" :hint="__('sales_intel::incentive.cap_hint')" />
            </div>
            <label class="mt-3 flex items-center gap-2 text-sm">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $rule->is_active ?? true))>
                {{ __('sales_intel::message.active') }}
            </label>
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('sales_intel.incentives.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
