{{--
    ⭐ POS কাউন্টারে বিক্রি — মালিকের ok করা নমুনার পর্দা ২ (৮ ডিসেম্বর ২০২৬; নমুনা-২ চিকন নেভি বার)।
    ⓘ বাঁয়ে পণ্যের তালিকা (কোড · পণ্য · একক · দাম · মজুদ, ভাগের বোতাম) · মাঝে বিল · ডানে গ্রাহক, মোট, টাকার উপায়, সবুজ "পরিশোধ নিন" F9
      · নিচে চাবির সারি। কাউন্টার মোডে আঁকা ([[CounterMode]]), শিফট খোলা থাকলে তবেই ([[PosController::index()]])।
    ⓘ যুক্তি আগের কাউন্টারেরই ([[pos.js]]) আর ফর্মের ঘরগুলো হুবহু একই — টাকা, ধার, ছাড়ের অনুমোদন, মজুদ সবই সার্ভারে ([[PosService]])।
    ⓘ সংখ্যা সবসময় ইংরেজি অঙ্কে; ওজনের সারি পয়সাসহ (৳168.75), গোল করা কেবল বিলের শেষে (শেষ যাচাই, ৮ ডিসেম্বর)।
--}}
@php
    use App\Core\Support\Money;

    $stay = ['counter' => 1];
    $tillName = $shift->till?->name() ?? '—';

    // ⓘ ছয় বোতামের ভাগ — [[PosController::tenderButtons()]]
    $hasGroup = fn (string $g) => $tenderMethods->contains('group', $g);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::counter.sale_strip', ['till' => $tillName]) }}</x-slot:title>
    <x-page-css name="pos" />

    <div data-pos-sale
         x-data="pos(@js($products), @js($walkinId), @js($resumed), @js($discountOn), @js($tenderMethods), @js($roundingOn), {
             urls: { bill: @js(route('sales.pos.bill')), lookup: @js(route('sales.pos.lookup')), pieces: @js(route('sales.pos.pieces')), elsewhere: @js(route('sales.pos.elsewhere')), close: @js(route('sales.pos.close', ['shift' => $shift->id, 'counter' => 1])),
                     lastPrint: @js($lastBill ? route('sales.print.invoice', ['invoice' => $lastBill->id, 'paper' => '80mm']) : ''),
                     lastShow: @js($lastBill ? route('sales.invoice.show', $lastBill) : ''),
                     x: @js(route('sales.pos.x', ['shift' => $shift->id])), offers: @js(route('sales.pos.offers')), coupon: @js(route('sales.pos.coupon')), drawer: @js(route('sales.pos.drawer', ['shift' => $shift->id])), csrf: @js(csrf_token()) },
             devices: @js($devices),
             texts: { billNotFound: @js(__('sales::message.pos_bill_not_found')), cancelBill: @js(__('sales::counter.cancel_confirm')), xFailed: @js(__('sales::counter.x_failed')),
                     drawerFailed: @js(__('sales::counter.drawer_failed')), drawerLogged: @js(__('sales::counter.drawer_logged')),
                     drawerOpened: @js(__('sales::counter.drawer_opened')), drawerNoDevice: @js(__('sales::counter.drawer_no_device')),
                     scaleUnstable: @js(__('sales::counter.scale_unstable')), scaleNone: @js(__('sales::counter.scale_none')), weightBad: @js(__('sales::counter.weight_bad')),
                     couponNone: @js(__('sales::counter.coupon_none')), couponFailed: @js(__('sales::counter.coupon_failed')),
                     pieceNotSellable: @js(__('sales::counter.piece_not_sellable')), pieceTwice: @js(__('sales::counter.piece_twice')), pieceOtherPrice: @js(__('sales::counter.piece_other_price')), pieceUnknown: @js(__('sales::counter.piece_unknown')),
                     pieceNoLine: @js(__('sales::counter.piece_no_line')), pieceLoadFail: @js(__('sales::counter.piece_load_fail')), pieceGap: @js(__('sales::counter.piece_gap')),
                     pieceLeft: @js(__('sales::counter.piece_left')), pieceCount: @js(__('sales::counter.piece_count')),
                     me: @js(auth()->user()?->name), voidRibbon: @js(__('sales::counter.void_ribbon')), swapNote: @js(__('sales::counter.swap_note')),
                     elsewhereFail: @js(__('sales::counter.elsewhere_fail')),
                     @foreach (\App\Modules\Sales\Http\Controllers\PosController::VOID_REASONS as $reason)
                         {{ 'void_'.$reason }}: @js(__('sales::counter.void_'.$reason)),
                     @endforeach
                   },
         })"
         @keydown.window.escape="escape()"
         @keydown.window.f1.prevent="helping = !helping"
         @keydown.window.f2.prevent="openPop()"
         @change="customerChanged($event)"
         @keydown.window.f3.prevent="$focus('[name=customer_id]')"
         @keydown.window.f4.prevent="focusDiscount()"
         @keydown.window.f5.prevent="$press($refs.hold)"
         @keydown.window.f6.prevent="toggleHeld()"
         @keydown.window.f8.prevent="openReturn()"
         @keydown.window.f9.prevent="pay()"
         @keydown.window.ctrl.h.prevent="closeShift()"
         @keydown.window.alt.t.prevent="openPickup()"
         @keydown.window.alt.b.prevent="openDeposit()"
         @keydown.window.ctrl.p.prevent="openCheck()"
         @keydown.window.f11.prevent="openCheck()"
         @keydown.window.f10.prevent="printLast()"
         @keydown.window.f12.prevent="openLast()"
         @keydown.window.ctrl.x="xKey($event)"
         @keydown.window.delete="delKey($event)"
         @keydown.window.ctrl.d.prevent="openDrawer()"
         @keydown.window.f7.prevent="openCoupon()"
         @keydown.window.alt.w.prevent="openWeigh()"
         @keydown.window.alt.i.prevent="openPieces()"
         @keydown.window.alt.s.prevent="openElsewhere()"
         @keydown.window="voidDigit($event, @js(\App\Modules\Sales\Http\Controllers\PosController::VOID_REASONS))">
        <h1 class="sr-only">{{ __('sales::counter.sale_title') }}</h1>

        {{-- ⭐ উপরের পট্টিতে কাউন্টারের চার কাজ — এক রঙের বাক্স, চালু কাজ নীল (মালিকের ok করা নমুনা, ১১ ডিসেম্বর ২০২৬).
             ⓘ বদল আর পুরনো কেনা এখনো তৈরি হচ্ছে — চাপা যায় না, "শীঘ্রই" লেখা; ফেরত = F8 (কাউন্টার থেকেই ফেরত) --}}
        @push('counter-strip-mode')
            <span class="pos-seg" role="group" aria-label="{{ __('sales::counter.mode_group') }}" data-pos-modes>
                <button type="button" aria-pressed="true">{{ __('sales::counter.mode_sale') }} <kbd>Alt+1</kbd></button>
                <button type="button" aria-pressed="false" aria-disabled="true" title="{{ __('sales::counter.mode_soon') }}">{{ __('sales::counter.mode_swap') }} <kbd>Alt+2</kbd></button>
                <button type="button" aria-pressed="false" aria-disabled="true" title="{{ __('sales::counter.mode_soon') }}">{{ __('sales::counter.mode_buy') }} <kbd>Alt+3</kbd></button>
                <button type="button" aria-pressed="false" data-pos-mode="return">{{ __('sales::counter.mode_return') }} <kbd>F8</kbd></button>
            </span>
            {{-- ⓘ মোডের ঠিক পরে নেটের অবস্থা — নেট গেলে লাল ([[pos.js]] init শোনে online/offline) --}}
            <span class="pos-net" role="status" data-pos-net>
                <i aria-hidden="true"></i><span data-on>{{ __('sales::counter.net_on') }}</span><span data-off hidden>{{ __('sales::counter.net_off') }}</span>
            </span>
        @endpush
        {{-- ⭐ লেনদেন নং — আন্তর্জাতিক নিয়মে "বিল নং" নয় (মালিক, ১১ ডিসেম্বর ২০২৬ রাত); নতুন বিলে নম্বর পাকা হলে বসে --}}
        @push('counter-strip-right')
            <span class="pos-txn tabular-nums">
                <small>{{ __('sales::counter.txn_label') }}</small>
                <b>{{ $resumedId ? (\App\Modules\Sales\Models\SalesInvoice::query()->whereKey($resumedId)->value('document_no') ?? '—') : __('sales::counter.txn_new') }}</b>
            </span>
        @endpush

        {{-- ── বিল + ডানে টাকা: একটাই ফর্ম (আগের কাউন্টারের হুবহু ঘর) ── --}}
        <form method="POST" action="{{ route('sales.pos.checkout', $stay) }}" class="pos-billform">
            @csrf
            {{-- ⛔ দুবার Enter = একই বিক্রি, দ্বিতীয় বিল নয় — প্রতিবার পাতা খোলায় নতুন চাবি ([[PosService::checkout()]] খুঁজে আগেরটা ফেরত দেয়) --}}
            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="warehouse_id" value="{{ $warehouse?->id }}">
            <input type="hidden" name="fulfilment" :value="fulfil">
            {{-- ⭐ পিস বদল — প্রতি সারির শেষ বদলটা (A→B→C = আগে A, এখন C); বিলের একই লেনদেনে খাতায় ([[PosController]] piece_swaps, কো-অর্ডিনেটর ১১ ডিসেম্বর ২০২৬) --}}
            <template x-for="(sw, n) in pieceSwaps" :key="'sw' + n">
                <span class="contents">
                    <input type="hidden" :name="'piece_swaps[' + n + '][product_id]'" :value="sw.product_id">
                    <template x-for="no in sw.from" :key="'f' + no"><input type="hidden" :name="'piece_swaps[' + n + '][from][]'" :value="no"></template>
                    <template x-for="no in sw.to" :key="'t' + no"><input type="hidden" :name="'piece_swaps[' + n + '][to][]'" :value="no"></template>
                </span>
            </template>
            @if ($resumedId)
                <input type="hidden" name="resumed_invoice_id" value="{{ $resumedId }}">
            @endif

        {{-- ── বাঁয়ে: বারকোডের ঘর · পণ্যের পপআপ · বিল (নমুনা s1/s1b: দুই ভাগ, বাঁয়ের পণ্যতালিকা নেই) ── --}}
        <div class="pos-main">
            <label class="pos-search" :class="popOpen ? 'is-on' : ''">
                <x-ui.icon name="scan" :size="22" />
                <span class="sr-only">{{ __('sales::counter.scan_box') }}</span>
                <input type="search" x-model="term" x-ref="search" x-init="$focusSoon('search')"
                       role="combobox" aria-controls="pos-pop" :aria-expanded="popOpen ? 'true' : 'false'" aria-autocomplete="list"
                       @click="openPop()"
                       @input="restartCursor()"
                       @keydown.enter.prevent="takeFirst()"
                       @keydown.down.prevent="popOpen ? move(1) : openPop()"
                       @keydown.up.prevent="move(-1)"
                       placeholder="{{ __('sales::counter.scan_box') }}" autocomplete="off" spellcheck="false">
                <span class="pos-tip2" x-show="! popOpen">{{ __('sales::counter.scan_tip') }}</span>
                <span class="pos-tip2" x-show="popOpen" x-cloak>{{ __('sales::counter.scan_tip_open') }}</span>
                <kbd>F2</kbd>
            </label>

            <p x-show="notFound" x-cloak class="pos-miss" role="status">
                {{ __('sales::counter.not_found') }} <span class="tabular-nums" x-text="notFound"></span>
            </p>
            {{-- ⛔ পিসের স্ক্যান বিলে উঠল না — বিক্রিযোগ্য নয় বা একই পিস দুবার --}}
            <p x-show="pieceMsg !== ''" x-cloak class="pos-miss" role="alert" x-text="pieceMsg"></p>

            {{-- ⭐ ১খ · পণ্যের পপআপ — বিলের উপরে; ভাগের বোতাম আর "ছাঁকনি ও সাজানো" এর ভেতরে, ছাঁকনিও এর ভেতরেই খোলে (s7) --}}
            <div class="pos-pop" id="pos-pop" role="dialog" aria-label="{{ __('sales::counter.pop_title') }}" x-show="popOpen" x-cloak @click.outside="closePop()">
                {{-- ⓘ x-if: তালিকার ৬০ সারি পাতা খোলার সময় তৈরি হয় না, পপআপ খুললে হয় (Lighthouse, ১২ ডিসেম্বর ২০২৬: DOM 1012, 1.5.5-এ 478). সব অবস্থা কম্পোনেন্টে, তাই খুললে আগের ছাঁকনি/লেখা থাকে --}}
                <template x-if="popOpen">
                <div class="pos-popin">
                <div class="pos-cats" role="group" aria-label="{{ __('sales::counter.cats') }}">
                    <button type="button" @click="chooseCat('')" :aria-pressed="cat === '' ? 'true' : 'false'">
                        {{ __('sales::counter.cat_all') }} <span class="tabular-nums" x-text="catalogue.length"></span>
                    </button>
                    <button type="button" x-show="favCount > 0" x-cloak @click="chooseFav()" :aria-pressed="isFav ? 'true' : 'false'"
                            title="{{ __('sales::counter.cat_fav_hint') }}">
                        {{ __('sales::counter.cat_fav') }} <span class="tabular-nums" x-text="favCount"></span>
                    </button>
                    <template x-for="c in cats" :key="c.name">
                        <button type="button" @click="chooseCat(c.name)" :aria-pressed="cat === c.name ? 'true' : 'false'">
                            <span x-text="c.name"></span> <span class="tabular-nums" x-text="c.count"></span>
                        </button>
                    </template>
                    <span class="pos-tools">
                        <button type="button" class="pos-fbtn" aria-haspopup="dialog" :aria-expanded="filterOpen ? 'true' : 'false'" @click="filterOpen = ! filterOpen">
                            <x-ui.icon name="search" :size="18" /> {{ __('sales::counter.filter_btn') }}
                            <span class="pos-n tabular-nums" x-show="filterCount > 0" x-text="filterCount"></span>
                        </button>
                    </span>
                </div>

                <div class="pos-scroll" tabindex="0" role="region" aria-label="{{ __('sales::counter.pop_title') }}">
                    <table class="ui-lines pos-grid tabular-nums">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('sales::counter.col_code') }}</th>
                                <th scope="col">{{ __('sales::counter.col_product') }}</th>
                                <th scope="col">{{ __('sales::counter.col_kind') }}</th>
                                <th scope="col" class="pos-r">{{ __('sales::counter.col_price') }}</th>
                                <th scope="col" class="pos-r">{{ __('sales::counter.col_stock') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(p, i) in visible" :key="p.id">
                                <tr :class="isCursor(i) ? 'is-cursor' : ''" @click="add(p)">
                                    <td x-text="p.code"></td>
                                    <td><button type="button" class="pos-pick" @click.stop="add(p)" x-text="p.name"></button></td>
                                    <td>
                                        <span class="pos-tag is-sn" x-show="p.serial">{{ __('sales::counter.kind_serial') }}</span>
                                        <span class="pos-tag" x-show="! p.serial">{{ __('sales::counter.kind_plain') }}</span>
                                    </td>
                                    <td class="pos-r" x-text="'৳' + money(p.rate)"></td>
                                    <td class="pos-r" :class="$num(p.available) <= 5 ? 'pos-low' : ''" x-text="qty(p.available)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <p x-show="visible.length === 0" x-cloak class="pos-empty">{{ __('sales::counter.no_match') }}</p>
                </div>
                <p class="pos-plfoot tabular-nums">
                    <span>{{ __('sales::counter.pop_foot') }}</span>
                    <span x-text="@js(__('sales::counter.shown', ['total' => '__T__', 'shown' => '__S__'])).replace('__T__', matching.length).replace('__S__', visible.length)"></span>
                </p>

                {{-- s7 · ছাঁকনি — যা বাছবেন, তালিকায় শুধু সেগুলো --}}
                <div class="pos-fpop" role="dialog" aria-labelledby="pos-filter-h" x-show="filterOpen" x-cloak>
                    <div class="pos-fhd">
                        <x-ui.icon name="search" :size="18" />
                        <h3 id="pos-filter-h">{{ __('sales::counter.filter_title') }}</h3>
                        <span class="pos-hint">{{ __('sales::counter.filter_hint') }}</span>
                        <button type="button" class="pos-fbtn" @click="filterOpen = false">{{ __('sales::counter.close') }} · Esc</button>
                    </div>
                    <div class="pos-fbd tabular-nums">
                        <div class="pos-grp" x-show="brands.length > 0">
                            <span>{{ __('sales::counter.filter_brand') }}</span>
                            <div class="pos-opts">
                                <template x-for="b in brands" :key="b.name">
                                    <button type="button" @click="toggleBrand(b.name)" :aria-pressed="isBrand(b.name) ? 'true' : 'false'"><span x-text="b.name"></span><small x-text="b.count"></small></button>
                                </template>
                            </div>
                        </div>
                        <div class="pos-grp">
                            <span>{{ __('sales::counter.filter_price') }}</span>
                            <div class="pos-rng">
                                <input type="number" min="0" step="1" inputmode="numeric" autocomplete="off" x-model="f.min" aria-label="{{ __('sales::counter.filter_from') }}">
                                <span>{{ __('sales::counter.filter_from') }}</span>
                                <input type="number" min="0" step="1" inputmode="numeric" autocomplete="off" x-model="f.max" aria-label="{{ __('sales::counter.filter_to') }}">
                                <span>{{ __('sales::counter.filter_to') }}</span>
                            </div>
                        </div>
                        <div class="pos-grp">
                            <span>{{ __('sales::counter.col_kind') }}</span>
                            <div class="pos-opts">
                                <button type="button" @click="f.kind = ''" :aria-pressed="f.kind === '' ? 'true' : 'false'">{{ __('sales::counter.cat_all') }}</button>
                                <button type="button" @click="f.kind = 'serial'" :aria-pressed="f.kind === 'serial' ? 'true' : 'false'">{{ __('sales::counter.kind_serial') }}</button>
                                <button type="button" @click="f.kind = 'plain'" :aria-pressed="f.kind === 'plain' ? 'true' : 'false'">{{ __('sales::counter.kind_plain') }}</button>
                            </div>
                        </div>
                        <div class="pos-grp">
                            <span>{{ __('sales::counter.filter_sort') }}</span>
                            <div class="pos-opts">
                                @foreach (['best', 'low', 'high', 'stock'] as $sort)
                                    <button type="button" @click="f.sort = @js($sort)" :aria-pressed="f.sort === @js($sort) ? 'true' : 'false'">{{ __('sales::counter.sort_'.$sort) }}</button>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <div class="pos-fft">
                        <button type="button" class="pos-btn" @click="clearFilters()">{{ __('sales::counter.filter_clear') }}</button>
                        <span class="pos-hint">{{ __('sales::counter.filter_note') }}</span>
                        <button type="button" class="pos-btn is-pri" @click="filterOpen = false"
                                x-text="@js(__('sales::counter.filter_show', ['n' => '__N__'])).replace('__N__', matching.length)"></button>
                    </div>
                </div>
                </div>
                </template>
            </div>


            <section class="pos-card pos-bill" aria-labelledby="pos-bill-h">
                <div class="pos-bhead">
                    <h2 id="pos-bill-h" class="tabular-nums">
                        {{ $resumedId ? __('sales::counter.bill_resumed') : __('sales::counter.bill_new') }}
                        · <span x-text="@js(__('sales::counter.bill_rows', ['n' => '__N__'])).replace('__N__', lines.length)"></span>
                        <small class="pos-voidn" x-show="voided.length > 0" x-cloak x-text="@js(__('sales::counter.bill_voided', ['n' => '__N__'])).replace('__N__', voided.length)"></small>
                    </h2>
                    <span class="pos-chip tabular-nums">{{ __('sales::counter.shift_since', ['time' => $shift->opened_at?->format('H:i') ?? '—']) }}</span>
                    <button type="button" class="pos-x" @click="escape()" x-show="lines.length > 0" x-cloak>
                        <x-ui.icon name="x" :size="16" /> {{ __('sales::counter.cancel_bill') }} · Esc
                    </button>
                </div>

                {{-- ⭐ "সব শাখা"-তে লেখা থামে — এক লাইন আর শিফটের শাখায় যাওয়ার বোতাম (হেডারের একই দরজা) [[PosController]] allBranchesShift --}}
                @if ($allBranchesShift)
                    <div role="status" class="pos-alert pos-allb" data-pos-all-branches>
                        <span>{{ __('sales::counter.all_branches_line') }}</span>
                        {{-- ⛔ ফর্মটা নিচে, বিলের ফর্মের বাইরে — ভেতরে বসালে ব্রাউজার ভেতরের <form> ফেলে দেয়, বোতাম তখন বিলের ফর্মের
                             (বিক্রির ঠিকানা) হয়ে যেত আর "সব শাখা"-র পাহারায় ধূসর (শেষ ৫-মাপ যাচাই, demo ১০ ডিসেম্বর ২০২৬) --}}
                        <button type="submit" form="pos-allb-switch" data-pos-all-branches-go>{{ __('sales::counter.all_branches_go', ['branch' => $allBranchesShift->name()]) }}</button>
                    </div>
                @endif
                @if (session('saved') || session('status'))
                    <div role="status" class="pos-saved">
                        {{ session('saved') ?? session('status') }}
                        <x-ui.print-ready :url="session('print_url')" class="ms-1" />
                    </div>
                @endif
                @if ($errors->any())
                    <div role="alert" class="pos-alert">
                        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                {{-- ⓘ খালি বিলে ভেতরে ধরার মতো কিছু থাকে না — তাই নিজেই Tab-এ আসে, যাতে কিবোর্ডেও স্ক্রল করা যায় (axe scrollable-region-focusable, POS gate ১১ ডিসেম্বর ২০২৬, 1024) --}}
                <div class="pos-scroll" tabindex="0" role="region" aria-labelledby="pos-bill-h">
                    <table class="ui-lines pos-lines tabular-nums">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('sales::counter.col_no') }}</th>
                                <th scope="col">{{ __('sales::counter.col_product_facts') }}</th>
                                <th scope="col" class="pos-r">{{ __('sales::counter.col_price') }}</th>
                                <th scope="col" class="pos-c">{{ __('sales::counter.col_qty') }}</th>
                                <th scope="col" class="pos-r">{{ __('sales::counter.col_total') }}</th>
                                <th scope="col"><span class="sr-only">{{ __('sales::counter.row_menu') }}</span></th>
                            </tr>
                        </thead>
                        {{-- ⓘ প্রতিটা সারির নিজের <tbody> — সারি আর তার নিচের অফারের ফিতা একসাথে (নমুনা s1) --}}
                        <template x-for="(line, i) in lines" :key="line.id">
                            <tbody>
                                <tr :class="(i === lines.length - 1 ? 'is-cur' : '') + (offerOff(line) > 0 ? ' is-has' : '')">
                                    <td x-text="i + 1"></td>
                                    <td class="pos-nm">
                                        <b :id="'pos-' + i + '-product'" x-text="line.name"></b>
                                        <small x-show="line.batch || line.expiry" x-cloak>
                                            <span x-text="line.batch"></span><span x-show="line.batch && line.expiry"> · </span><span x-text="line.expiry"></span>
                                        </small>
                                        <input type="hidden" :name="'lines[' + i + '][product_id]'" :value="line.id">
                                        <input type="hidden" :name="'lines[' + i + '][rate]'" :value="line.rate">
                                        <input type="hidden" :name="'lines[' + i + '][discount]'" :value="line.discount" x-show="discountOn">
                                        {{-- ⭐ পিসের নম্বর আর ওয়ারেন্টি — IMEI-১/২ ✓, শেষের তারিখ; নম্বর বাকি থাকলে হলুদ বোতাম (গ্যাজেট কাউন্টার, মালিকের ok ১১ ডিসেম্বর ২০২৬) --}}
                                        <span class="pos-facts" x-show="line.serial || line.discount > 0" x-cloak>
                                            <template x-for="piece in (line.serials || [])" :key="piece.number">
                                                <span class="contents">
                                                    <span class="pos-tag is-ok tabular-nums" x-show="piece.imei1" x-text="'IMEI-1 ' + shortNo(piece.imei1) + ' ✓'"></span>
                                                    <span class="pos-tag is-ok tabular-nums" x-show="piece.imei2" x-text="'IMEI-2 ' + shortNo(piece.imei2) + ' ✓'"></span>
                                                    <span class="pos-tag is-ok tabular-nums" x-show="! piece.imei1" x-text="@js(__('sales::counter.piece_serial')) + ' ' + shortNo(piece.number) + ' ✓'"></span>
                                                </span>
                                            </template>
                                            {{-- ⭐ পুরনো যন্ত্র — গ্রেড আর দোকানের ওয়ারেন্টি (দিন), নিজের দামে (POS তালিকার ৬) --}}
                                            <span class="pos-tag is-sn" x-show="line.grade" x-text="@js(__('sales::counter.used_grade', ['grade' => '__G__'])).replace('__G__', line.grade)"></span>
                                            <span class="pos-tag tabular-nums" x-show="usedWarranty(line) !== ''"
                                                  x-text="@js(__('sales::counter.used_warranty', ['days' => '__D__'])).replace('__D__', usedWarranty(line))"></span>
                                            <span class="pos-tag tabular-nums" x-show="warrantyEnd(line) !== ''"
                                                  x-text="@js(__('sales::counter.piece_warranty_until', ['months' => '__M__', 'date' => '__D__'])).replace('__M__', line.warranty).replace('__D__', warrantyEnd(line))"></span>
                                            <button type="button" class="pos-tag is-warn tabular-nums" x-show="pieceGap(line) !== 0" @click="openPieces(i)" x-text="pieceLeftText(line)"></button>
                                            <span class="pos-tag is-warn tabular-nums" x-show="line.discount > 0" x-text="@js(__('sales::counter.disc_tag', ['amount' => '__A__'])).replace('__A__', '৳' + money(line.discount))"></span>
                                        </span>
                                        <template x-for="piece in (line.serial ? line.serials : [])" :key="'s' + piece.number">
                                            <input type="hidden" :name="'lines[' + i + '][serials][]'" :value="piece.number">
                                        </template>
                                        <template x-if="line.serial && line.warranty !== ''">
                                            <input type="hidden" :name="'lines[' + i + '][warranty_months]'" :value="line.warranty">
                                        </template>
                                        {{-- ⭐ "অফারে" চিপ — বাছার জন্য; বাছা হলে নিচে অফারের ফিতা। বিল পাকা হওয়ার সময় ইঞ্জিন আবার দেখে ([[CounterOffers]]) --}}
                                        <span class="pos-offers" x-show="offersOf(line).length > 0 && ! chosenOffer(line)" x-cloak>
                                            <template x-for="offer in offersOf(line)" :key="offer.id">
                                                <button type="button" class="pos-offer" @click="toggleOffer(line, offer)" :aria-pressed="isChosen(line, offer) ? 'true' : 'false'"
                                                        title="{{ __('sales::offers.chip_hint') }}">
                                                    <span>{{ __('sales::offers.chip') }}</span> <span x-text="offer.name"></span> <b x-text="'−৳' + money(offer.worth)"></b>
                                                </button>
                                            </template>
                                        </span>
                                        <template x-if="couponWorth(line) > 0">
                                            <input type="hidden" :name="'lines[' + i + '][coupon]'" :value="coupon.code">
                                        </template>
                                        <template x-if="chosenOffer(line)">
                                            <input type="hidden" :name="'lines[' + i + '][offers][]'" :value="chosenOffer(line).id">
                                        </template>
                                    </td>
                                    <td class="pos-r">
                                        <s x-show="offerOff(line) > 0" x-text="'৳' + money(line.rate)"></s>
                                        <span x-text="'৳' + money(offerOff(line) > 0 ? netRate(line) : line.rate)"></span>
                                    </td>
                                    <td class="pos-c">
                                        <span class="pos-qty">
                                            <button type="button" @click="less(line)" :aria-label="@js(__('sales::counter.qty_less')) + ' · ' + line.name">−</button>
                                            <input type="number" step="any" min="0.001" inputmode="decimal" autocomplete="off" x-model="line.qty" :name="'lines[' + i + '][qty]'"
                                                   :readonly="line.serial" aria-label="{{ __('sales::counter.col_qty') }}" :aria-label="@js(__('sales::counter.col_qty')) + ' · ' + line.name">
                                            <button type="button" @click="more(line, i)" :aria-label="@js(__('sales::counter.qty_more')) + ' · ' + line.name"
                                                    :title="line.serial ? @js(__('sales::counter.qty_more_piece')) : null">+</button>
                                        </span>
                                    </td>
                                    <td class="pos-r"><b x-text="'৳' + money(lineTotal(line))"></b></td>
                                    <td class="pos-act">
                                        <button type="button" class="pos-kb3" @click="toggleMenu(i)" aria-haspopup="menu" :aria-expanded="menuAt === i ? 'true' : 'false'"
                                                aria-label="{{ __('sales::counter.row_menu') }}" :aria-label="@js(__('sales::counter.row_menu')) + ' · ' + line.name">
                                            <x-ui.icon name="more" :size="18" />
                                        </button>
                                        {{-- ⋮ সারির কাজ — সম্পাদনা · অন্য শাখার মজুদ · মুছুন (বাতিল চিহ্ন, পরে ফেরানো যায়) --}}
                                        <div class="pos-rmenu" role="menu" x-show="menuAt === i" x-cloak @click.outside="menuAt = null"
                                             :aria-label="@js(__('sales::counter.row_menu')) + ' · ' + (i + 1)">
                                            <button type="button" role="menuitem" @click="openEdit(i)">
                                                <x-ui.icon name="edit" :size="18" /><span>{{ __('sales::counter.m_edit') }}<small>{{ __('sales::counter.m_edit_hint') }}</small></span><kbd>Enter</kbd>
                                            </button>
                                            <button type="button" role="menuitem" @click="openEdit(i, 'elsewhere')">
                                                <x-ui.icon name="swap" :size="18" /><span>{{ __('sales::counter.m_elsewhere') }}<small>{{ __('sales::counter.m_elsewhere_hint') }}</small></span><kbd>Alt+S</kbd>
                                            </button>
                                            <hr>
                                            <button type="button" role="menuitem" class="is-dz" @click="voidFromMenu(i)">
                                                <x-ui.icon name="trash" :size="18" /><span>{{ __('sales::counter.m_void') }}<small>{{ __('sales::counter.m_void_hint') }}</small></span><kbd>Del</kbd>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                {{-- ⭐ অফারের ফিতা — কেবল অফারের সারিতে, "✓ মালিকের অনুমোদিত অফার" (অফার মালিকের সই ছাড়া চালুই হয় না) --}}
                                <tr class="pos-ribrow" x-show="offerOff(line) > 0" x-cloak>
                                    <td></td>
                                    <td colspan="5">
                                        <span class="pos-rib">
                                            <b>{{ __('sales::counter.offer_word') }}</b>
                                            <span x-text="chosenOffer(line) ? chosenOffer(line).name : (coupon ? coupon.code : '')"></span>
                                            <span x-text="@js(__('sales::counter.offer_less', ['amount' => '__A__'])).replace('__A__', '৳' + money(offerOff(line)))"></span>
                                            <span class="pos-ok">{{ __('sales::counter.offer_ok') }}</span>
                                            <button type="button" class="pos-ribx" x-show="chosenOffer(line)" @click="toggleOffer(line, chosenOffer(line))"
                                                    :aria-label="@js(__('sales::counter.offer_drop')) + ' · ' + line.name">×</button>
                                            <button type="button" class="pos-ribx" x-show="! chosenOffer(line) && couponWorth(line) > 0" @click="removeCoupon()"
                                                    aria-label="{{ __('sales::counter.coupon_remove') }}">×</button>
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </template>
                        {{-- ⭐ বাতিল সারি — কাটা দাগে, লাল ফিতায় কে · কখন · কেন; ↶ চাপলে ফেরে; মোটে ধরা হয় না, তবে খাতায় যায় ([[PosController::logVoided()]]) --}}
                        <template x-for="(v, k) in voided" :key="'v' + k">
                            <tbody>
                                <tr class="is-void is-has">
                                    <td x-text="lines.length + k + 1"></td>
                                    <td class="pos-nm"><b x-text="v.name"></b>
                                        <input type="hidden" :name="'voided[' + k + '][product_id]'" :value="v.product_id">
                                        <input type="hidden" :name="'voided[' + k + '][qty]'" :value="v.qty">
                                        <input type="hidden" :name="'voided[' + k + '][rate]'" :value="v.rate">
                                        <input type="hidden" :name="'voided[' + k + '][reason]'" :value="v.reason">
                                        <input type="hidden" :name="'voided[' + k + '][at]'" :value="v.at">
                                        <template x-for="piece in voidedPieces(v)" :key="'vs' + piece.number">
                                            <input type="hidden" :name="'voided[' + k + '][serials][]'" :value="piece.number">
                                        </template>
                                    </td>
                                    <td class="pos-r" x-text="'৳' + money(v.rate)"></td>
                                    <td class="pos-c" x-text="qty(v.qty)"></td>
                                    <td class="pos-r"><b x-text="'৳' + money(v.total)"></b></td>
                                    <td class="pos-act">
                                        <button type="button" class="pos-kb3 is-back" @click="restore(k)" title="{{ __('sales::counter.restore') }}"
                                                :aria-label="@js(__('sales::counter.restore')) + ' · ' + v.name">
                                            <x-ui.icon name="undo" :size="18" />
                                        </button>
                                    </td>
                                </tr>
                                <tr class="pos-ribrow">
                                    <td></td>
                                    <td colspan="5"><span class="pos-vrib"><b>{{ __('sales::counter.void_word') }}</b><span x-text="voidRibbon(v)"></span></span></td>
                                </tr>
                            </tbody>
                        </template>
                    </table>
                    <p x-show="lines.length === 0 && voided.length === 0" x-cloak class="pos-empty">{{ __('sales::counter.empty_bill') }}</p>
                </div>

                <div class="pos-bfoot tabular-nums">
                    {{-- ⭐ কাউন্টারে নেবেন / হোম ডেলিভারি — বিলের নিচে (নমুনা s1); ঠিকানা ডানে, ডেলিভারি বাছলে --}}
                    <span class="pos-otype" role="group" aria-label="{{ __('sales::counter.fulfil') }}">
                        <button type="button" @click="fulfil = 'pickup'" :aria-pressed="fulfil === 'pickup' ? 'true' : 'false'">{{ __('sales::counter.fulfil_pickup') }}</button>
                        <button type="button" @click="fulfil = 'delivery'" :aria-pressed="fulfil === 'delivery' ? 'true' : 'false'"><x-ui.icon name="truck" :size="18" /> {{ __('sales::counter.fulfil_delivery') }}</button>
                    </span>
                    <span x-text="@js(__('sales::counter.bill_rows', ['n' => '__N__'])).replace('__N__', lines.length)"></span>
                    <span x-show="hasTracked" x-cloak x-text="@js(__('sales::counter.piece_foot', ['n' => '__N__'])).replace('__N__', piecesMatched)"></span>
                    <span class="pos-tip">{{ __('sales::counter.foot_tip2') }}</span>
                </div>
            </section>
        </div>

            {{-- ডানে: গ্রাহক · কার্টে কয়টা · মোট · সাশ্রয় · টাকা --}}
            <section class="pos-card pos-pay" aria-label="{{ __('sales::counter.grand') }}">
                <div class="pos-cust">
                    <div class="pos-cust-pick">
                        <x-ui.select name="customer_id" :label="__('sales::counter.customer')"
                                     :options="$customers->mapWithKeys(fn ($c) => [$c->id => $c->nameWithPoint()])"
                                     :selected="$walkinId ?: null" />
                    </div>
                    {{-- ⭐ পয়েন্ট ডানে, নিচে সমান টাকা (মালিক, ১১ ডিসেম্বর ২০২৬) --}}
                    <span class="pos-pts tabular-nums" x-show="pointsInfo !== null" x-cloak>
                        <span class="pos-l1">{{ __('sales::counter.points') }}<b x-text="pointsInfo ? qty(pointsInfo.points) : ''"></b></span>
                        <span class="pos-l2" x-text="pointsInfo ? '= ৳' + money(pointsInfo.worth) : ''"></span>
                    </span>
                </div>
                @if ($salespersonMode !== 'off')
                    <div class="pos-sp-pick">
                        <x-ui.select name="sales_person_id" :label="__('sales::counter.salesperson')"
                                     :options="$salespeople->pluck('name', 'id')"
                                     :placeholder="__('sales::counter.salesperson_pick')"
                                     :required="$salespersonMode === 'required'" />
                    </div>
                @endif
                <div x-show="fulfil === 'delivery'" x-cloak class="pos-deliver">
                    <label for="pos-deliver-addr">{{ __('sales::counter.deliver_address') }}</label>
                    <textarea id="pos-deliver-addr" name="delivery_address" rows="2" maxlength="500" autocomplete="street-address"
                              :required="fulfil === 'delivery'" :disabled="fulfil !== 'delivery'">{{ old('delivery_address') }}</textarea>
                    <label for="pos-deliver-phone">{{ __('sales::counter.deliver_phone') }}</label>
                    <input id="pos-deliver-phone" type="tel" name="delivery_phone" maxlength="30" inputmode="tel" autocomplete="tel"
                           value="{{ old('delivery_phone') }}" :disabled="fulfil !== 'delivery'">
                </div>

                {{-- ⭐ কার্টে কয়টা — গ্রাহকের ঠিক নিচে পুরো চওড়া পুদিনা-রঙা পট্টি (মালিক, ১১ ডিসেম্বর ২০২৬) --}}
                <div class="pos-cnt tabular-nums">
                    <span>{{ __('sales::counter.cnt_in_cart') }}</span><b x-text="cartItems"></b><span>{{ __('sales::counter.cnt_items') }}</span>
                    <span class="pos-sep"></span>
                    <b x-text="qty(pieces)"></b><span>{{ __('sales::counter.cnt_pieces') }}</span>
                    <span class="pos-cnt-r" x-show="hasTracked" x-cloak x-text="@js(__('sales::counter.cnt_matched', ['n' => '__N__'])).replace('__N__', piecesMatched)"></span>
                </div>

                <dl class="pos-tot tabular-nums">
                    <div class="is-sub"><dt>{{ __('sales::counter.list_total') }}</dt><dd x-text="'৳' + money(grossSum)"></dd></div>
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
                </dl>

                {{-- ⭐ পয়েন্ট খরচ — নামের ক্রেতার ব্যালান্স থেকে, আর এই বিলে কত জমবে --}}
                <div class="pos-points tabular-nums" x-show="pointsCanSpend || pointsWillEarn" x-cloak>
                    <label class="pos-field-row" x-show="pointsCanSpend">{{ __('sales::counter.points_spend') }}
                        <input type="number" name="points" min="0" step="1" inputmode="numeric" autocomplete="off" x-model="pointsInput"
                               :max="pointsInfo ? pointsInfo.points : 0" :disabled="!pointsCanSpend">
                    </label>
                    <p class="pos-hint" x-show="pointsWillEarn"
                       x-text="pointsInfo ? @js(__('sales::counter.points_earn', ['points' => '__E__'])).replace('__E__', qty(pointsInfo.earn)) : ''"></p>
                </div>

                <div class="pos-grand tabular-nums"><span>{{ __('sales::counter.grand_due') }}</span><b x-text="'৳' + money(total)"></b></div>
                {{-- ⭐ আপনার সাশ্রয় — দিতে হবের ঠিক নিচে, কমলা খোপে; রসিদেও ছাপা হয় (মালিক, ১১ ডিসেম্বর ২০২৬) --}}
                <div class="pos-savebox tabular-nums" x-show="saving > 0" x-cloak>
                    <span>{{ __('sales::counter.save_box') }}</span><b x-text="'৳' + money(saving)"></b>
                </div>

                <div class="pos-tenders is-six" role="group" aria-label="{{ __('sales::counter.tenders') }}">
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
                    {{-- ⓘ EMI — ব্যাংক কিস্তির হিসাব এখনো নেই; বদল/পুরনো কেনার মতো "শীঘ্রই" (কোঅর্ডিনেটর, ১১ ডিসেম্বর ২০২৬) --}}
                    <button type="button" aria-disabled="true" title="{{ __('sales::counter.mode_soon') }}">
                        <x-ui.icon name="emi" :size="18" /> EMI
                    </button>
                </div>
                {{-- ⭐ MFS/ব্যাংক/কার্ডে একাধিক উপায় থাকলে — কোনটা (বিকাশ · নগদ · রকেট …), বোতাম চাপার পরে --}}
                <div class="pos-prov" role="group" aria-label="{{ __('sales::counter.tender_which') }}" x-show="providers.length > 1" x-cloak>
                    <template x-for="m in providers" :key="m.id">
                        <button type="button" @click="useTender(m.id)" :aria-pressed="isTender(m.id) ? 'true' : 'false'" x-text="m.label"></button>
                    </template>
                </div>

                {{-- একটা উপায় বাছলে পুরো টাকা ঐ ভাগে; লেনদেন-নম্বর লাগলে ঘরটা আসে --}}
                <template x-for="(part, p) in payments" :key="p">
                    <div class="pos-part">
                        <input type="hidden" :name="'payments[' + p + '][payment_method_id]'" :value="part.method_id">
                        <input type="hidden" :name="'payments[' + p + '][amount]'" :value="part.amount">
                        <input type="text" x-show="needsReference(part)" x-model="part.reference" :name="'payments[' + p + '][reference]'" autocomplete="off" spellcheck="false"
                               placeholder="{{ __('sales::field.instrument_no') }}" aria-label="{{ __('sales::field.instrument_no') }}">
                    </div>
                </template>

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
                <p class="pos-note" x-show="hasTracked" x-cloak><x-ui.icon name="verified" :size="18" /><span>{{ __('sales::counter.receipt_note') }}</span></p>

                {{-- ⛔ নম্বর বাকি থাকলে পরিশোধ বন্ধ — F9 পিস বাছার পর্দা খোলে --}}
                <p id="pos-piece-lock" class="pos-alert" role="status" x-show="piecesMissing > 0" x-cloak>{{ __('sales::counter.piece_lock') }}</p>
                <button type="submit" class="pos-paybtn tabular-nums" x-ref="checkout" data-opens-print
                        data-print-waiting="{{ __('core.print.preparing') }}" :disabled="lines.length === 0" @click.prevent="pay()"
                        :aria-describedby="piecesMissing > 0 ? 'pos-piece-lock' : null" :class="piecesMissing > 0 ? 'is-locked' : ''">
                    <span>{{ __('sales::counter.pay') }}</span>
                    <span><b x-text="'৳' + money(total)"></b><kbd>F9</kbd></span>
                </button>
                {{-- ⚠️ "বিল রাখুন" জমা-বোতাম "পরিশোধ"-এর **পরে** — ঘরে Enter চাপলে ব্রাউজার প্রথম জমা-বোতামটা চাপে, আগে থাকলে বিল নীরবে রাখা হয়ে যেত --}}
                <button type="submit" formaction="{{ route('sales.pos.park', $stay) }}" x-ref="hold" class="sr-only" tabindex="-1">{{ __('sales::counter.k_hold') }}</button>
                <p class="pos-today tabular-nums">{{ __('sales::counter.today') }}: ৳{{ Money::format($todaysTotal) }}</p>
            </section>
        </form>

        {{-- ── নিচে: চাবির সারি ── --}}
        <nav class="pos-keys" aria-label="{{ __('sales::counter.keys') }}">
            <button type="button" class="pos-kb" @click="helping = !helping">{{ __('sales::counter.k_help') }}<kbd>F1</kbd></button>
            <button type="button" class="pos-kb" @click="openPop()">{{ __('sales::counter.k_search') }}<kbd>F2</kbd></button>
            <button type="button" class="pos-kb" @click="$focus('[name=customer_id]')">{{ __('sales::counter.k_customer') }}<kbd>F3</kbd></button>
            @if ($discountOn)
                <button type="button" class="pos-kb" @click="focusDiscount()" :disabled="lines.length === 0">{{ __('sales::counter.k_discount') }}<kbd>F4</kbd></button>
            @endif
            <button type="button" class="pos-kb" @click="$press($refs.hold)" :disabled="lines.length === 0">{{ __('sales::counter.k_hold') }}<kbd>F5</kbd></button>
            <button type="button" class="pos-kb" @click="toggleHeld()">
                <span>{{ __('sales::counter.k_held') }}@if ($parked->isNotEmpty())<span class="pos-badge tabular-nums">{{ $parked->count() }}</span>@endif</span><kbd>F6</kbd>
            </button>
            <button type="button" class="pos-kb" @click="openReturn()">{{ __('sales::counter.k_return') }}<kbd>F8</kbd></button>
            <button type="button" class="pos-kb" @click="openCheck()">{{ __('sales::counter.k_stock') }}<kbd>F11</kbd></button>
            <button type="button" class="pos-kb" @click="openCheck()">{{ __('sales::counter.k_price') }}<kbd>Ctrl+P</kbd></button>
            <button type="button" class="pos-kb" @click="printLast()" @disabled(! $lastBill)
                    @if ($lastBill) title="{{ $lastBill->document_no }}" @endif>{{ __('sales::counter.k_print') }}<kbd>F10</kbd></button>
            <button type="button" class="pos-kb" @click="openLast()" @disabled(! $lastBill)
                    @if ($lastBill) title="{{ $lastBill->document_no }}" @endif>{{ __('sales::counter.k_last') }}<kbd>F12</kbd></button>
            <button type="button" class="pos-kb is-pk" @click="openPieces()" :disabled="! hasTracked">{{ __('sales::counter.k_pieces') }}<kbd>Alt+I</kbd></button>
            <button type="button" class="pos-kb" @click="openPickup()">{{ __('sales::counter.k_pickup') }}<kbd>Alt+T</kbd></button>
            <button type="button" class="pos-kb" @click="openDeposit()">{{ __('sales::counter.k_deposit') }}<kbd>Alt+B</kbd></button>
            <button type="button" class="pos-kb" @click="openCoupon()" :disabled="lines.length === 0">{{ __('sales::counter.k_coupon') }}<kbd>F7</kbd></button>
            <button type="button" class="pos-kb" @click="openDrawer()">{{ __('sales::counter.k_drawer') }}<kbd>Ctrl+D</kbd></button>
            <button type="button" class="pos-kb" @click="openWeigh()" :disabled="lines.length === 0">{{ __('sales::counter.k_scale') }}<kbd>Alt+W</kbd></button>
            <button type="button" class="pos-kb" @click="openX()">{{ __('sales::counter.k_x') }}<kbd>Ctrl+X</kbd></button>
            <button type="button" class="pos-kb" @click="closeShift()">{{ __('sales::counter.k_close') }}<kbd>Ctrl+H</kbd></button>
            <span class="pos-sp"></span>
            <button type="button" class="pos-kb is-esc" @click="escape()">{{ __('sales::counter.k_cancel') }}<kbd>Esc</kbd></button>
            <button type="button" class="pos-kb is-pay" @click="pay()" :disabled="lines.length === 0">{{ __('sales::counter.k_pay') }}<kbd>F9</kbd></button>
        </nav>

        {{-- "সব শাখা"-র লাইনের বোতামের ফর্ম — হেডারের শাখা বাছার একই দরজা ([[PosController]] allBranchesShift) --}}
        @if ($allBranchesShift)
            <form id="pos-allb-switch" method="POST" action="{{ route('branch.switch') }}" hidden>
                @csrf
                <input type="hidden" name="branch_id" value="{{ $allBranchesShift->id }}">
            </form>
        @endif

        {{-- F6 · রাখা বিল — প্রতিটার নিজের ফর্ম (ফর্মের ভেতরে ফর্ম চলে না) --}}
        <div x-show="heldOpen" x-effect="panel($el, heldOpen)" x-cloak class="pos-modal" @click.self="heldOpen = false">
            <div class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-held-h">
                <h2 id="pos-held-h">{{ __('sales::counter.held_title') }}</h2>
                @forelse ($parked as $bill)
                    <form method="POST" action="{{ route('sales.pos.resume', ['invoice' => $bill->id, ...$stay]) }}">
                        @csrf
                        <button type="submit" class="pos-held tabular-nums">
                            <b>{{ $bill->no }}</b><span>{{ $bill->lines }} · ৳{{ Money::format($bill->total) }} · {{ $bill->since }}</span>
                        </button>
                    </form>
                @empty
                    <p class="pos-empty">{{ __('sales::counter.held_none') }}</p>
                @endforelse
                <button type="button" class="pos-kb" @click="heldOpen = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
            </div>
        </div>

        @php($depBack = old('_dialog') === 'deposit')
        @php($pickBack = old('_dialog') === 'pickup')
        {{-- Alt+T · টাকা তোলা — সাক্ষীর পিনে, সেফ/মূল ক্যাশে ([[ShiftMovements::pickup()]]); ⓘ Ctrl+T ব্রাউজার নিজে রাখে (নতুন ট্যাব), তাই Alt+T --}}
        {{-- ⓘ ভুল পিনে পর্দা আবার খোলে, লেখা থাকে, ভুলটা ভেতরে — ব্যাংকে জমার একই নিয়ম (POS gate round 2, web-design-guidelines) --}}
        <div x-show="picking" x-effect="panel($el, picking)" x-cloak class="pos-modal" @click.self="picking = false" @if ($pickBack) x-init="openPickup()" @endif>
            <form method="POST" action="{{ route('sales.pos.pickup', ['shift' => $shift->id, ...$stay]) }}" class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-pick-h">
                @csrf
                <input type="hidden" name="_dialog" value="pickup">
                <h2 id="pos-pick-h">{{ __('sales::counter.pickup_title') }}</h2>
                @if ($pickBack && $errors->any())
                    <p class="pos-alert" role="alert">{{ $errors->first() }}</p>
                @endif
                <p class="pos-hint">{{ __('sales::counter.pickup_hint') }}</p>
                <label class="pos-field-row">{{ __('sales::counter.pickup_amount') }}
                    <input type="number" name="amount" step="0.01" min="0.01" inputmode="decimal" autocomplete="off" required x-ref="pickAmount" value="{{ $pickBack ? old('amount') : '' }}">
                </label>
                <label class="pos-field-row">{{ __('sales::counter.pickup_to') }}
                    <select name="to_account_id" required>
                        @foreach ($pickupTo as $account)
                            <option value="{{ $account->id }}" @selected($pickBack && old('to_account_id') == $account->id)>{{ $account->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="pos-field-row">{{ __('sales::counter.pickup_witness') }}
                    <select name="witnessed_by" required>
                        <option value="">{{ __('sales::counter.giver_pick') }}</option>
                        @foreach ($witnesses as $w)
                            <option value="{{ $w->id }}" @selected($pickBack && old('witnessed_by') == $w->id)>{{ $w->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="pos-field-row">{{ __('sales::counter.pickup_pin') }}
                    <input type="password" name="witness_pin" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" required autocomplete="off">
                </label>
                <label class="pos-field-row">{{ __('sales::counter.pickup_envelope') }}
                    <input type="text" name="reference" maxlength="60" autocomplete="off" spellcheck="false" value="{{ $pickBack ? old('reference') : '' }}">
                </label>
                <div class="pos-row">
                    <button type="submit" class="pos-kb is-pay">{{ __('sales::counter.pickup_go') }}</button>
                    <button type="button" class="pos-kb" @click="picking = false">{{ __('core.action.cancel') }}<kbd>Esc</kbd></button>
                </div>
            </form>
        </div>

        {{-- Alt+B · ব্যাংকে জমা — টাকা তোলার একই ধাঁচ (মালিকের ok ১০ ডিসেম্বর ২০২৬): সাক্ষীর পিন, স্লিপ নম্বর বাধ্যতামূলক, ড্রয়ারের অঙ্কের বেশি নয় ([[ShiftMovements::bankDeposit()]]);
             ⓘ ব্যাংক খাত কেবল এই শিফটের শাখার ([[PosController]] bankTo) --}}
        {{-- ⓘ ভুল পিন/স্লিপে পর্দা নিজেই আবার খোলে, লেখা ঘর ভরা থাকে, ভুলটা ঘরের পাশে (web-design-guidelines: errors inline) — `_dialog` দিয়ে টাকা তোলার পুরোনো মান আলাদা --}}
        <div x-show="depositing" x-effect="panel($el, depositing)" x-cloak class="pos-modal" @click.self="depositing = false" @if ($depBack) x-init="openDeposit()" @endif>
            <form method="POST" action="{{ route('sales.pos.bank_deposit', ['shift' => $shift->id, ...$stay]) }}" class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-dep-h">
                @csrf
                <input type="hidden" name="_dialog" value="deposit">
                <h2 id="pos-dep-h">{{ __('sales::counter.deposit_title') }}</h2>
                @if ($depBack && $errors->any())
                    <p class="pos-alert" role="alert">{{ $errors->first() }}</p>
                @endif
                <p class="pos-hint">{{ __('sales::counter.deposit_hint') }}</p>
                @if ($bankTo->isEmpty())
                    <p class="pos-alert" role="status">{{ __('sales::counter.deposit_no_bank') }}</p>
                @endif
                <label class="pos-field-row">{{ __('sales::counter.pickup_amount') }}
                    <input type="number" name="amount" step="0.01" min="0.01" inputmode="decimal" autocomplete="off" required x-ref="depAmount" value="{{ $depBack ? old('amount') : '' }}">
                </label>
                <label class="pos-field-row">{{ __('sales::counter.deposit_to') }}
                    <select name="to_account_id" required>
                        @foreach ($bankTo as $account)
                            <option value="{{ $account->id }}" @selected($depBack && old('to_account_id') == $account->id)>{{ $account->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="pos-field-row">{{ __('sales::counter.deposit_slip') }}
                    <input type="text" name="reference" maxlength="60" required autocomplete="off" spellcheck="false" value="{{ $depBack ? old('reference') : '' }}">
                </label>
                <label class="pos-field-row">{{ __('sales::counter.pickup_witness') }}
                    <select name="witnessed_by" required>
                        <option value="">{{ __('sales::counter.giver_pick') }}</option>
                        @foreach ($witnesses as $w)
                            <option value="{{ $w->id }}" @selected($depBack && old('witnessed_by') == $w->id)>{{ $w->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="pos-field-row">{{ __('sales::counter.pickup_pin') }}
                    <input type="password" name="witness_pin" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" required autocomplete="off">
                </label>
                <div class="pos-row">
                    <button type="submit" class="pos-kb is-pay" @disabled($bankTo->isEmpty())>{{ __('sales::counter.deposit_go') }}</button>
                    <button type="button" class="pos-kb" @click="depositing = false">{{ __('core.action.cancel') }}<kbd>Esc</kbd></button>
                </div>
            </form>
        </div>

        {{-- Ctrl+P / F11 · দাম আর মজুদ দেখা — বিলে কিছু যোগ হয় না --}}
        <div x-show="checking" x-effect="panel($el, checking)" x-cloak class="pos-modal" @click.self="checking = false">
            <div class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-check-h">
                <h2 id="pos-check-h">{{ __('sales::counter.check_title') }}</h2>
                <p class="pos-hint">{{ __('sales::counter.check_hint') }}</p>
                <input type="search" x-model="checkTerm" x-ref="checkTerm" autocomplete="off" spellcheck="false"
                       placeholder="{{ __('sales::counter.search') }}" aria-label="{{ __('sales::counter.search') }}" class="pos-check-in">
                <table class="ui-lines pos-grid tabular-nums" x-show="checked.length > 0">
                    <thead><tr>
                        <th scope="col">{{ __('sales::counter.col_product') }}</th>
                        <th scope="col" class="pos-r">{{ __('sales::counter.col_price') }}</th>
                        <th scope="col" class="pos-r">{{ __('sales::counter.col_stock') }}</th>
                    </tr></thead>
                    <tbody>
                        <template x-for="p in checked" :key="p.id">
                            <tr><td><b x-text="p.name"></b> <small class="pos-hint" x-text="p.code"></small></td>
                                <td class="pos-r" x-text="'৳' + money(p.rate)"></td>
                                <td class="pos-r" :class="$num(p.available) <= 5 ? 'pos-low' : ''"><span x-text="qty(p.available)"></span> <span x-text="p.unit"></span></td></tr>
                        </template>
                    </tbody>
                </table>
                <p class="pos-empty" x-show="checkTerm.trim() !== '' && checked.length === 0" x-cloak>{{ __('sales::counter.no_match') }}</p>
                <button type="button" class="pos-kb" @click="checking = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
            </div>
        </div>

        {{-- Ctrl+X · X রিপোর্ট — ক্যাশিয়ার কেবল গোনা দেখেন; নগদের অঙ্ক কেবল তত্ত্বাবধায়ক (না-দেখে গোনা রক্ষা) --}}
        <div x-show="xOpen" x-effect="panel($el, xOpen)" x-cloak class="pos-modal" @click.self="xOpen = false">
            <div class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-x-h">
                <h2 id="pos-x-h">{{ __('sales::counter.x_title', ['till' => $tillName]) }}</h2>
                <p class="pos-hint" x-show="xData === null && xError === ''">{{ __('sales::counter.x_loading') }}</p>
                <p class="pos-alert" role="alert" x-show="xError !== ''" x-text="xError"></p>
                <template x-if="xData">
                    <div>
                        <dl class="pos-tot tabular-nums">
                            <div><dt>{{ __('sales::counter.x_number') }}</dt><dd x-text="xData.number"></dd></div>
                            <div><dt>{{ __('sales::counter.close_since') }}</dt><dd x-text="xData.since"></dd></div>
                            <div><dt>{{ __('sales::counter.x_bills') }}</dt><dd x-text="xData.bills"></dd></div>
                            <template x-if="xData.full">
                                <div class="is-muted"><dt>{{ __('sales::counter.x_opening') }}</dt><dd x-text="'৳' + money(xData.opening)"></dd></div>
                            </template>
                            <template x-if="xData.full">
                                <div class="is-muted"><dt>{{ __('sales::counter.x_cash_in') }}</dt><dd x-text="'৳' + money(xData.cash_in)"></dd></div>
                            </template>
                            <template x-if="xData.full">
                                <div class="is-muted"><dt>{{ __('sales::counter.x_cash_out') }}</dt><dd x-text="'৳' + money(xData.cash_out)"></dd></div>
                            </template>
                            <template x-if="xData.full">
                                <div><dt><b>{{ __('sales::counter.x_expected') }}</b></dt><dd><b x-text="'৳' + money(xData.expected)"></b></dd></div>
                            </template>
                        </dl>
                        <p class="pos-hint" x-show="!xData.full">{{ __('sales::counter.x_blind') }}</p>
                        <p class="pos-alert" role="status" x-show="xData.pickup_due">{{ __('sales::counter.x_pickup_due') }}</p>
                    </div>
                </template>
                <button type="button" class="pos-kb" @click="xOpen = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
            </div>
        </div>

        {{-- F7 · কুপনের কোড — কোন সারিতে খাটে সার্ভার বলে, বেশি ছাড়ের সারিতে বসে --}}
        <div x-show="couponOpen" x-effect="panel($el, couponOpen)" x-cloak class="pos-modal" @click.self="couponOpen = false">
            <div class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-coupon-h">
                <h2 id="pos-coupon-h">{{ __('sales::counter.coupon_title') }}</h2>
                <label class="pos-field-row">{{ __('sales::counter.coupon_code') }}
                    <input type="text" autocomplete="off" spellcheck="false" autocapitalize="characters" x-ref="couponInput"
                           x-model="couponInput" @keydown.enter.prevent="checkCoupon(couponInput)">
                </label>
                <p class="pos-alert" role="alert" x-show="couponMsg !== ''" x-text="couponMsg"></p>
                <button type="button" class="pos-kb is-pay" @click="checkCoupon(couponInput)">{{ __('sales::counter.coupon_apply') }}<kbd>Enter</kbd></button>
                <button type="button" class="pos-kb" @click="couponOpen = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
            </div>
        </div>

        {{-- Ctrl+D / Alt+W · যন্ত্রের খবর --}}
        <p class="pos-device-msg" role="status" aria-live="polite" x-show="deviceMsg !== ''" x-cloak x-text="deviceMsg"></p>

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

        {{-- Alt+I · পিস বাছুন — এই পণ্যের এই গুদামের পিস, পুরনোটা আগে (FIFO); বিক্রিযোগ্য নয় এমন পিস ধূসর (মালিকের ok করা নমুনা, ১১ ডিসেম্বর ২০২৬) --}}
        <div x-show="pieceOpen" x-effect="panel($el, pieceOpen)" x-cloak class="pos-modal" @click.self="pieceOpen = false">
            <template x-if="pieceOpen">
            <div class="pos-dialog pos-pieces" role="dialog" aria-modal="true" aria-labelledby="pos-piece-h">
                <h2 id="pos-piece-h" x-text="@js(__('sales::counter.piece_title', ['product' => '__P__'])).replace('__P__', pieceLineNow ? pieceLineNow.name : '')"></h2>
                <p class="pos-hint tabular-nums" x-text="pieceCountText"></p>
                <div class="pos-piece-row">
                    <label class="pos-field-row">{{ __('sales::counter.piece_scan') }}
                        <input type="text" inputmode="text" autocomplete="off" spellcheck="false" x-ref="pieceScan" x-model="pieceScan"
                               @keydown.enter.prevent="pieceScan.trim() === '' ? donePieces() : scanPiece()" class="tabular-nums">
                    </label>
                    <label class="pos-field-row">{{ __('sales::counter.piece_warranty') }}
                        <template x-if="pieceLineNow">
                            <input type="number" min="0" max="600" step="1" inputmode="numeric" autocomplete="off" x-model="pieceLineNow.warranty" class="tabular-nums">
                        </template>
                    </label>
                </div>
                <p class="pos-alert" role="alert" x-show="pieceErr !== ''" x-text="pieceErr"></p>
                <p class="pos-hint" role="status" x-show="pieceLoading">{{ __('sales::counter.piece_loading') }}</p>
                <div class="pos-scroll pos-piece-list" tabindex="0" role="region" aria-labelledby="pos-piece-h" x-show="! pieceLoading">
                    <table class="ui-lines pos-lines tabular-nums">
                        <thead>
                            <tr>
                                <th scope="col"><span class="sr-only">{{ __('sales::counter.piece_pick') }}</span></th>
                                <th scope="col">IMEI-1 / {{ __('sales::counter.piece_serial') }}</th>
                                <th scope="col">IMEI-2</th>
                                <th scope="col">{{ __('sales::counter.piece_came') }}</th>
                                <th scope="col" class="pos-r">{{ __('sales::counter.piece_days') }}</th>
                                <th scope="col">{{ __('sales::counter.piece_state') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="piece in pieceList" :key="piece.number">
                                <tr :class="isPicked(piece) ? 'is-cur' : ''">
                                    <td>
                                        <input type="checkbox" :checked="isPicked(piece)" :disabled="! piece.sellable" @change="togglePiece(piece)"
                                               :aria-label="@js(__('sales::counter.piece_pick')) + ' · ' + (piece.imei1 || piece.number)">
                                        <span class="pos-tag is-warn" x-show="piece.number === firstSellable && ! isPicked(piece)">{{ __('sales::counter.piece_first') }}</span>
                                    </td>
                                    <td x-text="piece.imei1 || piece.number"></td>
                                    <td x-text="piece.imei2 || '—'"></td>
                                    <td x-text="piece.received || '—'"></td>
                                    <td class="pos-r" x-text="pieceDays(piece)"></td>
                                    <td><span class="pos-tag" :class="piece.sellable ? 'is-ok' : 'is-bad'" x-text="piece.label"></span></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <p class="pos-empty" x-show="pieceList.length === 0 && pieceErr === ''">{{ __('sales::counter.piece_none') }}</p>
                </div>
                <p class="pos-hint">{{ __('sales::counter.piece_rule') }}</p>
                <button type="button" class="pos-kb is-pay" @click="donePieces()">{{ __('sales::counter.piece_done') }}<kbd>Enter</kbd></button>
                <button type="button" class="pos-kb" @click="pieceOpen = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
            </div>
            </template>
        </div>

        {{-- ⋮ → সম্পাদনা · ২খ (মালিকের ok করা নমুনা s2b, ১১ ডিসেম্বর ২০২৬): পিস ও IMEI · অন্য শাখার মজুদ · ওয়ারেন্টি · দাম বদল (অনুমোদন লাগে).
             ⓘ পিস বদল কার্টেই — বিল পাকা হলে "আগে → এখন" খাতায় ([[PosController]] piece_swaps); আগের পিস তখনো গুদামেই, কারণ নম্বর বেরোয় কেবল বিল পাকা হলে --}}
        <div x-show="editAt !== null" x-effect="panel($el, editAt !== null)" x-cloak class="pos-modal" @click.self="editAt = null"
             @keydown.enter="$event.target.tagName === 'BUTTON' ? null : saveEdit()">
            <template x-if="editAt !== null">
            <div class="pos-dialog pos-pieces pos-edit" role="dialog" aria-modal="true" aria-labelledby="pos-edit-h">
                <h2 id="pos-edit-h" x-text="editLine ? @js(__('sales::counter.edit_title', ['n' => '__N__', 'product' => '__P__'])).replace('__N__', editAt + 1).replace('__P__', editLine.name) : ''"></h2>
                <div class="pos-tabs" role="tablist" aria-label="{{ __('sales::counter.edit_tabs') }}">
                    <button type="button" role="tab" id="pos-tab-piece" aria-controls="pos-tp-piece" x-show="editLine && editLine.serial" :aria-selected="isTab('piece') ? 'true' : 'false'" @click="showTab('piece')">{{ __('sales::counter.tab_piece') }}</button>
                    <button type="button" role="tab" id="pos-tab-elsewhere" aria-controls="pos-tp-elsewhere" :aria-selected="isTab('elsewhere') ? 'true' : 'false'" @click="showTab('elsewhere')">{{ __('sales::counter.tab_elsewhere') }}</button>
                    <button type="button" role="tab" id="pos-tab-warranty" aria-controls="pos-tp-warranty" x-show="editLine && editLine.serial" :aria-selected="isTab('warranty') ? 'true' : 'false'" @click="showTab('warranty')">{{ __('sales::counter.tab_warranty') }}</button>
                    <button type="button" role="tab" id="pos-tab-price" aria-controls="pos-tp-price" :aria-selected="isTab('price') ? 'true' : 'false'" @click="showTab('price')">{{ __('sales::counter.tab_price') }}</button>
                </div>

                {{-- পিস ও IMEI --}}
                <div id="pos-tp-piece" role="tabpanel" aria-labelledby="pos-tab-piece" x-show="isTab('piece')" class="pos-tp">
                    <label class="pos-field-row">{{ __('sales::counter.piece_scan') }}
                        <input type="text" inputmode="text" autocomplete="off" spellcheck="false" x-model="pieceScan"
                               @keydown.enter.prevent.stop="scanPiece()" class="tabular-nums">
                    </label>
                    <p class="pos-note is-b" x-show="swapNote !== ''" x-text="swapNote"></p>
                    <p class="pos-alert" role="alert" x-show="pieceErr !== ''" x-text="pieceErr"></p>
                    <p class="pos-hint" role="status" x-show="pieceLoading">{{ __('sales::counter.piece_loading') }}</p>
                    <div class="pos-scroll pos-piece-list" tabindex="0" role="region" aria-label="{{ __('sales::counter.tab_piece') }}" x-show="! pieceLoading">
                        <table class="ui-lines pos-lines tabular-nums">
                            <thead>
                                <tr>
                                    <th scope="col"><span class="sr-only">{{ __('sales::counter.piece_pick') }}</span></th>
                                    <th scope="col">IMEI-1 / {{ __('sales::counter.piece_serial') }}</th>
                                    <th scope="col">IMEI-2</th>
                                    <th scope="col">{{ __('sales::counter.piece_came') }}</th>
                                    <th scope="col" class="pos-r">{{ __('sales::counter.piece_days') }}</th>
                                    <th scope="col">{{ __('sales::counter.piece_state') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="piece in pieceList" :key="'e' + piece.number">
                                    <tr :class="isPicked(piece) ? 'is-cur' : ''">
                                        <td>
                                            <input type="checkbox" :checked="isPicked(piece)" :disabled="! piece.sellable" @change="togglePiece(piece)"
                                                   :aria-label="@js(__('sales::counter.piece_pick')) + ' · ' + (piece.imei1 || piece.number)">
                                            <span class="pos-tag" x-show="editBefore.includes(piece.number)">{{ __('sales::counter.piece_now') }}</span>
                                            <span class="pos-tag is-warn" x-show="piece.number === firstSellable && ! isPicked(piece)">{{ __('sales::counter.piece_first') }}</span>
                                        </td>
                                        <td x-text="piece.imei1 || piece.number"></td>
                                        <td x-text="piece.imei2 || '—'"></td>
                                        <td x-text="piece.received || '—'"></td>
                                        <td class="pos-r" x-text="pieceDays(piece)"></td>
                                        <td><span class="pos-tag" :class="piece.sellable ? 'is-ok' : 'is-bad'" x-text="piece.label"></span></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <p class="pos-empty" x-show="pieceList.length === 0 && pieceErr === ''">{{ __('sales::counter.piece_none') }}</p>
                    </div>
                    <p class="pos-note is-a">{{ __('sales::counter.piece_rule') }}</p>
                </div>

                {{-- অন্য শাখার মজুদ — কেবল দেখা, এই কোম্পানির শাখাগুলো --}}
                <div id="pos-tp-elsewhere" role="tabpanel" aria-labelledby="pos-tab-elsewhere" x-show="isTab('elsewhere')" class="pos-tp">
                    <p class="pos-hint" role="status" x-show="elsewhereLoading">{{ __('sales::counter.piece_loading') }}</p>
                    <p class="pos-alert" role="alert" x-show="elsewhereErr !== ''" x-text="elsewhereErr"></p>
                    <table class="ui-lines pos-grid tabular-nums" x-show="! elsewhereLoading && elsewhere.length > 0">
                        <thead><tr>
                            <th scope="col">{{ __('sales::counter.col_branch') }}</th>
                            <th scope="col">{{ __('sales::counter.col_warehouse') }}</th>
                            <th scope="col" class="pos-r">{{ __('sales::counter.col_stock') }}</th>
                        </tr></thead>
                        <tbody>
                            <template x-for="row in elsewhere" :key="'w' + row.warehouse_id">
                                <tr :class="row.here ? 'is-cursor' : ''"><td x-text="row.branch"></td><td x-text="row.warehouse"></td><td class="pos-r" x-text="qty(row.qty)"></td></tr>
                            </template>
                        </tbody>
                    </table>
                    <p class="pos-empty" x-show="! elsewhereLoading && elsewhere.length === 0 && elsewhereErr === ''">{{ __('sales::counter.elsewhere_none') }}</p>
                </div>

                {{-- ওয়ারেন্টি --}}
                <div id="pos-tp-warranty" role="tabpanel" aria-labelledby="pos-tab-warranty" x-show="isTab('warranty')" class="pos-tp">
                    <template x-if="editLine">
                        <label class="pos-field-row">{{ __('sales::counter.piece_warranty') }}
                            <input type="number" min="0" max="600" step="1" inputmode="numeric" autocomplete="off" x-model="editLine.warranty" class="tabular-nums">
                        </label>
                    </template>
                    <p class="pos-hint tabular-nums" x-show="editLine && warrantyEnd(editLine) !== ''"
                       x-text="editLine ? @js(__('sales::counter.piece_warranty_until', ['months' => '__M__', 'date' => '__D__'])).replace('__M__', editLine.warranty).replace('__D__', warrantyEnd(editLine)) : ''"></p>
                </div>

                {{-- দাম বদল · ছাড় — মালিকের সই লাগে (বিল পাকার সময় সার্ভার চায়, [[PosService]]) --}}
                <div id="pos-tp-price" role="tabpanel" aria-labelledby="pos-tab-price" x-show="isTab('price')" class="pos-tp">
                    <template x-if="editLine">
                        <div class="pos-piece-row">
                            <label class="pos-field-row">{{ __('sales::counter.col_price') }}
                                <input type="number" step="0.01" min="0" inputmode="decimal" autocomplete="off" x-model="editLine.rate" class="tabular-nums">
                            </label>
                            @if ($discountOn)
                                <label class="pos-field-row">{{ __('sales::counter.col_disc') }}
                                    <input id="pos-edit-disc" type="number" step="0.01" min="0" inputmode="decimal" autocomplete="off" x-model="editLine.discount" :max="lineBase(editLine)" class="tabular-nums">
                                </label>
                            @endif
                        </div>
                    </template>
                    <p class="pos-note is-a">{{ __('sales::counter.price_note') }}</p>
                </div>

                <div class="pos-dlgf">
                    <span class="pos-hint">{{ __('sales::counter.edit_foot') }}</span>
                    <button type="button" class="pos-kb is-esc" @click="voidFromEdit()">{{ __('sales::counter.m_void') }}<kbd>Del</kbd></button>
                    <button type="button" class="pos-kb is-pri" @click="saveEdit()">{{ __('sales::counter.update') }}<kbd>Enter</kbd></button>
                    <button type="button" class="pos-kb" @click="editAt = null">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
                </div>
            </div>
            </template>
        </div>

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
                               'F8' => 'k_return', 'F9' => 'k_pay', 'F10' => 'k_print', 'F11' => 'k_stock', 'F12' => 'k_last', 'Ctrl+P' => 'k_price', 'Alt+T' => 'k_pickup', 'Alt+B' => 'k_deposit', 'Ctrl+X' => 'k_x', 'Del' => 'k_void', 'F7' => 'k_coupon', 'Ctrl+D' => 'k_drawer', 'Alt+W' => 'k_scale', 'Ctrl+H' => 'k_close', 'Esc' => 'k_cancel'] as $key => $label)
                        <div><dt><kbd>{{ $key }}</kbd></dt><dd>{{ __('sales::counter.'.$label) }}</dd></div>
                    @endforeach
                </dl>
                <button type="button" class="pos-kb" @click="helping = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
            </div>
        </div>

        {{-- F8 · কাউন্টার থেকেই ফেরত (আগের কাউন্টারের একই ফর্ম) --}}
        <div x-show="returning" x-effect="panel($el, returning)" x-cloak class="pos-modal" @click.self="returning = false">
            <form method="POST" action="{{ route('sales.pos.return', $stay) }}" class="pos-dialog" role="dialog" aria-modal="true" aria-labelledby="pos-ret-h">
                @csrf
                <input type="hidden" name="warehouse_id" value="{{ $warehouse?->id }}">
                <h2 id="pos-ret-h">{{ __('sales::message.pos_return') }}</h2>
                <div class="pos-row">
                    <input type="text" x-model="billNo" name="document_no" x-ref="billNo" autocomplete="off" spellcheck="false" @keydown.enter.prevent="findBill()"
                           placeholder="{{ __('sales::field.inv_number') }}" aria-label="{{ __('sales::field.inv_number') }}">
                    <button type="button" class="pos-kb" @click="findBill()">{{ __('core.action.search') }}</button>
                </div>
                <p x-show="billError" x-cloak class="pos-alert" x-text="billError"></p>
                <template x-if="bill">
                    <div>
                        <p class="pos-hint"><span x-text="bill.customer"></span> · <span class="tabular-nums" x-text="bill.date"></span></p>
                        <template x-for="(line, i) in bill.lines" :key="line.id">
                            <div class="pos-row">
                                <span class="pos-grow" :id="'posr-' + i + '-product'" x-text="line.name"></span>
                                <span class="tabular-nums" x-text="(roomOn(line)) + ' / ' + (line.qty)"></span>
                                <input type="number" step="0.01" min="0" :max="roomOn(line)" x-model="line.take" :name="'lines[' + i + '][qty]'"
                                       :aria-labelledby="'posr-' + i + '-product'" aria-label="{{ __('sales::field.quantity') }}" class="pos-cell">
                                <input type="hidden" :name="'lines[' + i + '][product_id]'" :value="line.product_id">
                                <input type="hidden" :name="'lines[' + i + '][sales_invoice_line_id]'" :value="line.id">
                            </div>
                        </template>
                        <label class="pos-row"><input type="checkbox" name="refund" value="1" x-model="refunding"> {{ __('sales::message.pos_refund_cash') }}</label>
                        <div class="pos-row">
                            <button type="submit" class="pos-kb is-pay">{{ __('sales::action.take_back') }}</button>
                            <button type="button" class="pos-kb" @click="returning = false">{{ __('core.action.cancel') }}</button>
                        </div>
                    </div>
                </template>
            </form>
        </div>
    </div>
</x-layouts.app>
