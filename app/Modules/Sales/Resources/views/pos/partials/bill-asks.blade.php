{{-- ⓘ কাউন্টারের দুই ছোট জানালা — বিল মোছার প্রশ্ন আর গিফট কার্ড বেচা; counter.blade.php থেকে আলাদা (১০০০ লাইনের ছাদ, NoScreenGrowsPastAThousandLinesTest), মূল পাতার সব চলক পায় --}}
{{-- ⭐ গিফট কার্ড বেচার ছোট জানালা — মূল্য লিখলে কার্টে সারি ([[pos.js]] addGiftCardLine); কার্ড খোলে বিল নিশ্চিত হলে --}}
{{-- ⭐ বিল মোছার প্রশ্ন — পাতার নিজের জানালা; "রাখুন" আগে বাছা, "মুছুন" কেবল চাপে বা Y-এ, Enter-এ নয় (মালিক, ২২ ডিসেম্বর ২০২৬) --}}
<div x-show="clearAsking" x-cloak role="alertdialog" aria-modal="true" aria-labelledby="pos-clear-q" data-pos-clear-ask
     class="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4">
    <div class="w-full max-w-sm rounded-(--radius-card) bg-(--color-surface-card) p-5 shadow-lg">
        <p id="pos-clear-q" class="text-base font-semibold">{{ __('sales::counter.cancel_confirm') }}</p>
        <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('sales::counter.clear_hint') }}</p>
        <div class="mt-4 flex justify-end gap-2">
            <x-ui.button type="button" tone="secondary" @click="clearAsking = false" x-effect="focusKeepWhenAsking($el)" data-pos-clear-keep>{{ __('sales::counter.clear_keep') }} <kbd>N</kbd></x-ui.button>
            <x-ui.button type="button" tone="danger" @click="confirmClear()" data-pos-clear-yes>{{ __('sales::counter.clear_yes') }} <kbd>Y</kbd></x-ui.button>
        </div>
    </div>
</div>

<div x-show="cardSell" x-cloak role="dialog" aria-modal="true" aria-labelledby="pos-card-sell-title" data-pos-card-dialog
     class="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4" @keydown.escape="closeCardSell()">
    <div class="w-full max-w-sm space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 id="pos-card-sell-title" class="text-base font-semibold">{{ __('pos::gift.counter_title') }}</h2>
        <p class="text-sm text-(--color-ink-muted)">{{ __('pos::gift.counter_note') }}</p>
        <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.value') }}
            <input type="text" inputmode="decimal" x-model="cardAmount" list="pos-card-steps" @keydown.enter.prevent="addGiftCardLine()"
                   class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 tabular-nums" data-pos-card-amount>
        </label>
        <datalist id="pos-card-steps">
            @foreach (['500', '1000', '2000', '5000', '10000'] as $step)
                <option value="{{ $step }}"></option>
            @endforeach
        </datalist>
        <p class="text-sm text-(--color-danger)" x-show="cardMsg !== ''" x-text="cardMsg"></p>
        <div class="flex justify-end gap-2">
            <button type="button" class="pos-btn" @click="closeCardSell()">{{ __('sales::counter.close') }}</button>
            <button type="button" class="pos-btn is-pri" @click="addGiftCardLine()" data-pos-card-add>{{ __('pos::gift.counter_add') }}</button>
        </div>
    </div>
</div>
