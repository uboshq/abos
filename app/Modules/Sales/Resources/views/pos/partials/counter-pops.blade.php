{{--
    ⭐ কাউন্টারের দুই পপআপ (মালিকের ok করা পরিকল্পনা, ১৮ ডিসেম্বর ২০২৬):
      ১) ডাক্তার — গ্রাহকের পপআপের মতো খোঁজা, বাছা, নতুন যোগ ([[DoctorController::quick()]])।
      ২) টাকার উপায় — প্রতিটা বোতামের নিজের ঘর: নগদ · কার্ড · MFS · ব্যাংক · বাকি · EMI · গিফট কার্ড।
    ⓘ বিলের ফর্মের ভেতরে — গিফট কার্ড আর ভাগের ঘরগুলো একই ফর্মে জমা হয়।
--}}
<div x-show="docOpen" x-effect="panel($el, docOpen)" x-cloak class="pos-modal" @click.self="docOpen = false" data-pos-doctor-modal>
    <div class="pos-dialog pos-tpop" role="dialog" aria-modal="true" aria-labelledby="pos-doc-h">
        <h2 id="pos-doc-h">{{ __('sales::counter.doc_title') }}</h2>
        <label class="pos-tpf"><span>{{ __('sales::counter.doc_search') }}</span>
            <input type="search" x-model="docTerm" autocomplete="off" spellcheck="false" @keydown.enter.prevent="docEnter()"
                   placeholder="{{ __('sales::counter.doc_search_ph') }}" data-pos-doctor-search>
        </label>
        <ul class="pos-doclist" x-show="! docNew.open" role="listbox" aria-label="{{ __('sales::counter.doc_title') }}">
            <template x-for="d in docFound" :key="d.id">
                <li><button type="button" role="option" aria-selected="false" @click="pickDoctor(d)"><b x-text="docLabel(d)"></b><small x-text="docSub(d)"></small></button></li>
            </template>
            <li x-show="docNoneFound" class="pos-docnone">{{ __('sales::counter.doc_none') }}</li>
        </ul>
        <div class="pos-tpacts" x-show="! docNew.open">
            <button type="button" class="pos-btn" x-show="docTyped" @click="useDoctorTyped()">{{ __('sales::counter.doc_use_typed') }}</button>
            <button type="button" class="pos-btn" @click="startDoctorNew()" data-pos-doctor-new>＋ {{ __('sales::counter.doc_new') }}</button>
            <button type="button" class="pos-btn" x-show="rxDoctor !== ''" @click="clearDoctorClose()">{{ __('sales::counter.doc_clear') }}</button>
        </div>
        <div class="pos-tpgrid" x-show="docNew.open" x-cloak data-pos-doctor-form>
            <label class="pos-tpf"><span>{{ __('sales::counter.doc_name') }} *</span><input type="text" x-model="docNew.name" maxlength="160" autocomplete="off"></label>
            <label class="pos-tpf"><span>{{ __('sales::counter.doc_designation') }}</span><input type="text" x-model="docNew.designation" maxlength="160" autocomplete="off" placeholder="{{ __('sales::counter.doc_designation_ph') }}"></label>
            <label class="pos-tpf"><span>{{ __('sales::counter.doc_specialty') }}</span><input type="text" x-model="docNew.specialty" maxlength="120" autocomplete="off"></label>
            <label class="pos-tpf"><span>BMDC</span><input type="text" x-model="docNew.bmdc" maxlength="30" autocomplete="off"></label>
            <label class="pos-tpf"><span>{{ __('sales::counter.doc_chamber') }}</span><input type="text" x-model="docNew.chamber" maxlength="200" autocomplete="off"></label>
            <label class="pos-tpf"><span>{{ __('sales::counter.doc_phone') }}</span><input type="tel" x-model="docNew.phone" maxlength="20" inputmode="tel" autocomplete="off"></label>
            <p class="pos-alert" role="alert" x-show="docNew.error !== ''" x-text="docNew.error"></p>
            <div class="pos-tpacts">
                <button type="button" class="pos-kb is-pay" @click="saveDoctor()" :disabled="docNew.busy">{{ __('sales::counter.doc_save') }}</button>
                <button type="button" class="pos-kb" @click="docNew.open = false">{{ __('sales::counter.doc_back') }}</button>
            </div>
        </div>
        <button type="button" class="pos-kb" @click="docOpen = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
    </div>
