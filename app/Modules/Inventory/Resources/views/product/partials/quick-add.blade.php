{{--
    ⭐ "+" — নতুন ব্র্যান্ড/শ্রেণি পণ্যের ফর্ম না ছেড়ে (রিটেইল ম্যানেজমেন্ট, মালিকের ok করা নমুনা ২, পর্দা ৪; ১২ ডিসেম্বর ২০২৬)।
    ⓘ কেবল Managio-তে আর মাস্টার-তালিকার চাবিওয়ালার — দরজা পুরনোটাই ([[MasterListController::store()]]), নকল নামে একই সতর্কতা।
    ⓘ ঘরগুলোর `name` নেই — বাইরের পণ্যের ফর্মের সাথে জমা হয় না।
    $kind: brand | category · $target: বাছাইয়ের ঘরের id
--}}
@php $quickRoute = $kind === 'brand' ? 'master_data.brand.store' : 'master_data.product_category.store'; @endphp
<div data-quick-add="{{ $kind }}" class="relative -mt-1"
     x-data="quickAdd({ url: @js(route($quickRoute)), target: @js($target), csrf: @js(csrf_token()), failed: @js(__('inventory::message.quick.failed')), required: @js(__('inventory::message.quick.required')) })"
     @keydown.escape.stop="close">
    <button type="button" @click="toggle" x-bind:aria-expanded="open"
            class="inline-flex min-h-(--spacing-touch) items-center text-xs font-medium text-(--color-link) underline underline-offset-2 lg:min-h-0">+ {{ __('inventory::message.quick.add_'.$kind) }}</button>

    <div x-show="open" x-cloak role="group" aria-label="{{ __('inventory::message.quick.add_'.$kind) }}"
         class="absolute start-0 top-full z-20 mt-1 w-72 space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 shadow-lg">
        <label class="flex flex-col gap-1 text-xs font-medium">{{ __('inventory::message.quick.name_en') }}
            <input type="text" x-ref="first" x-model="nameEn" @keydown.enter.prevent="save" maxlength="120" autocomplete="off"
                   class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm font-normal">
        </label>
        <label class="flex flex-col gap-1 text-xs font-medium">{{ __('inventory::message.quick.name_bn') }}
            <input type="text" x-model="nameBn" @keydown.enter.prevent="save" maxlength="120" autocomplete="off"
                   class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm font-normal">
        </label>
        <p x-show="error" x-text="error" role="alert" class="text-xs text-(--color-danger)"></p>
        <div class="flex justify-end gap-2">
            <button type="button" @click="close" class="inline-flex min-h-(--spacing-touch) items-center text-xs text-(--color-ink-muted) underline underline-offset-2 lg:min-h-0">{{ __('inventory::message.quick.cancel') }}</button>
            <x-ui.button type="button" @click="save" x-bind:disabled="busy">{{ __('inventory::message.quick.save') }}</x-ui.button>
        </div>
    </div>
</div>
