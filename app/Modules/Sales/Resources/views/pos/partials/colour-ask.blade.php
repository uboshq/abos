{{--
    ⭐ মডেলের কোড স্ক্যান হলে "কোন রং?" — নাম, ফিতার রং, বিক্রয়যোগ্য মজুদ; বাছলে সেই রঙের পণ্য লাইনে (CO, 12 Dec 2026)।
    ⓘ সার্ভারের ৪০৯ ([[PosController::askForColour()]]) থেকে; বাঁধন সব method — লাইভের @alpinejs/csp পার্সারের জন্য ([[pos.js]])।
--}}
<x-page-css name="pos" />
<div x-show="colourAsk" x-cloak class="pos-colour-ask" role="group" aria-labelledby="pos-colour-ask-msg" @keydown.escape="closeColourAsk()">
    <template x-if="colourAsk">
        <div>
            <p id="pos-colour-ask-msg" class="pos-colour-ask-msg" role="status" x-text="colourAsk.message"></p>
            <div class="pos-colour-ask-list">
                <template x-for="c in colourAsk.colours" :key="c.id">
                    <button type="button" class="pos-colour-ask-btn" @click="pickColour(c)" :disabled="colourEmpty(c)">
                        <i class="pos-colour-ask-sw" :style="colourSwatch(c)" aria-hidden="true"></i>
                        <span x-text="c.label"></span>
                        <small class="tabular-nums" x-text="c.available"></small>
                    </button>
                </template>
                <button type="button" class="pos-colour-ask-x" @click="closeColourAsk()">{{ __('sales::counter.colour_ask_close') }}</button>
            </div>
        </div>
    </template>
</div>
