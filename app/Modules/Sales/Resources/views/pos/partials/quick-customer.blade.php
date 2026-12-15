{{--
    ⭐ ＋ নতুন গ্রাহক — কাউন্টার না ছেড়ে নাম আর মোবাইল (মালিক, ১৫ ডিসেম্বর ২০২৬; [[CounterCustomerController]])।
    ⓘ ঘরগুলোর `name` নেই — বিলের ফর্মের সাথে জমা হয় না; বানানো গ্রাহক গ্রাহকের ঘরে নিজে বসে যায় (quickAdd, `customer_id`)।
--}}
<div data-quick-customer class="relative mt-1"
     x-data="quickAdd({ url: @js(route('sales.pos.customer.store')), target: 'customer_id', csrf: @js(csrf_token()), failed: @js(__('sales::counter.quick_customer_failed')), required: @js(__('sales::counter.quick_customer_required')), fields: ['name_en', 'phone'] })"
     @keydown.escape.stop="close">
    <button type="button" @click="toggle" x-bind:aria-expanded="open"
            class="text-xs font-semibold text-(--color-link) underline underline-offset-2">＋ {{ __('sales::counter.quick_customer') }}</button>

    <div x-show="open" x-cloak role="group" aria-label="{{ __('sales::counter.quick_customer') }}"
         class="absolute end-0 top-full z-30 mt-1 w-72 space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 shadow-lg">
        <label class="flex flex-col gap-1 text-xs font-medium">{{ __('sales::counter.quick_customer_name') }}
            <input type="text" x-ref="first" x-model="nameEn" @keydown.enter.prevent="save" maxlength="191" autocomplete="off"
                   class="h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm font-normal">
        </label>
        <label class="flex flex-col gap-1 text-xs font-medium">{{ __('sales::counter.quick_customer_phone') }}
            <input type="tel" x-model="nameBn" @keydown.enter.prevent="save" maxlength="32" inputmode="tel" autocomplete="off"
                   class="h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm font-normal">
        </label>
        <p x-show="error" x-text="error" role="alert" class="text-xs text-(--color-danger)"></p>
        <div class="flex justify-end gap-2">
            <button type="button" @click="close" class="text-xs text-(--color-ink-muted) underline underline-offset-2">{{ __('sales::counter.quick_customer_cancel') }}</button>
            <x-ui.button type="button" @click="save" x-bind:disabled="busy">{{ __('sales::counter.quick_customer_save') }}</x-ui.button>
        </div>
    </div>
</div>
