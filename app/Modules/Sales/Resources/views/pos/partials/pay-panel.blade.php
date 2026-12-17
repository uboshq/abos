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
                        <table class="pos-ctable tabular-nums">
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
                            <input type="tel" x-ref="custNewPhone" x-model="custNewPhone" maxlength="32" inputmode="tel" autocomplete="off" @keydown.ctrl.enter.prevent="saveNewCustomer()"></label>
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
                                <input type="date" x-model="custNewBirth"></label>
                            <label class="pos-cf"><span class="pos-cfl">{{ __('sales::counter.cust_f_email') }}</span>
                                <input type="email" x-model="custNewEmail" maxlength="191" autocomplete="off"></label>
                        </div>
                        <label class="pos-cf"><span class="pos-cfl">{{ __('sales::counter.cust_f_address') }} <small>{{ __('sales::counter.cust_f_address_hint') }}</small></span>
                            <input type="text" x-model="custNewAddress" maxlength="500" autocomplete="off"></label>
                        <p class="pos-cerr" role="alert" x-show="custNewError" x-text="custNewError"></p>
                        <button type="button" class="pos-cgo" @click="saveNewCustomer()" :disabled="custNewBusy">{{ __('sales::counter.cust_new_save') }} <kbd>Ctrl+Enter</kbd></button>
                    </div>
                    @endcan
                </div>
                </div>
                </div>
                {{-- ⓘ বিক্রয়কর্মী এখন টপ বারের হলুদ ঘরে ([[top-bar]]) --}}
                <div x-show="fulfil === 'delivery'" x-cloak class="pos-deliver">
                    <label for="pos-deliver-addr">{{ __('sales::counter.deliver_address') }}</label>
                    <textarea id="pos-deliver-addr" name="delivery_address" rows="2" maxlength="500" autocomplete="street-address"
                              :required="fulfil === 'delivery'" :disabled="fulfil !== 'delivery'">{{ old('delivery_address') }}</textarea>
                    <label for="pos-deliver-phone">{{ __('sales::counter.deliver_phone') }}</label>
                    <input id="pos-deliver-phone" type="tel" name="delivery_phone" maxlength="30" inputmode="tel" autocomplete="tel"
                           value="{{ old('delivery_phone') }}" :disabled="fulfil !== 'delivery'">
                </div>

                {{-- ⓘ কার্টে কয়টা আর গ্রাহক এখন টপ বারে — ডানে দুইবার নয় (মালিক, ১৭ ডিসেম্বর ২০২৬) --}}
                <dl class="pos-tot tabular-nums" aria-label="{{ __('sales::counter.sum_title') }}">
                    <div class="is-sub"><dt><span x-show="mode !== 'swap'">{{ __('sales::counter.subtotal') }} <small>{{ __('sales::counter.subtotal_hint') }}</small></span><span x-show="mode === 'swap'" x-cloak>{{ __('sales::counter.swap_new_goods') }}</span></dt><dd x-text="'৳' + money(grossSum)"></dd></div>
                    <div class="is-muted"><dt x-text="@js(__('sales::counter.offers_off', ['n' => '__N__'])).replace('__N__', offerLines)"></dt><dd x-text="(offersOff > 0 ? '−' : '') + '৳' + money(offersOff)"></dd></div>
                    <div class="is-muted"><dt>{{ __('sales::counter.discount_row') }}</dt><dd x-text="(manualOff > 0 ? '−' : '') + '৳' + money(manualOff)"></dd></div>
                    @if ($roundingOn)
                        <div class="is-muted">
                            <dt><label for="rounding">{{ __('sales::field.rounding') }}</label></dt>
                            <dd class="pos-round">
                                <select x-model="roundingSign" aria-label="{{ __('sales::field.rounding') }}"><option value="+">+</option><option value="-">−</option></select>
                                <input id="rounding" type="number" step="0.01" min="0" x-model="roundingInput" inputmode="decimal" autocomplete="off">
                                <input type="hidden" name="rounding_amount" :value="roundingValue">
                            </dd>
                        </div>
                    @else
                        <div class="is-muted"><dt>{{ __('sales::field.rounding') }}</dt><dd>৳0</dd></div>
                    @endif
                    <div class="is-trade" x-show="giftCredit > 0" x-cloak><dt>{{ __('pos::gift.row') }}</dt><dd x-text="'−৳' + money(giftCredit)"></dd></div>
                    {{-- ⭐ বদল — পুরনো ফোনের দাম বিল থেকে বাদ --}}
                    <div class="is-trade is-tin" x-show="mode === 'swap'" x-cloak><dt>{{ __('sales::counter.swap_old_price') }}</dt><dd x-text="(tradeCredit > 0 ? '−' : '') + '৳' + money(tradeCredit)"></dd></div>
                    {{-- ⭐ করযোগ্য মূল্য · ভ্যাট (অন্তর্ভুক্ত) · পয়েন্টে বাদ · বাকি থাকবে — নমুনা v2 s1-এর চার জোড়ার ঘর।
                         ⓘ ভ্যাটের অঙ্ক পর্দা গোনে না, সার্ভার বিল বসানোর একই হিসাবে বলে ([[BillSplit::taxes()]]) --}}
                    <div class="pos-tx" x-show="mode === 'sale'" data-pos-tx>
                        <dt>{{ __('sales::counter.split_taxable') }}</dt><dd x-text="split ? '৳' + money(split.taxable) : '—'"></dd>
                        <dt>{{ __('sales::counter.tx_vat_in') }}</dt><dd x-text="split ? '৳' + money(split.vat) : '—'"></dd>
                        <dt>{{ __('sales::counter.tx_points') }}</dt><dd x-text="'৳' + money(pointsTaka)"></dd>
                        <dt>{{ __('sales::counter.tx_due_later') }}</dt><dd x-text="'৳' + money(dueLater)"></dd>
                    </div>
                </dl>

                {{-- ⭐ পয়েন্ট খরচ — নামের ক্রেতার ব্যালান্স থেকে, আর এই বিলে কত জমবে --}}
                <div class="pos-points tabular-nums" x-show="pointsCanSpend || pointsWillEarn || pointsBlocked" x-cloak>
                    <label class="pos-field-row" x-show="pointsCanSpend">{{ __('sales::counter.points_spend') }}
                        <input type="number" name="points" min="0" step="1" inputmode="numeric" autocomplete="off" x-model="pointsInput"
                               :max="pointsInfo ? pointsInfo.points : 0" :disabled="!pointsCanSpend">
                    </label>
                    <p class="pos-hint" x-show="pointsWillEarn"
                       x-text="pointsInfo ? @js(__('sales::counter.points_earn', ['points' => '__E__'])).replace('__E__', qty(pointsInfo.earn)) : ''"></p>
                    {{-- ⛔ হাতের এক্সট্রা ছাড় সেটিংয়ের সীমা ছাড়িয়েছে — এই বিলে পয়েন্ট নেই (মালিক, ১৫ ডিসেম্বর ২০২৬) --}}
                    <p class="pos-hint text-(--color-danger) font-semibold" role="status" x-show="pointsBlocked" data-points-blocked>{{ __('sales::counter.points_blocked') }}</p>
                </div>

                {{-- ⭐ বান্ডল/কম্বো — কার্টে যে সেট-অফার খাটে, চাপলে বিল থেকে বাদ; সার্ভার আবার দেখে বসায় ([[CounterOffers::bundleQuote()]]) --}}
                <div class="pos-bundles" x-show="hasBundles" x-cloak>
                    <p class="pos-hint">{{ __('sales::counter.bundles') }}</p>
                    <div class="flex flex-wrap gap-1">
                        <template x-for="b in bundleChoices" :key="b.id">
                            <button type="button" class="pos-offer" :aria-pressed="isBundleOn(b) ? 'true' : 'false'" @click="toggleBundle(b)" x-text="bundleLabel(b)"></button>
                        </template>
                    </div>
                    <template x-for="id in bundlesChosen" :key="id">
                        <input type="hidden" name="bundles[]" :value="id">
                    </template>
                </div>

                {{-- ⓘ বদলের পুরনো ফোনের কার্ড এখানে আর নেই — বাঁয়ের নিজের কলামে (নমুনা s3, ১৮ ডিসেম্বর ২০২৬) --}}
                {{-- ⭐ গিফট কার্ড / স্টোর ক্রেডিট — নম্বর → ব্যালান্স → এই বিলে কত (১৮ ডিসেম্বর ২০২৬) --}}
                <div class="pos-giftcard">
                    <button type="button" class="pos-giftcard-toggle" @click="giftOpen = !giftOpen" :aria-expanded="giftOpen ? 'true' : 'false'">
                        <span>{{ __('pos::gift.tender') }}</span>
                        <b class="tabular-nums" x-show="giftCredit > 0" x-cloak x-text="'−৳' + money(giftCredit)"></b>
                    </button>
                    <div class="pos-giftcard-body" x-show="giftOpen" x-cloak>
                        <div class="pos-giftcard-row">
                            <input type="text" x-model="giftCode" placeholder="{{ __('pos::gift.code_ph') }}" autocomplete="off" inputmode="numeric" aria-label="{{ __('pos::gift.code_ph') }}" @keydown.enter.prevent="checkGift()">
                            <button type="button" @click="checkGift()">{{ __('pos::gift.check') }}</button>
                        </div>
                        <p class="pos-hint tabular-nums" x-show="giftBalance > 0" x-cloak><span>{{ __('pos::gift.balance') }}: </span><b x-text="'৳' + money(giftBalance)"></b></p>
                        <p class="pos-alert" role="status" x-show="giftMsg !== ''" x-cloak x-text="giftMsg"></p>
                        <label class="pos-giftcard-row" x-show="giftBalance > 0" x-cloak><span>{{ __('pos::gift.use') }}</span>
                            <input type="number" min="0" step="0.01" x-model="giftAmount" inputmode="decimal" class="tabular-nums">
                            <button type="button" @click="clearGift()">{{ __('pos::gift.remove') }}</button>
                        </label>
                    </div>
                </div>
                <p class="pos-alert" role="status" x-show="tradeOver" x-cloak>{{ __('sales::counter.trade_over') }}</p>
                <div class="pos-grand tabular-nums"><span x-text="mode === 'swap' ? @js(__('sales::counter.swap_customer_pays')) : @js(__('sales::counter.grand_due'))">{{ __('sales::counter.grand_due') }}</span><b x-text="'৳' + money(total)"></b></div>
                {{-- ⭐ আপনার সাশ্রয় — দিতে হবের ঠিক নিচে, কমলা খোপে; রসিদেও ছাপা হয় (মালিক, ১১ ডিসেম্বর ২০২৬) --}}
                <div class="pos-savebox tabular-nums" x-show="saving > 0" x-cloak>
                    <span>{{ __('sales::counter.save_box') }}</span><b x-text="'৳' + money(saving)"></b>
                </div>
                {{-- ⭐ EMI বাছা থাকলে পট্টি — "ব্যাংক কিস্তি (EMI) · প্ল্যান · কার্ডে" আর হলুদ "EMI বাছা" (নমুনা v2 s1) --}}
                <div class="pos-opt" x-show="emiChosen !== null" x-cloak data-pos-emi-strip>
                    <x-ui.icon name="card" :size="18" />
                    <span><b>{{ __('sales::counter.emi_strip') }}</b> · <span x-text="emiChosen ? emiChosen.label : ''"></span> · {{ __('sales::counter.emi_on_card') }}</span>
                    <span class="pos-tag is-warn">{{ __('sales::counter.emi_picked') }}</span>
                </div>
                {{-- ⭐ বিলের ভাগ — পণ্যের ভাগ ধরে যোগফল, তার নিচে করযোগ্য মূল্য আর ভ্যাট (মালিকের অ্যাপোলো তালিকার ১১; [[BillSplit]]) --}}
                <div class="pos-split tabular-nums" x-show="splitGroups.length > 0" x-cloak data-pos-split>
                    <template x-for="g in splitGroups" :key="g.name">
                        <span class="pos-split-g"><span x-text="g.name"></span> <b x-text="'৳' + money(g.amount)"></b></span>
                    </template>
                    {{-- ⓘ করযোগ্য মূল্য আর ভ্যাট এখন ওপরের মোটের ঘরে (নমুনা v2 s1) — এখানে দুবার নয় --}}
                </div>

                <div class="pos-tenders is-six" role="group" aria-label="{{ __('sales::counter.tenders_how') }}">
                    <button type="button" @click="chooseGroup('cash')" :aria-pressed="isGroup('cash') ? 'true' : 'false'">
                        <x-ui.icon name="cash" :size="18" /> {{ __('sales::counter.tender_cash') }}
                    </button>
                    @foreach (['card' => 'card', 'mfs' => 'mobile', 'bank' => 'bank'] as $g => $icon)
                        @if ($hasGroup($g))
                            <button type="button" @click="chooseGroup('{{ $g }}')" :aria-pressed="isGroup('{{ $g }}') ? 'true' : 'false'">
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
                    <button type="button" @click="chooseGroup('credit')" :aria-pressed="isGroup('credit') ? 'true' : 'false'">
                        <x-ui.icon name="book" :size="18" /> {{ __('sales::counter.tender_credit') }}
                    </button>
                    {{-- ⭐ EMI — কার্ডে কিস্তি; প্ল্যান না থাকলে নিভে থাকে, কারণসহ (মালিক, ১৭ ডিসেম্বর ২০২৬) --}}
                    <button type="button" data-pos-emi @click="chooseGroup('emi')" :aria-pressed="isGroup('emi') ? 'true' : 'false'"
                            :aria-disabled="hasEmi ? 'false' : 'true'" :title="hasEmi ? '' : @js(__('sales::counter.emi_none'))">
                        <x-ui.icon name="emi" :size="18" /> EMI
                    </button>
                </div>
                {{-- ⭐ EMI-র প্ল্যান — ব্যাংক × মেয়াদ; বিলের অঙ্ক প্ল্যানের ন্যূনতমের নিচে হলে প্ল্যানটা নিভে থাকে --}}
                <div class="pos-prov" role="group" aria-label="{{ __('sales::counter.emi_which') }}" x-show="isGroup('emi')" x-cloak data-pos-emi-plans>
                    <template x-for="pl in emiPlans" :key="pl.id">
                        <button type="button" @click="useEmi(pl.id)" :aria-pressed="isEmi(pl.id) ? 'true' : 'false'"
                                :aria-disabled="emiFits(pl) ? 'false' : 'true'" x-text="pl.label"></button>
                    </template>
                </div>
                <p class="pos-hint" role="status" x-show="isGroup('emi') && emiNote" x-text="emiNote" x-cloak data-pos-emi-note></p>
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

                {{-- ⭐ হাতের বিল পরে তোলা — হাতের নম্বর আর আসল তারিখ (৭ দিন পর্যন্ত পেছনে) --}}
                <div class="pos-mbill" x-show="manualOn" x-cloak data-pos-manual>
                    <b>{{ __('sales::counter.mb_btn') }}</b>
                    <div class="pos-cbrow">
                        <input type="text" name="manual[no]" maxlength="40" autocomplete="off" x-model="manualNo" x-ref="manualNo" placeholder="{{ __('sales::counter.mb_hand_no') }}" aria-label="{{ __('sales::counter.mb_hand_no') }}">
                        <input type="date" name="manual[date]" x-model="manualDate" :min="manualMin" :max="manualMax" aria-label="{{ __('sales::counter.mb_date') }}">
                    </div>
                    <button type="button" class="pos-btn" @click="toggleManual()">{{ __('sales::counter.cb_clear') }}</button>
                </div>

                {{-- ⭐ ওষুধের বিল — ডাক্তার, রোগী, প্রেসক্রিপশনের ছবি (অ্যাপোলোর হলুদ ঘর; কেবল ফার্মেসি-ধরনে) --}}
                <div class="pos-rxbox" x-show="features.doctor" x-cloak data-pos-rx>
                    <div class="pos-cbrow">
                        <input type="text" name="rx[doctor]" maxlength="120" autocomplete="off" x-model="rxDoctor" placeholder="{{ __('sales::counter.rx_doctor') }}" aria-label="{{ __('sales::counter.rx_doctor') }}">
                        <input type="text" name="rx[patient]" maxlength="120" autocomplete="off" placeholder="{{ __('sales::counter.rx_patient') }}" aria-label="{{ __('sales::counter.rx_patient') }}">
                    </div>
                    <label class="pos-rxphoto" :class="rxPhoto ? 'is-on' : ''">
                        <input type="file" name="rx_photo" accept="image/*,application/pdf" capture="environment" class="sr-only" @change="rxPicked($event)">
                        <b>ⓟ</b> <span x-text="rxPhotoLabel"></span>
                    </label>
                    {{-- ⭐ আবার কেনার SMS — কত দিন পরে (ফাঁকা = পাঠাবে না); নম্বর ফাঁকা হলে গ্রাহকের নিজের --}}
                    <div class="pos-cbrow" x-show="features.refill" x-cloak data-pos-refill>
                        <input type="number" name="refill[days]" min="1" max="180" step="1" inputmode="numeric" placeholder="{{ __('sales::counter.refill_days') }}" aria-label="{{ __('sales::counter.refill_days') }}">
                        <input type="tel" name="refill[phone]" maxlength="20" autocomplete="off" placeholder="{{ __('sales::counter.refill_phone') }}" aria-label="{{ __('sales::counter.refill_phone') }}">
                    </div>
                </div>

                {{-- ⭐ কোম্পানির বিল — বিলের পুরো বা অংশ কোম্পানির হিসাবে (অ্যাপোলোর Corporate Billing, ১৮ ডিসেম্বর ২০২৬) --}}
                <div class="pos-cbill" x-show="features.company_bill" x-cloak data-pos-cbill>
                    <button type="button" class="pos-cbtn" @click="toggleCompanyBill()" :aria-expanded="cb.open ? 'true' : 'false'" :class="cb.on ? 'is-on' : ''">
                        <span>{{ __('sales::counter.cb_btn') }}</span><small x-text="cbSummary"></small>
                    </button>
                    <div class="pos-cbbox" x-show="cb.open" x-cloak>
                        <select x-model="cb.id" aria-label="{{ __('sales::counter.cb_company') }}">
                            <option value="">{{ __('sales::counter.cb_company') }}</option>
                            <template x-for="c in corpList" :key="c.id"><option :value="c.id" x-text="c.name"></option></template>
                        </select>
                        <input type="text" x-model="cb.name" maxlength="120" autocomplete="off" placeholder="{{ __('sales::counter.cb_name') }}" aria-label="{{ __('sales::counter.cb_name') }}">
                        <div class="pos-cbrow">
                            <input type="tel" x-model="cb.phone" maxlength="20" autocomplete="off" placeholder="{{ __('sales::counter.cb_phone') }}" aria-label="{{ __('sales::counter.cb_phone') }}">
                            <input type="text" x-model="cb.ref" maxlength="60" autocomplete="off" placeholder="{{ __('sales::counter.cb_ref') }}" aria-label="{{ __('sales::counter.cb_ref') }}">
                        </div>
                        <div class="pos-cbrow">
                            <button type="button" @click="cbFull()" :aria-pressed="cbIsFull ? 'true' : 'false'">{{ __('sales::counter.cb_full') }}</button>
                            <button type="button" @click="cbPart()" :aria-pressed="cbIsPart ? 'true' : 'false'">{{ __('sales::counter.cb_part') }}</button>
                            <input type="number" step="0.01" min="0" inputmode="decimal" x-show="cbIsPart" x-model="cb.share" placeholder="{{ __('sales::counter.cb_share') }}" aria-label="{{ __('sales::counter.cb_share') }}">
                        </div>
                        <p class="pos-hint is-r" role="alert" x-show="cb.error !== ''" x-text="cb.error"></p>
                        <div class="pos-cbrow">
                            <button type="button" class="pos-btn is-pri" @click="applyCompanyBill()">{{ __('sales::counter.cb_apply') }}</button>
                            <button type="button" class="pos-btn" x-show="cb.on" @click="clearCompanyBill()">{{ __('sales::counter.cb_clear') }}</button>
                        </div>
                    </div>
                    <template x-if="cb.on">
                        <div>
                            <input type="hidden" name="company_bill[name]" :value="cb.name">
                            <input type="hidden" name="company_bill[phone]" :value="cb.phone">
                            <input type="hidden" name="company_bill[ref]" :value="cb.ref">
                        </div>
                    </template>
                </div>

                <div class="pos-paid">
                    <label for="paid">{{ __('sales::counter.paid') }}</label>
                    <input id="paid" name="paid" type="number" step="0.01" min="0" inputmode="decimal" x-model="paid" x-ref="paid" autocomplete="off"
                           @keydown.enter.prevent="pay()" class="tabular-nums">
                    <p class="pos-change tabular-nums" x-show="change > 0" x-cloak>
                        <span>{{ __('sales::counter.change') }}</span><b x-text="'৳' + money(change)"></b>
                    </p>
                </div>

                @if ($awaitingApproval)
                    <div class="pos-approve">
                        <p>{{ __('sales::message.pos_needs_approval') }}</p>
                        <input type="email" name="approver_email" autocomplete="off" spellcheck="false" value="{{ old('approver_email') }}"
                               placeholder="{{ __('sales::field.approver_email') }}" aria-label="{{ __('sales::field.approver_email') }}">
                        <input type="password" name="approver_password" autocomplete="new-password"
                               placeholder="{{ __('sales::field.approver_password') }}" aria-label="{{ __('sales::field.approver_password') }}">
                    </div>
                @endif

                {{-- ⭐ রসিদের কথা — প্রতিটা IMEI/সিরিয়াল আর ওয়ারেন্টির শেষ তারিখ ছাপা হয় (কেবল নম্বর-রাখা পণ্য থাকলে) --}}
                <p class="pos-note" x-show="hasTracked && mode !== 'swap'" x-cloak><x-ui.icon name="verified" :size="18" /><span>{{ __('sales::counter.receipt_note') }}</span></p>
                {{-- ⭐ MFS-এর সবুজ নোট — কেবল যখন কোনো পদ্ধতিতে ব্যাংকের বাংলা QR রাখা (s10/s14 সেই পথেই চলে) --}}
                <p class="pos-note is-g" x-show="hasQr && mode === 'sale'" x-cloak data-pos-mfs-note><x-ui.icon name="scan" :size="18" /><span>{!! __('sales::counter.mfs_note') !!}</span></p>

                {{-- ⭐ বদল — ক্যাশিয়ারের সীমা (হলুদ) আর কী ছাপা হবে (নীল), নমুনা s3 --}}
                <p class="pos-note is-a pos-swapn" x-show="mode === 'swap'" x-cloak>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg><span x-text="swapLimitText"></span></p>
                <p class="pos-note is-b pos-swapn" x-show="mode === 'swap'" x-cloak><x-ui.icon name="book" :size="18" /><span>{{ __('sales::counter.swap_print_note') }}</span></p>

                {{-- ⛔ নম্বর বাকি থাকলে পরিশোধ বন্ধ — F9 পিস বাছার পর্দা খোলে --}}
                <p id="pos-piece-lock" class="pos-alert" role="status" x-show="piecesMissing > 0" x-cloak>{{ __('sales::counter.piece_lock') }}</p>
                {{-- ⛔ নিয়ন্ত্রিত ওষুধ — প্রেসক্রিপশন (ডাক্তার বা ছবি) ছাড়া পরিশোধ বন্ধ ([[CounterRx]]) --}}
                <p class="pos-alert" role="alert" x-show="rxBlock && rxNeeded" x-cloak data-pos-rx-lock>{{ __('sales::counter.rx_needed') }}</p>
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
                        <div class="pos-calc" aria-label="{{ __('sales::counter.trade_buy_sum') }}">
                            <span x-text="@js(__('sales::counter.buy_rate', ['grade' => '__G__', 'model' => '__M__'])).replace('__G__', tradeGradeName || '—').replace('__M__', tradeModelName || '—')"></span>
                            <b x-text="tradeGuideText"></b>
                            <span class="is-t">{{ __('sales::counter.buy_shop_pays') }}</span><b class="is-t" x-text="'৳' + money(trade.price || 0)"></b>
                        </div>
                        <div class="pos-buyrow">
                            <label class="pos-buyf"><span>{{ __('sales::counter.buy_asked') }}</span>
                                <input type="number" min="0" step="0.01" inputmode="decimal" autocomplete="off" class="pos-buyin tabular-nums" x-model="buy.asked"></label>
                            <label class="pos-buyf"><span>{{ __('sales::counter.buy_agreed') }} <i class="pos-req">*</i></span>
                                <input type="number" min="0" step="0.01" inputmode="decimal" autocomplete="off" class="pos-buyin is-focus tabular-nums" x-model="trade.price"></label>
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
                        <div class="pos-buyfoot">
                        <div class="pos-grand is-out"><span>{{ __('sales::counter.trade_buy_due') }}</span><b x-text="'৳' + money(trade.price || 0)"></b></div>
                        {{-- ⓘ ম্যানেজার লাগলে আর PIN বাকি — ধূসর "অনুমোদন চান", চাপলে PIN-এর ঘরে (নমুনা s4) --}}
                        <button type="button" class="pos-paybtn is-buy" :class="buyWaitsApproval ? 'is-wait' : ''" :disabled="! buyReady && ! buyWaitsApproval" @click="buyNow()">
                            <span x-text="buyWaitsApproval ? @js(__('sales::counter.buy_ask_approval')) : @js(__('sales::counter.trade_buy_btn'))"></span>
                            <span><b x-text="'৳' + money(trade.price || 0)"></b><kbd>F9</kbd></span>
                        </button>
                        </div>
                    </div>
                @endif
                <p class="pos-today tabular-nums">{{ __('sales::counter.today') }}: ৳{{ Money::format($todaysTotal) }}</p>
            </section>
