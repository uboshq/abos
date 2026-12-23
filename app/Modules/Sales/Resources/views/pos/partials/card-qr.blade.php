{{--
    ⭐ s10 · কার্ড মেশিন ও বাংলা QR — [[counter.blade.php]] থেকে হুবহু সরানো, যাতে পর্দা ১০০০ লাইনের নিচে থাকে ([[NoScreenGrowsPastAThousandLinesTest]]);
      মূল পাতার সব চলক @include দিয়ে আসে।
--}}
        {{--
            ⭐ s10 · কার্ড মেশিন ও বাংলা QR — নমুনা v2 (মালিকের ok, ১১ ডিসেম্বর ২০২৬)। পরিশোধে মেশিন-থাকা পদ্ধতি বা QR-থাকা পদ্ধতি বাছলে
            F9-এর পরে খোলে; এখানে শেষ হলে বিল নিজেই পাকা হয় ([[pos.js]] s10…)।
            ⓘ ক্যাশিয়ার অঙ্ক টাইপ করেন না — অঙ্ক সার্ভার মেশিনে পাঠায়; ⛔ কার্ড না গেলে বিল পাকা হয় না ([[CardChargeService::claim()]])।
        --}}
        <div x-show="s10.open" x-effect="panel($el, s10.open)" x-cloak class="pos-modal" @click.self="closeS10()">
            <div class="pos-dialog pos-s10" role="dialog" aria-modal="true" aria-labelledby="pos-s10-h">
                <div class="pos-s10-hd">
                    <x-ui.icon name="card" :size="20" />
                    <h2 id="pos-s10-h" class="tabular-nums" x-text="s10Title"></h2>
                    <button type="button" class="pos-fbtn" @click="closeS10()">{{ __('sales::counter.close') }} · Esc</button>
                </div>
                <div class="pos-s10-bd">
                    {{-- বাঁয়ে: কার্ড — ব্যাংকের মেশিনে --}}
                    <section class="pos-s10-col" :class="isS10Side('card') ? 'is-on' : 'is-off'" aria-labelledby="pos-s10-card">
                        <h3 id="pos-s10-card"><x-ui.icon name="card" :size="18" /> {{ __('sales::counter.s10_card') }} <small>{{ __('sales::counter.s10_card_btn') }}</small></h3>
                        <div class="pos-opts" role="group" aria-label="{{ __('sales::counter.s10_machine') }}" x-show="s10Terminals.length > 0">
                            <template x-for="t in s10Terminals" :key="t.id">
                                <button type="button" @click="pickS10Terminal(t.id)" :aria-pressed="isS10Terminal(t.id) ? 'true' : 'false'" x-text="t.name"></button>
                            </template>
                        </div>
                        <ol class="pos-s10-steps tabular-nums">
                            <li :class="s10StepClass(1)"><span x-text="s10.charge ? s10SentText : @js(__('sales::counter.s10_step_send'))"></span></li>
                            <li :class="s10StepClass(2)"><b>{{ __('sales::counter.s10_step_card') }}</b></li>
                            <li :class="s10StepClass(3)">{{ __('sales::counter.s10_step_done') }}</li>
                        </ol>
                        <p class="pos-note is-b"><x-ui.icon name="verified" :size="16" /> <span>{{ __('sales::counter.s10_no_typing') }}</span></p>
                        <button type="button" class="pos-btn is-pri" x-show="! s10.charge" @click="s10Send()" :disabled="s10.busy || ! s10.terminal">{{ __('sales::counter.s10_send') }}</button>
                        {{-- মেশিন সাড়া না দিলে — হাতে অনুমোদন নম্বর (স্লিপ থেকে); সংযুক্ত মেশিনে ম্যানেজারের PIN --}}
                        <div class="pos-s10-hand" x-show="s10ByHandOpen" x-cloak>
                            <span class="pos-buylbl">{{ __('sales::counter.s10_by_hand') }} <em class="pos-s10-em">{{ __('sales::counter.s10_by_hand_em') }}</em></span>
                            <div class="pos-s10-row">
                                <input type="text" x-model="s10.code" inputmode="numeric" autocomplete="off" maxlength="12" placeholder="{{ __('sales::counter.s10_code_ph') }}" aria-label="{{ __('sales::counter.s10_code') }}">
                                <input type="text" x-model="s10.last4" inputmode="numeric" autocomplete="off" maxlength="4" placeholder="{{ __('sales::counter.s10_last4') }}" aria-label="{{ __('sales::counter.s10_last4') }}">
                            </div>
                            <div class="pos-s10-row" x-show="s10NeedsManager">
                                @if ($overriders->isEmpty())
                                    <p role="alert">{{ __('sales::counter.override_nobody') }}</p>
                                @endif
                                <select x-model="s10.approver" aria-label="{{ __('sales::counter.trade_approver') }}">
                                    <option value="">{{ __('sales::counter.trade_approver_pick') }}</option>
                                    @foreach ($overriders as $w)
                                        <option value="{{ $w->id }}">{{ $w->name }}</option>
                                    @endforeach
                                </select>
                                <input type="password" x-model="s10.pin" inputmode="numeric" autocomplete="new-password" maxlength="12" aria-label="{{ __('sales::counter.trade_pin') }}" placeholder="{{ __('sales::counter.trade_pin') }}">
                            </div>
                            <button type="button" class="pos-btn" @click="s10ByHand()" :disabled="s10.busy">{{ __('sales::counter.s10_by_hand_go') }}</button>
                        </div>
                        <p class="pos-hint">{{ __('sales::counter.s10_link_note') }}</p>
                    </section>
                    {{-- ডানে: ব্যাংক বা MFS — বাংলা QR --}}
                    <section class="pos-s10-col" :class="isS10Side('qr') ? 'is-on' : 'is-off'" aria-labelledby="pos-s10-qr">
                        <h3 id="pos-s10-qr"><x-ui.icon name="scan" :size="18" /> {{ __('sales::counter.s10_qr') }} <small>{{ __('sales::counter.s10_qr_btn') }}</small></h3>
                        {{-- ⭐ কোন হিসাবে জমা · কীভাবে এল (নমুনা v2 s10) --}}
                        <div class="pos-s10-pick" x-show="isS10Side('qr')">
                            <span class="pos-buylbl">{{ __('sales::counter.s10_account') }}</span>
                            <div class="pos-opts" role="group" aria-label="{{ __('sales::counter.s10_account') }}">
                                <template x-for="m in s10Accounts" :key="m.id">
                                    <button type="button" @click="pickS10Account(m.id)" :aria-pressed="isS10Account(m.id)" x-text="m.label"></button>
                                </template>
                            </div>
                        </div>
                        <div class="pos-s10-pick" x-show="isS10Side('qr')">
                            <span class="pos-buylbl">{{ __('sales::counter.s10_how') }}</span>
                            <div class="pos-opts" role="group" aria-label="{{ __('sales::counter.s10_how') }}">
                                @foreach (['qr', 'paybill', 'transfer'] as $how)
                                    <button type="button" @click="pickS10How(@js($how))" :aria-pressed="s10HowIs(@js($how))" :aria-disabled="s10HowOff(@js($how))">{{ __('sales::counter.s10_how_'.$how) }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="pos-s10-qrbox tabular-nums" x-show="s10IsQrHow">
                            <img class="pos-s10-qrimg" :src="s10.qrSvg" alt="{{ __('sales::counter.qr_title') }}" x-show="s10.qrSvg !== ''">
                            <div>
                                <span>{{ __('sales::counter.s10_qr_set') }}</span>
                                <b x-text="s10AmountText"></b>
                                <span x-text="s10BillNo"></span>
                                <small class="pos-pill">{{ __('sales::counter.s10_qr_display') }}</small>
                            </div>
                        </div>
                        <p class="pos-alert" role="alert" x-show="s10.qrError !== ''" x-text="s10.qrError" x-cloak></p>
                        <ol class="pos-s10-steps" x-show="s10IsQrHow">
                            <li class="is-now"><b>{{ __('sales::counter.s10_qr_step1') }}</b></li>
                            <li>{{ __('sales::counter.s10_qr_step2') }}</li>
                        </ol>
                        <div class="pos-s10-hand" x-show="isS10Side('qr')">
                            <span class="pos-buylbl">{{ __('sales::counter.s10_qr_ref') }} <em class="pos-s10-em">{{ __('sales::counter.s10_qr_ref_em') }}</em></span>
                            <div class="pos-s10-row">
                                <input type="text" x-model="s10.qrRef" autocomplete="off" spellcheck="false" maxlength="60" placeholder="{{ __('sales::counter.s10_qr_ref_ph') }}" aria-label="{{ __('sales::counter.s10_qr_ref') }}" @keydown.enter.prevent="s10QrDone()">
                                <button type="button" class="pos-btn is-pri" @click="s10QrDone()">{{ __('sales::counter.s10_qr_done') }}</button>
                            </div>
                        </div>
                        <p class="pos-hint" x-show="! isS10Side('qr')">{{ __('sales::counter.s10_qr_off') }}</p>
                    </section>
                </div>
                <p class="pos-alert" role="alert" x-show="s10.error !== ''" x-text="s10.error" x-cloak></p>
                <div class="pos-dlgf">
                    <span class="pos-hint">{{ __('sales::counter.s10_foot') }}</span>
                    <button type="button" class="pos-btn" @click="closeS10()">{{ __('sales::counter.s10_other_way') }}</button>
                    <span class="pos-btn is-pri is-wait" x-show="s10Status === 'sent'" x-cloak>{{ __('sales::counter.s10_waiting') }} <kbd>Esc = {{ __('sales::counter.s10_stop') }}</kbd></span>
                </div>
            </div>
        </div>
