{{-- ⭐ অনেক পণ্য — সরাসরি ক্রয়, পুরো পর্দার শীট। মালিকের ok, ৩০ নভেম্বর ২০২৬ (নমুনা "ক্রয়-অনেক-পণ্য-শীট-নমুনা-৩০-নভেম্বর")।
     কেবল ABOS-এর রূপে। চালান হাতে উপর থেকে নিচে কেবল পরিমাণ — দর এই সরবরাহকারীর শেষ দর, বিক্রয়দর চলতি দাম, লট-মেয়াদ ঐচ্ছিক।
     ⓘ যুক্তি [[direct-purchase.js]]-এর `openMany()`…`applyMany()`; প্রতিটা সারি হাতে যোগ করার একই পথে কার্টে ওঠে ([[addToCart()]])।
     ⛔ শীটের কোনো ঘরে `name` নেই — কিছুই পাঠানো হয় না; আর Enter কিছু পাঠায় না (`.prevent`)।
     ⛔ `x-teleport="body"` — পাতার ভিতরের স্তরে থাকলে উপরের বার, বাঁয়ের মেনু আর নিচের পাড় শীটের উপরে বসত, আর "কার্টে দিন" চাপা যেত না
     (ব্রাউজার-গেট, ১ ডিসেম্বর ২০২৬)। ⓘ টেলিপোর্টেও Alpine-এর প্রেক্ষাপট একই কাউন্টার; CSS তাই `[data-many-sheet]` ধরে, ফর্ম ধরে নয়। --}}
