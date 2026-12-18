{{-- ⓘ কাউন্টারের ছোট পর্দাগুলো — ওজন (Alt+W), টুকরোর পর্দা, সারি বাতিলের কারণ (Del), চাবির তালিকা (F1); counter.blade.php থেকে আলাদা,
     কারণ পাতাটা ১০০০ লাইন ছাড়িয়েছিল (NoScreenGrowsPastAThousandLinesTest)। partial মূল পাতার সব চলক পায়, আচরণ একই। --}}
{{-- Alt+W · শেষ সারির ওজন — মেশিন থেকে, নাহলে হাতে --}}
<div x-show="weighing" x-effect="panel($el, weighing)" x-cloak class="pos-modal" @click.self="weighing = false">
    <div class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-weigh-h">
        <h2 id="pos-weigh-h">{{ __('sales::counter.weigh_title') }}</h2>
        <p class="pos-hint" x-text="lines.length ? lines[lines.length - 1].name : ''"></p>
        <label class="pos-field-row">{{ __('sales::counter.weigh_kg') }}
            <input type="text" inputmode="decimal" autocomplete="off" spellcheck="false" x-ref="weighInput"
                   x-model="weighInput" @keydown.enter.prevent="applyWeight()" class="tabular-nums">
        </label>
        <p class="pos-alert" role="alert" x-show="weighMsg !== ''" x-text="weighMsg"></p>
        <button type="button" class="pos-kb is-pay" @click="applyWeight()">{{ __('sales::counter.weigh_apply') }}<kbd>Enter</kbd></button>
        <button type="button" class="pos-kb" @click="weighing = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
    </div>
</div>

@include('sales::pos.partials.piece-dialogs')

{{-- Del / ✕ · সারি বাতিলের কারণ --}}
<div x-show="voiding !== null" x-effect="panel($el, voiding !== null)" x-cloak class="pos-modal" @click.self="voiding = null">
    <div class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-void-h">
        <h2 id="pos-void-h">{{ __('sales::counter.void_title') }}</h2>
        <p class="pos-hint">{{ __('sales::counter.void_hint') }}</p>
        <div class="pos-void-reasons">
            @foreach (\App\Modules\Sales\Http\Controllers\PosController::VOID_REASONS as $n => $reason)
                <button type="button" class="pos-kb" @click="voidWith(@js($reason))">{{ __('sales::counter.void_'.$reason) }}<kbd>{{ $n + 1 }}</kbd></button>
            @endforeach
        </div>
        <button type="button" class="pos-kb" @click="voiding = null">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
    </div>
</div>

{{-- F1 · চাবির তালিকা --}}
<div x-show="helping" x-effect="panel($el, helping)" x-cloak class="pos-modal" @click.self="helping = false">
    <div class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-help-h">
        <h2 id="pos-help-h">{{ __('sales::counter.keys') }}</h2>
        <dl class="pos-keylist">
            @foreach (['F1' => 'k_help', 'F2' => 'k_search', 'F3' => 'k_customer', 'F4' => 'k_discount', 'F5' => 'k_hold', 'F6' => 'k_held',
                       'F8' => 'k_return', 'F9' => 'k_pay', 'F10' => 'k_print', 'F11' => 'k_stock', 'F12' => 'k_last', 'Ctrl+P' => 'k_price', 'Alt+T' => 'k_pickup', 'Alt+B' => 'k_deposit', 'Ctrl+X' => 'k_x', 'Del' => 'k_void', 'F7' => 'k_coupon', 'Ctrl+D' => 'k_drawer', 'Alt+W' => 'k_scale', 'Ctrl+H' => 'k_close', 'Alt+I' => 'k_pieces', 'Alt+H' => 'k_history', 'Alt+R' => 'k_claim', 'Alt+E' => 'k_emi', 'Esc' => 'k_cancel'] as $key => $label)
                <div><dt><kbd>{{ $key }}</kbd></dt><dd>{{ __('sales::counter.'.$label) }}</dd></div>
            @endforeach
        </dl>
        <button type="button" class="pos-kb" @click="helping = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
    </div>
</div>

