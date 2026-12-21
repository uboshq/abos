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
             urls: { giftCard: @js(route('sales.pos.gift_card')), pointsOtp: @js(route('sales.pos.points_otp', [], false)), pointsVerify: @js(route('sales.pos.points_verify', [], false)), tradeLookup: @js(route('sales.pos.trade_lookup', [], false)), oos: @js(route('sales.pos.out_of_stock', [], false)), bill: @js(route('sales.pos.bill')), lookup: @js(route('sales.pos.lookup')), pieces: @js(route('sales.pos.pieces')), elsewhere: @js(route('sales.pos.elsewhere')), split: @js(route('sales.pos.split', [], false)), batches: @js(route('sales.pos.batches', [], false)), close: @js(route('sales.pos.close', ['shift' => $shift->id, 'counter' => 1])),
                     lastPrint: @js($lastBill ? route('sales.print.invoice', ['invoice' => $lastBill->id, 'paper' => $receiptPaper]) : ''),
                     lastShow: @js($lastBill ? route('sales.invoice.show', $lastBill) : ''),
                     x: @js(route('sales.pos.x', ['shift' => $shift->id])), offers: @js(route('sales.pos.offers')), coupon: @js(route('sales.pos.coupon')), drawer: @js(route('sales.pos.drawer', ['shift' => $shift->id])), csrf: @js(csrf_token()),
                     serials: @js(\Illuminate\Support\Facades\Route::has('inventory.serial.index') ? route('inventory.serial.index') : ''),
                     cardStart: @js(route('sales.pos.card_charge.start')), cardShow: @js(route('sales.pos.card_charge.show', ['charge' => '__C__'])),
                     cardByHand: @js(route('sales.pos.card_charge.by_hand', ['charge' => '__C__'])), cardCancel: @js(route('sales.pos.card_charge.cancel', ['charge' => '__C__'])),
                     billQr: @js(route('sales.pos.bill_qr')), alive: @js(route('sales.pos.alive')), timing: @js(route('sales.pos.timing')), doctorQuick: @js(\Illuminate\Support\Facades\Route::has('sales.doctor.quick') ? route('sales.doctor.quick') : ''),
                     sellerLedger: @js(\Illuminate\Support\Facades\Route::has('customer.show') && auth()->user()?->can('customer.view') ? route('customer.show', ['customer' => '__ID__']) : '') },
             devices: @js($devices), custPhones: @js($customers->mapWithKeys(fn ($c) => [(string) $c->id => (string) $c->phone])), emiPlans: @js($emiPlans ?? []),
             custLimits: @js($customers->mapWithKeys(fn ($c) => [(string) $c->id => $c->effectiveCreditLimit()])), trade: @js($trade),
             cardTerminals: @js($cardTerminals ?? []), qrMethodIds: @js($qrMethodIds ?? []), features: @js(($features ?? []) + ['points_otp' => app(\App\Modules\Sales\Services\PointsOtp::class)->on(), 'gift_card_product' => app(\App\Core\Contracts\CounterGiftCards::class)->cardProductId(), 'allow_negative' => (bool) app(\App\Core\Services\SettingsService::class)->get('sales.allow_negative_stock', false)]),
             cartBack: @js($errors->any() ? (string) old('idempotency_key', '') : ''),
             resumedCharge: @js($resumedCharge ?? '0'),
             oldDelivery: { address: @js((string) old('delivery_address', '')), phone: @js((string) old('delivery_phone', '')) },
             doctors: @js(($features['doctor'] ?? false) ? \App\Modules\Sales\Models\Doctor::forCounter() : []),
             custAddresses: @js($customers->mapWithKeys(fn ($c) => [(string) $c->id => (string) $c->address()])->filter()->all()),
             custList: @js($customers->map(fn ($c) => ['id' => $c->id, 'name' => $c->name(), 'point' => config('abos.edition') === 'managio' ? '' : (string) ($c->pointName() ?? ''), 'phone' => (string) $c->phone,
                 // ⓘ কোম্পানির বিলে বাছার যোগ্য — সাধারণ গ্রাহক (CONSUMER) আর হাঁটা খদ্দের নয়
                 'corp' => (int) $c->id !== (int) $walkinId && $c->partyType?->code !== null && $c->partyType->code !== 'CONSUMER',
                 'find' => mb_strtolower(implode(' ', [$c->code, $c->name_en, $c->name_bn, $c->phone, preg_replace('/\D/', '', (string) $c->phone)]))] + ($customerFacts[(string) $c->id] ?? []))->values()),
             custNew: { url: @js(route('sales.pos.customer.store')), type: @js((int) (\App\Modules\MasterData\Models\PartyType::query()->for('customer')->where('is_active', true)->where('code', 'CONSUMER')->value('id') ?? 0)) },
             shiftFrom: @js($shift->opened_at?->toIso8601String()), startMode: @js((string) request()->query('mode', (string) app(\App\Core\Services\SettingsService::class)->get('pos.counter.start_mode', 'sale'))),
             texts: { cashPart: @js(__('sales::counter.cash_part', ['amount' => ':amount'])), cardLine: @js(__('pos::gift.card_line')), cardBad: @js(__('pos::gift.amount_bad')), walkin: @js(__('sales::counter.top_walkin')), apWaiting: @js(__('sales::counter.ap_waiting')), apWaitingTo: @js(__('sales::counter.ap_waiting_to', ['who' => ':who', 't' => ':t'])), apReady: @js(__('sales::counter.ap_ready')), apRejected: @js(__('sales::counter.ap_rejected')), apLate: @js(__('sales::counter.ap_late')), fittedTo: @js(__('sales::counter.fitted_to', ['n' => ':n'])), batchLine: @js(__('sales::counter.batch_line', ['no' => ':no', 'exp' => ':exp'])), batchNext: @js(__('sales::counter.batch_next', ['no' => ':no'])), batchExpired: @js(__('sales::counter.batch_expired')), packEq: @js(__('sales::counter.pack_eq', ['v' => ':v'])), packStrips: @js(__('sales::counter.pack_strips', ['s' => ':s'])), packPcs: @js(__('sales::counter.pack_pcs', ['p' => ':p'])), giftFail: @js(__('pos::gift.not_found')), tradeNoGuide: @js(__('sales::counter.trade_no_guide')), filterTitle: @js(__('sales::counter.filter_title')), filterHint: @js(__('sales::counter.filter_hint')), filterPicked: @js(__('sales::counter.filter_picked')), filterCond: { new: @js(__('sales::counter.cond_new')), used: @js(__('sales::counter.cond_used')) }, filterKind: { serial: @js(__('sales::counter.kind_serial')), plain: @js(__('sales::counter.kind_plain')) }, buySplitTo: @js(__('sales::counter.buy_split_to', ['way' => ':way'])), buySplitDrawer: @js(__('sales::counter.buy_split_drawer')), buySplitCredit: @js(__('sales::counter.buy_split_credit')), buySoldBefore: @js(__('sales::counter.buy_sold_before')), soldNth: @js(__('sales::counter.top_sold_nth')), soldNthMore: @js(__('sales::counter.top_sold_nth_more', ['n' => ':n'])), idVerified: @js(__('sales::counter.top_id_verified')), s10Title: @js(__('sales::counter.s10_title')), s10How: { paybill: @js(__('sales::counter.s10_how_paybill')), transfer: @js(__('sales::counter.s10_how_transfer')) }, s10Sent: @js(__('sales::counter.s10_sent')), s10Failed: @js(__('sales::counter.s10_failed')), s10Declined: @js(__('sales::counter.s10_declined')), shiftFor: @js(__('sales::counter.top_shift_for')), emiCharge: @js(__('sales::counter.emi_charge')), emiMin: @js(__('sales::counter.emi_min_from', ['min' => ':min'])), emiPerMonth: @js(__('sales::counter.emi_per_month_val', ['amount' => ':amount', 'months' => ':months'])), emiChargeShop: @js(__('sales::counter.emi_charge_shop', ['rate' => ':rate', 'charge' => ':charge'])), emiPickFirst: @js(__('sales::counter.emi_pick_first')), emiTooSmall: @js(__('sales::counter.emi_too_small')),
                     billNotFound: @js(__('sales::message.pos_bill_not_found')), cancelBill: @js(__('sales::counter.cancel_confirm')), offKept: @js(__('sales::counter.off_kept')), offNoFiles: @js(__('sales::counter.off_no_files')), offNoRoom: @js(__('sales::counter.off_no_room')), offWaiting: @js(__('sales::counter.off_waiting')), offFailed: @js(__('sales::counter.off_failed')), offFailedOne: @js(__('sales::counter.off_failed_one')), offSession: @js(__('sales::counter.off_session')), xFailed: @js(__('sales::counter.x_failed')),
                     drawerFailed: @js(__('sales::counter.drawer_failed')), drawerLogged: @js(__('sales::counter.drawer_logged')),
                     drawerOpened: @js(__('sales::counter.drawer_opened')), drawerNoDevice: @js(__('sales::counter.drawer_no_device')),
                     scaleUnstable: @js(__('sales::counter.scale_unstable')), scaleNone: @js(__('sales::counter.scale_none')), weightBad: @js(__('sales::counter.weight_bad')),
                     couponNone: @js(__('sales::counter.coupon_none')), couponFailed: @js(__('sales::counter.coupon_failed')),
                     pieceNotSellable: @js(__('sales::counter.piece_not_sellable')), pieceTwice: @js(__('sales::counter.piece_twice')), pieceOtherPrice: @js(__('sales::counter.piece_other_price')), pieceUnknown: @js(__('sales::counter.piece_unknown')),
                     pieceNoLine: @js(__('sales::counter.piece_no_line')), stockOnly: @js(__('sales::counter.stock_only')), stockLine: @js(__('sales::counter.stock_line')), keptLine: @js(__('sales::customer_hold.kept_line')), pieceLoadFail: @js(__('sales::counter.piece_load_fail')), pieceGap: @js(__('sales::counter.piece_gap')),
                     pieceLeft: @js(__('sales::counter.piece_left')), pieceCount: @js(__('sales::counter.piece_count')),
                     me: @js(auth()->user()?->name), voidRibbon: @js(__('sales::counter.void_ribbon')), swapNote: @js(__('sales::counter.swap_note')),
                     elsewhereFail: @js(__('sales::counter.elsewhere_fail')), oosElsewhere: @js(__('sales::counter.oos_elsewhere')), cbPick: @js(__('sales::counter.cb_pick_company')), mrp: @js(__('sales::counter.mrp')), rxPhoto: @js(__('sales::counter.rx_photo')), cbName: @js(__('sales::counter.cb_need_name')), cbShare: @js(__('sales::counter.cb_need_share')), oosNowhere: @js(__('sales::counter.oos_nowhere')),
                     pieceLuhnOk: @js(__('sales::counter.piece_luhn_ok')),
                     swapLooking: @js(__('sales::counter.swap_looking')), kindSerialNo: @js(__('sales::counter.kind_serial_no')), bsLines: @js(__('sales::counter.bs_lines')), bsVatSave: @js(__('sales::counter.bs_vat_save')), bsPointsHave: @js(__('sales::counter.bs_points_have')), bsOfferLines: @js(__('sales::counter.bs_offer_lines')), bsGiftNote: @js(__('sales::counter.bs_gift_note')), bsPointsNote: @js(__('sales::counter.bs_points_note')), bsGiftShort: @js(__('sales::counter.bs_gift_short')), bsPointsShort: @js(__('sales::counter.bs_points_short')), bsDlgDisc: @js(__('sales::counter.bs_discount')), bsDlgChg: @js(__('sales::counter.bs_charge')), bsDlgGift: @js(__('sales::counter.bs_gift')), bsDlgPts: @js(__('sales::counter.bs_points')), kindUsed: @js(__('sales::counter.kind_used')), kindGrade: @js(__('sales::counter.kind_grade')), swapLookHint: @js(__('sales::counter.swap_look_hint')), swapNotOurs: @js(__('sales::counter.swap_not_ours')),
                     swapInStock: @js(__('sales::counter.swap_in_stock')), swapOurBill: @js(__('sales::counter.swap_our_bill')), swapKnown: @js(__('sales::counter.swap_known')),
                     swapChecks: @js(__('sales::counter.swap_checks')), swapGuideLine: @js(__('sales::counter.swap_guide_line')), swapPhotos: @js(__('sales::counter.swap_photos')),
                     swapPhotoAdd: @js(__('sales::counter.swap_photo_add')), swapGot: @js(__('sales::counter.swap_got')), swapRows: @js(__('sales::counter.swap_rows')),
                     swapFoot: @js(__('sales::counter.swap_foot')), swapLimitOk: @js(__('sales::counter.swap_limit_ok')), swapLimitOver: @js(__('sales::counter.swap_limit_over')),
                     swapBox_full: @js(__('sales::counter.swap_box_full')), swapBox_box: @js(__('sales::counter.swap_box_box')), swapBox_none: @js(__('sales::counter.swap_box_none')),
                     pieceLuhnBad: @js(__('sales::counter.piece_luhn_bad')),
                     pieceFrom: @js(__('sales::counter.piece_from')), pieceFifo: @js(__('sales::counter.piece_fifo')),
                     custFound: @js(__('sales::counter.cust_found')), custToday: @js(__('sales::counter.cust_today')), custDaysAgo: @js(__('sales::counter.cust_days_ago')),
                     custNewRequired: @js(__('sales::counter.quick_customer_required')), custPhoneOk: @js(__('sales::counter.cust_phone_ok')), custPhoneBad: @js(__('sales::counter.cust_phone_bad')), custPhoneTaken: @js(__('sales::counter.cust_phone_taken')), custNewFailed: @js(__('sales::counter.quick_customer_failed')), custNewExpired: @js(__('sales::counter.cust_new_expired')), custNewDenied: @js(__('sales::counter.cust_new_denied')), custNewTooMany: @js(__('sales::counter.cust_new_too_many')),
                     voidTexts: @js($voidTexts),
                     docPick: @js(__('sales::counter.doc_pick')), docNeedName: @js(__('sales::counter.doc_need_name')), docSaveFail: @js(__('sales::counter.doc_save_fail')), tierDays: @js(__('sales::counter.tier_days', ['d' => ':d'])),
                     tpTitles: { cash: @js(__('sales::counter.tp_t_cash')), card: @js(__('sales::counter.tp_t_card')), mfs: @js(__('sales::counter.tp_t_mfs')), bank: @js(__('sales::counter.tp_t_bank')), credit: @js(__('sales::counter.tp_t_credit')), emi: @js(__('sales::counter.tp_t_emi')), gift: @js(__('sales::counter.tp_t_gift')) },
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
            {{-- ⭐ পাইকারি বিক্রি — দামের পাহারার ভিত্তি পাইকারি দর, রসিদে লেখা ([[PosController::wholesaleLines()]]); রাখা বিলেও --}}
            <input type="hidden" name="wholesale" :value="wholesale ? '1' : '0'">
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
                    <input type="hidden" name="gift_card[pin]" :value="giftPin">
                    <input type="hidden" name="gift_card[amount]" :value="giftCredit.toFixed(2)">
                </span>
            </template>
            @if ($resumedId)
                <input type="hidden" name="resumed_invoice_id" value="{{ $resumedId }}">
            @endif

        {{-- ── বাঁয়ে: বারকোডের ঘর · পণ্যের পপআপ · বিল (নমুনা s1/s1b: দুই ভাগ, বাঁয়ের পণ্যতালিকা নেই) ── --}}
        <div class="pos-main">
            {{-- ⓘ নমুনা-v2 s3: বদলে মাঝের কলাম সরাসরি "বদলের বিল" দিয়ে শুরু — খোঁজার সারি (ABV, সব মুছুন সহ) লুকানো;
                 নতুন পণ্য তুলতে F2 চাপলে সারিটা ফিরে আসে আর পপআপ খোলে, তাই স্ক্যানারও কাজ করে --}}
            <div class="pos-scanrow" x-show="scanRowShown" data-pos-scanrow>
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
                {{-- ⭐ প্রেসক্রিপশনের ছবি — বারকোডের লাইনের পাশেই "P" (মালিক, ১৮ ডিসেম্বর ২০২৬: "বারবার বলছি") --}}
                {{-- ⓘ কেবল চিহ্ন — মাউস রাখলে "প্রেসক্রিপশনের ছবি তুলুন" (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
                <label class="pos-rxphoto" :class="rxPhoto ? 'is-on' : ''" x-show="rxShown" x-cloak :title="rxPhotoLabel" data-pos-rx-photo>
                    <input type="file" name="rx_photo" accept="image/*,application/pdf" capture="environment" class="sr-only" @change="rxPicked($event)">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg><span class="sr-only" x-text="rxPhotoLabel"></span>
                </label>
                {{-- ⭐ রোগীর নাম — প্রেসক্রিপশনের ছবি না থাকলে এখানে লিখবেন (মালিক, ১৭ ডিসেম্বর); গ্রাহক আর রোগী আলাদা হতে পারেন --}}
                <label class="pos-rxname" x-show="rxShown" x-cloak data-pos-rx-patient>
                    <span class="sr-only">{{ __('sales::counter.rx_patient') }}</span>
                    <input type="text" name="rx[patient]" form="pos-billform" x-model="rxPatient" maxlength="120" autocomplete="off"
                           placeholder="{{ __('sales::counter.rx_patient_ph') }}">
                </label>
                {{-- ⭐ বারকোডের ডানে, নমুনার মতো (অ্যাপোলো): জেনেরিক (Alt+G) · ABV — আজ এই কাউন্টারে গড় বিল · সব মুছুন (Esc-এর একই কাজ) --}}
                <button type="button" class="pos-scanbtn is-gen" x-show="genericShown" x-cloak @click="toggleGeneric()" :aria-pressed="genericOn ? 'true' : 'false'" data-pos-scan-generic>{{ __('sales::counter.generic_btn') }}</button>
                {{-- ⚠️ এক লাইনের php(…) নয় — পরের php…endphp ব্লকের সাথে মিশে $pieceBook গিলে ফেলেছিল (ডেমোতে ৫০০, ১৮ ডিসেম্বর ২০২৬) --}}
                @php
                    $abv = ($me['bills'] ?? 0) > 0 ? bcdiv((string) ($me['total'] ?? '0'), (string) $me['bills'], 0) : null;
                @endphp
                <span class="pos-scanbtn is-abv tabular-nums" title="{{ __('sales::counter.abv_tip') }}" data-pos-abv>ABV <b>{{ $abv !== null ? '৳'.\App\Core\Support\Money::format($abv) : '—' }}</b></span>
                <button type="button" class="pos-scanbtn is-clear" @click="clearAll()" :disabled="lines.length === 0" data-pos-clear-all><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 5H9l-6 7 6 7h12z"/><path d="M17 9l-6 6M11 9l6 6"/></svg>{{ __('sales::counter.clear_all') }}</button>
            </div>

            <p x-show="notFound" x-cloak class="pos-miss" role="status">
                {{ __('sales::counter.not_found') }} <span class="tabular-nums" x-text="notFound"></span>
            </p>
            @include('sales::pos.partials.colour-ask')
            {{-- ⛔ পিসের স্ক্যান বিলে উঠল না — বিক্রিযোগ্য নয় বা একই পিস দুবার --}}
            <p x-show="pieceMsg !== ''" x-cloak class="pos-miss" role="alert" x-text="pieceMsg"></p>
            {{-- ⭐ মজুদের বেশি উঠল না — "স্টকে আছে মাত্র N টা", সাথে বিপ (মালিক, MRG ২০ ডিসেম্বর ২০২৬) --}}
            <p x-show="stockMsg !== ''" x-cloak class="pos-miss" role="alert" x-text="stockMsg" data-pos-stock-msg></p>

            {{-- ⭐ ১খ · পণ্যের পপআপ — বিলের উপরে; ভাগের বোতাম আর "ছাঁকনি ও সাজানো" এর ভেতরে, ছাঁকনিও এর ভেতরেই খোলে (s7) --}}
            <div class="pos-pop" id="pos-pop" role="dialog" aria-label="{{ __('sales::counter.pop_title') }}" x-show="popOpen" x-cloak @click.outside="closePop()">
                {{-- ⓘ x-if: তালিকার ৬০ সারি পাতা খোলার সময় তৈরি হয় না, পপআপ খুললে হয় (Lighthouse, ১২ ডিসেম্বর ২০২৬: DOM 1012, 1.5.5-এ 478). সব অবস্থা কম্পোনেন্টে, তাই খুললে আগের ছাঁকনি/লেখা থাকে --}}
                <template x-if="popOpen">
                <div class="pos-popin">
                <div class="pos-cats" role="group" aria-label="{{ __('sales::counter.cats') }}">
                    <button type="button" @click="chooseCat('')" :aria-pressed="cat === '' ? 'true' : 'false'">
                        {{ __('sales::counter.cat_all') }} <span class="tabular-nums" x-text="allCount"></span>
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
                    {{-- ⭐ "পুরনো" — দোকানের কেনা পুরনো মাল, ভাগের শেষে (নমুনা v2 s1b: সব · মোবাইল · ল্যাপটপ · এক্সেসরিজ · পুরনো) --}}
                    <button type="button" x-show="usedCount > 0" x-cloak @click="chooseUsed()" :aria-pressed="isUsedCat ? 'true' : 'false'" data-pos-cat-used>
                        {{ __('sales::counter.kind_used') }} <span class="tabular-nums" x-text="usedCount"></span>
                    </button>
                    <span class="pos-tools">
                        {{-- ⭐ জেনেরিক — একই জেনেরিকের কম দামের ব্র্যান্ড আগে (ফার্মেসি; Alt+G) --}}
                        <button type="button" class="pos-fbtn" x-show="genericShown" x-cloak @click="toggleGeneric()" :aria-pressed="genericOn ? 'true' : 'false'" data-pos-generic>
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
                                <tr :class="isCursor(i) ? 'is-cursor' : ''" @click="pickFromPop(p)">
                                    <td x-text="p.code"></td>
                                    <td><button type="button" class="pos-pick" @click.stop="pickFromPop(p)" x-text="p.name"></button>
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
                                        <span class="pos-tag is-used" x-show="p.used" x-cloak x-text="usedTagText(p)">{{ __('sales::counter.kind_used') }}</span>
                                        <span class="pos-tag is-sn" x-show="p.serial && ! p.used" x-text="snKindText(p)">{{ __('sales::counter.kind_serial') }}</span>
                                        <span class="pos-tag" x-show="! p.serial">{{ __('sales::counter.kind_plain') }}</span>
                                    </td>
                                    {{-- ⭐ পাইকারি বিক্রিতে পাইকারি দর --}}
                                    <td class="pos-r" x-text="'৳' + money(priceOf(p))"></td>
                                    <td class="pos-r" :class="$num(p.available) <= 5 ? 'pos-low' : ''" x-text="qty(p.available)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <p x-show="visible.length === 0" x-cloak class="pos-empty" x-effect="lookOos()">{{ __('sales::counter.no_match') }}</p>
                    {{-- ⭐ বানান ভুলেও — কাছাকাছি পণ্য, চাপলেই কার্টে (মালিক, ২১ ডিসেম্বর ২০২৬) --}}
                    <div class="pos-oos" x-show="nearMiss.length > 0" x-cloak data-pos-near aria-live="polite">
                        <p class="pos-empty">{{ __('sales::counter.did_you_mean') }}</p>
                        <ul>
                            <template x-for="p in nearMiss" :key="p.id">
                                <li><button type="button" class="pos-pick" @click="pickFromPop(p)" x-text="p.name"></button></li>
                            </template>
                        </ul>
                    </div>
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
                                {{-- ⭐ গ্রেড ধরে — মজুদের পুরনো পিসের গ্রেড (নমুনা v2 s7) --}}
                                <template x-for="g in usedGradeCodes" :key="g">
                                    <button type="button" @click="pickCond(gradeKey(g))" :aria-pressed="condIs(gradeKey(g))" x-text="gradeLabel(g)"></button>
                                </template>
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
                    {{-- ⓘ শিফট কখন থেকে — ওপরের দ্বিতীয় সারিতে আছে; বিলের মাথায় দুবার নয় (নমুনা v2 s1) --}}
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
                        @if (session('gift_slip_url'))
                            {{-- ⭐ বিলে বেচা গিফট কার্ড — কার্ডের স্লিপ, গোপন কোড কেবল প্রথমবার (CO/মালিক, ২০ ডিসেম্বর ২০২৬) --}}
                            <a href="{{ session('gift_slip_url') }}" target="_blank" rel="noopener" class="ms-2 underline" data-pos-gift-slip>{{ __('pos::gift.slip_btn') }}</a>
                        @endif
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
                                <th scope="col" class="pos-r pos-pcol">{{ __('sales::counter.col_price') }}</th>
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
                                <td class="pos-r pos-pcol is-neg" x-text="gotPriceText"></td>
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
                                        {{-- ⭐ পাইকারি বিক্রিতে এই পণ্যের পাইকারি দর নেই — সাধারণ দাম বসেছে (MRG ২০ ডিসেম্বর ২০২৬) --}}
                                        <small class="pos-stk is-full" x-show="wsaleMissing(line)" x-cloak data-pos-wsale-none>{{ __('sales::counter.wsale_none') }}</small>
                                        <span class="pos-tag is-warn pos-rxtag" x-show="features.batch_guard && line.rx" x-cloak data-pos-rx>{{ __('sales::counter.rx_tag') }}</span>
                                        {{-- ⭐ প্রতিটা ওষুধে আলাদা "আবার কেনার" মনে-করানো — কত দিন পরে (অ্যাপোলোর Reminder, ১৮ ডিসেম্বর ২০২৬) --}}
                                        <label class="pos-refl" x-show="features.refill" x-cloak data-pos-line-refill :title="@js(__('sales::counter.refill_line_tip'))">
                                            <x-ui.icon name="bell" :size="14" />
                                            <input type="number" min="1" max="180" step="1" inputmode="numeric" x-model="line.refill" :name="'refill[lines][' + i + ']'"
                                                   placeholder="{{ __('sales::counter.refill_line_days') }}" :aria-label="@js(__('sales::counter.refill_line_tip')) + ' · ' + line.name">
                                        </label>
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
                                            {{-- ⭐ নমুনা v2 s1b (অমিল ২৮): EMI বাছা থাকলে সারিতে হলুদ ট্যাগ — কিস্তি গোটা বিলের, তাই প্রতিটা সারিতে --}}
                                            <span class="pos-tag is-warn tabular-nums" x-show="emiChosen !== null" x-cloak
                                                  x-text="@js(__('sales::counter.emi_line_tag', ['months' => '__M__'])).replace('__M__', emiChosen ? emiChosen.months : '')"></span>
                                            {{-- ⭐ নমুনা v2 s1b (অমিল ২৯): বাছা কম্বোর টেম্পার্ড গ্লাস/কভার — কোন সারির ফোনে লাগিয়ে দেওয়া --}}
                                            <span class="pos-tag is-sn" x-show="fittedTo(line) !== ''" x-cloak x-text="fittedTo(line)"></span>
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
                                    <td class="pos-r pos-pcol">
                                        <s x-show="offerOff(line) > 0" x-text="'৳' + money(line.rate)"></s>
                                        <span x-text="'৳' + money(offerOff(line) > 0 ? netRate(line) : line.rate)"></span>
                                    </td>
                                    <td class="pos-c pos-qtycell">
                                        {{-- ⭐ স্টক N — স্টেপারের ঠিক নিচে, ছোট; পুরো মজুদ বিলে উঠলে হলুদ। নামের নিচে আর নয়, সারির উচ্চতা একই (মালিক, MRG ২০ ডিসেম্বর ২০২৬) --}}
                                        <span class="pos-qtybox">
                                        <span class="pos-qty">
                                            <button type="button" @click="less(line)" :aria-label="@js(__('sales::counter.qty_less')) + ' · ' + line.name">−</button>
                                            <input type="number" step="any" min="0.001" inputmode="decimal" autocomplete="off" x-model="line.qty" :name="'lines[' + i + '][qty]'" @change="capQty(line)"
                                                   :readonly="line.serial" aria-label="{{ __('sales::counter.col_qty') }}" :aria-label="@js(__('sales::counter.col_qty')) + ' · ' + line.name">
                                            <button type="button" @click="more(line, i)" :aria-label="@js(__('sales::counter.qty_more')) + ' · ' + line.name"
                                                    :title="line.serial ? @js(__('sales::counter.qty_more_piece')) : null">+</button>
                                        </span>
                                        <small class="pos-stk tabular-nums" :class="stockClass(line)" x-show="stockNote(line) !== ''" x-text="stockNote(line)" x-cloak data-pos-stock></small>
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
                                    <td class="pos-r pos-pcol" x-text="'৳' + money(v.rate)"></td>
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
                    <p x-show="lines.length === 0 && voided.length === 0 && gotRows === 0" x-cloak class="pos-empty">
                        <span x-show="scanRowShown">{{ __('sales::counter.empty_bill') }}</span><span x-show="! scanRowShown">{{ __('sales::counter.empty_bill_swap') }}</span></p>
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
                        <button type="button" @click="chooseDelivery()" :aria-pressed="fulfil === 'delivery' ? 'true' : 'false'"><x-ui.icon name="truck" :size="18" /> {{ __('sales::counter.fulfil_delivery') }}</button>
                    </span>
                    {{-- ⓘ নমুনার মতো এক ঘরে: "5 সারি · 3টা পিসের নম্বর মেলানো"; নিয়মের কথা একবারই, ডানের tip-এ --}}
                    <span x-show="mode !== 'swap'" x-text="@js(__('sales::counter.bill_rows', ['n' => '__N__'])).replace('__N__', lines.length) + (hasTracked ? ' · ' + @js(__('sales::counter.piece_foot', ['n' => '__N__'])).replace('__N__', piecesMatched) : '')"></span>
                    <span x-show="mode !== 'swap'" class="pos-tip">{{ __('sales::counter.foot_tip2') }}</span>
                    {{-- ⭐ বদলে: "1 নেওয়া · n নতুন" আর মূল বিলের নিয়ম (নমুনা s3) --}}
                    <span x-show="mode === 'swap'" x-cloak x-text="swapFootText"></span>
                    <span x-show="mode === 'swap'" x-cloak class="pos-tip">{{ __('sales::counter.swap_foot_tip') }}</span>
                </div>
                {{-- ⭐ হোম ডেলিভারির ঠিকানার পট্টি — বিলের একদম নিচে, এক সারিতে ঠিকানা আর ফোন (অ্যাপোলো, মালিক ১৮ ডিসেম্বর ২০২৬) --}}
                <div x-show="fulfil === 'delivery'" x-cloak class="pos-addrbar" data-pos-addrbar>
                    <x-ui.icon name="truck" :size="18" />
                    <label class="sr-only" for="pos-deliver-addr">{{ __('sales::counter.deliver_address') }}</label>
                    <input id="pos-deliver-addr" type="text" name="delivery_address" maxlength="500" autocomplete="street-address" x-model="deliverTo"
                           placeholder="{{ __('sales::counter.deliver_address') }}" :required="fulfil === 'delivery'" :disabled="fulfil !== 'delivery'">
                    <label class="sr-only" for="pos-deliver-phone">{{ __('sales::counter.deliver_phone') }}</label>
                    <input id="pos-deliver-phone" type="tel" name="delivery_phone" maxlength="30" inputmode="tel" autocomplete="tel" x-model="deliverPhone"
                           placeholder="{{ __('sales::counter.deliver_phone') }}" :disabled="fulfil !== 'delivery'">
                </div>
            </section>
        </div>

            @include('sales::pos.partials.pay-panel')
        </form>

        @include('sales::pos.partials.trade')

        {{-- ⭐ বিল শেষে "ফেরত দিন" — পুরো পর্দা, বিশাল অঙ্ক, বিল নম্বর আর "নতুন বিল" (Enter/Esc); কেবল ফেরত থাকলে, নইলে আগের মতো
             (মালিক, ২০ ডিসেম্বর ২০২৬; Square · Shopify POS · Lightspeed-এর মতো)। ⓘ তথ্য বিক্রি শেষের পাতার `display_paid` থেকে —
             রসিদ আর ক্রেতার ডিসপ্লে একই অঙ্ক বলে ([[pos-change.js]] doneWithChange, [[PosController::displayPaid()]]) --}}
        <div class="pos-done" x-show="done !== null" x-cloak data-pos-done>
            <div class="pos-done-box" role="dialog" aria-modal="true" aria-labelledby="pos-done-h" aria-describedby="pos-done-amt" @keydown.enter.prevent="closeDone()">
                <p id="pos-done-h" class="pos-done-title">{{ __('sales::counter.done_title') }} · <span x-text="doneBill" data-pos-done-bill></span></p>
                <p class="pos-done-label">{{ __('sales::counter.done_change') }}</p>
                <p id="pos-done-amt" class="pos-done-amt tabular-nums" x-text="doneChange" data-pos-done-change></p>
                {{-- ⭐ ছাপা নিজে না এলে এখান থেকেই (মালিক, ২১ ডিসেম্বর ২০২৬ রাত) — F10-এর একই কাজ --}}
                <button type="button" class="pos-done-new" @click="printLast()" data-pos-done-print>{{ __('sales::counter.k_print') }} <kbd>F10</kbd></button>
                <button type="button" id="pos-done-new" class="pos-done-new" @click="closeDone()" data-pos-done-new>
                    {{ __('sales::counter.done_new') }} <kbd>Enter</kbd> <kbd>Esc</kbd>
                </button>
            </div>
        </div>

        {{-- ── নিচে: চাবির সারি — নমুনার ক্রম, নাম আর রং (s1 বিক্রি · s3 বদল · s4 পুরনো কেনা; CO, ১৮ ডিসেম্বর ২০২৬).
             ⓘ নমুনার বাইরের চাবিগুলো (F2, F11, Ctrl+P, Alt+T, Alt+B, F7, Ctrl+D, Alt+W) মোছা হয়নি — "আরও ▾"-এ, কি-বোর্ডে আগের মতোই চলে।
             ⓘ যে কাজের পাতা এখনো নেই, তার বোতাম নিভে থাকে, টুলটিপে "শীঘ্রই" ── --}}
        @php
            $pieceBook = \Illuminate\Support\Facades\Route::has('inventory.serial.index') && auth()->user()?->can('inventory.serial.view') ? route('inventory.serial.index') : null;
            $claimBook = \Illuminate\Support\Facades\Route::has('pos.warranty') && auth()->user()?->can('pos.view') ? route('pos.warranty') : null;
            $soon = __('sales::counter.k_soon');
        @endphp
        {{-- ⭐ গিফট কার্ড বেচার ছোট জানালা — মূল্য লিখলে কার্টে সারি ([[pos.js]] addGiftCardLine); কার্ড খোলে বিল নিশ্চিত হলে --}}
        <div x-show="cardSell" x-cloak role="dialog" aria-modal="true" aria-labelledby="pos-card-sell-title" data-pos-card-dialog
             class="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4" @keydown.escape="closeCardSell()">
            <div class="w-full max-w-sm space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="pos-card-sell-title" class="text-base font-semibold">{{ __('pos::gift.counter_title') }}</h2>
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::gift.counter_note') }}</p>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::gift.value') }}
                    <input type="text" inputmode="decimal" x-model="cardAmount" list="pos-card-steps" @keydown.enter.prevent="addGiftCardLine()"
                           class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 tabular-nums" data-pos-card-amount>
                </label>
                <datalist id="pos-card-steps">
                    @foreach (['500', '1000', '2000', '5000', '10000'] as $step)
                        <option value="{{ $step }}"></option>
                    @endforeach
                </datalist>
                <p class="text-sm text-(--color-danger)" x-show="cardMsg !== ''" x-text="cardMsg"></p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="pos-btn" @click="closeCardSell()">{{ __('sales::counter.close') }}</button>
                    <button type="button" class="pos-btn is-pri" @click="addGiftCardLine()" data-pos-card-add>{{ __('pos::gift.counter_add') }}</button>
                </div>
            </div>
        </div>
        <nav class="pos-keys" aria-label="{{ __('sales::counter.keys') }}">
            <button type="button" class="pos-kb" @click="helping = !helping">{{ __('sales::counter.k_help') }}<kbd>F1</kbd></button>
            {{-- ⭐ দাম/মজুদ যাচাই সারিতেই (মালিক, MRG ২০ ডিসেম্বর ২০২৬ — "আরও" মেনুতে খুঁজে পাননি); সব ধরনের বিক্রিতে --}}
            <button type="button" class="pos-kb" @click="openCheck()" data-pos-check-key>{{ __('sales::counter.k_check') }}<kbd>F11</kbd></button>

            {{-- s1 · সাধারণ বিক্রি --}}
            <template x-if="mode === 'sale'">
            <div class="contents">
            <button type="button" class="pos-kb" @click="focusCustomer()">{{ __('sales::counter.k_customer') }}<kbd>F3</kbd></button>
            @if ($discountOn)
                <button type="button" class="pos-kb" @click="focusDiscount()" :disabled="lines.length === 0">{{ __('sales::counter.k_discount') }}<kbd>F4</kbd></button>
            @endif
            <button type="button" class="pos-kb" @click="$press($refs.hold)" :disabled="lines.length === 0">{{ __('sales::counter.k_hold') }}<kbd>F5</kbd></button>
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
            {{-- ⭐ বিলে গিফট কার্ড বেচা (Pos, CO/মালিক ২০ ডিসেম্বর ২০২৬; [[BillGiftCards]]) — Pos চালু থাকলে তবেই --}}
            @if (app(\App\Core\Contracts\CounterGiftCards::class)->cardProductId())
                <button type="button" class="pos-kb is-pk" @click="openCardSell()" data-pos-card-sell>{{ __('pos::gift.counter_btn') }}</button>
            @endif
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
                    {{-- ⓘ "কাউন্টারে পাঠান" নমুনার চাবির সারিতে নেই — এখানে, Alt+Q আগের মতো --}}
                    <button type="button" role="menuitem" x-show="features.to_counter && mode === 'sale'" x-cloak @click="toCounterKey()" :disabled="lines.length === 0" data-pos-to-counter>{{ __('sales::counter.tc_btn') }}<kbd>Alt+Q</kbd></button>
                    <button type="button" role="menuitem" @click="openPop()">{{ __('sales::counter.k_search') }}<kbd>F2</kbd></button>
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

        @include('sales::pos.partials.card-qr')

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
                                {{-- ⭐ F11-এও পাইকারি বিক্রিতে পাইকারি দর; না থাকলে সাধারণ দাম আর নোট --}}
                                <td class="pos-r"><span x-text="'৳' + money(priceOf(p))"></span> <small class="pos-stk is-full" x-show="wholesale && wsaleOf(p) === null" x-cloak>{{ __('sales::counter.wsale_none') }}</small></td>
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

        @include('sales::pos.partials.small-dialogs')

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
                        {{-- ⭐ টাকার পথ আর অনুমোদন (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬; [[CounterRefunds]]) --}}
                        <fieldset class="pos-row" data-refund-mode>
                            <legend class="sr-only">{{ __('sales::refund.mode_title') }}</legend>
                            <label><input type="radio" name="refund_mode" value="way" x-model="refundMode"> {{ __('sales::refund.mode_way') }}</label>
                            <label><input type="radio" name="refund_mode" value="credit" x-model="refundMode"> {{ __('sales::refund.mode_credit') }}</label>
                            <label><input type="radio" name="refund_mode" value="none" x-model="refundMode"> {{ __('sales::refund.mode_none') }}</label>
                        </fieldset>
                        <div x-show="isWayRefund()" data-refund-ways>
                            <p class="pos-hint">{{ __('sales::refund.parts_hint') }}</p>
                            <template x-for="(way, w) in bill.ways" :key="w">
                                <div class="pos-row">
                                    <span class="pos-grow" :id="'posrw-' + w" x-text="way.label"></span>
                                    <span class="tabular-nums" x-text="way.room"></span>
                                    <input type="hidden" :name="'refund_parts[' + w + '][method_id]'" :value="way.method_id">
                                    <input type="number" step="0.01" min="0" class="pos-cell" x-model="way.amount" :name="'refund_parts[' + w + '][amount]'"
                                           :aria-labelledby="'posrw-' + w" placeholder="{{ __('sales::refund.auto') }}">
                                    <input type="text" class="pos-cell" x-model="way.reference" :name="'refund_parts[' + w + '][reference]'"
                                           autocomplete="off" aria-label="{{ __('sales::refund.reference') }}" placeholder="{{ __('sales::refund.reference') }}">
                                </div>
                            </template>
                            <template x-if="hasApprovers()">
                                <div class="pos-row" data-refund-pin>
                                    <select name="approver_id" aria-label="{{ __('sales::refund.approver') }}">
                                        <option value="">{{ __('sales::refund.approver') }}</option>
                                        <template x-for="a in bill.approvers" :key="a.id">
                                            <option :value="a.id" x-text="a.name"></option>
                                        </template>
                                    </select>
                                    <input type="password" name="approver_pin" inputmode="numeric" autocomplete="off" class="pos-cell"
                                           aria-label="{{ __('sales::refund.approver_pin') }}" placeholder="{{ __('sales::refund.approver_pin') }}">
                                </div>
                            </template>
                            <p class="pos-hint">{{ __('sales::refund.approval_hint') }}</p>
                        </div>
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
