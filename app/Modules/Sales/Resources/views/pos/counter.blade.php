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
    // ⓘ বাতিলের কারণগুলো — x-data-র ভিতরে `\App\…` লিখলে CSP-পাহারা (NoAlpineBindingReachesPastTheCspParser) সেটাকে বাঁধনের অংশ পড়ে
    $voidReasons = \App\Modules\Sales\Http\Controllers\PosController::VOID_REASONS;
    $voidTexts = collect($voidReasons)->mapWithKeys(fn ($r) => ['void_'.$r => __('sales::counter.void_'.$r)])->all();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales::counter.sale_strip', ['till' => $tillName]) }}</x-slot:title>
    <x-page-css name="pos" />

    @include('sales::pos.partials.display-hook')
    <div data-pos-sale :data-mode="mode"
         x-data="pos(@js($products), @js($walkinId), @js($resumed), @js($discountOn), @js($tenderMethods), @js($roundingOn), {
             urls: { giftCard: @js(route('sales.pos.gift_card')), tradeLookup: @js(route('sales.pos.trade_lookup', [], false)), oos: @js(route('sales.pos.out_of_stock', [], false)), bill: @js(route('sales.pos.bill')), lookup: @js(route('sales.pos.lookup')), pieces: @js(route('sales.pos.pieces')), elsewhere: @js(route('sales.pos.elsewhere')), split: @js(route('sales.pos.split', [], false)), batches: @js(route('sales.pos.batches', [], false)), close: @js(route('sales.pos.close', ['shift' => $shift->id, 'counter' => 1])),
                     lastPrint: @js($lastBill ? route('sales.print.invoice', ['invoice' => $lastBill->id, 'paper' => $receiptPaper]) : ''),
                     lastShow: @js($lastBill ? route('sales.invoice.show', $lastBill) : ''),
                     x: @js(route('sales.pos.x', ['shift' => $shift->id])), offers: @js(route('sales.pos.offers')), coupon: @js(route('sales.pos.coupon')), drawer: @js(route('sales.pos.drawer', ['shift' => $shift->id])), csrf: @js(csrf_token()),
                     serials: @js(\Illuminate\Support\Facades\Route::has('inventory.serial.index') ? route('inventory.serial.index') : ''),
                     cardStart: @js(route('sales.pos.card_charge.start')), cardShow: @js(route('sales.pos.card_charge.show', ['charge' => '__C__'])),
                     cardByHand: @js(route('sales.pos.card_charge.by_hand', ['charge' => '__C__'])), cardCancel: @js(route('sales.pos.card_charge.cancel', ['charge' => '__C__'])),
                     billQr: @js(route('sales.pos.bill_qr')),
                     sellerLedger: @js(\Illuminate\Support\Facades\Route::has('customer.show') && auth()->user()?->can('customer.view') ? route('customer.show', ['customer' => '__ID__']) : '') },
             devices: @js($devices), custPhones: @js($customers->mapWithKeys(fn ($c) => [(string) $c->id => (string) $c->phone])), emiPlans: @js($emiPlans ?? []),
             custLimits: @js($customers->mapWithKeys(fn ($c) => [(string) $c->id => $c->effectiveCreditLimit()])), trade: @js($trade),
             cardTerminals: @js($cardTerminals ?? []), qrMethodIds: @js($qrMethodIds ?? []), features: @js($features ?? []),
             cartBack: @js($errors->any() ? (string) old('idempotency_key', '') : ''),
             custAddresses: @js($trade ? $customers->mapWithKeys(fn ($c) => [(string) $c->id => (string) $c->address()])->filter()->all() : []),
             custList: @js($customers->map(fn ($c) => ['id' => $c->id, 'name' => $c->nameWithPoint(), 'phone' => (string) $c->phone,
                 // ⓘ কোম্পানির বিলে বাছার যোগ্য — সাধারণ গ্রাহক (CONSUMER) আর হাঁটা খদ্দের নয়
                 'corp' => (int) $c->id !== (int) $walkinId && $c->partyType?->code !== null && $c->partyType->code !== 'CONSUMER',
                 'find' => mb_strtolower(implode(' ', [$c->code, $c->name_en, $c->name_bn, $c->phone, preg_replace('/\D/', '', (string) $c->phone)]))] + ($customerFacts[(string) $c->id] ?? []))->values()),
             custNew: { url: @js(route('sales.pos.customer.store')), type: @js((int) (\App\Modules\MasterData\Models\PartyType::query()->for('customer')->where('is_active', true)->where('code', 'CONSUMER')->value('id') ?? 0)) },
             shiftFrom: @js($shift->opened_at?->toIso8601String()), startMode: @js((string) request()->query('mode', 'sale')),
             texts: { walkin: @js(__('sales::counter.top_walkin')), batchLine: @js(__('sales::counter.batch_line', ['no' => ':no', 'exp' => ':exp'])), batchNext: @js(__('sales::counter.batch_next', ['no' => ':no'])), batchExpired: @js(__('sales::counter.batch_expired')), packEq: @js(__('sales::counter.pack_eq', ['v' => ':v'])), packStrips: @js(__('sales::counter.pack_strips', ['s' => ':s'])), packPcs: @js(__('sales::counter.pack_pcs', ['p' => ':p'])), giftFail: @js(__('pos::gift.not_found')), tradeNoGuide: @js(__('sales::counter.trade_no_guide')), filterTitle: @js(__('sales::counter.filter_title')), filterHint: @js(__('sales::counter.filter_hint')), filterPicked: @js(__('sales::counter.filter_picked')), filterCond: { new: @js(__('sales::counter.cond_new')), used: @js(__('sales::counter.cond_used')) }, filterKind: { serial: @js(__('sales::counter.kind_serial')), plain: @js(__('sales::counter.kind_plain')) }, buySplitTo: @js(__('sales::counter.buy_split_to', ['way' => ':way'])), buySplitDrawer: @js(__('sales::counter.buy_split_drawer')), buySplitCredit: @js(__('sales::counter.buy_split_credit')), buySoldBefore: @js(__('sales::counter.buy_sold_before')), s10Title: @js(__('sales::counter.s10_title')), s10Sent: @js(__('sales::counter.s10_sent')), s10Failed: @js(__('sales::counter.s10_failed')), s10Declined: @js(__('sales::counter.s10_declined')), shiftFor: @js(__('sales::counter.top_shift_for')), emiCharge: @js(__('sales::counter.emi_charge')), emiTooSmall: @js(__('sales::counter.emi_too_small')),
                     billNotFound: @js(__('sales::message.pos_bill_not_found')), cancelBill: @js(__('sales::counter.cancel_confirm')), xFailed: @js(__('sales::counter.x_failed')),
                     drawerFailed: @js(__('sales::counter.drawer_failed')), drawerLogged: @js(__('sales::counter.drawer_logged')),
                     drawerOpened: @js(__('sales::counter.drawer_opened')), drawerNoDevice: @js(__('sales::counter.drawer_no_device')),
                     scaleUnstable: @js(__('sales::counter.scale_unstable')), scaleNone: @js(__('sales::counter.scale_none')), weightBad: @js(__('sales::counter.weight_bad')),
                     couponNone: @js(__('sales::counter.coupon_none')), couponFailed: @js(__('sales::counter.coupon_failed')),
                     pieceNotSellable: @js(__('sales::counter.piece_not_sellable')), pieceTwice: @js(__('sales::counter.piece_twice')), pieceOtherPrice: @js(__('sales::counter.piece_other_price')), pieceUnknown: @js(__('sales::counter.piece_unknown')),
                     pieceNoLine: @js(__('sales::counter.piece_no_line')), pieceLoadFail: @js(__('sales::counter.piece_load_fail')), pieceGap: @js(__('sales::counter.piece_gap')),
                     pieceLeft: @js(__('sales::counter.piece_left')), pieceCount: @js(__('sales::counter.piece_count')),
                     me: @js(auth()->user()?->name), voidRibbon: @js(__('sales::counter.void_ribbon')), swapNote: @js(__('sales::counter.swap_note')),
                     elsewhereFail: @js(__('sales::counter.elsewhere_fail')), oosElsewhere: @js(__('sales::counter.oos_elsewhere')), cbPick: @js(__('sales::counter.cb_pick_company')), mrp: @js(__('sales::counter.mrp')), rxPhoto: @js(__('sales::counter.rx_photo')), cbName: @js(__('sales::counter.cb_need_name')), cbShare: @js(__('sales::counter.cb_need_share')), oosNowhere: @js(__('sales::counter.oos_nowhere')),
                     pieceLuhnOk: @js(__('sales::counter.piece_luhn_ok')),
                     swapLooking: @js(__('sales::counter.swap_looking')), kindSerialNo: @js(__('sales::counter.kind_serial_no')), swapLookHint: @js(__('sales::counter.swap_look_hint')), swapNotOurs: @js(__('sales::counter.swap_not_ours')),
                     swapInStock: @js(__('sales::counter.swap_in_stock')), swapOurBill: @js(__('sales::counter.swap_our_bill')), swapKnown: @js(__('sales::counter.swap_known')),
                     swapChecks: @js(__('sales::counter.swap_checks')), swapGuideLine: @js(__('sales::counter.swap_guide_line')), swapPhotos: @js(__('sales::counter.swap_photos')),
                     swapPhotoAdd: @js(__('sales::counter.swap_photo_add')), swapGot: @js(__('sales::counter.swap_got')), swapRows: @js(__('sales::counter.swap_rows')),
                     swapFoot: @js(__('sales::counter.swap_foot')), swapLimitOk: @js(__('sales::counter.swap_limit_ok')), swapLimitOver: @js(__('sales::counter.swap_limit_over')),
                     swapBox_full: @js(__('sales::counter.swap_box_full')), swapBox_box: @js(__('sales::counter.swap_box_box')), swapBox_none: @js(__('sales::counter.swap_box_none')),
                     pieceLuhnBad: @js(__('sales::counter.piece_luhn_bad')),
                     pieceFrom: @js(__('sales::counter.piece_from')), pieceFifo: @js(__('sales::counter.piece_fifo')),
                     custFound: @js(__('sales::counter.cust_found')), custToday: @js(__('sales::counter.cust_today')), custDaysAgo: @js(__('sales::counter.cust_days_ago')),
                     custNewRequired: @js(__('sales::counter.quick_customer_required')), custNewFailed: @js(__('sales::counter.quick_customer_failed')),
                     voidTexts: @js($voidTexts),
                   },
         })"
         @keydown.window.escape="escape()"
         @keydown.window.f1.prevent="helping = !helping"
         @keydown.window.f2.prevent="openPop()"
         @change="customerChanged($event)"
         @keydown.window.f3.prevent="focusCustomer()"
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
         @keydown.window.alt.h.prevent="openPieceBook(@js(\Illuminate\Support\Facades\Route::has('inventory.serial.index') && auth()->user()?->can('inventory.serial.view') ? route('inventory.serial.index') : ''), 'serial')"
         @keydown.window.alt.r.prevent="openPieceBook(@js(\Illuminate\Support\Facades\Route::has('pos.warranty') && auth()->user()?->can('pos.view') ? route('pos.warranty') : ''), 'q')"
         @keydown.window.alt.e.prevent="emiKey()"
         @keydown.window.alt.c.prevent="focusTradeCheck('checks')"
         @keydown.window.alt.o.prevent="originKey()"
         @keydown.window.alt.p.prevent="priceListKey()"
         @keydown.window.alt.k.prevent="photoKey()"
         @keydown.window.alt.q.prevent="toCounterKey()"
         @keydown.window.alt.g.prevent="toggleGeneric()"
         @keydown.window.alt.n.prevent="focusTradeCheck('neir')"
         @keydown.window.alt.l.prevent="buyLedgerKey()"
         @keydown.window="voidDigit($event, @js(\App\Modules\Sales\Http\Controllers\PosController::VOID_REASONS))">
        <h1 class="sr-only">{{ __('sales::counter.sale_title') }}</h1>

        {{-- ⭐ দুই সারির টপ বার — মালিকের ok করা নমুনা v2 (১৭ ডিসেম্বর ২০২৬); আগের পাতলা পট্টি এই পাতায় লুকায় (pos.css) --}}
        @include('sales::pos.partials.top-bar')

        {{-- ── বিল + ডানে টাকা: একটাই ফর্ম (আগের কাউন্টারের হুবহু ঘর) ── --}}
        <form method="POST" action="{{ route('sales.pos.checkout', $stay) }}" class="pos-billform" id="pos-billform" enctype="multipart/form-data">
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
            {{-- ⭐ বদল — পুরনো ফোনের ঘর, বিলের সাথেই জমা (দাম বিলের একটা অংশ শোধ করে; [[TradeInService::takeIn()]]) --}}
            <template x-if="tradeCredit > 0">
                <span class="contents">
                    <input type="hidden" name="trade_in[product_id]" :value="trade.product_id">
                    <input type="hidden" name="trade_in[imei]" :value="trade.imei">
                    <input type="hidden" name="trade_in[imei2]" :value="trade.imei2">
                    <input type="hidden" name="trade_in[grade_id]" :value="trade.grade_id">
                    <input type="hidden" name="trade_in[price]" :value="trade.price">
                    <input type="hidden" name="trade_in[nid]" :value="trade.nid">
                    <input type="hidden" name="trade_in[declared]" value="1">
                    <input type="hidden" name="trade_in[data_wiped]" value="1">
                    <input type="hidden" name="trade_in[neir_checked]" value="1">
                    <input type="hidden" name="trade_in[accessories]" :value="tradeAccessoriesOut">
                    {{-- ⭐ অবস্থার যাচাই (নমুনা s3) --}}
                    <input type="hidden" name="trade_in[checks][screen]" :value="tradeChecks.screen">
                    <input type="hidden" name="trade_in[checks][body]" :value="tradeChecks.body">
                    <input type="hidden" name="trade_in[checks][battery]" :value="tradeChecks.battery">
                    <input type="hidden" name="trade_in[checks][camera]" :value="tradeChecks.camera">
                    <input type="hidden" name="trade_in[checks][charging]" :value="tradeChecks.charging">
                    <input type="hidden" name="trade_in[checks][box]" :value="tradeChecks.box">
                    <input type="hidden" name="trade_in[approver_id]" :value="trade.approver_id">
                    <input type="hidden" name="trade_in[approver_pin]" :value="trade.approver_pin">
                </span>
            </template>
            <template x-if="giftCredit > 0">
                <span class="contents">
                    <input type="hidden" name="gift_card[code]" :value="giftCode">
                    <input type="hidden" name="gift_card[amount]" :value="giftCredit.toFixed(2)">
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
            @include('sales::pos.partials.colour-ask')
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
                        {{-- ⭐ জেনেরিক — একই জেনেরিকের কম দামের ব্র্যান্ড আগে (ফার্মেসি; Alt+G) --}}
                        <button type="button" class="pos-fbtn" x-show="features.generic" x-cloak @click="toggleGeneric()" :aria-pressed="genericOn ? 'true' : 'false'" data-pos-generic>
                            {{ __('sales::counter.generic_btn') }} <span x-show="genericOn" x-text="genericOf"></span><kbd>Alt+G</kbd>
                        </button>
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
                                    <td><button type="button" class="pos-pick" @click.stop="add(p)" x-text="p.name"></button>
                                        {{-- ⭐ ওষুধ: জেনেরিক · MRP (পুরনোটা কাটা) · Rx --}}
                                        <small class="pos-med" x-show="p.generic || p.mrp" x-cloak>
                                            <span x-text="p.generic"></span>
                                            <span x-text="mrpText(p)"></span>
                                            <s x-show="p.old_mrp" x-text="oldMrpText(p)"></s>
                                            <b class="pos-rx" x-show="p.rx">Rx</b>
                                        </small>
                                    </td>
                                    <td>
                                        {{-- ⓘ নমুনা s1b: বেগুনি = IMEI ×2 / IMEI ×1 / সিরিয়াল · সবুজাভ = পুরনো · ধূসর = সাধারণ --}}
                                        <span class="pos-tag is-used" x-show="p.used" x-cloak>{{ __('sales::counter.kind_used') }}</span>
                                        <span class="pos-tag is-sn" x-show="p.serial && ! p.used" x-text="snKindText(p)">{{ __('sales::counter.kind_serial') }}</span>
                                        <span class="pos-tag" x-show="! p.serial">{{ __('sales::counter.kind_plain') }}</span>
                                    </td>
                                    <td class="pos-r" x-text="'৳' + money(p.rate)"></td>
                                    <td class="pos-r" :class="$num(p.available) <= 5 ? 'pos-low' : ''" x-text="qty(p.available)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <p x-show="visible.length === 0" x-cloak class="pos-empty" x-effect="lookOos()">{{ __('sales::counter.no_match') }}</p>
                    {{-- ⭐ স্টকে নেই — খোঁজায় না মিললে মজুদ-শূন্য পণ্য আর কোন শাখায় আছে (অ্যাপোলোর OOS); বিলে যায় না --}}
                    <ul class="pos-oos" x-show="oos.length > 0" x-cloak data-pos-oos aria-live="polite">
                        <template x-for="o in oos" :key="o.id">
                            <li>
                                <span class="pos-tag is-oos">{{ __('sales::counter.oos_tag') }}</span>
                                <b x-text="o.name"></b>
                                <small x-text="o.code"></small>
                                <span class="pos-ooswhere" x-text="oosWhere(o)"></span>
                            </li>
                        </template>
                    </ul>
                </div>
                <p class="pos-plfoot tabular-nums">
                    <span>{!! __('sales::counter.pop_foot_b') !!}</span>
                    {{-- ⓘ নমুনা s1b-র ডানের রঙের মানে --}}
                    <span>{{ __('sales::counter.pop_legend') }}</span>
                </p>

                {{-- s7 · ছাঁকনি — যা বাছবেন, তালিকায় শুধু সেগুলো --}}
                <div class="pos-fpop" role="dialog" aria-labelledby="pos-filter-h" x-show="filterOpen" x-cloak @keydown.enter.prevent="filterOpen = false">
                    <div class="pos-fhd">
                        <x-ui.icon name="search" :size="18" />
                        <h3 id="pos-filter-h" x-text="filterTitle">{{ __('sales::counter.filter_title') }}</h3>
                        <span class="pos-hint" x-text="filterPicked">{{ __('sales::counter.filter_hint') }}</span>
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
                        {{-- ⓘ নমুনা s7 "অবস্থা" — নতুন / পুরনো (পুরনো-জোড়া পণ্য); গ্রেড ধরে ভাগ পণ্যে নেই, পিসে --}}
                        <div class="pos-grp">
                            <span>{{ __('sales::counter.filter_cond') }}</span>
                            <div class="pos-opts">
                                @foreach (['new', 'used'] as $cond)
                                    <button type="button" @click="f.cond = f.cond === @js($cond) ? '' : @js($cond)" :aria-pressed="f.cond === @js($cond) ? 'true' : 'false'">{{ __('sales::counter.cond_'.$cond) }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="pos-grp" x-show="colours.length > 0">
                            <span>{{ __('sales::counter.filter_colour') }}</span>
                            <div class="pos-opts">
                                <template x-for="c in colours" :key="c.name">
                                    <button type="button" @click="toggleColour(c.name)" :aria-pressed="isColour(c.name) ? 'true' : 'false'"><span x-text="c.name"></span><small x-text="c.count"></small></button>
                                </template>
                            </div>
                        </div>
                        <div class="pos-grp">
                            <span>{{ __('sales::counter.filter_other') }}</span>
                            <div class="pos-opts">
                                {{-- ⓘ নমুনা s7-এর "অন্য" — চাপলে চালু, আবার চাপলে বন্ধ ("সব" চিপ নেই) --}}
                                @foreach (['serial', 'plain'] as $kind)
                                    <button type="button" @click="f.kind = f.kind === @js($kind) ? '' : @js($kind)" :aria-pressed="f.kind === @js($kind) ? 'true' : 'false'">{{ __('sales::counter.kind_'.$kind) }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="pos-grp">
                            <span>{{ __('sales::counter.filter_sort') }}</span>
                            <div class="pos-opts">
                                @foreach (['best', 'low', 'high', 'new', 'stock'] as $sort)
                                    <button type="button" @click="f.sort = @js($sort)" :aria-pressed="f.sort === @js($sort) ? 'true' : 'false'">{{ __('sales::counter.sort_'.$sort) }}</button>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <div class="pos-fft">
                        <button type="button" class="pos-btn" @click="clearFilters()">{{ __('sales::counter.filter_clear') }}</button>
                        <span class="pos-hint">{{ __('sales::counter.filter_note') }}</span>
                        <button type="button" class="pos-btn is-pri" @click="filterOpen = false"
                                ><span x-text="@js(__('sales::counter.filter_show', ['n' => '__N__'])).replace('__N__', matching.length)"></span><kbd>Enter</kbd></button>
                    </div>
                </div>
                </div>
                </template>
            </div>


            <section class="pos-card pos-bill" aria-labelledby="pos-bill-h">
                <div class="pos-bhead">
                    <h2 id="pos-bill-h" class="tabular-nums">
                        {{-- ⭐ বদলে "বদলের বিল · n সারি" — নেওয়া ফোনের সারিসহ (নমুনা s3) --}}
                        <span x-show="mode === 'swap'" x-cloak x-text="swapRowsText"></span>
                        <span x-show="mode !== 'swap'">{{ $resumedId ? __('sales::counter.bill_resumed') : __('sales::counter.bill_new') }}
                        · <span x-text="@js(__('sales::counter.bill_rows', ['n' => '__N__'])).replace('__N__', lines.length)"></span></span>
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
                        {{-- ⭐ সার্ভার বিল ফেরালে কার্ট ফেরে ([[pos.js]] saveCartBack) — ক্যাশিয়ার জানেন বিলটা জমা হয়নি, আবার টাইপ নয় --}}
                        <p class="pos-backnote" x-show="cartBackNote" x-cloak data-pos-cart-back>{{ __('sales::counter.cart_back') }}</p>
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
                        {{-- ⭐ বদল — "নেওয়া হলো" সারি, বিলের মাথায়, ঋণাত্মক (নমুনা s3); দাম বিলের পরিশোধ --}}
                        <tbody x-show="gotRows > 0" x-cloak>
                            <tr class="is-got">
                                <td>1</td>
                                <td class="pos-nm">
                                    <b x-text="gotName"></b>
                                    <span class="pos-facts">
                                        <span class="pos-tag is-used" x-text="gotImeiTag"></span>
                                        <span class="pos-tag is-used" x-show="tradeGradeName !== ''" x-text="tradeGradeName"></span>
                                        <span class="pos-tag is-plain">{{ __('sales::counter.swap_goes') }}</span>
                                    </span>
                                </td>
                                <td class="pos-r is-neg" x-text="gotPriceText"></td>
                                <td class="pos-c">1</td>
                                <td class="pos-r is-neg"><b x-text="gotPriceText"></b></td>
                                <td></td>
                            </tr>
                        </tbody>
                        {{-- ⓘ প্রতিটা সারির নিজের <tbody> — সারি আর তার নিচের অফারের ফিতা একসাথে (নমুনা s1) --}}
                        <template x-for="(line, i) in lines" :key="line.id">
                            <tbody>
                                <tr :class="(i === lines.length - 1 ? 'is-cur' : '') + (offerOff(line) > 0 ? ' is-has' : '')">
                                    <td x-text="i + 1 + gotRows"></td>
                                    <td class="pos-nm">
                                        <b :id="'pos-' + i + '-product'" x-text="line.name"></b>
                                        {{-- ⭐ ওষুধ: FEFO-র ব্যাচ আর মেয়াদ (লাল = বেচা যাবে না, হলুদ = ৯০ দিনে মেয়াদ শেষ); নিয়ন্ত্রিত ওষুধের চিহ্ন ([[CounterBatchController]]) --}}
                                        <small class="pos-batch tabular-nums" :class="batchClass(line)" x-show="batchNote(line) !== ''" x-text="batchNote(line)" x-cloak data-pos-batch></small>
                                        <span class="pos-tag is-warn pos-rxtag" x-show="features.batch_guard && line.rx" x-cloak data-pos-rx>{{ __('sales::counter.rx_tag') }}</span>
                                        <small x-show="(line.batch || line.expiry) && batchNote(line) === ''" x-cloak>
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
                                        {{-- ⭐ পাতা/খুচরা — পরিমাণ পিসে; "পাতা" বাছলে +/− এক পাতা করে (মালিকের অ্যাপোলো তালিকার ১৬) --}}
                                        <span class="pos-pack" x-show="hasPack(line)" x-cloak data-pos-pack>
                                            <button type="button" @click="setPack(line, true)" :aria-pressed="isPack(line, true) ? 'true' : 'false'">{{ __('sales::counter.pack_strip') }}</button>
                                            <button type="button" @click="setPack(line, false)" :aria-pressed="isPack(line, false) ? 'true' : 'false'">{{ __('sales::counter.pack_piece') }}</button>
                                            <small class="tabular-nums" x-text="packText(line)"></small>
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
                    <p x-show="lines.length === 0 && voided.length === 0 && gotRows === 0" x-cloak class="pos-empty">{{ __('sales::counter.empty_bill') }}</p>
                    {{-- ⭐ বদল — পুরনো ফোনের দাম টাকা নয়, বিলের পরিশোধ (নমুনা s3, সবুজাভ নীল) --}}
                    <div class="pos-note is-t pos-swapnote" x-show="mode === 'swap'" x-cloak>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4L3 8l4 4M3 8h14M17 20l4-4-4-4M21 16H7"/></svg>
                        <span>{!! __('sales::counter.swap_teal_note') !!}</span>
                    </div>
                </div>

                <div class="pos-bfoot tabular-nums">
                    {{-- ⭐ কাউন্টারে নেবেন / হোম ডেলিভারি — বিলের নিচে (নমুনা s1); ঠিকানা ডানে, ডেলিভারি বাছলে --}}
                    <span class="pos-otype" role="group" aria-label="{{ __('sales::counter.fulfil') }}">
                        <button type="button" @click="fulfil = 'pickup'" :aria-pressed="fulfil === 'pickup' ? 'true' : 'false'">{{ __('sales::counter.fulfil_pickup') }}</button>
                        <button type="button" @click="fulfil = 'delivery'" :aria-pressed="fulfil === 'delivery' ? 'true' : 'false'"><x-ui.icon name="truck" :size="18" /> {{ __('sales::counter.fulfil_delivery') }}</button>
                    </span>
                    {{-- ⓘ নমুনার মতো এক ঘরে: "5 সারি · 3টা পিসের নম্বর মেলানো"; নিয়মের কথা একবারই, ডানের tip-এ --}}
                    <span x-show="mode !== 'swap'" x-text="@js(__('sales::counter.bill_rows', ['n' => '__N__'])).replace('__N__', lines.length) + (hasTracked ? ' · ' + @js(__('sales::counter.piece_foot', ['n' => '__N__'])).replace('__N__', piecesMatched) : '')"></span>
                    <span x-show="mode !== 'swap'" class="pos-tip">{{ __('sales::counter.foot_tip2') }}</span>
                    {{-- ⭐ বদলে: "1 নেওয়া · n নতুন" আর মূল বিলের নিয়ম (নমুনা s3) --}}
                    <span x-show="mode === 'swap'" x-cloak x-text="swapFootText"></span>
                    <span x-show="mode === 'swap'" x-cloak class="pos-tip">{{ __('sales::counter.swap_foot_tip') }}</span>
                </div>
            </section>
        </div>

            @include('sales::pos.partials.pay-panel')
        </form>

        @include('sales::pos.partials.trade')

        {{-- ── নিচে: চাবির সারি — নমুনার ক্রম, নাম আর রং (s1 বিক্রি · s3 বদল · s4 পুরনো কেনা; CO, ১৮ ডিসেম্বর ২০২৬).
             ⓘ নমুনার বাইরের চাবিগুলো (F2, F11, Ctrl+P, Alt+T, Alt+B, F7, Ctrl+D, Alt+W) মোছা হয়নি — "আরও ▾"-এ, কি-বোর্ডে আগের মতোই চলে।
             ⓘ যে কাজের পাতা এখনো নেই, তার বোতাম নিভে থাকে, টুলটিপে "শীঘ্রই" ── --}}
        @php
            $pieceBook = \Illuminate\Support\Facades\Route::has('inventory.serial.index') && auth()->user()?->can('inventory.serial.view') ? route('inventory.serial.index') : null;
            $claimBook = \Illuminate\Support\Facades\Route::has('pos.warranty') && auth()->user()?->can('pos.view') ? route('pos.warranty') : null;
            $soon = __('sales::counter.k_soon');
        @endphp
        <nav class="pos-keys" aria-label="{{ __('sales::counter.keys') }}">
            <button type="button" class="pos-kb" @click="helping = !helping">{{ __('sales::counter.k_help') }}<kbd>F1</kbd></button>

            {{-- s1 · সাধারণ বিক্রি --}}
            <template x-if="mode === 'sale'">
            <div class="contents">
            <button type="button" class="pos-kb" @click="focusCustomer()">{{ __('sales::counter.k_customer') }}<kbd>F3</kbd></button>
            @if ($discountOn)
                <button type="button" class="pos-kb" @click="focusDiscount()" :disabled="lines.length === 0">{{ __('sales::counter.k_discount') }}<kbd>F4</kbd></button>
            @endif
            <button type="button" class="pos-kb" @click="$press($refs.hold)" :disabled="lines.length === 0">{{ __('sales::counter.k_hold') }}<kbd>F5</kbd></button>
            <button type="button" class="pos-kb" x-show="features.to_counter" x-cloak @click="toCounterKey()" :disabled="lines.length === 0" data-pos-to-counter>{{ __('sales::counter.tc_btn') }}<kbd>Alt+Q</kbd></button>
            <button type="button" class="pos-kb" @click="toggleHeld()">
                <span>{{ __('sales::counter.k_held') }}@if ($parked->isNotEmpty())<span class="pos-badge tabular-nums">{{ $parked->count() }}</span>@endif</span><kbd>F6</kbd>
            </button>
            <button type="button" class="pos-kb" @click="printLast()" @disabled(! $lastBill)
                    @if ($lastBill) title="{{ $lastBill->document_no }}" @endif>{{ __('sales::counter.k_print') }}<kbd>F10</kbd></button>
            <button type="button" class="pos-kb" @click="openLast()" @disabled(! $lastBill)
                    @if ($lastBill) title="{{ $lastBill->document_no }}" @endif>{{ __('sales::counter.k_last') }}<kbd>F12</kbd></button>
            <button type="button" class="pos-kb is-pk" @click="openPieces()" :disabled="! hasTracked">{{ __('sales::counter.k_pieces') }}<kbd>Alt+I</kbd></button>
            @if ($pieceBook)
                <button type="button" class="pos-kb is-pk" @click="openPieceBook(@js($pieceBook), 'serial')" title="{{ __('sales::counter.k_history_hint') }}">{{ __('sales::counter.k_history') }}<kbd>Alt+H</kbd></button>
            @else
                <button type="button" class="pos-kb is-pk is-off" aria-disabled="true" title="{{ $soon }}">{{ __('sales::counter.k_history') }}<kbd>Alt+H</kbd></button>
            @endif
            @if ($claimBook)
                <button type="button" class="pos-kb is-pk" @click="openPieceBook(@js($claimBook), 'q')" title="{{ __('sales::counter.k_claim_hint') }}">{{ __('sales::counter.k_claim') }}<kbd>Alt+R</kbd></button>
            @else
                <button type="button" class="pos-kb is-pk is-off" aria-disabled="true" title="{{ $soon }}">{{ __('sales::counter.k_claim') }}<kbd>Alt+R</kbd></button>
            @endif
            <button type="button" class="pos-kb is-pk" @click="emiKey()" :disabled="! hasEmi || lines.length === 0"
                    :title="hasEmi ? @js(__('sales::counter.k_emi_hint')) : @js(__('sales::counter.emi_none'))">{{ __('sales::counter.k_emi') }}<kbd>Alt+E</kbd></button>
            </div>
            </template>

            @if ($trade)
                {{-- s3 · বদল --}}
                <template x-if="mode === 'swap'">
                <div class="contents">
                <button type="button" class="pos-kb" @click="focusCustomer()">{{ __('sales::counter.k_customer') }}<kbd>F3</kbd></button>
                <button type="button" class="pos-kb" @click="$press($refs.hold)" :disabled="lines.length === 0">{{ __('sales::counter.k_hold') }}<kbd>F5</kbd></button>
                <button type="button" class="pos-kb" @click="printLast()" @disabled(! $lastBill)>{{ __('sales::counter.k_print') }}<kbd>F10</kbd></button>
                <button type="button" class="pos-kb is-pk" @click="originKey()">{{ __('sales::counter.k_origin') }}<kbd>Alt+O</kbd></button>
                <button type="button" class="pos-kb is-pk" @click="openPieces()" :disabled="! hasTracked">{{ __('sales::counter.k_pieces') }}<kbd>Alt+I</kbd></button>
                <button type="button" class="pos-kb is-pk" @click="focusTradeCheck('checks')">{{ __('sales::counter.k_condition') }}<kbd>Alt+C</kbd></button>
                <button type="button" class="pos-kb is-pk" @click="priceListKey()">{{ __('sales::counter.k_price_list') }}<kbd>Alt+P</kbd></button>
                <button type="button" class="pos-kb is-pk" @click="photoKey()">{{ __('sales::counter.k_photo') }}<kbd>Alt+K</kbd></button>
                </div>
                </template>

                {{-- s4 · পুরনো কেনা --}}
                <template x-if="mode === 'buy'">
                <div class="contents">
                <button type="button" class="pos-kb" @click="focusCustomer()">{{ __('sales::counter.k_seller') }}<kbd>F3</kbd></button>
                <button type="button" class="pos-kb" @click="printLast()" @disabled(! $lastBill)>{{ __('sales::counter.k_print') }}<kbd>F10</kbd></button>
                <button type="button" class="pos-kb is-pk" @click="focusTradeCheck('neir')">{{ __('sales::counter.k_neir') }}<kbd>Alt+N</kbd></button>
                <button type="button" class="pos-kb is-pk" @click="focusTradeCheck('checks')">{{ __('sales::counter.k_condition') }}<kbd>Alt+C</kbd></button>
                <button type="button" class="pos-kb is-pk" @click="buyPriceKey()">{{ __('sales::counter.k_price_list') }}<kbd>Alt+P</kbd></button>
                <button type="button" class="pos-kb is-pk" @click="buyPhotoKey()">{{ __('sales::counter.k_photo') }}<kbd>Alt+K</kbd></button>
                <button type="button" class="pos-kb is-pk" @click="buyLedgerKey()" :disabled="! buyLedgerOpen">{{ __('sales::counter.k_seller_ledger') }}<kbd>Alt+L</kbd></button>
                </div>
                </template>
            @endif

            <button type="button" class="pos-kb" @click="openX()" x-show="mode === 'sale'">{{ __('sales::counter.k_x') }}<kbd>Ctrl+X</kbd></button>
            <button type="button" class="pos-kb" @click="closeShift()">{{ __('sales::counter.k_close') }}<kbd>Ctrl+H</kbd></button>

            {{-- আরও ▾ — নমুনার বাইরের চাবি; মেনু ওপরের দিকে খোলে --}}
            <span class="pos-more" x-show="mode !== 'buy'" @click.outside="moreOpen = false" @keydown.escape.stop="moreOpen = false">
                <button type="button" class="pos-kb" @click="toggleMore()" aria-haspopup="menu" :aria-expanded="moreOpen ? 'true' : 'false'"
                        title="{{ __('sales::counter.k_more_hint') }}">{{ __('sales::counter.k_more') }} ▾<kbd>…</kbd></button>
                <span class="pos-moremenu" role="menu" aria-label="{{ __('sales::counter.k_more') }}" x-show="moreOpen" x-cloak @click="moreOpen = false">
                    <button type="button" role="menuitem" @click="openPop()">{{ __('sales::counter.k_search') }}<kbd>F2</kbd></button>
                    <button type="button" role="menuitem" @click="openCheck()">{{ __('sales::counter.k_stock') }}<kbd>F11</kbd></button>
                    <button type="button" role="menuitem" @click="openCheck()">{{ __('sales::counter.k_price') }}<kbd>Ctrl+P</kbd></button>
                    <button type="button" role="menuitem" @click="openPickup()">{{ __('sales::counter.k_pickup') }}<kbd>Alt+T</kbd></button>
                    <button type="button" role="menuitem" @click="openDeposit()">{{ __('sales::counter.k_deposit') }}<kbd>Alt+B</kbd></button>
                    <button type="button" role="menuitem" @click="openCoupon()" :disabled="lines.length === 0">{{ __('sales::counter.k_coupon') }}<kbd>F7</kbd></button>
                    <button type="button" role="menuitem" @click="openDrawer()">{{ __('sales::counter.k_drawer') }}<kbd>Ctrl+D</kbd></button>
                    <button type="button" role="menuitem" @click="openWeigh()" :disabled="lines.length === 0">{{ __('sales::counter.k_scale') }}<kbd>Alt+W</kbd></button>
                    {{-- ⭐ হাতের বিল পরে তোলা (অ্যাপোলোর Manual Billing; সুইচ `manual_bill`) --}}
                    <button type="button" role="menuitem" x-show="features.manual_bill" x-cloak @click="toggleManual()" data-pos-manual-btn>{{ __('sales::counter.mb_btn') }}</button>
                    <a role="menuitem" x-show="features.manual_bill" x-cloak href="{{ route('sales.pos.manual_bills') }}" class="pos-menulink">{{ __('sales::counter.mb_list') }}</a>
                    <button type="button" role="menuitem" @click="openX()" x-show="mode !== 'sale'">{{ __('sales::counter.k_x') }}<kbd>Ctrl+X</kbd></button>
                </span>
            </span>

            <span class="pos-sp"></span>
            {{-- ⭐ ফেরত ডানের বোতামে, বাতিল-পরিশোধের পাশে (মালিক, ১৭ ডিসেম্বর ২০২৬) --}}
            <button type="button" class="pos-kb is-ret" @click="openReturn()">{{ __('sales::counter.k_return') }}<kbd>F8</kbd></button>
            <button type="button" class="pos-kb is-esc" @click="escape()">{{ __('sales::counter.k_cancel') }}<kbd>Esc</kbd></button>
            {{-- F9 — বিক্রিতে "পরিশোধ", বদলে "পার্থক্য নিন", পুরনো কেনায় "কিনুন" / ম্যানেজার লাগলে ধূসর "অনুমোদন চান" (নমুনা s4) --}}
            <button type="button" class="pos-kb is-pay" @click="pay()" :class="buyWaitsApproval ? 'is-wait' : ''"
                    :disabled="mode === 'buy' ? (! buyReady && ! buyWaitsApproval) : lines.length === 0">
                <span x-text="mode === 'swap' ? @js(__('sales::counter.k_difference')) : (mode === 'buy' ? (buyWaitsApproval ? @js(__('sales::counter.k_ask_approval')) : @js(__('sales::counter.k_buy'))) : @js(__('sales::counter.k_pay')))">{{ __('sales::counter.k_pay') }}</span><kbd>F9</kbd>
            </button>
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
                        <button type="submit" class="pos-held tabular-nums @if ($bill->to_counter) is-tc @endif">
                            <b>{{ $bill->no }}</b>
                            @if ($bill->to_counter)<span class="pos-tag is-tc">{{ __('sales::counter.tc_tag') }}{{ $bill->by !== '' ? ' · '.$bill->by : '' }}</span>@endif
                            <span>{{ $bill->lines }} · ৳{{ Money::format($bill->total) }} · {{ $bill->since }}</span>
                        </button>
                    </form>
                @empty
                    <p class="pos-empty">{{ __('sales::counter.held_none') }}</p>
                @endforelse
                <button type="button" class="pos-kb" @click="heldOpen = false">{{ __('sales::counter.close') }}<kbd>Esc</kbd></button>
            </div>
        </div>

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
                        <p class="pos-note is-g"><x-ui.icon name="verified" :size="16" /> <span>{{ __('sales::counter.s10_no_typing') }}</span></p>
                        <button type="button" class="pos-btn is-pri" x-show="! s10.charge" @click="s10Send()" :disabled="s10.busy || ! s10.terminal">{{ __('sales::counter.s10_send') }}</button>
                        {{-- মেশিন সাড়া না দিলে — হাতে অনুমোদন নম্বর (স্লিপ থেকে); সংযুক্ত মেশিনে ম্যানেজারের PIN --}}
                        <div class="pos-s10-hand" x-show="s10ByHandOpen" x-cloak>
                            <span class="pos-buylbl">{{ __('sales::counter.s10_by_hand') }}</span>
                            <div class="pos-s10-row">
                                <input type="text" x-model="s10.code" inputmode="numeric" autocomplete="off" maxlength="12" placeholder="{{ __('sales::counter.s10_code_ph') }}" aria-label="{{ __('sales::counter.s10_code') }}">
                                <input type="text" x-model="s10.last4" inputmode="numeric" autocomplete="off" maxlength="4" placeholder="{{ __('sales::counter.s10_last4') }}" aria-label="{{ __('sales::counter.s10_last4') }}">
                            </div>
                            <div class="pos-s10-row" x-show="s10NeedsManager">
                                <select x-model="s10.approver" aria-label="{{ __('sales::counter.trade_approver') }}">
                                    <option value="">{{ __('sales::counter.trade_approver_pick') }}</option>
                                    @foreach ($witnesses as $w)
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
                        <div class="pos-s10-qrbox tabular-nums" x-show="isS10Side('qr')">
                            <img class="pos-s10-qrimg" :src="s10.qrSvg" alt="{{ __('sales::counter.qr_title') }}" x-show="s10.qrSvg !== ''">
                            <div>
                                <span>{{ __('sales::counter.s10_qr_set') }}</span>
                                <b x-text="s10AmountText"></b>
                                <span x-text="s10BillNo"></span>
                                <small class="pos-pill">{{ __('sales::counter.s10_qr_display') }}</small>
                            </div>
                        </div>
                        <p class="pos-alert" role="alert" x-show="s10.qrError !== ''" x-text="s10.qrError" x-cloak></p>
                        <ol class="pos-s10-steps" x-show="isS10Side('qr')">
                            <li class="is-now"><b>{{ __('sales::counter.s10_qr_step1') }}</b></li>
                            <li>{{ __('sales::counter.s10_qr_step2') }}</li>
                        </ol>
                        <div class="pos-s10-hand" x-show="isS10Side('qr')">
                            <span class="pos-buylbl">{{ __('sales::counter.s10_qr_ref') }}</span>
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
            <div class="pos-dialog pos-pieces pos-sdlg" role="dialog" aria-modal="true" aria-labelledby="pos-piece-h">
                {{-- ⭐ নমুনা v2 s2 হুবহু (মালিক, ১৮ ডিসেম্বর ২০২৬): মাথায় বেগুনি স্ক্যান-চিহ্ন আর ডানে "বন্ধ · Esc" --}}
                <div class="pos-sdlg-h">
                    <svg viewBox="0 0 24 24" class="pos-sdlg-ic" aria-hidden="true"><path d="M4 7V4h3M17 4h3v3M20 17v3h-3M7 20H4v-3M7 8v8M10 8v8M13 8v8M16 8v8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <h2 id="pos-piece-h" x-text="@js(__('sales::counter.piece_title', ['product' => '__P__'])).replace('__P__', pieceLineNow ? pieceLineNow.name : '')"></h2>
                    <span class="pos-hint tabular-nums" x-text="pieceCountText"></span>
                    <button type="button" class="pos-cust-x" @click="pieceOpen = false">{{ __('sales::counter.cust_modal_close') }} · Esc</button>
                </div>
                <div class="pos-sdlg-b">
                <div class="pos-row3">
                    <label class="pos-f3"><span>IMEI-1 <span class="pos-req">*</span> — {{ __('sales::counter.piece_scan1') }}</span>
                        <span class="pos-in is-focus">
                            <input type="text" inputmode="text" autocomplete="off" spellcheck="false" x-ref="pieceScan" x-model="pieceScan"
                                   :placeholder="pieceImei1" @keydown.enter.prevent="pieceScan.trim() === '' ? donePieces() : scanPiece()" class="tabular-nums">
                            <em x-show="pieceLuhn !== ''" x-text="pieceLuhn"></em>
                        </span></label>
                    <div class="pos-f3"><span>IMEI-2 — {{ __('sales::counter.piece_imei2_auto') }}</span>
                        <span class="pos-in is-ok tabular-nums"><b x-text="pieceImei2 || '—'"></b><em>{{ __('sales::counter.piece_from_book') }}</em></span></div>
                    <div class="pos-f3"><span>{{ __('sales::counter.piece_06') }}</span>
                        <span class="pos-seg3" role="group" aria-label="{{ __('sales::counter.piece_06') }}">
                            <button type="button" :aria-pressed="piece06Is(true)" @click="piece06 = true">{{ __('sales::counter.piece_06_yes') }}</button>
                            <button type="button" :aria-pressed="piece06Is(false)" @click="piece06 = false">{{ __('sales::counter.piece_06_skip') }}</button>
                        </span></div>
                </div>
                <p class="pos-note is-g" x-show="piecePicked" x-cloak><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 5 5 9-10" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span x-text="pieceFromText"></span></p>
                <p class="pos-alert" role="alert" x-show="pieceErr !== ''" x-text="pieceErr"></p>
                <p class="pos-hint" role="status" x-show="pieceLoading">{{ __('sales::counter.piece_loading') }}</p>
                <div class="pos-scroll pos-piece-list" tabindex="0" role="region" aria-labelledby="pos-piece-h" x-show="! pieceLoading">
                    <table class="pos-ctable pos-ptable tabular-nums">
                        <thead>
                            <tr>
                                <th scope="col"><span class="sr-only">{{ __('sales::counter.piece_pick') }}</span></th>
                                <th scope="col">IMEI-1</th>
                                <th scope="col">IMEI-2</th>
                                <th scope="col">{{ __('sales::counter.piece_colour') }}</th>
                                <th scope="col">{{ __('sales::counter.piece_came') }}</th>
                                <th scope="col" class="r">{{ __('sales::counter.piece_days') }}</th>
                                <th scope="col">{{ __('sales::counter.piece_state') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {{-- ⓘ সারিতে চাপলেই বাছা/ছাড়া (নমুনা) — চেকবক্স নেই; কী-বোর্ডে Space/Enter --}}
                            <template x-for="piece in pieceList" :key="piece.number">
                                <tr :class="pieceRowClass(piece)" @click="togglePiece(piece)" tabindex="0" role="button" :aria-pressed="isPicked(piece) ? 'true' : 'false'"
                                    @keydown.space.prevent="togglePiece(piece)" @keydown.enter.prevent.stop="togglePiece(piece)" data-pos-piece-row>
                                    <td>
                                        <b x-show="isPicked(piece)">{{ __('sales::counter.piece_picked') }}</b>
                                        <span class="pos-ctag is-type" x-show="piece.number === firstSellable && ! isPicked(piece)">{{ __('sales::counter.piece_first') }}</span>
                                    </td>
                                    <td x-text="piece.imei1 || piece.number"></td>
                                    <td x-text="piece.imei2 || '—'"></td>
                                    <td x-text="pieceColour(piece)"></td>
                                    <td x-text="piece.received || '—'"></td>
                                    <td class="r" x-text="pieceDays(piece)"></td>
                                    <td><span class="pos-stag" :class="pieceTagClass(piece)" x-text="piece.label"></span></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <p class="pos-empty" x-show="pieceList.length === 0 && pieceErr === ''">{{ __('sales::counter.piece_none') }}</p>
                </div>
                <p class="pos-note is-a" x-show="pieceFifoText !== ''"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2 21h20L12 3Zm0 6v5m0 3v.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span x-text="pieceFifoText"></span></p>
                </div>
                <div class="pos-sdlg-f">
                    <span class="pos-hint">{{ __('sales::counter.piece_foot_rule') }}</span>
                    <span class="pos-sp"></span>
                    <a class="pos-btn2" :href="pieceHistoryUrl" target="_blank" rel="noopener" @keydown.window.alt.h.prevent="openPieceHistory()">{{ __('sales::counter.piece_history') }} <kbd>Alt+H</kbd></a>
                    <button type="button" class="pos-btn2 is-pri" @click="donePieces()">{{ __('sales::counter.piece_done') }} <kbd>Enter</kbd></button>
                </div>
            </div>
            </template>
        </div>

        {{-- ⋮ → সম্পাদনা · ২খ (মালিকের ok করা নমুনা s2b, ১১ ডিসেম্বর ২০২৬): পিস ও IMEI · অন্য শাখার মজুদ · ওয়ারেন্টি · দাম বদল (অনুমোদন লাগে).
             ⓘ পিস বদল কার্টেই — বিল পাকা হলে "আগে → এখন" খাতায় ([[PosController]] piece_swaps); আগের পিস তখনো গুদামেই, কারণ নম্বর বেরোয় কেবল বিল পাকা হলে --}}
        <div x-show="editAt !== null" x-effect="panel($el, editAt !== null)" x-cloak class="pos-modal" @click.self="editAt = null"
             @keydown.enter="$event.target.tagName === 'BUTTON' ? null : saveEdit()">
            <template x-if="editAt !== null">
            <div class="pos-dialog pos-pieces pos-edit pos-sdlg" role="dialog" aria-modal="true" aria-labelledby="pos-edit-h">
                {{-- ⭐ নমুনা v2 s2b হুবহু (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
                <div class="pos-sdlg-h">
                    <svg viewBox="0 0 24 24" class="pos-sdlg-ic" aria-hidden="true"><path d="M4 7V4h3M17 4h3v3M20 17v3h-3M7 20H4v-3M7 8v8M10 8v8M13 8v8M16 8v8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                    <h2 id="pos-edit-h" x-text="editLine ? @js(__('sales::counter.edit_title', ['n' => '__N__', 'product' => '__P__'])).replace('__N__', editAt + 1).replace('__P__', editLine.name) : ''"></h2>
                    <button type="button" class="pos-cust-x" @click="editAt = null">{{ __('sales::counter.cust_modal_close') }} · Esc</button>
                </div>
                <div class="pos-sdlg-b">
                <div class="pos-tabs" role="tablist" aria-label="{{ __('sales::counter.edit_tabs') }}">
                    <button type="button" role="tab" id="pos-tab-piece" aria-controls="pos-tp-piece" x-show="editLine && editLine.serial" :aria-selected="isTab('piece') ? 'true' : 'false'" @click="showTab('piece')">{{ __('sales::counter.tab_piece') }}</button>
                    <button type="button" role="tab" id="pos-tab-elsewhere" aria-controls="pos-tp-elsewhere" :aria-selected="isTab('elsewhere') ? 'true' : 'false'" @click="showTab('elsewhere')">{{ __('sales::counter.tab_elsewhere') }}</button>
                    <button type="button" role="tab" id="pos-tab-warranty" aria-controls="pos-tp-warranty" x-show="editLine && editLine.serial" :aria-selected="isTab('warranty') ? 'true' : 'false'" @click="showTab('warranty')">{{ __('sales::counter.tab_warranty') }}</button>
                    <button type="button" role="tab" id="pos-tab-price" aria-controls="pos-tp-price" :aria-selected="isTab('price') ? 'true' : 'false'" @click="showTab('price')">{{ __('sales::counter.tab_price') }}</button>
                </div>

                {{-- পিস ও IMEI --}}
                <div id="pos-tp-piece" role="tabpanel" aria-labelledby="pos-tab-piece" x-show="isTab('piece')" class="pos-tp">
                    <div class="pos-row3">
                        <label class="pos-f3"><span>IMEI-1 <span class="pos-req">*</span> — {{ __('sales::counter.piece_scan1') }}</span>
                            <span class="pos-in is-focus">
                                <input type="text" inputmode="text" autocomplete="off" spellcheck="false" x-model="pieceScan" :placeholder="pieceImei1"
                                       @keydown.enter.prevent.stop="scanPiece()" class="tabular-nums">
                                <em x-show="pieceLuhn !== ''" x-text="pieceLuhn"></em>
                            </span></label>
                        <div class="pos-f3"><span>IMEI-2 — {{ __('sales::counter.piece_imei2_auto') }}</span>
                            <span class="pos-in is-ok tabular-nums"><b x-text="pieceImei2 || '—'"></b><em>{{ __('sales::counter.piece_from_book') }}</em></span></div>
                        <div class="pos-f3"><span>{{ __('sales::counter.piece_06') }}</span>
                            <span class="pos-seg3" role="group" aria-label="{{ __('sales::counter.piece_06') }}">
                                <button type="button" :aria-pressed="piece06Is(true)" @click="piece06 = true">{{ __('sales::counter.piece_06_yes') }}</button>
                                <button type="button" :aria-pressed="piece06Is(false)" @click="piece06 = false">{{ __('sales::counter.piece_06_skip') }}</button>
                            </span></div>
                    </div>
                    <p class="pos-note is-b" x-show="swapNote !== ''"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7h11l-3-3M17 17H6l3 3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span x-text="swapNote"></span></p>
                    <p class="pos-alert" role="alert" x-show="pieceErr !== ''" x-text="pieceErr"></p>
                    <p class="pos-hint" role="status" x-show="pieceLoading">{{ __('sales::counter.piece_loading') }}</p>
                    <div class="pos-scroll pos-piece-list" tabindex="0" role="region" aria-label="{{ __('sales::counter.tab_piece') }}" x-show="! pieceLoading">
                        <table class="pos-ctable pos-ptable tabular-nums">
                            <thead>
                                <tr>
                                    <th scope="col"><span class="sr-only">{{ __('sales::counter.piece_pick') }}</span></th>
                                    <th scope="col">IMEI-1</th>
                                    <th scope="col">IMEI-2</th>
                                    <th scope="col">{{ __('sales::counter.piece_colour') }}</th>
                                    <th scope="col">{{ __('sales::counter.piece_came') }}</th>
                                    <th scope="col" class="r">{{ __('sales::counter.piece_days') }}</th>
                                    <th scope="col">{{ __('sales::counter.piece_state') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="piece in pieceList" :key="'e' + piece.number">
                                    <tr :class="pieceRowClass(piece)" @click="togglePiece(piece)" tabindex="0" role="button" :aria-pressed="isPicked(piece) ? 'true' : 'false'"
                                        @keydown.space.prevent="togglePiece(piece)" @keydown.enter.prevent.stop="togglePiece(piece)">
                                        <td>
                                            <span class="pos-ctag" x-show="editBefore.includes(piece.number)">{{ __('sales::counter.piece_now') }}</span>
                                            <b x-show="isPicked(piece) && ! editBefore.includes(piece.number)">{{ __('sales::counter.piece_new_pick') }}</b>
                                            <span class="pos-ctag is-type" x-show="piece.number === firstSellable && ! isPicked(piece) && ! editBefore.includes(piece.number)">{{ __('sales::counter.piece_first') }}</span>
                                        </td>
                                        <td x-text="piece.imei1 || piece.number"></td>
                                        <td x-text="piece.imei2 || '—'"></td>
                                        <td x-text="pieceColour(piece)"></td>
                                        <td x-text="piece.received || '—'"></td>
                                        <td class="r" x-text="pieceDays(piece)"></td>
                                        <td><span class="pos-stag" :class="pieceTagClass(piece)" x-text="piece.label"></span></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <p class="pos-empty" x-show="pieceList.length === 0 && pieceErr === ''">{{ __('sales::counter.piece_none') }}</p>
                    </div>
                    <p class="pos-note is-a" x-show="pieceFifoText !== ''"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2 21h20L12 3Zm0 6v5m0 3v.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span x-text="pieceFifoText"></span></p>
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

                </div>
                <div class="pos-sdlg-f">
                    <span class="pos-hint">{{ __('sales::counter.edit_foot') }}</span>
                    <span class="pos-sp"></span>
                    <a class="pos-btn2" :href="pieceHistoryUrl" target="_blank" rel="noopener" x-show="editLine && editLine.serial">{{ __('sales::counter.piece_history') }} <kbd>Alt+H</kbd></a>
                    <button type="button" class="pos-btn2 is-red" @click="voidFromEdit()"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>{{ __('sales::counter.m_void_row') }} <kbd>Del</kbd></button>
                    <button type="button" class="pos-btn2 is-pri" @click="saveEdit()">{{ __('sales::counter.update') }} <kbd>Enter</kbd></button>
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
                               'F8' => 'k_return', 'F9' => 'k_pay', 'F10' => 'k_print', 'F11' => 'k_stock', 'F12' => 'k_last', 'Ctrl+P' => 'k_price', 'Alt+T' => 'k_pickup', 'Alt+B' => 'k_deposit', 'Ctrl+X' => 'k_x', 'Del' => 'k_void', 'F7' => 'k_coupon', 'Ctrl+D' => 'k_drawer', 'Alt+W' => 'k_scale', 'Ctrl+H' => 'k_close', 'Alt+I' => 'k_pieces', 'Alt+H' => 'k_history', 'Alt+R' => 'k_claim', 'Alt+E' => 'k_emi', 'Esc' => 'k_cancel'] as $key => $label)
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
