{{--
    ⭐ পুরনো কেনা — নমুনা s4-এর বাঁ আর মাঝের কলাম, হুবহু (মালিকের ok করা গ্যাজেট কাউন্টারের নমুনা, ১১ ডিসেম্বর ২০২৬; CO ১৮ ডিসেম্বর ২০২৬)।
    ১ · কে বিক্রি করছেন (নাম, মোবাইল + OTP, NID, ছবি) · ২ · যন্ত্রটা কী (IMEI, মডেল, NEIR) · ৩ · অবস্থার যাচাই ও দাম (১২টা প্রশ্ন, গ্রেড, ফোনের ছবি)।
    ⓘ লেখার ঘর Alpine-এর `trade` আর `buy`-এ; জমা #pos-buyform দিয়ে — ছবির ঘর form="pos-buyform" দিয়ে সেই ফর্মের।
    ⛔ নিয়ম সার্ভারে ([[TradeInService::assertCanTakeIn()]], [[TradeInService::assertBuyBackEvidence()]]) — এখানে কেবল আগেভাগে দেখানো।
    ⭐ OTP — দোকান সেটিং-এ চালু করলে তবেই ঘরটা আসে; কোড যায় বিক্রেতার খাতার নম্বরে ([[SellerOtp]])।
--}}
@php($checkList = \App\Modules\Sales\Support\BuyBackChecks::QUESTIONS)
<div class="pos-buygrid">
    {{-- ── বাঁ কলাম: বিক্রেতা আর যন্ত্র ── --}}
    <div class="pos-buycol">
        <h3 class="pos-buyh"><x-ui.icon name="person" :size="20" /> {{ __('sales::counter.buy_who') }}</h3>
        <p class="pos-alert" role="status" x-show="tradeWalkin" x-cloak>
            {{ __('sales::counter.buy_need_seller') }}
            <button type="button" class="pos-trade-link" @click="focusCustomer()">{{ __('sales::counter.buy_pick_seller') }}</button>
        </p>
        <div class="pos-buyrow">
            <label class="pos-buyf"><span>{{ __('sales::counter.buy_name') }} <i class="pos-req">*</i></span>
                <output class="pos-buyin" :class="tradeWalkin ? '' : 'is-ok'" x-text="tradeWalkin ? '—' : custName"></output></label>
            <label class="pos-buyf"><span>{{ __('sales::counter.buy_mobile') }} <i class="pos-req">*</i></span>
                <span class="pos-buyin tabular-nums"><span x-text="custPhone || '—'"></span>
                    <template x-if="features.seller_otp && ! buyOtpOk">
                        <button type="button" class="pos-buyotp" @click.prevent="buyOtpSend()" :disabled="buyOtp.busy || tradeWalkin || ! custPhone" data-buy-otp-send
                                x-text="buyOtp.sent ? @js(__('sales::counter.buy_otp_again')) : @js(__('sales::counter.buy_otp'))"></button>
                    </template>
                    <template x-if="features.seller_otp && buyOtpOk"><b class="pos-buyotp is-ok">✓ {{ __('sales::counter.buy_otp_done') }}</b></template>
                </span></label>
        </div>
        <template x-if="features.seller_otp && ! tradeWalkin && (buyOtp.sent || buyOtp.msg !== '') && ! buyOtpOk">
            <div class="pos-buyrow" data-buy-otp>
                <label class="pos-buyf" x-show="buyOtp.sent"><span>{{ __('sales::counter.buy_otp_code') }} <i class="pos-req">*</i></span>
                    <span class="pos-buyin tabular-nums"><input type="text" x-model="buyOtp.code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" @keydown.enter.prevent="buyOtpCheck()">
                        <button type="button" class="pos-buyotp" @click.prevent="buyOtpCheck()" :disabled="buyOtp.busy">{{ __('sales::counter.bs_pts_verify') }}</button></span></label>
                <p class="pos-hint" role="status" x-show="buyOtp.msg !== ''" x-text="buyOtp.msg"></p>
            </div>
        </template>
        <div class="pos-buyrow">
            <label class="pos-buyf"><span>{{ __('sales::counter.buy_nid') }} <i class="pos-req">*</i></span>
                <input type="text" class="pos-buyin tabular-nums" x-model="trade.nid" :placeholder="buyKeptNid" @change="checkSeller()" inputmode="numeric" autocomplete="off" maxlength="30"></label>
            <label class="pos-buyf"><span>{{ __('sales::counter.buy_address') }}</span>
                <output class="pos-buyin" x-text="buySellerAddress"></output></label>
        </div>
        <div class="pos-buyrow">
            @foreach (['nid' => true, 'face' => false] as $slot => $must)
                <label class="pos-photo" :class="buy.photos.{{ $slot }} ? 'has' : ''">
                    <input type="file" name="photos[{{ $slot }}]" form="pos-buyform" accept="image/*" capture="{{ $slot === 'face' ? 'user' : 'environment' }}"
                           class="sr-only" @change="pickPhoto(@js($slot), $event)">
                    <x-ui.icon name="scan" :size="20" />
                    <span>{{ __('sales::counter.buy_photo_'.$slot) }}@if ($must) <i class="pos-req">*</i>@endif</span>
                    <b x-show="buy.photos.{{ $slot }}" x-cloak>✓</b>
                </label>
            @endforeach
        </div>

        {{-- ⭐ একই NID থেকে অল্প দিনে সীমার বেশি বার — কেবল সতর্কতা ([[SellerRepeats]]) --}}
        <p class="pos-alert" role="alert" x-show="sellerWarn !== ''" x-cloak x-text="sellerWarn" data-seller-warn></p>

        {{-- ⭐ আগের কেনায় রাখা NID আর ছবি — আবার চাইতে হয় না; অন্য NID লিখলে নতুন ছবি লাগে --}}
        <p class="pos-note is-g" role="status" x-show="buyNidKept" x-cloak data-buy-nid-kept>
            <x-ui.icon name="check-circle" :size="16" /> <span>{{ __('sales::counter.buy_nid_kept') }}</span>
        </p>

        {{-- ⓘ নমুনা s4: "এই মানুষ আগে ২ বার বিক্রি করেছেন (শেষ: …)" — এই কোম্পানির পুরনো কেনার খাতা থেকে --}}
        <p class="pos-note is-t" role="status" x-show="buySellerNote !== ''" x-cloak>
            <x-ui.icon name="person" :size="16" /> <span x-text="buySellerNote"></span>
        </p>

        <h3 class="pos-buyh"><x-ui.icon name="phone" :size="20" /> {{ __('sales::counter.buy_what') }}</h3>
        <div class="pos-buyrow">
            <label class="pos-buyf"><span>{{ __('sales::counter.buy_imei') }} <i class="pos-req">*</i></span>
                <span class="pos-buyin tabular-nums" :class="tradeImeiClass">
                    <input type="text" x-model="trade.imei" inputmode="numeric" autocomplete="off" maxlength="80"
                           @change="lookTrade()" @keydown.enter.prevent="lookTrade()">
                    <em x-text="tradeImeiTag"></em></span></label>
            <label class="pos-buyf"><span>{{ __('sales::counter.buy_model') }} <i class="pos-req">*</i></span>
                <output class="pos-buyin is-ok" x-show="tradeModelKnown" x-cloak x-text="tradeModelLabel"></output>
                <select class="pos-buyin" x-show="! tradeModelKnown" x-model="trade.product_id">
                    <option value="">{{ __('sales::counter.trade_model_pick') }}</option>
                    <template x-for="m in tradeModels" :key="m.id"><option :value="m.id" x-text="m.name"></option></template>
                </select></label>
        </div>
        <div class="pos-buyrow">
            <label class="pos-buyf"><span>{{ __('sales::counter.trade_imei2') }}</span>
                <input type="text" class="pos-buyin tabular-nums" x-model="trade.imei2" inputmode="numeric" autocomplete="off" maxlength="80"></label>
        </div>
        {{-- ⓘ নমুনা s4-এর NEIR/খাতার সবুজ ঘর — আমাদের খাতায় এই IMEI ([[CounterTradeLookupController]]) --}}
        <p class="pos-note" :class="tradeLookClass" role="status"><x-ui.icon name="check-circle" :size="16" /> <span x-text="tradeLookText"></span></p>
        {{-- ⓘ ক্রম ঠিক রাখুন — Alt+N তৃতীয় টিকে (NEIR) যায় ([[pos.js]] focusTradeCheck) --}}
        <div class="pos-trade-checks pos-note is-g" role="group" aria-label="{{ __('sales::counter.trade_checks') }}">
            <label><input type="checkbox" x-model="trade.declared"> {{ __('sales::counter.trade_declared') }}</label>
            <label><input type="checkbox" x-model="trade.data_wiped"> {{ __('sales::counter.trade_wiped') }}</label>
            <label><input type="checkbox" x-model="trade.neir_checked"> {{ __('sales::counter.trade_neir') }}</label>
        </div>
    </div>

    {{-- ── মাঝের কলাম: ১২টা যাচাই, গ্রেড, ফোনের ছবি ── --}}
    <div class="pos-buycol">
        <div class="pos-buyhrow">
            <h3 class="pos-buyh"><x-ui.icon name="check-circle" :size="20" /> {{ __('sales::counter.buy_check_title') }}</h3>
            <span class="pos-steps" aria-label="{{ __('sales::counter.buy_steps') }}">
                <span :class="buyStep('seller')">{{ __('sales::counter.buy_step_seller') }}</span>
                <span :class="buyStep('imei')">{{ __('sales::counter.buy_step_imei') }}</span>
                <span :class="buyStep('check')">{{ __('sales::counter.buy_step_check') }}</span>
                <span :class="buyStep('price')">{{ __('sales::counter.buy_step_price') }}</span>
                <span :class="buyStep('pay')">{{ __('sales::counter.buy_step_pay') }}</span>
            </span>
        </div>
        <p class="pos-hint tabular-nums" x-text="@js(__('sales::counter.buy_ok_count', ['n' => '__N__'])).replace('__N__', buyOkCount)"></p>
        <div class="pos-checks">
            @foreach ($checkList as $key => $answers)
                <div class="pos-ck" role="group" aria-label="{{ __('sales::trade_in.check.'.$key) }}">
                    <span>{{ __('sales::trade_in.check.'.$key) }}</span>
                    <span class="pos-ans">
                        @if ($answers === [])
                            <input type="number" min="0" max="100" step="1" inputmode="numeric" autocomplete="off" class="tabular-nums"
                                   x-model="buy.checks.{{ $key }}" :class="buyBatteryLow ? 'is-x' : ''" aria-label="{{ __('sales::counter.buy_battery_pct') }}"><small>%</small>
                        @else
                            @foreach ($answers as $n => $answer)
                                <button type="button" class="{{ $n === 0 ? 'is-y' : 'is-n' }}" @click="setCheck(@js($key), @js($answer))"
                                        :aria-pressed="buy.checks.{{ $key }} === @js($answer) ? 'true' : 'false'">{{ __('sales::trade_in.answer.'.$answer) }}</button>
                            @endforeach
                        @endif
                    </span>
                </div>
            @endforeach
        </div>

        <span class="pos-buylbl">{{ __('sales::counter.buy_grade') }} <i class="pos-req">*</i></span>
        <div class="pos-grade tabular-nums" role="group" aria-label="{{ __('sales::counter.trade_grade') }}">
            <template x-for="g in tradeGrades" :key="g.id">
                <button type="button" @click="chooseGrade(g.id)" :aria-pressed="isGrade(g.id)">
                    <span x-text="g.full"></span><b x-text="gradeGuideText(g.id)"></b>
                </button>
            </template>
        </div>

        <div class="pos-buyrow is-three">
            @foreach (['front', 'back', 'battery'] as $slot)
                <label class="pos-photo" :class="buy.photos.{{ $slot }} ? 'has' : ''">
                    <input type="file" name="photos[{{ $slot }}]" form="pos-buyform" accept="image/*" capture="environment"
                           class="sr-only" @change="pickPhoto(@js($slot), $event)">
                    <x-ui.icon name="scan" :size="20" />
                    <span>{{ __('sales::counter.buy_photo_'.$slot) }}</span>
                    <b x-show="buy.photos.{{ $slot }}" x-cloak>✓</b>
                </label>
            @endforeach
        </div>
        <p class="pos-hint">{{ __('sales::counter.buy_guide_hint') }}</p>
    </div>
</div>