</div>

<input type="hidden" name="extra[credit_due_on]" :value="creditDue" :disabled="tender !== 'credit' || creditDue === ''">

<div x-show="tp.open" x-effect="panel($el, tp.open)" x-cloak class="pos-modal" @click.self="tpClose()" data-pos-tender-modal>
    <div class="pos-dialog pos-tpop tabular-nums" role="dialog" aria-modal="true" aria-labelledby="pos-tp-h" @keydown.enter.prevent="tpApply()">
        <h2 id="pos-tp-h" x-text="tpTitle"></h2>
        <p class="pos-tpdue"><span>{{ __('sales::counter.tp_bill') }}</span><b x-text="'৳' + money(total)"></b></p>

        {{-- নগদ — কত দিলেন, ৫০০/১০০০/ঠিক, ফেরত --}}
        <template x-if="tpIs('cash')">
            <div class="pos-tpgrid">
                <label class="pos-tpf is-big"><span>{{ __('sales::counter.paid') }}</span>
                    <input type="number" step="0.01" min="0" inputmode="decimal" x-model="tp.amount" autocomplete="off"></label>
                <div class="pos-tpquick" role="group" aria-label="{{ __('sales::counter.tp_quick') }}">
                    <template x-for="n in tpQuickNotes" :key="n"><button type="button" @click="tpQuick(n)" x-text="'+৳' + n"></button></template>
                    <button type="button" @click="tpQuick(0)">{{ __('sales::counter.tp_exact') }}</button>
                </div>
                <p class="pos-tpchg"><span>{{ __('sales::counter.change') }}</span><b x-text="'৳' + money(tpChange)"></b></p>
            </div>
        </template>

        {{-- কার্ড · MFS · ব্যাংক — কোনটা, অঙ্ক, আর নিজের ঘর; অঙ্ক কম হলে বাকিটা নগদে --}}
        <template x-if="tpIs('card') || tpIs('mfs') || tpIs('bank')">
            <div class="pos-tpgrid">
                <div class="pos-prov" role="group" aria-label="{{ __('sales::counter.tender_which') }}" x-show="providers.length > 0">
                    <template x-for="m in providers" :key="m.id">
                        <button type="button" @click="useTender(m.id)" :aria-pressed="isTender(m.id) ? 'true' : 'false'" x-text="m.label"></button>
                    </template>
                </div>
                <label class="pos-tpf is-big"><span>{{ __('sales::counter.tp_amount') }}</span>
                    <input type="number" step="0.01" min="0" inputmode="decimal" x-model="tp.amount" autocomplete="off"></label>
                <template x-if="tpIs('card')">
                    <div class="pos-tprow">
                        <label class="pos-tpf"><span>{{ __('sales::counter.tp_last4') }}</span><input type="text" x-model="tp.last4" maxlength="4" inputmode="numeric" autocomplete="off"></label>
                        <label class="pos-tpf"><span>{{ __('sales::counter.tp_approval') }}</span><input type="text" x-model="tp.code" maxlength="20" autocomplete="off" spellcheck="false"></label>
                    </div>
                </template>
                <template x-if="tpIs('mfs')">
                    <div class="pos-tprow">
                        <label class="pos-tpf"><span>{{ __('sales::counter.tp_sender') }}</span><input type="tel" x-model="tp.sender" maxlength="15" inputmode="tel" autocomplete="off"></label>
                        <label class="pos-tpf"><span>{{ __('sales::counter.tp_txn') }}</span><input type="text" x-model="tp.txn" maxlength="40" autocomplete="off" spellcheck="false"></label>
                    </div>
                </template>
                <template x-if="tpIs('bank')">
                    <label class="pos-tpf"><span>{{ __('sales::counter.tp_ref') }}</span><input type="text" x-model="tp.ref" maxlength="60" autocomplete="off" spellcheck="false"></label>
                </template>
                <p class="pos-tpchg" x-show="tpRest > 0"><span>{{ __('sales::counter.tp_rest_cash') }}</span><b x-text="'৳' + money(tpRest)"></b></p>
                {{-- ⭐ বাকিটা নগদে — ক্রেতা নগদে কত দিলেন; বেশি দিলে ফেরত (খালি = ঠিক টাকা; মালিক, ২০ ডিসেম্বর ২০২৬) --}}
                <label class="pos-tpf" x-show="tpRest > 0" data-pos-tp-cash><span>{{ __('sales::counter.tp_cash_handed') }}</span>
                    <input type="number" step="0.01" min="0" inputmode="decimal" x-model="tp.cash" :placeholder="money(tpRest)" autocomplete="off"></label>
                <p class="pos-tpchg is-change" x-show="tpCashChange > 0" x-cloak><span>{{ __('sales::counter.change') }}</span><b x-text="'৳' + money(tpCashChange)"></b></p>
                <p class="pos-hint">{{ __('sales::counter.tp_split_hint') }}</p>
            </div>
        </template>

        {{-- বাকি — সীমা, এখন নগদে কত, কত বাকি থাকবে, শোধের তারিখ --}}
        <template x-if="tpIs('credit')">
            <div class="pos-tpgrid">
                <p class="pos-alert" role="alert" x-show="tpCreditWalkin">{{ __('sales::counter.tp_credit_walkin') }}</p>
                <p class="pos-tpchg"><span>{{ __('sales::counter.tp_limit') }}</span><b x-text="'৳' + money(tpCreditRoom)"></b></p>
                <label class="pos-tpf"><span>{{ __('sales::counter.tp_now_cash') }}</span>
                    <input type="number" step="0.01" min="0" inputmode="decimal" x-model="tp.amount" autocomplete="off"></label>
                <p class="pos-tpchg is-due"><span>{{ __('sales::counter.tp_stays_due') }}</span><b x-text="'৳' + money(tpRest)"></b></p>
                <p class="pos-alert" role="alert" x-show="tpCreditOver">{{ __('sales::counter.tp_over_limit') }}</p>
                <label class="pos-tpf"><span>{{ __('sales::counter.tp_due_on') }}</span><x-ui.date name="" id="pos-credit-due" bind-iso="creditDue" bind-model="creditDue" :min="now()->toDateString()" dense /></label>
            </div>
        </template>

        {{-- ⭐ EMI — ব্যাংক × মেয়াদ, কার্ডের শেষ ৪ অঙ্ক আর অনুমোদন নম্বর, কিস্তির হিসাব (মালিক, ১৯ ডিসেম্বর ২০২৬).
             ⓘ বিলের অঙ্ক প্ল্যানের ন্যূনতমের নিচে — প্ল্যানটা নিভে থাকে, পাশে ন্যূনতম। প্ল্যান না থাকলে কোথায় যোগ করতে হয়, লিংকসহ। --}}
        <template x-if="tpIs('emi')">
            <div class="pos-tpgrid" data-pos-emi-pop>
                <template x-if="! hasEmi">
                    <p class="pos-alert" role="status" data-pos-emi-none>{{ __('sales::counter.emi_none') }}
                        @if (\Illuminate\Support\Facades\Route::has('pos.emi_plans'))
                            <a href="{{ route('pos.emi_plans') }}" target="_blank" rel="noopener">{{ __('sales::counter.emi_add_plan') }}</a>
                        @endif
                    </p>
                </template>
                <div class="pos-prov" role="group" aria-label="{{ __('sales::counter.emi_which') }}" x-show="hasEmi" data-pos-emi-plans>
                    <template x-for="pl in emiPlans" :key="pl.id">
                        <button type="button" @click="useEmi(pl.id)" :aria-pressed="isEmi(pl.id) ? 'true' : 'false'"
                                :aria-disabled="emiFits(pl) ? 'false' : 'true'" :title="emiWhyNot(pl)"><span x-text="pl.label"></span><small x-show="! emiFits(pl)" x-text="emiWhyNot(pl)"></small></button>
                    </template>
                </div>
                <p class="pos-hint" role="status" x-show="emiNote" x-text="emiNote" data-pos-emi-note></p>
                <template x-if="emiChosen !== null">
                    <div class="pos-tpgrid">
                        <div class="pos-tprow">
                            <label class="pos-tpf"><span>{{ __('sales::counter.tp_last4') }}</span><input type="text" x-model="tp.last4" maxlength="4" inputmode="numeric" autocomplete="off"></label>
                            <label class="pos-tpf"><span>{{ __('sales::counter.tp_approval') }}</span><input type="text" x-model="tp.code" maxlength="20" autocomplete="off" spellcheck="false"></label>
                        </div>
                        <p class="pos-tpchg"><span>{{ __('sales::counter.emi_per_month') }}</span><b x-text="emiPerMonthText"></b></p>
                        <p class="pos-tpchg"><span>{{ __('sales::counter.emi_total') }}</span><b x-text="'৳' + money(total)"></b></p>
                        <p class="pos-tpchg"><span>{{ __('sales::counter.emi_charge_by') }}</span><b x-text="emiChargeText"></b></p>
                    </div>
                </template>
            </div>
        </template>

        {{-- গিফট কার্ড — কোড, ব্যালান্স, কত --}}
        <template x-if="tpIs('gift')">
            <div class="pos-tpgrid">
                <div class="pos-tprow">
                    <label class="pos-tpf"><span>{{ __('pos::gift.code_ph') }}</span>
                        <input type="text" x-model="giftCode" autocomplete="off" inputmode="numeric" @keydown.enter.prevent.stop="checkGift()"></label>
                    <button type="button" class="pos-btn" @click="checkGift()">{{ __('pos::gift.check') }}</button>
                </div>
                <p class="pos-tpchg" x-show="giftBalance > 0"><span>{{ __('pos::gift.balance') }}</span><b x-text="'৳' + money(giftBalance)"></b></p>
                <p class="pos-alert" role="status" x-show="giftMsg !== ''" x-text="giftMsg"></p>
                <label class="pos-tpf" x-show="giftBalance > 0"><span>{{ __('pos::gift.use') }}</span>
                    <input type="number" min="0" step="0.01" x-model="giftAmount" inputmode="decimal"></label>
                <button type="button" class="pos-btn" x-show="giftCredit > 0" @click="giftRemove()">{{ __('pos::gift.remove') }}</button>
            </div>
        </template>

        <div class="pos-tpacts">
            <button type="button" class="pos-kb is-pay" @click="tpApply()">{{ __('sales::counter.tp_ok') }}<kbd>Enter</kbd></button>
            <button type="button" class="pos-kb" @click="tpClose()">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
        </div>
    </div>
