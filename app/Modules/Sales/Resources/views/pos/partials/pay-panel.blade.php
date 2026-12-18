{{--
    ⭐ POS কাউন্টারের ডান পাশ — গ্রাহক · কার্টে কয়টা · মোট · সাশ্রয় · ছয় টাকার বোতাম · পরিশোধ F9।
    ⓘ [[counter.blade.php]] থেকে হুবহু সরানো (এক বাইটও বদল নেই), যাতে পর্দা ১০০০ লাইনের নিচে থাকে ([[NoScreenGrowsPastAThousandLinesTest]]);
      মূল পাতার সব চলক ($hasGroup, $stay, $tenderMethods …) @include দিয়ে আসে।
--}}
@php
    use App\Core\Support\Money;
@endphp
            {{-- ডানে: গ্রাহক · কার্টে কয়টা · মোট · সাশ্রয় · টাকা --}}
            <section class="pos-card pos-pay" aria-label="{{ __('sales::counter.grand') }}">
                {{-- ⭐ গ্রাহক বাছাই — টপ বারের গ্রাহকে চাপলে (বা F3) মাঝখানে পপআপ: খুঁজুন, না পেলে ＋ নতুন গ্রাহক (মালিক, ১৭ ডিসেম্বর ২০২৬).
                     ⓘ ঘরগুলো বিলের ফর্মেই থাকে (customer_id জমা হয়), কেবল দেখানোটা পপআপে। --}}
                {{-- ⭐ গ্রাহক বাছাই — নমুনা v2 s1c হুবহু (মালিক, ১৮ ডিসেম্বর ২০২৬: "স্যাম্পলের মতো করে"): বাঁয়ে খোঁজা · হাঁটা গ্রাহক ·
                     সারণি (গ্রাহক · ফোন · ধরন · পয়েন্ট · বাকি · শেষ কেনা), ডানে নতুন গ্রাহক। ⓘ `customer_id` লুকানো ঘরে, বিলের ফর্মেই জমা হয়। --}}
                <input type="hidden" name="customer_id" id="pos-customer" form="pos-billform" value="{{ old('customer_id', $walkinId ?: '') }}" data-pos-customer-input>
                <div class="pos-cust-modal" x-show="custOpen" x-cloak role="dialog" aria-modal="true" aria-labelledby="pos-cust-h"
                     @keydown.escape.stop="custEscape()" @keydown.alt.w.prevent.stop="pickWalkin()" @keydown.alt.n.prevent.stop="toggleCustNew()" @click.self="custOpen = false" data-pos-customer-modal>
                <div class="pos-cust-box pos-cdlg" :class="custNewOpen ? 'is-new' : ''">
                <div class="pos-cust-head"><svg viewBox="0 0 24 24" class="pos-cdlg-ic" aria-hidden="true"><circle cx="12" cy="8" r="4" fill="none" stroke="currentColor" stroke-width="2"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <h2 id="pos-cust-h">{{ __('sales::counter.cust_modal_title') }}</h2>
                    <button type="button" class="pos-cust-x" @click="custOpen = false">{{ __('sales::counter.cust_modal_close') }} · Esc</button></div>
                <div class="pos-cgrid">
                    <div class="pos-cl">
                        <div class="pos-csrow">
                        <label class="pos-csearch">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7V4h3M17 4h3v3M20 17v3h-3M7 20H4v-3M7 8v8M10 8v8M13 8v8M16 8v8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                            <span class="sr-only">{{ __('sales::counter.cust_search_ph') }}</span>
                            <input type="search" x-ref="custQ" x-model="custQ" @input="custSel = 0" @keydown="custKey($event)" autocomplete="off"
                                   placeholder="{{ __('sales::counter.cust_search_ph') }}" data-pos-cust-search>
                            <span class="pos-chint" x-show="custQ !== ''" x-text="custFoundText"></span>
                        </label>
                        {{-- ⭐ নতুন গ্রাহকের বোতাম — চাপলে ডানে ঘর খোলে (মালিক, ১৮ ডিসেম্বর ২০২৬: "গ্রাহক বাছুনের পাশে একটা বোতাম") --}}
                        @can('customer.create')
                            <button type="button" class="pos-cnewbtn" @click="toggleCustNew()" :aria-expanded="custNewOpen ? 'true' : 'false'" aria-controls="pos-cust-new" data-pos-cust-new-btn>
                                <span aria-hidden="true">＋</span> {{ __('sales::counter.cust_new_btn') }} <kbd>Alt+N</kbd></button>
                        @endcan
                        </div>
                        <button type="button" class="pos-cwalk" @click="pickWalkin()" data-pos-walkin><b>{{ __('sales::counter.cust_walkin') }}</b><span>{{ __('sales::counter.cust_walkin_hint') }}</span></button>
                        <div class="pos-cgridwrap">
                        <table class="ui-lines pos-ctable tabular-nums">
                            <thead><tr><th>{{ __('sales::counter.cust_col_name') }}</th><th>{{ __('sales::counter.cust_col_phone') }}</th><th>{{ __('sales::counter.cust_col_type') }}</th>
                                <th class="r">{{ __('sales::counter.cust_col_points') }}</th><th class="r">{{ __('sales::counter.cust_col_due') }}</th><th>{{ __('sales::counter.cust_col_last') }}</th></tr></thead>
                            <tbody>
                                <template x-for="(c, k) in custRows" :key="c.id">
                                    <tr :class="custRowClass(k)" @click="pickCustomer(c)" @mouseenter="custSel = k" data-pos-cust-row>
                                        <td><b x-text="c.name"></b><span class="pos-ctag" x-show="c.code" x-text="c.code"></span></td>
                                        <td x-text="c.phone || '—'"></td>
                                        <td><span class="pos-ctag is-type" x-show="c.type" x-text="c.type"></span></td>
                                        <td class="r" x-text="qty(c.points || 0)"></td>
                                        <td class="r" :class="custDueClass(c)" x-text="'৳' + money(c.due || 0)"></td>
                                        <td x-text="custLast(c)"></td>
                                    </tr>
                                </template>
                                <tr x-show="custRows.length === 0"><td colspan="6" class="pos-cnone">{{ __('sales::counter.cust_none') }}</td></tr>
                            </tbody>
                        </table>
                        </div>
                        <p class="pos-cust-note">{{ __('sales::counter.cust_modal_note') }}</p>
                    </div>
                    @can('customer.create')
                    <div class="pos-cr" id="pos-cust-new" x-show="custNewOpen" x-cloak data-pos-cust-new>
                        <h3>{{ __('sales::counter.cust_new_title') }} <small>{{ __('sales::counter.cust_new_sub') }}</small>
                            <button type="button" class="pos-cnewx" @click="toggleCustNew()" aria-label="{{ __('sales::counter.cust_modal_close') }}">✕</button></h3>
                        <label class="pos-cf"><span class="pos-cfl">{{ __('sales::counter.cust_f_phone') }} <span class="pos-req">*</span>
                            <em class="pos-cphone" :class="custPhoneNote.bad ? 'is-bad' : ''" x-show="custPhoneNote.text !== ''" x-text="custPhoneNote.text" data-pos-cust-phone-note></em></span>
                            {{-- ⭐ দেশের কোড আগে — বাংলাদেশের পতাকা আর +88 আগে থেকে, ঘরে "01" বসানো; বাকিটা টাইপ (মালিক, ১৭ ডিসেম্বর ২০২৬: "তাহলে আর ভুল হবে না") --}}
                            <span class="pos-ccphone" data-pos-cust-cc>
                                <span class="pos-ccflag" aria-hidden="true">
                                    <svg x-show="custNewCc === '+88'" viewBox="0 0 20 12"><rect class="is-g" width="20" height="12"/><circle class="is-r" cx="9" cy="6" r="4"/></svg>
                                    <b x-show="custNewCc !== '+88'" x-cloak x-text="custCcFlag"></b>
                                </span>
                                <select x-model="custNewCc" @change="custCcChanged()" aria-label="{{ __('sales::counter.cust_f_country') }}">
                                    @foreach (\App\Modules\Sales\Http\Controllers\CounterCustomerController::COUNTRIES as $code => $cc)
                                        <option value="{{ $cc }}">{{ $cc }} {{ __('sales::counter.cc_'.$code) }}</option>
                                    @endforeach
                                </select>
                                <input type="tel" x-ref="custNewPhone" x-model="custNewPhone" maxlength="20" inputmode="tel" autocomplete="off" @keydown.ctrl.enter.prevent="saveNewCustomer()" :placeholder="custNewCc === '+88' ? '01XXXXXXXXX' : ''">
                            </span></label>
                        <label class="pos-cf"><span class="pos-cfl">{{ __('sales::counter.cust_f_name') }} <span class="pos-req">*</span></span>
                            <input type="text" x-model="custNewName" maxlength="191" autocomplete="off" @keydown.ctrl.enter.prevent="saveNewCustomer()"></label>
                        {{-- ⭐ সাধারণ গ্রাহক (CONSUMER) প্রথমে, আর সেটাই আগে থেকে বাছা; বাকিগুলো উল্টো ক্রমে (মালিক, ১৮ ডিসেম্বর ২০২৬: "4টা টিক উল্টায়া দিতে হবে") --}}
                        @php $custTypes = \App\Modules\MasterData\Models\PartyType::query()->for('customer')->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->limit(4)->get()
                            ->reverse()->sortBy(fn ($t) => $t->code === 'CONSUMER' ? 0 : 1, SORT_REGULAR)->values(); @endphp
                        @if ($custTypes->isNotEmpty())
                            <div class="pos-cf"><span class="pos-cfl">{{ __('sales::counter.cust_f_type') }}</span>
                                <div class="pos-cseg" role="group" aria-label="{{ __('sales::counter.cust_f_type') }}">
                                    @foreach ($custTypes as $t)
                                        <button type="button" :aria-pressed="custNewTypeIs({{ (int) $t->id }})" @click="custNewType = {{ (int) $t->id }}">{{ $t->name() }}</button>
                                    @endforeach
                                </div></div>
                        @endif
                        <div class="pos-ctwo">
                            <label class="pos-cf"><span class="pos-cfl">{{ __('sales::counter.cust_f_birthday') }} <small>{{ __('sales::counter.cust_f_birthday_hint') }}</small></span>
                                <x-ui.date name="" id="pos-cust-birth" bind-iso="custNewBirth" bind-model="custNewBirth" dense /></label>
                            <label class="pos-cf"><span class="pos-cfl">{{ __('sales::counter.cust_f_email') }}</span>
                                <input type="email" x-model="custNewEmail" maxlength="191" autocomplete="off"></label>
                        </div>
                        <label class="pos-cf"><span class="pos-cfl">{{ __('sales::counter.cust_f_address') }} <small>{{ __('sales::counter.cust_f_address_hint') }}</small></span>
                            <input type="text" x-model="custNewAddress" maxlength="500" autocomplete="off"></label>
                        {{-- ⭐ নমুনা v2 s1c — গ্রাহক মুখে রাজি হলে টিক; CRM-এর সম্মতির খাতায় "হ্যাঁ" (কর্মীর হাতে লেখা) --}}
                        @if (app(\App\Core\Contracts\ConsentRecorder::class)->canRecord())
                            <label class="pos-cf pos-csms" data-pos-cust-sms><input type="checkbox" x-model="custNewSms"> {{ __('sales::counter.cust_f_sms') }}</label>
                        @endif
                        <p class="pos-cerr" role="alert" x-show="custNewError" x-text="custNewError"></p>
                        <button type="button" class="pos-cgo" @click="saveNewCustomer()" :disabled="custNewBusy">{{ __('sales::counter.cust_new_save') }} <kbd>Ctrl+Enter</kbd></button>
                    </div>
                    @endcan
                </div>
                </div>
                </div>
                {{-- ⓘ বিক্রয়কর্মী এখন টপ বারের হলুদ ঘরে ([[top-bar]]) --}}
                {{-- ⓘ হোম ডেলিভারির ঠিকানা এখন বিলের নিচের পট্টিতে (অ্যাপোলো, ১৮ ডিসেম্বর ২০২৬) --}}

                {{-- ⓘ কার্টে কয়টা আর গ্রাহক এখন টপ বারে — ডানে দুইবার নয় (মালিক, ১৭ ডিসেম্বর ২০২৬) --}}
                {{-- ⭐ বিলের হিসাবের বাক্স — নমুনা v3 (মালিক, ১৭ ডিসেম্বর): মাথায় রঙিন উপমোট, তারপর অফার/ছাড়/রাউন্ডিং, বড় "মোট দেয়",
                     তারপর গিফট কার্ড আর পয়েন্ট (পরিশোধের মতো — মোট দেয় কমায় না), জমা, বিলের বাকি, আগের আর মোট বকেয়া।
                     ⓘ শিরোনাম নেই (আন্তর্জাতিক POS-এর মতো) — কেবল পর্দা-পাঠকের নাম। হিসাব আগের getter-এই, কেবল দেখানো নতুন। --}}
                <div class="pos-bsum tabular-nums" role="group" aria-label="{{ __('sales::counter.sum_title') }}" data-pos-bsum>
                    <div class="pos-bs-head">
                        <span><span x-text="mode === 'swap' ? @js(__('sales::counter.swap_new_goods')) : @js(__('sales::counter.bs_subtotal'))">{{ __('sales::counter.bs_subtotal') }}</span><small x-text="bsLinesText"></small></span>
                        <b x-text="'৳' + money(grossSum)"></b>
                    </div>
                    <div class="pos-bs-row is-offer"><span class="pos-bs-l">{{ __('sales::counter.bs_offers') }}</span><span class="pos-bs-c"><small x-text="bsOfferText"></small></span><span class="pos-bs-v" x-text="bsMinus(offersOff)"></span></div>
                    {{-- ⭐ মালিক, ১৯ ডিসেম্বর ২০২৬: বাক্সে কেবল অঙ্ক — সারিতে চাপলে পপআপ, সেখানে ঘর; OK দিলে অঙ্ক এখানে বসে --}}
                    <button type="button" class="pos-bs-row is-disc is-tap" @click="bsOpen('disc')" :disabled="lines.length === 0" data-pos-bs-disc>
                        <span class="pos-bs-l">{{ __('sales::counter.bs_discount') }}</span><span class="pos-bs-c"><small x-text="billDiscInput"></small></span>
                        <span class="pos-bs-v" x-text="bsMinus(discountOnly)"></span>
                    </button>
                    <button type="button" class="pos-bs-row is-chg is-tap" @click="bsOpen('chg')" :disabled="lines.length === 0" data-pos-bs-chg>
                        <span class="pos-bs-l">{{ __('sales::counter.bs_charge') }}</span><span class="pos-bs-c"><small x-text="chargeTaka > 0 ? chargeNote : ''"></small></span>
                        <span class="pos-bs-v" x-text="bsSigned(chargeTaka)"></span>
                    </button>
                    <input type="hidden" name="charge_amount" :value="chargeTaka > 0 ? chargeTaka.toFixed(2) : ''">
                    <input type="hidden" name="charge_note" :value="chargeTaka > 0 ? chargeNote : ''">
                    {{-- ⭐ দামের বাইরের ভ্যাট — কেবল থাকলে, কেবল অঙ্ক; চাপার কিছু নেই (লাইভ-পূর্ব রিভিউ, ২০ ডিসেম্বর ২০২৬) --}}
                    <div class="pos-bs-row is-vat" x-show="vatTaka > 0" x-cloak data-pos-bs-vat><span class="pos-bs-l">{{ __('sales::counter.bs_vat') }}</span><span class="pos-bs-c"></span><span class="pos-bs-v" x-text="bsSigned(vatTaka)"></span></div>
                    {{-- ⭐ রাউন্ডিং নিজে থেকে — ৫০ পয়সা বা বেশি হলে ওপরে, কম হলে নিচে; হাতে +/− নেই (বাড়তি কমাতে চাইলে বিলের ছাড়) --}}
                    <div class="pos-bs-row is-rnd">
                        <span class="pos-bs-l">{{ __('sales::field.rounding') }}</span><span class="pos-bs-c"><small>{{ $roundingOn ? __('sales::counter.bs_round_auto') : '' }}</small></span>
                        <span class="pos-bs-v" x-text="bsSigned(rounding)"></span>
                        @if ($roundingOn)
                            <input type="hidden" name="rounding_amount" :value="roundingValue">
                        @endif
                    </div>
                    <div class="pos-bs-row is-bundle" x-show="hasBundles" x-cloak>
                        <span class="pos-bs-l">{{ __('sales::counter.bs_bundle') }}</span>
                        <span class="pos-bs-c"><template x-for="b in bundleChoices" :key="b.id"><button type="button" class="pos-offer" :aria-pressed="isBundleOn(b) ? 'true' : 'false'" @click="toggleBundle(b)" x-text="bundleLabel(b)"></button></template></span>
                        <span class="pos-bs-v" x-text="bsMinus(bundleTaka)"></span>
                    </div>
                    <template x-for="id in bundlesChosen" :key="id"><input type="hidden" name="bundles[]" :value="id"></template>
                    <div class="pos-bs-row is-tin" x-show="mode === 'swap'" x-cloak><span class="pos-bs-l">{{ __('sales::counter.swap_old_price') }}</span><span class="pos-bs-c"></span><span class="pos-bs-v" x-text="bsMinus(tradeCredit)"></span></div>
                    <div class="pos-bs-grand">
                        <span><span x-text="mode === 'swap' ? @js(__('sales::counter.swap_customer_pays')) : @js(__('sales::counter.bs_due'))">{{ __('sales::counter.bs_due') }}</span><small x-show="mode === 'sale'" x-text="bsVatSaveText" data-pos-tx></small></span>
                        <b x-text="'৳' + money(billDue)"></b>
                    </div>
                    <button type="button" class="pos-bs-row is-gift is-tap" @click="bsOpen('gift')" data-pos-bs-gift>
                        <span class="pos-bs-l">{{ __('sales::counter.bs_gift') }}</span><span class="pos-bs-c"><small x-text="giftCredit > 0 ? giftCode : ''"></small></span>
                        <span class="pos-bs-v" x-text="bsMinus(giftCredit)"></span>
                    </button>
                    <div class="pos-bs-note is-gift" x-show="giftCredit > 0 || giftMsg !== ''" x-cloak><span x-text="bsGiftNote"></span><span x-show="giftCredit > 0">{{ __('sales::counter.bs_left') }} <b x-text="'৳' + money(billDue - giftCredit)"></b></span></div>
                    <button type="button" class="pos-bs-row is-pts is-tap" @click="bsOpen('pts')" data-pos-bs-pts>
                        <span class="pos-bs-l">{{ __('sales::counter.bs_points') }}</span><span class="pos-bs-c"><small x-text="pointsTaka > 0 ? pointsInput : ''"></small></span>
                        <span class="pos-bs-v" x-text="bsMinus(pointsTaka)"></span>
                    </button>
                    <input type="hidden" name="points" :value="pointsInput" :disabled="! pointsCanSpend">
                    <div class="pos-bs-note is-pts" x-show="pointsInfo !== null" x-cloak><span x-text="bsPointsNote"></span><span x-show="pointsTaka > 0">{{ __('sales::counter.bs_left') }} <b x-text="'৳' + money(total)"></b></span></div>
                    {{-- ⛔ হাতের এক্সট্রা ছাড় সেটিংয়ের সীমা ছাড়িয়েছে — এই বিলে পয়েন্ট নেই (মালিক, ১৫ ডিসেম্বর ২০২৬) --}}
                    <div class="pos-bs-note is-bad" role="status" x-show="pointsBlocked" x-cloak data-points-blocked><span>{{ __('sales::counter.points_blocked') }}</span></div>
                    <div class="pos-bs-row is-paid"><span class="pos-bs-l">{{ __('sales::counter.bs_paid') }}</span><span class="pos-bs-c"><small x-text="bsPaidText"></small></span><span class="pos-bs-v" x-text="'৳' + money(paidIn)"></span></div>
                    <div class="pos-bs-row is-due"><span class="pos-bs-l">{{ __('sales::counter.bs_bill_due') }}</span><span class="pos-bs-c"></span><span class="pos-bs-v" x-text="'৳' + money(billLeft)"></span></div>
                    <div class="pos-bs-row is-old"><span class="pos-bs-l">{{ __('sales::counter.bs_old_due') }}</span><span class="pos-bs-c"><small x-text="custName"></small></span><span class="pos-bs-v" x-text="'৳' + money(custDue)"></span></div>
                    <div class="pos-bs-total"><span>{{ __('sales::counter.bs_total_due') }}</span><b x-text="'৳' + money(totalOwed)"></b></div>
                </div>

                {{-- ⓘ বদলের পুরনো ফোনের কার্ড এখানে আর নেই — বাঁয়ের নিজের কলামে (নমুনা s3, ১৮ ডিসেম্বর ২০২৬) --}}
                {{-- ⓘ গিফট কার্ডের লাইন নেই — এখন টাকার ৭ম বোতাম "গিফট কার্ড", নিজের পপআপে (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
                {{-- ⭐ EMI বাছা থাকলে পট্টি — "ব্যাংক কিস্তি (EMI) · প্ল্যান · কার্ডে" আর হলুদ "EMI বাছা" (নমুনা v2 s1) --}}
                <div class="pos-opt" x-show="emiChosen !== null" x-cloak data-pos-emi-strip>
                    <x-ui.icon name="card" :size="18" />
                    <span><b>{{ __('sales::counter.emi_strip') }}</b> · <span x-text="emiChosen ? emiChosen.label : ''"></span> · {{ __('sales::counter.emi_on_card') }}</span>
                    <span class="pos-tag is-warn">{{ __('sales::counter.emi_picked') }}</span>
                </div>
                <div class="pos-tenders is-six is-v3" role="group" aria-label="{{ __('sales::counter.tenders_how') }}">
                    <button type="button" @click="openTender('cash')" :aria-pressed="isGroup('cash') ? 'true' : 'false'">
                        <x-ui.icon name="cash" :size="18" /> {{ __('sales::counter.tender_cash') }}
                    </button>
                    @foreach (['card' => 'card', 'mfs' => 'mobile', 'bank' => 'bank'] as $g => $icon)
                        @if ($hasGroup($g))
                            <button type="button" @click="openTender('{{ $g }}')" :aria-pressed="isGroup('{{ $g }}') ? 'true' : 'false'">
                        @else
                            {{-- ⓘ কোম্পানির উপায়ে এই ধরন নেই — সেটিংসে যোগ করলে আপনা থেকে চালু --}}
                            <button type="button" aria-disabled="true" title="{{ __('sales::counter.tender_none') }}">
                        @endif
                            <x-ui.icon :name="$icon" :size="18" />
                            @if ($g === 'mfs')
                                <span class="pos-t2"><b>MFS</b><small>{{ __('sales::counter.tender_mfs_sub') }}</small></span>
                            @else
                                {{ __('sales::counter.tender_'.$g) }}
                            @endif
                        </button>
                    @endforeach
                    <button type="button" @click="openTender('credit')" :aria-pressed="isGroup('credit') ? 'true' : 'false'">
                        <x-ui.icon name="book" :size="18" /> {{ __('sales::counter.tender_credit') }}
                    </button>
                    {{-- ⭐ EMI — কার্ডে কিস্তি, অন্য টাকার বোতামের মতো নিজের পপআপে (মালিক, ১৯ ডিসেম্বর ২০২৬); প্ল্যান না থাকলেও খোলে,
                         পপআপ বলে কোথায় যোগ করতে হয় --}}
                    <button type="button" data-pos-emi @click="openTender('emi')" :aria-pressed="isGroup('emi') ? 'true' : 'false'">
                        <x-ui.icon name="emi" :size="18" /> EMI
                    </button>
                    {{-- ⓘ গিফট কার্ড এখন বিলের হিসাবের বাক্সে (নমুনা v3) — টাকার বোতাম ছয়টা, তিন কলামে --}}
                </div>
                {{-- ⓘ EMI-র প্ল্যান বাছা এখন EMI-র পপআপে (counter-pops, tpIs('emi')) --}}
                {{-- ⭐ MFS/ব্যাংক/কার্ডে একাধিক উপায় থাকলে — কোনটা (বিকাশ · নগদ · রকেট …), বোতাম চাপার পরে --}}
                <div class="pos-prov" role="group" aria-label="{{ __('sales::counter.tender_which') }}" x-show="providers.length > 1" x-cloak>
                    <template x-for="m in providers" :key="m.id">
                        <button type="button" @click="useTender(m.id)" :aria-pressed="isTender(m.id) ? 'true' : 'false'" x-text="m.label"></button>
                    </template>
                </div>
                {{-- ⭐ টাকার ভাগ — EMI-তে কোন পথে কত, শেষে মোট (নমুনা v2 s1-এর split) --}}
                <div class="pos-psplit tabular-nums" x-show="emiChosen !== null" x-cloak data-pos-pay-split>
                    <span x-text="emiChosen ? 'EMI · ' + emiChosen.label : ''"></span><b x-text="'৳' + money(total)"></b>
                    <span>{{ __('sales::counter.psplit_total') }}</span><b x-text="'৳' + money(total)"></b>
                </div>

                {{-- ⭐ ভাগে পরিশোধ — কার্ড/MFS/ব্যাংকে অংশ, বাকিটা নগদে: প্রতিটা উপায় আর অঙ্ক (নমুনা v2 s1-এর ভাগের পট্টি) --}}
                <div class="pos-psplit tabular-nums" x-show="payments.length > 1" x-cloak data-pos-pay-parts>
                    <template x-for="(part, p) in payments" :key="'ps' + p">
                        <span class="contents"><span x-text="partLabel(part)"></span><b x-text="'৳' + money(part.amount)"></b></span>
                    </template>
                    <span>{{ __('sales::counter.psplit_total') }}</span><b x-text="'৳' + money(total)"></b>
                </div>
                {{-- একটা উপায় বাছলে পুরো টাকা ঐ ভাগে; লেনদেন-নম্বর লাগলে ঘরটা আসে --}}
                <template x-for="(part, p) in payments" :key="p">
                    <div class="pos-part">
                        <input type="hidden" :name="'payments[' + p + '][payment_method_id]'" :value="part.method_id">
                        <input type="hidden" :name="'payments[' + p + '][amount]'" :value="part.amount">
                        <input type="hidden" :name="'payments[' + p + '][emi_plan_id]'" :value="part.emi_plan_id || ''">
                        {{-- ⓘ s10 — মেশিনের অনুমোদিত চার্জ (মেশিন-থাকা পদ্ধতিতে এটা ছাড়া বিল পাকা হয় না) --}}
                        <input type="hidden" :name="'payments[' + p + '][card_charge_id]'" :value="part.card_charge_id || ''">
                        <input type="text" x-show="needsReference(part)" x-model="part.reference" :name="'payments[' + p + '][reference]'" autocomplete="off" spellcheck="false"
                               placeholder="{{ __('sales::field.instrument_no') }}" aria-label="{{ __('sales::field.instrument_no') }}">
                    </div>
                </template>

                <p class="pos-alert" role="status" x-show="tradeOver" x-cloak>{{ __('sales::counter.trade_over') }}</p>
                {{-- ⓘ "দিতে হবে" আর সাশ্রয় এখন বিলের হিসাবের বাক্সে (নমুনা v3) --}}
                {{-- ⓘ নমুনা v3-এ "গ্রাহক দিলেন" ঘর নেই — নগদের পপআপ টাকা বসায়; ঘরটা লুকানো, তবু জমা যায় --}}
                <div class="pos-paid" hidden>
                    <label for="paid">{{ __('sales::counter.paid') }}</label>
                    <input id="paid" name="paid" type="number" step="0.01" min="0" inputmode="decimal" x-model="paid" x-ref="paid" autocomplete="off"
                           @keydown.enter.prevent="pay()" class="tabular-nums">
                    <p class="pos-change tabular-nums" x-show="change > 0" x-cloak>
                        <span>{{ __('sales::counter.change') }}</span><b x-text="'৳' + money(change)"></b>
                    </p>
                </div>

                {{-- ⭐ বিলের ভাগ — পণ্যের ভাগ ধরে যোগফল, তার নিচে করযোগ্য মূল্য আর ভ্যাট (মালিকের অ্যাপোলো তালিকার ১১; [[BillSplit]]) --}}
                <div class="pos-split tabular-nums" x-show="splitGroups.length > 0" x-cloak data-pos-split>
                    <template x-for="g in splitGroups" :key="g.name">
                        <span class="pos-split-g"><span x-text="g.name"></span> <b x-text="'৳' + money(g.amount)"></b></span>
                    </template>
                    {{-- ⓘ করযোগ্য মূল্য আর ভ্যাট এখন ওপরের মোটের ঘরে (নমুনা v2 s1) — এখানে দুবার নয় --}}
                </div>

                {{-- ⭐ হাতের বিল পরে তোলা — হাতের নম্বর আর আসল তারিখ (৭ দিন পর্যন্ত পেছনে) --}}
                <div class="pos-mbill" x-show="manualOn" x-cloak data-pos-manual>
                    <b>{{ __('sales::counter.mb_btn') }}</b>
                    <div class="pos-cbrow">
                        <input type="text" name="manual[no]" maxlength="40" autocomplete="off" x-model="manualNo" x-ref="manualNo" placeholder="{{ __('sales::counter.mb_hand_no') }}" aria-label="{{ __('sales::counter.mb_hand_no') }}">
                        <x-ui.date name="manual[date]" bind-iso="manualDate" bind-model="manualDate" bind-min="manualMin" bind-max="manualMax" dense aria-label="{{ __('sales::counter.mb_date') }}" />
                    </div>
                    <button type="button" class="pos-btn" @click="toggleManual()">{{ __('sales::counter.cb_clear') }}</button>
                </div>

                {{-- ⭐ ওষুধের বিল — ডাক্তার হলুদ ঘরে, রোগী টপ বারে গ্রাহকের পাশে, প্রেসক্রিপশনের ছবি বারকোডের পাশে (মালিক, ১৮ ডিসেম্বর ২০২৬); এখানে কেবল আবার কেনার SMS --}}
                <div class="pos-rxbox" x-show="refillShown" x-cloak data-pos-rx>
                {{-- ⭐ আবার কেনার SMS — কত দিন পরে (ফাঁকা = পাঠাবে না); নম্বর ফাঁকা হলে গ্রাহকের নিজের --}}
                    <div class="pos-cbrow" x-show="features.refill" x-cloak data-pos-refill>
                        <input type="number" name="refill[days]" min="1" max="180" step="1" inputmode="numeric" placeholder="{{ __('sales::counter.refill_days') }}" aria-label="{{ __('sales::counter.refill_days') }}">
                        <input type="tel" name="refill[phone]" maxlength="20" autocomplete="off" placeholder="{{ __('sales::counter.refill_phone') }}" aria-label="{{ __('sales::counter.refill_phone') }}">
                    </div>
                </div>

                @if ($awaitingApproval)
                    <div class="pos-approve">
                        <p>{{ __('sales::message.pos_needs_approval') }}</p>
                        {{-- ⭐ ম্যানেজারের মোবাইলে গেছে (নমুনা v2 অমিল ৯৪) — কয়েক সেকেন্ড পরপর অবস্থা; সই হলে F9, ফেরত দিলে কারণ।
                             পাশে দাঁড়ালে আগের মতো ইমেইল-পাসওয়ার্ডেও হয়। --}}
                        @if ($approvalStateUrl ?? null)
                            <p class="pos-apwait tabular-nums" role="status" aria-live="polite" data-pos-approval-wait data-url="{{ $approvalStateUrl }}"
                               x-init="watchApproval($el.dataset.url)" :class="'is-' + apState" x-text="apText"></p>
                        @endif
                        <input type="email" name="approver_email" autocomplete="off" spellcheck="false" value="{{ old('approver_email') }}"
                               placeholder="{{ __('sales::field.approver_email') }}" aria-label="{{ __('sales::field.approver_email') }}">
                        <input type="password" name="approver_password" autocomplete="new-password"
                               placeholder="{{ __('sales::field.approver_password') }}" aria-label="{{ __('sales::field.approver_password') }}">
                    </div>
                @endif

                {{-- ⭐ রসিদের কথা — প্রতিটা IMEI/সিরিয়াল আর ওয়ারেন্টির শেষ তারিখ ছাপা হয় (কেবল নম্বর-রাখা পণ্য থাকলে) --}}
                <p class="pos-note" x-show="hasTracked && mode !== 'swap'" x-cloak><x-ui.icon name="verified" :size="18" /><span>{{ __('sales::counter.receipt_note') }}</span></p>
                {{-- ⭐ MFS-এর সবুজ নোট — কেবল যখন কোনো পদ্ধতিতে ব্যাংকের বাংলা QR রাখা (s10/s14 সেই পথেই চলে) --}}

                {{-- ⭐ বদল — ক্যাশিয়ারের সীমা (হলুদ) আর কী ছাপা হবে (নীল), নমুনা s3 --}}
                <p class="pos-note is-a pos-swapn" x-show="mode === 'swap'" x-cloak>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg><span x-text="swapLimitText"></span></p>
                <p class="pos-note is-b pos-swapn" x-show="mode === 'swap'" x-cloak><x-ui.icon name="book" :size="18" /><span>{{ __('sales::counter.swap_print_note') }}</span></p>

                {{-- ⛔ নম্বর বাকি থাকলে পরিশোধ বন্ধ — F9 পিস বাছার পর্দা খোলে --}}
                <p id="pos-piece-lock" class="pos-alert" role="status" x-show="piecesMissing > 0" x-cloak>{{ __('sales::counter.piece_lock') }}</p>
                {{-- ⛔ নিয়ন্ত্রিত ওষুধ — প্রেসক্রিপশন (ডাক্তার বা ছবি) ছাড়া পরিশোধ বন্ধ ([[CounterRx]]) --}}
                <p class="pos-alert" role="alert" x-show="rxBlock && rxNeeded" x-cloak data-pos-rx-lock>{{ __('sales::counter.rx_needed') }}</p>
                {{-- ⭐ নেট নেই — এখনকার কাউন্টার বিল জমা দিতে পারে না; চাপলে বিভ্রান্তি না হয় (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
                <p class="pos-alert" role="alert" x-show="! netOn" x-cloak data-pos-offline>{{ __('sales::counter.net_off_pay') }}</p>
                <button type="submit" class="pos-paybtn tabular-nums" x-ref="checkout" data-opens-print
                        data-print-waiting="{{ __('core.print.preparing') }}" :disabled="lines.length === 0" @click.prevent="pay()"
                        :aria-describedby="piecesMissing > 0 ? 'pos-piece-lock' : null" :class="piecesMissing > 0 ? 'is-locked' : ''">
                    <span x-text="mode === 'swap' ? @js(__('sales::counter.k_difference')) : @js(__('sales::counter.pay'))">{{ __('sales::counter.pay') }}</span>
                    <span><b x-text="'৳' + money(total)"></b><kbd>F9</kbd></span>
                </button>
                {{-- ⚠️ "বিল রাখুন" জমা-বোতাম "পরিশোধ"-এর **পরে** — ঘরে Enter চাপলে ব্রাউজার প্রথম জমা-বোতামটা চাপে, আগে থাকলে বিল নীরবে রাখা হয়ে যেত --}}
                <button type="submit" formaction="{{ route('sales.pos.park', $stay) }}" x-ref="hold" class="sr-only" tabindex="-1">{{ __('sales::counter.k_hold') }}</button>
                {{-- ⭐ কাউন্টারে পাঠান — রাখা বিলই, সাথে কে পাঠালেন (Alt+Q) --}}
                <button type="submit" name="to_counter" value="1" formaction="{{ route('sales.pos.park', $stay) }}" x-ref="toCounter" class="sr-only" tabindex="-1">{{ __('sales::counter.tc_btn') }}</button>
                {{-- ⭐ পুরনো কেনা — ডানে কেবল ক্রেতাকে কত দিতে হবে আর কেনার বোতাম (বাকি সব লুকানো, pos.css) --}}
                @if ($trade)
                    {{-- ⭐ পুরনো কেনার ডানের কলাম — নমুনা s4-এর হুবহু: দর, চাইলেন/ঠিক হলো, অনুমোদন, টাকার পথ, বিক্রেতাকে দিন (১৮ ডিসেম্বর ২০২৬) --}}
                    <div class="pos-buypay tabular-nums">
                        {{-- ⭐ বিলের হিসাবের বাক্সের একই চেহারা (মালিক, ১৭ ডিসেম্বর: "পুরনো কেনা, এক্সচেঞ্জ — ওই জায়গাগুলোতেও") --}}
                        <div class="pos-bsum is-buy" role="group" aria-label="{{ __('sales::counter.trade_buy_sum') }}" data-pos-bsum-buy>
                            <div class="pos-bs-head">
                                <span x-text="@js(__('sales::counter.buy_rate', ['grade' => '__G__', 'model' => '__M__'])).replace('__G__', tradeGradeName || '—').replace('__M__', tradeModelName || '—')"></span>
                                <b x-text="tradeGuideText"></b>
                            </div>
                            {{-- ⭐ নমুনা-v2 s4 — অবস্থার কাটা আর "দোকান দেবে" (কাটা চালু থাকলেই; সেটিংসে সব শূন্য হলে আগের মতো) --}}
                            <template x-for="c in buyCuts" :key="c.rule">
                                <div class="pos-bs-row is-cut" data-pos-buy-cut><span class="pos-bs-l" x-text="c.label"></span><span class="pos-bs-v" x-text="c.text"></span></div>
                            </template>
                            <div class="pos-bs-row is-sug" x-show="buyHasCuts" x-cloak data-pos-buy-suggested>
                                <span class="pos-bs-l">{{ __('sales::counter.buy_shop_pays') }}</span>
                                <span class="pos-bs-c"><button type="button" class="pos-trade-link" @click="useSuggested()">{{ __('sales::counter.buy_use_suggested') }}</button></span>
                                <b class="pos-bs-v" x-text="buySuggestedText"></b>
                            </div>
                            <div class="pos-bs-row is-disc"><label class="pos-bs-l" for="pos-buy-asked">{{ __('sales::counter.buy_asked') }}</label>
                                <span class="pos-bs-c"><span class="pos-bs-in"><input id="pos-buy-asked" type="number" min="0" step="0.01" inputmode="decimal" autocomplete="off" class="tabular-nums" x-model="buy.asked" placeholder="0"></span></span>
                                <span class="pos-bs-v" x-text="buy.asked ? '৳' + money(buy.asked) : '—'"></span></div>
                            <div class="pos-bs-row is-rnd"><label class="pos-bs-l" for="pos-buy-agreed">{{ __('sales::counter.buy_agreed') }} <i class="pos-req">*</i></label>
                                <span class="pos-bs-c"><span class="pos-bs-in"><input id="pos-buy-agreed" type="number" min="0" step="0.01" inputmode="decimal" autocomplete="off" class="tabular-nums" x-model="trade.price" placeholder="0"></span></span>
                                <span class="pos-bs-v" x-text="trade.price ? '৳' + money(trade.price) : '—'"></span></div>
                            <div class="pos-bs-grand"><span>{{ __('sales::counter.trade_buy_due') }}</span><b x-text="'৳' + money(trade.price || 0)"></b></div>
                        </div>
                        <div class="pos-note is-a" x-show="tradeNeedsPin" x-cloak>
                            <x-ui.icon name="lock" :size="18" />
                            <span x-text="@js(__('sales::counter.buy_needs_manager', ['amount' => '__A__'])).replace('__A__', money(trade.price || 0))"></span>
                        </div>
                        <div class="pos-buyrow" x-show="tradeNeedsPin" x-cloak>
                            <label class="pos-buyf"><span>{{ __('sales::counter.trade_approver') }} <i class="pos-req">*</i></span>
                                <select class="pos-buyin" x-model="trade.approver_id" x-ref="buyApprover">
                                    <option value="">{{ __('sales::counter.trade_approver_pick') }}</option>
                                    @foreach ($witnesses as $w)
                                        <option value="{{ $w->id }}">{{ $w->name }}</option>
                                    @endforeach
                                </select></label>
                            <label class="pos-buyf"><span>{{ __('sales::counter.trade_pin') }} <i class="pos-req">*</i></span>
                                <input type="password" class="pos-buyin" x-model="trade.approver_pin" inputmode="numeric" autocomplete="new-password" maxlength="12"></label>
                        </div>
                        <span class="pos-buylbl">{{ __('sales::counter.buy_pay_how') }}</span>
                        <div class="pos-tenders is-four" role="group" aria-label="{{ __('sales::counter.buy_pay_how') }}">
                            <button type="button" @click="buyPayBy('cash')" :aria-pressed="buy.pay_by === 'cash' ? 'true' : 'false'"><x-ui.icon name="cash" :size="18" /> {{ __('sales::counter.buy_pay_cash') }}</button>
                            <button type="button" @click="buyPayBy('mfs')" :aria-pressed="buy.pay_by === 'mfs' ? 'true' : 'false'" :aria-disabled="groupMethods('mfs').length ? 'false' : 'true'">
                                <x-ui.icon name="mobile" :size="18" /> <span class="pos-t2"><b>MFS</b><small>{{ __('sales::counter.tender_mfs_sub') }}</small></span></button>
                            <button type="button" @click="buyPayBy('bank')" :aria-pressed="buy.pay_by === 'bank' ? 'true' : 'false'" :aria-disabled="groupMethods('bank').length ? 'false' : 'true'"><x-ui.icon name="bank" :size="18" /> {{ __('sales::counter.buy_pay_bank') }}</button>
                            <button type="button" @click="buyPayBy('credit')" :aria-pressed="buy.pay_by === 'credit' ? 'true' : 'false'"><x-ui.icon name="swap" :size="18" /> {{ __('sales::counter.buy_pay_credit') }}</button>
                        </div>
                        <div class="pos-buyrow" x-show="buy.pay_by === 'mfs' || buy.pay_by === 'bank'" x-cloak>
                            <label class="pos-buyf"><span>{{ __('sales::counter.buy_pay_which') }} <i class="pos-req">*</i></span>
                                <select class="pos-buyin" x-model="buy.pay_method_id">
                                    <template x-for="m in buyMethods" :key="m.id"><option :value="m.id" x-text="m.label"></option></template>
                                </select></label>
                            <label class="pos-buyf"><span>{{ __('sales::counter.buy_pay_ref') }} <i class="pos-req">*</i></span>
                                <input type="text" class="pos-buyin tabular-nums" x-model="buy.pay_ref" autocomplete="off" spellcheck="false" maxlength="60"></label>
                        </div>
                        <div class="pos-split">
                            <span x-text="buySplitText"></span><b x-text="'৳' + money(trade.price || 0)"></b>
                            <span x-show="buy.pay_by !== 'cash'">{{ __('sales::counter.buy_split_drawer') }}</span><b x-show="buy.pay_by !== 'cash'">৳0</b>
                        </div>
                        <p class="pos-note is-t"><x-ui.icon name="inventory" :size="18" /><span>{{ __('sales::counter.buy_stock_note') }}</span></p>
                        {{-- ⓘ PIN আর MFS/ব্যাংকের ঘর খুললে কলাম ১০৮০-তে ধরে না — মোট আর বোতাম নিচে আটকে থাকে, মাঝখান সরে (CO, ১৮ ডিসেম্বর ২০২৬) --}}
                        {{-- ⭐ মোবাইলে পাঠানো পুরনো কেনা — কয়েক সেকেন্ড পরপর অবস্থা; সই এলে "টাকা দিন", ফেরালে বাতিল (কিছুই নড়েনি) --}}
                        @if ($buyWaitUrl ?? null)
                            <div class="pos-bwait">
                                <p class="pos-apwait tabular-nums" role="status" aria-live="polite" data-url="{{ $buyWaitUrl }}"
                                   data-waiting="{{ __('sales::counter.ap_waiting') }}" data-waiting-to="{{ __('sales::counter.ap_waiting_to', ['who' => ':who', 't' => ':t']) }}"
                                   data-ready="{{ __('sales::counter.bw_ready') }}" data-late="{{ __('sales::counter.ap_late') }}"
                                   x-init="watchBuyApproval($el)" :class="'is-' + bwState" x-text="bwText"></p>
                                {{-- ⛔ ফর্মটা বিলের ফর্মের বাইরে (trade.blade, #pos-buyfinish) — ভেতরে বসালে ব্রাউজার ভেতরের <form> ফেলে দেয় --}}
                                <button type="submit" form="pos-buyfinish" class="pos-paybtn is-buy" x-show="bwState === 'ready' || bwState === 'rejected'" x-cloak>
                                    <span x-text="bwState === 'ready' ? @js(__('sales::counter.bw_pay')) : @js(__('sales::counter.bw_close'))"></span>
                                </button>
                            </div>
                        @endif
                        <div class="pos-buyfoot">
                        @if ($buyPhoneOn ?? false)
                            <button type="button" class="pos-bphone" x-show="buyWaitsApproval" x-cloak :disabled="! buyPhoneReady" @click="buyToPhone()">
                                <x-ui.icon name="mobile" :size="18" /> {{ __('sales::counter.bw_send') }}
                            </button>
                        @endif
                        {{-- ⓘ ম্যানেজার লাগলে আর PIN বাকি — ধূসর "অনুমোদন চান", চাপলে PIN-এর ঘরে (নমুনা s4) --}}
                        <button type="button" class="pos-paybtn is-buy" :class="buyWaitsApproval ? 'is-wait' : ''" :disabled="! buyReady && ! buyWaitsApproval" @click="buyNow()">
                            <span x-text="buyWaitsApproval ? @js(__('sales::counter.buy_ask_approval')) : @js(__('sales::counter.trade_buy_btn'))"></span>
                            <span><b x-text="'৳' + money(trade.price || 0)"></b><kbd>F9</kbd></span>
                        </button>
                        </div>
                    </div>
                @endif
                @include('sales::pos.partials.counter-pops')
            </section>
