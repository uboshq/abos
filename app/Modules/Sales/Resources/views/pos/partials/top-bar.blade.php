{{--
    ⭐ POS কাউন্টারের দুই সারির টপ বার — মালিকের ok করা নমুনা v2 (১৭ ডিসেম্বর ২০২৬, POS-গ্যাজেট-কাউন্টার-নমুনা-১১-ডিসেম্বর/নমুনা-v2-টপবার.html)।
    উপরে: কোম্পানির লোগো + বড় মোটা নাম, নিচে শাখা · গ্রাহক (চাপলে মাঝখানে খোঁজা/নতুনের পপআপ, F3) · ফোন নম্বর · পয়েন্ট · আইটেম ·
          হলুদ ঘরে বিক্রয়কর্মী আর বিক্রির ধরন · ডানে অনলাইন ও অফার চালু, লেনদেন নং, টার্মিনাল, নিজের ছবি (চাপলে বন্ধ/বেরোনো)।
    নিচে: তারিখ/সময়, শিফট, সদস্য, অনলাইন অর্ডার, বাকির সীমা।
    ⓘ বদল আর পুরনো কেনা "বিক্রির ধরন"-এ; ফেরত নিচের ডানের বোতামে (F8)। ওয়াইফাইয়ের চিহ্ন নেই।
    ⓘ বিক্রয়কর্মীর ঘর বিলের ফর্মের বাইরে, তাই `form=` দিয়ে সেই ফর্মেই জমা হয়।
--}}
@php
    $u = auth()->user();
    $company = $u?->currentCompany;
    $logo = $company?->logo_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($company->logo_path) : null;
    $logoBg = (string) app(\App\Core\Services\SettingsService::class)->get('pos.logo.background', 'white');
    // ⭐ বারের রং — "নিজের রং" হলে কেবল ঠিক #rrggbb (অন্য কিছু CSS-এ ঢোকে না); হালকা রঙে লেখা কালো (মালিক, ১৮ ডিসেম্বর ২০২৬)
    $barSettings = app(\App\Core\Services\SettingsService::class);
    $barOwn = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $barSettings->get('pos.bar.colour')) === 1
        ? strtolower((string) $barSettings->get('pos.bar.colour')) : null;
    $barLight = $barOwn !== null && (0.299 * hexdec(substr($barOwn, 1, 2)) + 0.587 * hexdec(substr($barOwn, 3, 2)) + 0.114 * hexdec(substr($barOwn, 5, 2))) > 170;
    $txn = $resumedId ? (\App\Modules\Sales\Models\SalesInvoice::query()->whereKey($resumedId)->value('document_no') ?? '—') : __('sales::counter.txn_new');
