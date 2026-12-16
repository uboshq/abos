{{--
    ⭐ পুরনো ফোনের ঘর — বদল (পপআপে) আর পুরনো কেনা (বাঁয়ের বড় ঘরে) দুই জায়গাতেই একই ঘর (নমুনা s3/s4; মালিক, ১৭ ডিসেম্বর ২০২৬)।
    ⓘ এখানে কোনো name নেই — ঘরগুলো Alpine-এর `trade`-এ; জমা হয় লুকানো ঘর দিয়ে (বদলে বিলের ফর্ম, পুরনো কেনায় #pos-buyform)।
    ⛔ নিয়ম সার্ভারে ([[TradeInService::assertCanTakeIn()]]): নামের ক্রেতা, NID, ঘোষণা, তথ্য মোছা, NEIR, গাইড/সীমার বেশি হলে আরেকজনের PIN।
--}}
<div class="pos-trade">
    <p class="pos-alert" role="status" x-show="tradeWalkin" x-cloak>
        {{ __('sales::counter.trade_need_customer') }}
        <button type="button" class="pos-trade-link" @click="focusCustomer()">{{ __('sales::counter.trade_pick_customer') }}</button>
    </p>
    <div class="pos-trade-grid">
        <label class="is-wide"><span>{{ __('sales::counter.trade_model') }} *</span>
            <select x-model="trade.product_id">
                <option value="">{{ __('sales::counter.trade_model_pick') }}</option>
                <template x-for="m in tradeModels" :key="m.id"><option :value="m.id" x-text="m.name"></option></template>
            </select>
        </label>
        <label><span>{{ __('sales::counter.trade_imei') }} *</span><input type="text" x-model="trade.imei" inputmode="numeric" autocomplete="off" maxlength="80"></label>
        <label><span>{{ __('sales::counter.trade_imei2') }}</span><input type="text" x-model="trade.imei2" inputmode="numeric" autocomplete="off" maxlength="80"></label>
        <label><span>{{ __('sales::counter.trade_grade') }} *</span>
            <select x-model="trade.grade_id">
                <option value="">{{ __('sales::counter.trade_grade_pick') }}</option>
                <template x-for="g in tradeGrades" :key="g.id"><option :value="g.id" x-text="g.name"></option></template>
            </select>
        </label>
        <label><span>{{ __('sales::counter.trade_guide') }}</span><output class="tabular-nums" x-text="tradeGuideText"></output></label>
        <label><span>{{ __('sales::counter.trade_price') }} *</span><input type="number" min="0" step="0.01" x-model="trade.price" inputmode="decimal" autocomplete="off" class="tabular-nums"></label>
        <label><span>{{ __('sales::counter.trade_nid') }} *</span><input type="text" x-model="trade.nid" inputmode="numeric" autocomplete="off" maxlength="30"></label>
        <label class="is-wide"><span>{{ __('sales::counter.trade_accessories') }}</span><input type="text" x-model="trade.accessories" autocomplete="off" maxlength="300" placeholder="{{ __('sales::counter.trade_accessories_hint') }}"></label>
    </div>
    <div class="pos-trade-checks" role="group" aria-label="{{ __('sales::counter.trade_checks') }}">
        <label><input type="checkbox" x-model="trade.declared"> {{ __('sales::counter.trade_declared') }}</label>
        <label><input type="checkbox" x-model="trade.data_wiped"> {{ __('sales::counter.trade_wiped') }}</label>
        <label><input type="checkbox" x-model="trade.neir_checked"> {{ __('sales::counter.trade_neir') }}</label>
    </div>
    <div class="pos-trade-pin" x-show="tradeNeedsPin" x-cloak>
        <p>{{ __('sales::counter.trade_pin_note') }}</p>
        <label><span>{{ __('sales::counter.trade_approver') }} *</span>
            <select x-model="trade.approver_id">
                <option value="">{{ __('sales::counter.trade_approver_pick') }}</option>
                @foreach ($witnesses as $w)
                    <option value="{{ $w->id }}">{{ $w->name }}</option>
                @endforeach
            </select>
        </label>
        <label><span>{{ __('sales::counter.trade_pin') }} *</span><input type="password" x-model="trade.approver_pin" inputmode="numeric" autocomplete="new-password" maxlength="12"></label>
    </div>
</div>