<template x-teleport="body">
<div x-show="manyOpen" x-cloak class="pm-sheet" role="dialog" aria-modal="true" aria-labelledby="pm-title"
     @keydown.escape.window="closeMany()" @keydown.enter.prevent data-many-sheet>

    <div class="pm-head">
        <h2 id="pm-title"><x-ui.licon name="list-plus" :size="20" /> {{ __('purchase::field.many_title') }}</h2>
        <div class="pm-sup">
            <small>{{ __('purchase::field.supplier') }}</small>
            <span x-text="(supplier && supplier.name) || ''"></span>
        </div>
        <div class="pm-stats">
            <div><small>{{ __('purchase::field.many_items') }}</small><b class="num" x-text="manyTotals.items"></b></div>
            <div><small>{{ __('purchase::field.many_qty') }}</small><b class="num" x-text="manyCount(manyTotals.qty)"></b></div>
            <div><small>{{ __('purchase::field.many_free') }}</small><b class="num" x-text="manyCount(manyTotals.free)"></b></div>
            <div class="pm-big"><small>{{ __('purchase::field.many_amount') }}</small><b class="num" x-text="'৳' + money(manyTotals.amount)"></b></div>
        </div>
    </div>

    <div class="pm-bar">
        <input type="search" x-model="manySearch" placeholder="{{ __('purchase::field.many_search') }}"
               aria-label="{{ __('purchase::field.many_search') }}" class="pm-search">
        <div class="pm-seg" role="group" aria-label="{{ __('purchase::field.many_show') }}">
            <button type="button" @click="manyFilter = 'supplier'" :aria-pressed="manyFilter === 'supplier'">{{ __('purchase::field.many_show_supplier') }}</button>
            <button type="button" @click="manyFilter = 'all'" :aria-pressed="manyFilter === 'all'">{{ __('purchase::field.many_show_all') }}</button>
            <button type="button" @click="manyFilter = 'typed'" :aria-pressed="manyFilter === 'typed'">{{ __('purchase::field.many_show_typed') }}</button>
        </div>
        <span class="pm-count num" x-text="manyList.length + '/' + catalogue.length"></span>
    </div>

    <div class="pm-grid">
        <table class="ui-grid is-sheet">
            <thead>
                <tr>
                    <th class="pm-l" scope="col">{{ __('purchase::field.many_product') }}</th>
                    <th scope="col">{{ __('purchase::field.many_stock') }}</th>
                    <th scope="col">{{ __('purchase::field.many_qty') }}</th>
                    <th scope="col">{{ __('purchase::field.many_free') }}</th>
                    <th scope="col">{{ __('purchase::field.many_rate') }}<small>{{ __('purchase::field.many_rate_from') }}</small></th>
                    <th scope="col">{{ __('purchase::field.many_sale') }}</th>
                    <th scope="col" class="pm-opt">{{ __('purchase::field.many_lot') }}<small>{{ __('purchase::field.many_optional') }}</small></th>
                    <th scope="col" class="pm-opt">{{ __('purchase::field.many_expiry') }}<small>{{ __('purchase::field.many_optional') }}</small></th>
                    <th scope="col">{{ __('purchase::field.many_discount') }}</th>
                    <th scope="col">{{ __('purchase::field.many_line_amount') }}</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="p in manyList" :key="p.id">
                    <tr :class="manyTyped(p.id) ? 'is-typed' : ''">
                        <td class="pm-l">
                            <span class="pm-code" x-text="p.code"></span>
                            <span :id="'pm-' + p.id" x-text="p.name"></span>
                            <span class="pm-unit" x-text="p.unit ? ' · ' + p.unit : ''"></span>
                        </td>
                        <td class="num pm-stock" x-text="manyStockText(p)"></td>
                        <td><input type="number" step="0.01" min="0" inputmode="decimal" class="pm-in num"
                                   x-model="manyBox(p.id).qty" aria-label="{{ __('purchase::field.many_qty') }}"></td>
                        <td><input type="number" step="0.01" min="0" inputmode="decimal" class="pm-in num"
                                   x-model="manyBox(p.id).free_qty" aria-label="{{ __('purchase::field.many_free') }}"></td>
                        <td>
                            <input type="number" step="0.01" min="0" inputmode="decimal" class="pm-in pm-w num"
                                   :class="manyRateMoved(p.id) !== 0 ? 'is-changed' : ''"
                                   x-model="manyBox(p.id).rate" aria-label="{{ __('purchase::field.many_rate') }}">
                            <span class="pm-hint" x-show="manyLastRate(p.id) > 0" :class="manyHintClass(p.id)" x-text="manyHint(p.id)"></span>
                        </td>
                        <td><input type="number" step="0.01" min="0" inputmode="decimal" class="pm-in pm-w num"
                                   x-model="manyBox(p.id).sales_price" aria-label="{{ __('purchase::field.many_sale') }}"></td>
                        <td>
                            <input type="text" maxlength="60" autocomplete="off" class="pm-in pm-lot" x-show="p.track_batch"
                                   x-model="manyBox(p.id).batch_no" placeholder="—" aria-label="{{ __('purchase::field.many_lot') }}">
                            <span class="pm-none" x-show="! p.track_batch">—</span>
                        </td>
                        <td>
                            {{-- ⓘ ERP-র নিজের তারিখের ঘর (দিন-মাস-বছর), ব্রাউজারেরটা নয় ([[DatesAndNegativesReadTheSameEverywhereTest]]);
                                 নাম খালি — ফর্মের ভিতরে, তাই কিছু পাঠানো হয় না; মানটা সারিতে ফেরে (`bind-model`) --}}
                            <div class="pm-date" x-show="p.track_batch">
                                <x-ui.date dense name="many_expiry_date" bind-name="''" bind-iso="manyBox(p.id).expiry_date"
                                           bind-model="manyBox(p.id).expiry_date" />
                            </div>
                            <span class="pm-none" x-show="! p.track_batch">—</span>
                        </td>
                        <td><input type="number" step="0.01" min="0" inputmode="decimal" class="pm-in num"
                                   x-model="manyBox(p.id).discount" placeholder="0" aria-label="{{ __('purchase::field.many_discount') }}"></td>
                        <td class="num pm-amt" x-text="manyLineText(p.id)"></td>
                    </tr>
                </template>
                <tr x-show="manyList.length === 0">
                    <td colspan="10" class="pm-empty">{{ __('core.empty.no_results') }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="pm-foot">
        <p class="pm-error" role="alert" x-show="manyError !== ''" x-text="manyError"></p>
        <span class="pm-msg" x-show="manyError === ''">{{ __('purchase::message.many_nothing_until_apply') }}</span>
        <div class="pm-actions">
            <button type="button" class="pm-cancel" @click="closeMany()">{{ __('core.action.cancel') }}</button>
            <button type="button" class="pm-apply" @click="applyMany()" :disabled="manyTotals.items === 0">
                <x-ui.licon name="shopping-cart" :size="18" />
                <span>{{ __('purchase::action.many_apply') }}</span>
                <span class="num" x-text="manyApplyText"></span>
            </button>
        </div>
    </div>
</div>
</template>