</div>

{{-- ⭐ বিলের বাক্সের পপআপ (মালিক, ১৯ ডিসেম্বর ২০২৬) — ছাড় · খরচ · গিফট কার্ড · পয়েন্ট; OK দিলে অঙ্ক বাক্সে বসে --}}
<div x-show="bsDlg !== ''" x-effect="panel($el, bsDlg !== '')" x-cloak class="pos-modal" @click.self="bsClose()" @keydown.escape.stop="bsClose()" data-pos-bs-modal>
    <div class="pos-dialog pos-tpop tabular-nums" role="dialog" aria-modal="true" aria-labelledby="pos-bsd-h">
        <h2 id="pos-bsd-h" x-text="bsDlgTitle"></h2>
        <p class="pos-tpdue"><span>{{ __('sales::counter.bs_due') }}</span><b x-text="'৳' + money(billDue)"></b></p>

        <template x-if="bsDlg === 'disc'">
            <div class="pos-tpgrid">
                <label class="pos-tpf is-big"><span>{{ __('sales::counter.bs_money_or_pct') }}</span>
                    <input type="text" inputmode="decimal" x-model="bsDiscDraft" autocomplete="off" placeholder="500 / 5%" @keydown.enter.prevent="bsDiscOk()" data-pos-bsd-disc></label>
                <div class="pos-tpacts">
                    <button type="button" class="pos-kb is-pay" @click="bsDiscOk()">{{ __('sales::counter.tp_ok') }}<kbd>Enter</kbd></button>
                    <button type="button" class="pos-kb" @click="bsLineDisc()">{{ __('sales::counter.bs_disc_edit') }}</button>
                </div>
            </div>
        </template>

        <template x-if="bsDlg === 'chg'">
            <div class="pos-tpgrid">
                <label class="pos-tpf is-big"><span>{{ __('sales::counter.bs_money_or_pct') }}</span>
                    <input type="text" inputmode="decimal" x-model="chargeDraft" autocomplete="off" placeholder="100 / 2%" @keydown.enter.prevent="bsChargeOk()" data-pos-bsd-chg></label>
                <label class="pos-tpf"><span>{{ __('sales::counter.bs_charge_note') }}</span>
                    <input type="text" x-model="chargeNoteDraft" maxlength="80" autocomplete="off" placeholder="{{ __('sales::counter.bs_charge_note_ph') }}" @keydown.enter.prevent="bsChargeOk()"></label>
                <div class="pos-tpacts">
                    <button type="button" class="pos-kb is-pay" @click="bsChargeOk()">{{ __('sales::counter.tp_ok') }}<kbd>Enter</kbd></button>
                </div>
            </div>
        </template>

        <template x-if="bsDlg === 'gift'">
            <div class="pos-tpgrid">
                <label class="pos-tpf"><span>{{ __('sales::counter.bs_gift_code') }}</span>
                    <input type="text" x-model="giftCode" autocomplete="off" spellcheck="false" placeholder="{{ __('sales::counter.bs_gift_ph') }}" @keydown.enter.prevent="bsGiftOk()" data-pos-bsd-gift></label>
                <label class="pos-tpf"><span>{{ __('sales::counter.bs_gift_pin') }}</span>
                    <input type="password" x-model="giftPin" autocomplete="off" inputmode="numeric" maxlength="12" @keydown.enter.prevent="bsGiftOk()" data-pos-bsd-gift-pin></label>
                <p class="pos-hint" role="status" x-show="bsGiftNote !== ''" x-text="bsGiftNote"></p>
                <div class="pos-tpacts">
                    <button type="button" class="pos-kb is-pay" @click="bsGiftOk()">{{ __('sales::counter.tp_ok') }}<kbd>Enter</kbd></button>
                    <button type="button" class="pos-kb" x-show="giftCredit > 0" @click="bsGiftClear()">{{ __('sales::counter.bs_clear') }}</button>
                </div>
            </div>
        </template>

        <template x-if="bsDlg === 'pts'">
            <div class="pos-tpgrid">
                <p class="pos-hint" x-text="bsPointsNote"></p>
                <label class="pos-tpf" x-show="features.points_otp"><span>{{ __('sales::counter.bs_pts_phone') }}</span>
                    <input type="tel" x-model="ptsPhone" maxlength="20" inputmode="tel" autocomplete="off" :disabled="ptsOk"></label>
                <div class="pos-tpacts" x-show="! ptsOk">
                    <button type="button" class="pos-kb" @click="ptsSendOtp()" :disabled="ptsBusy || ! pointsCanSpend">{{ __('sales::counter.bs_pts_send') }}</button>
                </div>
                <label class="pos-tpf" x-show="ptsSent && ! ptsOk"><span>{{ __('sales::counter.bs_pts_otp') }}</span>
                    <input type="text" x-model="ptsOtp" maxlength="6" inputmode="numeric" autocomplete="one-time-code" @keydown.enter.prevent="ptsCheckOtp()"></label>
                <div class="pos-tpacts" x-show="ptsSent && ! ptsOk">
                    <button type="button" class="pos-kb" @click="ptsCheckOtp()" :disabled="ptsBusy">{{ __('sales::counter.bs_pts_verify') }}</button>
                </div>
                <label class="pos-tpf is-big" x-show="ptsOk"><span>{{ __('sales::counter.bs_points') }}</span>
                    <input type="number" min="0" step="1" inputmode="numeric" x-model="pointsInput" :max="pointsInfo ? pointsInfo.points : 0" autocomplete="off"></label>
                <p class="pos-hint" role="status" x-show="ptsMsg !== ''" x-text="ptsMsg"></p>
                <div class="pos-tpacts" x-show="ptsOk">
                    <button type="button" class="pos-kb is-pay" @click="bsClose()">{{ __('sales::counter.tp_ok') }}<kbd>Enter</kbd></button>
                    <button type="button" class="pos-kb" @click="pointsAll()">{{ __('sales::counter.bs_points_all') }}</button>
                </div>
            </div>
        </template>

        <button type="button" class="pos-kb" @click="bsClose()">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
    </div>
</div>
