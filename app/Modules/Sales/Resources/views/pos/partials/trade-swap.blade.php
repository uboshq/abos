{{--
    ⭐ s3 · বদল — বাঁয়ের কলাম "১ · গ্রাহক যে পণ্য দিচ্ছেন" (নমুনা v2 s3 হুবহু; মালিক, ১৮ ডিসেম্বর ২০২৬:
       "স্যাম্পলের সাথে প্রত্যেকটা ডিজাইন একটা একটা করে সেম এক করে মিলাইবা")।
    ⓘ ক্রম: কোথাকার পণ্য → IMEI-১ + মডেল → খাতা/NEIR-এর সবুজ লাইন → অবস্থার যাচাই → গ্রেডের দর → হিসাব → আইডির নীল লাইন → NID + ছবি।
    ⓘ ঘরগুলো Alpine-এর `trade`/`tradeChecks`-এ; জমা বিলের ফর্মের লুকানো ঘরে (counter.blade), ছবি `form="pos-billform"` দিয়ে।
    ⛔ নিয়ম সার্ভারে ([[TradeInService::assertCanTakeIn()]], [[TradeInService::approverFor()]])।
--}}
<section class="pos-card pos-swap" aria-labelledby="pos-swap-h" x-show="mode === 'swap'" x-cloak>
    <div class="pos-swap-h">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v14M6 12l6 6 6-6"/></svg>
        <h2 id="pos-swap-h">{{ __('sales::counter.swap_title') }}</h2>
    </div>

    <p class="pos-note is-a" role="status" x-show="tradeWalkin" x-cloak>
        <span>{{ __('sales::counter.trade_need_customer') }}
            <button type="button" class="pos-trade-link" @click="focusCustomer()">{{ __('sales::counter.trade_pick_customer') }}</button></span>
    </p>

    <div class="pos-lseg" role="group" aria-label="{{ __('sales::counter.swap_from') }}">
        <button type="button" @click="setTradeFrom('ours')" :aria-pressed="tradeFromIs('ours')">{{ __('sales::counter.swap_from_ours') }}</button>
        <button type="button" @click="setTradeFrom('out')" :aria-pressed="tradeFromIs('out')">{{ __('sales::counter.swap_from_out') }}</button>
    </div>

    <div class="pos-row2">
        <div class="pos-f3">
            <label for="pos-swap-imei">{{ __('sales::counter.swap_imei') }} <span class="pos-req">*</span></label>
            <div class="pos-in" :class="tradeImeiClass">
                <input id="pos-swap-imei" type="text" x-ref="tradeImei" x-model="trade.imei" inputmode="numeric" autocomplete="off" maxlength="80"
                       @change="lookTrade()" @keydown.enter.prevent="lookTrade()" class="tabular-nums">
                <em x-text="tradeImeiTag"></em>
            </div>
        </div>
        <div class="pos-f3">
            <label for="pos-swap-model">{{ __('sales::counter.swap_model') }} <span class="pos-req">*</span></label>
            <div class="pos-in is-ok" x-show="tradeModelKnown" x-cloak><span x-text="tradeModelLabel"></span></div>
            <select id="pos-swap-model" class="pos-in" x-show="! tradeModelKnown" x-model="trade.product_id">
                <option value="">{{ __('sales::counter.trade_model_pick') }}</option>
                <template x-for="m in tradeModels" :key="m.id"><option :value="m.id" x-text="m.name"></option></template>
            </select>
        </div>
    </div>

    {{-- খাতার খোঁজ + NEIR · তথ্য মোছা · ঘোষণা — চাপলে ✓ (সার্ভার তিনটাই চায়) --}}
    <div class="pos-note pos-swapcheck" :class="tradeLookClass">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/></svg>
        <div>
            <span x-text="tradeLookText"></span>
            <span class="pos-flags">
                <button type="button" @click="toggleTradeFlag('neir_checked')" :aria-pressed="tradeFlagPressed('neir_checked')">{{ __('sales::counter.swap_flag_neir') }}</button>
                <button type="button" @click="toggleTradeFlag('data_wiped')" :aria-pressed="tradeFlagPressed('data_wiped')">{{ __('sales::counter.swap_flag_wiped') }}</button>
                <button type="button" @click="toggleTradeFlag('declared')" :aria-pressed="tradeFlagPressed('declared')">{{ __('sales::counter.swap_flag_declared') }}</button>
            </span>
        </div>
    </div>

    <div class="pos-f3">
        <span class="pos-flabel" x-text="tradeChecksText"></span>
        <div class="pos-checks">
            {{-- ⓘ নমুনার ক্রম: পর্দা · বডি / ব্যাটারি · ক্যামেরা / চার্জিং · বাক্স --}}
            @foreach (['screen', 'body', 'battery', 'camera', 'charging', 'box'] as $ck)
                @if ($ck === 'battery')
                    <label class="pos-ck">{{ __('sales::counter.swap_ck_battery') }}
                        <span class="pos-ans"><input type="number" min="0" max="100" step="1" inputmode="numeric" x-model="tradeChecks.battery" class="tabular-nums" aria-label="{{ __('sales::counter.swap_ck_battery') }}"><i>%</i></span>
                    </label>
                @elseif ($ck === 'box')
                    <div class="pos-ck">{{ __('sales::counter.swap_ck_box') }}
                        <span class="pos-ans">
                            <button type="button" class="is-y" @click="swapCheck('box', 'full')" :aria-pressed="swapCheckPressed('box', 'full')">{{ __('sales::counter.swap_box_full') }}</button>
                            <button type="button" class="is-n" @click="swapCheck('box', 'box')" :aria-pressed="swapCheckPressed('box', 'box')">{{ __('sales::counter.swap_box_box') }}</button>
                            <button type="button" class="is-n" @click="swapCheck('box', 'none')" :aria-pressed="swapCheckPressed('box', 'none')">{{ __('sales::counter.swap_box_none') }}</button>
                        </span>
                    </div>
                @else
                    <div class="pos-ck">{{ __('sales::counter.swap_ck_'.$ck) }}
                        <span class="pos-ans">
                            <button type="button" class="is-y" @click="swapCheck('{{ $ck }}', 'ok')" :aria-pressed="swapCheckPressed('{{ $ck }}', 'ok')">{{ __('sales::counter.swap_ans_ok') }}</button>
                            <button type="button" class="is-n" @click="swapCheck('{{ $ck }}', 'issue')" :aria-pressed="swapCheckPressed('{{ $ck }}', 'issue')">{{ __('sales::counter.swap_ans_issue') }}</button>
                        </span>
                    </div>
                @endif
            @endforeach
        </div>
    </div>

    {{-- গ্রেডের দর — দামের তালিকা থেকে (মডেল × গ্রেড); চাপলে দাম বসে --}}
    <div class="pos-grade tabular-nums" role="group" aria-label="{{ __('sales::counter.trade_grade') }}">
        <template x-for="g in tradeGrades" :key="g.id">
            <button type="button" :class="tradeGradeOn(g)" @click="pickGrade(g)"><span x-text="g.name"></span><b x-text="tradeGradeText(g)"></b></button>
        </template>
    </div>

    <div class="pos-calc tabular-nums" x-effect="refreshBuyQuote()" data-pos-swap-calc>
        <span x-text="tradeGuideLine"></span><b x-text="tradeGuideText"></b>
        {{-- ⭐ যাচাইয়ের বাদ — সার্ভারের কষা দর (TradeInDeductions, পুরনো কেনার একই ছক); ছকে নিয়ম না থাকলে কিছু নেই --}}
        <template x-for="(d, i) in buyQuote.lines" :key="'sd' + i">
            <span class="pos-calc-pair"><span x-text="d.label"></span><b class="is-neg" x-text="'−৳' + money(d.amount)"></b></span>
        </template>
        <span x-show="tradeAdjust !== 0" x-cloak :class="tradeAdjustClass">{{ __('sales::counter.swap_adjust') }}</span><b x-show="tradeAdjust !== 0" x-cloak :class="tradeAdjustClass" x-text="tradeAdjustText"></b>
        <label for="pos-swap-price" class="is-t">{{ __('sales::counter.swap_shop_pays') }}</label>
        <b class="is-t"><span>৳</span><input id="pos-swap-price" type="number" min="0" step="0.01" inputmode="decimal" autocomplete="off" x-model="trade.price" class="tabular-nums"></b>
    </div>

    {{-- গাইডের বেশি / গাইড নেই — আরেকজনের PIN (সার্ভারের একই নিয়ম) --}}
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

    <div class="pos-note is-b">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        <span>{!! __('sales::counter.swap_id_note') !!}</span>
    </div>

    <div class="pos-row2">
        <div class="pos-f3">
            <label for="pos-swap-nid">{{ __('sales::counter.swap_nid') }} <span class="pos-req">*</span></label>
            <div class="pos-in" :class="tradePhotoN > 0 && trade.nid !== '' ? 'is-ok' : ''">
                <input id="pos-swap-nid" type="text" x-model="trade.nid" inputmode="numeric" autocomplete="off" maxlength="30" class="tabular-nums">
                <em x-show="tradePhotoN > 0" x-cloak>{{ __('sales::counter.swap_photo_ok') }}</em>
            </div>
        </div>
        <div class="pos-f3">
            <span class="pos-flabel">{{ __('sales::counter.swap_photo') }}</span>
            <label class="pos-photo" :class="tradePhotoClass">
                <input type="file" name="trade_photos[]" form="pos-billform" accept="image/*" capture="environment" multiple x-ref="tradePhotos" @change="photosPicked($event)" class="sr-only">
                <span x-text="tradePhotoText"></span>
            </label>
        </div>
    </div>
</section>