@endphp
<header class="pos-top" data-pos-top @if ($barOwn !== null) style="--pos-bar: {{ $barOwn }}" @endif @if ($barLight) data-pos-bar-light @endif>
    <div class="pos-top-r1">
        <span class="pos-top-co">
            @if ($logo)
                <img src="{{ $logo }}" alt="" class="pos-top-logo is-bg-{{ $logoBg }}">
            @else
                <span class="pos-top-logo is-text" aria-hidden="true">{{ mb_substr((string) $company?->name(), 0, 1) }}</span>
            @endif
            <span><b title="{{ $company?->name() }}">{{ $company?->name() }}</b><small class="pos-top-branch" data-pos-top-branch>{{ $u?->currentBranch?->name() }}</small></span>
        </span>
        <button type="button" class="pos-top-f is-cust" @click="focusCustomer()" :class="custOpen && 'is-on'" data-pos-top-customer
                title="{{ __('sales::counter.top_customer_tip') }}">
            <span class="pos-top-av" x-text="(custName || '?').trim().charAt(0)"></span>
            <span><small><span>{{ __('sales::counter.top_customer') }}</span><span aria-hidden="true"> ▾</span></small><b :title="custName" x-text="custName || @js(__('sales::counter.top_walkin'))"></b></span>
        </button>
        {{-- ⭐ উপরে শুধু "গ্রাহক" — রোগীর নাম প্রেসক্রিপশনের ছবির পাশে (মালিক, ১৭ ডিসেম্বর: ছবি দিলে ছবি, নয়তো রোগীর নাম) --}}
        <span class="pos-top-f"><small>{{ __('sales::counter.top_phone') }}</small><b class="tabular-nums" x-text="custPhone || '—'"></b></span>
        <span class="pos-top-f" x-show="mode !== 'buy'"><small>{{ __('sales::counter.points') }}</small><b class="tabular-nums" x-text="pointsInfo ? qty(pointsInfo.points) : '0'"></b></span>
        {{-- ⭐ নমুনা s4 — পুরনো কেনায় পয়েন্টের জায়গায় "বিক্রি · ৩য় বার" (এই বিক্রেতার আগের পুরনো কেনা + ১) --}}
        <span class="pos-top-f" x-show="mode === 'buy'" x-cloak data-pos-top-sold><small>{{ __('sales::counter.top_sold') }}</small><b class="tabular-nums" x-text="buySoldNth"></b></span>
        <span class="pos-top-f"><small>{{ __('sales::counter.cnt_items') }}</small><b class="tabular-nums" x-text="cartItems"></b></span>
        <span class="pos-top-yb">
            {{-- ⭐ ডাক্তারের নাম হলুদ ঘরে, বিক্রয়কর্মীর আগে (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
            {{-- ⭐ ডাক্তার — চাপলে গ্রাহকের মতো পপআপ: খোঁজা, বাছা, নতুন যোগ; বিলে নাম + পদবি (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
            <label x-show="rxShown" x-cloak data-pos-rx-doctor><small>{{ __('sales::counter.rx_doctor') }}</small>
                <button type="button" class="pos-top-ybbtn" @click="openDoctor()" :title="rxDoctor" x-text="doctorShown" data-pos-doctor-open></button>
                <input type="hidden" name="rx[doctor]" form="pos-billform" :value="rxDoctor">
                <input type="hidden" name="rx[doctor_id]" form="pos-billform" :value="rxDoctorId">
            </label>
            @if ($salespersonMode !== 'off')
                <label><small>{{ __('sales::counter.salesperson') }}@if ($salespersonMode === 'required') *@endif</small>
                    <select name="sales_person_id" form="pos-billform" @if ($salespersonMode === 'required') required @endif>
                        <option value="">{{ __('sales::counter.salesperson_pick') }}</option>
                        @foreach ($salespeople as $sp)
                            <option value="{{ $sp->id }}" @selected((string) old('sales_person_id') === (string) $sp->id)>{{ $sp->name }}</option>
                        @endforeach
                    </select>
                </label>
            @else
                {{-- ⭐ বিক্রয়কর্মী বাছাই বন্ধ থাকলেও হলুদ ঘরে নাম থাকে — যিনি কাউন্টারে বসে বেচছেন (মালিক, ১৮ ডিসেম্বর ২০২৬: "হলুদ বক্সের মধ্যে থাকার কথা") --}}
                <label data-pos-top-seller><small>{{ __('sales::counter.salesperson') }}</small>
                    <span class="pos-top-ybname" title="{{ $u?->name }}">{{ $u?->name }}</span>
                </label>
            @endif
            {{-- ⓘ "বিল কোথা থেকে" এখন নিচের চিকন সারিতে — হলুদ বক্স কেবল বিক্রয়কর্মী আর বিক্রির ধরন (মালিক, ১৯ ডিসেম্বর ২০২৬) --}}
            <label><small>{{ __('sales::counter.top_kind') }}</small>
                {{-- ⭐ বদল আর পুরনো কেনা এই ঘর থেকেই (মালিক, ১৭ ডিসেম্বর ২০২৬) — আলাদা কাউন্টার নয় --}}
                {{-- ⭐ পাইকারি বিক্রি (মালিক, MRG ২০ ডিসেম্বর ২০২৬) — সাধারণ বিক্রিরই রূপ; বদলালে বিলের সারির দর নতুন করে ([[pos.js]] kindChanged) --}}
                <select data-pos-sale-kind aria-label="{{ __('sales::counter.top_kind') }}" :value="kindValue" @change="kindChanged($event)">
                    <option value="sale">{{ __('sales::counter.top_kind_sale') }}</option>
                    <option value="wholesale" data-pos-kind-wholesale>{{ __('sales::counter.top_kind_wsale') }}</option>
                    @if ($trade)
                        <option value="swap">{{ __('sales::counter.top_kind_swap') }}</option>
                        <option value="buy">{{ __('sales::counter.mode_buy') }}</option>
                    @endif
                </select>
            </label>
        </span>
        <span class="pos-top-sp"></span>
        {{-- ⓘ অনলাইন আর অফার চালু এখন নিচের চিকন সারিতে, কোম্পানির বিলের বাঁয়ে (মালিক, ১৯ ডিসেম্বর ২০২৬) --}}
        <span class="pos-top-kv"><small>{{ __('sales::counter.txn_label') }}</small><b class="tabular-nums">{{ $txn }}</b></span>
        <span class="pos-top-kv"><small>{{ __('sales::counter.top_terminal') }}</small><b>{{ $tillName }}</b></span>
        {{-- ⭐ নিজের ছবি — চাপলে নিজের ঘর: নাম, ই-মেইল, কাউন্টার বন্ধ, বেরোনো (নমুনার মতো; ডানে আর কোনো বোতাম নয়) --}}
        <span class="pos-top-mewrap" @click.outside="meOpen = false">
            <button type="button" class="pos-top-me" @click="meOpen = !meOpen" :aria-expanded="meOpen ? 'true' : 'false'" aria-haspopup="dialog"
                    aria-label="{{ $u?->name }} — {{ __('sales::counter.top_me') }}">
                @if ($u?->avatarUrl())
                    <img src="{{ $u->avatarUrl() }}" alt="" class="pos-top-ph">
                @else
                    <span class="pos-top-ph" aria-hidden="true">{{ mb_substr((string) $u?->name, 0, 2) }}</span>
                @endif
            </button>
            {{-- ⭐ নিজের ঘর — নমুনা v2 s6 (মালিকের ok, ১১ ডিসেম্বর ২০২৬): পরিচয়, আজকের হিসাব, রং, ভাষা, পিন, প্রোফাইল / লক / বের হোন --}}
            @php
                $meRole = ($me['role'] ?? '') !== '' ? $me['role'] : (string) ($u?->getRoleNames()->first() ?? '');
                $meSub = implode(' · ', array_filter([$meRole, $me['code'] ?? '', $u?->currentBranch?->name()]));
                $meTheme = $u?->theme ?? 'light';
            @endphp
            <span class="pos-top-mebox" role="dialog" aria-label="{{ __('sales::counter.top_me') }}" x-show="meOpen" x-cloak>
                <span class="pos-me-hd">
                    @if ($u?->avatarUrl())
                        <img src="{{ $u->avatarUrl() }}" alt="" class="pos-me-ph">
                    @else
                        <span class="pos-me-ph" aria-hidden="true">{{ mb_substr((string) $u?->name, 0, 2) }}</span>
                    @endif
                    <span><b>{{ $u?->name }}</b><small>{{ $meSub }}</small></span>
                </span>
                <dl class="pos-me-dl tabular-nums">
                    <dt>{{ __('sales::counter.me_mobile') }}</dt><dd>{{ ($me['mobile'] ?? '') !== '' ? $me['mobile'] : '—' }}</dd>
                    <dt>{{ __('sales::counter.me_email') }}</dt><dd>{{ $u?->email }}</dd>
                    <dt>{{ __('sales::counter.me_login') }}</dt><dd>{{ ($me['login'] ?? '') !== '' ? $me['login'] : '—' }}</dd>
                    <dt>{{ __('sales::counter.me_shift') }}</dt><dd>{{ __('sales::counter.top_shift_from', ['time' => $shift->opened_at?->format('H:i')]) }}</dd>
                    <dt>{{ __('sales::counter.me_today') }}</dt><dd>{{ __('sales::counter.me_today_value', ['n' => $me['bills'] ?? 0, 'total' => \App\Core\Support\Money::format($me['total'] ?? '0')]) }}</dd>
                </dl>
                <form method="POST" action="{{ route('theme.switch') }}" class="pos-me-row">
                    @csrf
                    <span>{{ __('sales::counter.me_theme') }}</span>
                    <span class="pos-me-seg" role="group" aria-label="{{ __('sales::counter.me_theme') }}">
                        @foreach (['light', 'dark'] as $mode)
                            <button type="submit" name="theme" value="{{ $mode }}" aria-pressed="{{ $meTheme === $mode ? 'true' : 'false' }}"><x-ui.icon :name="$mode === 'light' ? 'sun' : 'moon'" :size="16" /> {{ __('core.appearance.'.$mode) }}</button>
                        @endforeach
                    </span>
                </form>
                <form method="POST" action="{{ route('locale.switch') }}" class="pos-me-row">
                    @csrf
                    <span>{{ __('sales::counter.me_language') }}</span>
                    <span class="pos-me-seg" role="group" aria-label="{{ __('sales::counter.me_language') }}">
                        @foreach (['bn' => 'বাংলা', 'en' => 'English'] as $code => $name)
                            <button type="submit" name="locale" value="{{ $code }}" aria-pressed="{{ app()->getLocale() === $code ? 'true' : 'false' }}">{{ $name }}</button>
                        @endforeach
                    </span>
                </form>
                <span class="pos-me-row">
                    <span>{{ __('sales::counter.me_pin') }}</span>
                    <a href="{{ route('profile') }}#counter-pin" class="pos-me-btn" target="_blank" rel="noopener">{{ __('sales::counter.me_pin_change') }}</a>
                </span>
                <span class="pos-me-acts">
                    <a href="{{ route('profile') }}" class="pos-me-btn" target="_blank" rel="noopener">{{ __('sales::counter.me_profile') }}</a>
                    {{-- ⓘ পর্দা-লকের ব্যবস্থা কোডে নেই — নেভানো, "শীঘ্রই" (জাল লক নয়) --}}
                    <button type="button" class="pos-me-btn" aria-disabled="true" title="{{ __('sales::counter.k_soon') }}">{{ __('sales::counter.me_lock') }} · Ctrl+L</button>
                    <button type="submit" form="pos-logout" class="pos-me-btn is-out">{{ __('sales::counter.me_logout') }}</button>
                </span>
                <small class="pos-me-note">{{ __('sales::counter.me_note') }}
                    <button type="button" data-counter-close class="pos-me-link">{{ __('core.counter.close') }}</button></small>
            </span>
        </span>
    </div>
    <div class="pos-top-r2 tabular-nums">
        <span><b>{{ __('sales::counter.top_when') }}:</b> <span x-text="clock"></span></span>
        <span><b>{{ __('sales::counter.top_shift') }}:</b> {{ __('sales::counter.top_shift_from', ['time' => $shift->opened_at?->format('H:i')]) }} · <span x-text="shiftFor"></span></span>
        {{-- ⭐ নমুনা s4 — পুরনো কেনায় "সদস্য: যাচাই করা আইডি", তবে কেবল NID আর তার ছবি পাওয়ার পরে (আগে "—", মিথ্যা নয়) --}}
        {{-- ⭐ ডিলারের পয়েন্ট (ছোট ঠিকানা) — নামের পাশে নয়, এখানে হলুদ গোল চিপে (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
        <span class="pos-top-chip is-point" x-show="custPoint !== ''" x-cloak x-text="custPoint" data-pos-top-point></span>
        <span><b>{{ __('sales::counter.top_member') }}:</b> <span x-text="mode === 'buy' ? buyIdShown : memberTier" data-pos-top-member></span><span class="pos-top-days" x-show="tierDaysText !== '' && mode !== 'buy'" x-cloak x-text="tierDaysText" data-pos-tier-days></span></span>
        <span><b>{{ __('sales::counter.top_online') }}:</b> <span x-text="billSource === 'online' ? @js(__('sales::counter.top_yes')) : @js(__('sales::counter.top_no'))"></span></span>
        <span><b>{{ __('sales::counter.top_credit') }}:</b> <span x-text="'৳' + money(custLimit)"></span></span>
        {{-- ⭐ ছোট চিপ — অনলাইন অর্ডার · হাতের বিল (MB) · ছাড় চালু · ডেলিভারি (অ্যাপোলো, ১৮ ডিসেম্বর ২০২৬) --}}
        <span class="pos-top-tags" data-pos-chips>
            <span class="pos-top-tag is-a" x-show="manualOn" x-cloak>MB</span>
            <span class="pos-top-tag is-g" x-show="offersOff > 0" x-cloak>{{ __('sales::counter.chip_offer') }}</span>
            <span class="pos-top-tag is-p" x-show="fulfil === 'delivery'" x-cloak>{{ __('sales::counter.chip_delivery') }}</span>
        </span>
                {{-- ⓘ নেটের অবস্থা — নেট গেলে লাল ([[pos.js]] init শোনে online/offline) --}}
                <span class="pos-top-chips is-r2">
                    <span class="pos-net" role="status" data-pos-net>
                        {{-- ⭐ ওয়াইফাইয়ের চিহ্ন — নেট থাকলে পুরো সাদা, না থাকলে কাটা (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
                        <svg class="pos-wifi" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 8.5a15 15 0 0 1 20 0"/><path d="M5.5 12a10 10 0 0 1 13 0"/><path d="M9 15.5a5 5 0 0 1 6 0"/><circle cx="12" cy="19" r="1.4"/><path class="pos-wifi-x" d="M3 3l18 18"/></svg>
                        <i aria-hidden="true"></i><span data-on>{{ __('sales::counter.net_on') }}</span><span data-off hidden>{{ __('sales::counter.net_off') }}</span>
                    </span>
                    <span class="pos-top-chip is-offer">{{ __('sales::counter.top_offer_on') }}</span>
                </span>
                {{-- ⭐ বিল কোথা থেকে — অফার চালুর পরে, কোম্পানির বিলের আগে (মালিক, ১৯ ডিসেম্বর ২০২৬); ডিফল্ট "দোকানে এসে" --}}
                <label class="pos-top-src" data-pos-source><span>{{ __('sales::counter.src_label') }}:</span>
                    <select name="extra[source]" form="pos-billform" x-model="billSource" aria-label="{{ __('sales::counter.src_label') }}">
                        @foreach (\App\Modules\Sales\Models\InvoiceExtra::SOURCES as $src)
                            <option value="{{ $src }}">{{ __('sales::counter.src_'.$src) }}</option>
                        @endforeach
                    </select>
                </label>
                {{-- ⭐ কোম্পানির বিল — টপ বারের নিচের সারির ডানে, নমুনার "Others/Corporate Billing"-এর জায়গায় (মালিক, ১৮ ডিসেম্বর ২০২৬, অ্যাপোলোর ছবি); বিলের পুরো বা অংশ কোম্পানির হিসাবে (অ্যাপোলোর Corporate Billing, ১৮ ডিসেম্বর ২০২৬) --}}
                <div class="pos-cbill pos-top-cbwrap" x-show="features.company_bill" x-cloak data-pos-cbill @click.outside="cb.open = false">
                    <button type="button" class="pos-cbtn" @click="toggleCompanyBill()" :aria-expanded="cb.open ? 'true' : 'false'" :class="cb.on ? 'is-on' : ''">
                        <span>{{ __('sales::counter.cb_btn') }}</span><small x-text="cbSummary"></small>
                    </button>
                    <div class="pos-cbbox pos-top-cbbox" x-show="cb.open" x-cloak role="dialog" aria-label="{{ __('sales::counter.cb_btn') }}">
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
                            <input type="hidden" form="pos-billform" name="company_bill[name]" :value="cb.name">
                            <input type="hidden" form="pos-billform" name="company_bill[phone]" :value="cb.phone">
                            <input type="hidden" form="pos-billform" name="company_bill[ref]" :value="cb.ref">
                        </div>
                    </template>
                </div>

    </div>
    <form id="pos-logout" method="POST" action="{{ route('logout') }}" hidden>@csrf</form>
</header>
