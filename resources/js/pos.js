/*
 * কাউন্টারের POS — আগে `pos/index.blade.php`-এর `<script @nonce>`-এ ছিল।
 *
 * ⓘ ১৯ সেপ্টেম্বর ২০২৬-এ এখানে এসেছে (নিরীক্ষার ধাপ ৩.১): CSP-Alpine
 * বৈশ্বিক `pos()` দেখতে পায় না, কেবল `Alpine.data()`-এ নিবন্ধিত নাম।
 * ব্লেডের দুইটা ঠিকানা আর একটা অনুবাদ এখন শেষ প্যারামিটারে (`urls`,
 * `texts`)। যুক্তি হুবহু।
 */

import { taka } from './components/money.js'
import { printInFrame } from './print-frame.js'
import { nearest } from './fuzzy.js'
import { kickDrawer, readWeight, weighOnce } from './pos-devices.js'
import { cartState, emitCart, paidOnPage, paidState } from './pos-display.js'
import { cashChange, cashPartFor, doneWithChange } from './pos-change.js'
import { counts, dropBill, freshKey, keepPageOffline, offlineSlipHtml, printSlip, queueBill, reachable, readQueue, sendQueue } from './pos-offline.js'


const FAV = '\u0000fav';
// ⓘ পপআপের "পুরনো" ভাগ — দোকানের কেনা পুরনো মাল (নমুনা v2 s1b/s7); আসল ভাগের নামের সাথে মেশে না
const USED = '\u0000used';

/**
 * ⭐ অফার আর কুপনের দাম জিজ্ঞেসের ঠিকানা — কার্টটা query-তে (`lines[0][product_id]=…`), কারণ জিজ্ঞেসটা কিছু লেখে না (GET)।
 * গ্রাহক আর গুদাম পর্দার ফর্ম থেকে; ফাঁকা ঘর যায় না।
 */
export function cartUrl(base, extra, lines, doc = globalThis.document) {
    const url = new URL(base, globalThis.location?.href || 'http://localhost/');
    const put = (k, v) => { if (v !== null && v !== undefined && String(v) !== '') url.searchParams.append(k, String(v)); };

    Object.entries(extra || {}).forEach(([k, v]) => put(k, v));
    put('customer_id', doc?.querySelector?.('[name=customer_id]')?.value);
    put('warehouse_id', doc?.querySelector?.('[name=warehouse_id]')?.value);
    lines.forEach((l, i) => {
        put(`lines[${i}][product_id]`, l.id);
        put(`lines[${i}][qty]`, l.qty);
        put(`lines[${i}][rate]`, l.rate);
        // ⓘ হাতের ছাড় — পয়েন্টের সীমা দেখাতে (এক্সট্রা ছাড় বেশি হলে "এই বিলে পয়েন্ট নেই"; ১৫ ডিসেম্বর ২০২৬)
        if (Number(l.discount) > 0) put(`lines[${i}][discount]`, l.discount);
    });

    return url.toString();
}

/**
 * ⭐ পপআপের প্রথম ঘর বা বোতাম — `[autofocus]` আগে, তারপর প্রথম চালু ঘর, শেষে বোতাম।
 * ⓘ লুকানো (x-show-এর `display:none`, ভেতরে বা পূর্বপুরুষে) বা বন্ধ ঘর বাদ।
 */
export function firstField(root) {
    const shown = (e) => {
        for (let n = e; n && n !== root.parentElement; n = n.parentElement) {
            if (n.hidden || n.style?.display === 'none') return false;
        }

        return true;
    };
    const pick = (sel) => [...root.querySelectorAll(sel)].find((e) => !e.disabled && e.type !== 'hidden' && shown(e)) || null;

    return pick('[autofocus]') || pick('input, select, textarea') || pick('button, a[href]');
}

/**
 * পপআপ সত্যিই দেখা দিলে (x-show-এর `display:none` উঠে গেলে) — তারপর কাজ; ৫ সেকেন্ড পর্যন্ত অপেক্ষা (২০ ms পরপর দেখা, সস্তা)।
 * ⓘ ১.২ সেকেন্ড কম পড়ল: demo-র প্রথম লোডে Alt+T/Alt+B/Ctrl+X-এর পপআপ তার পরে দেখা দিল (শেষ যাচাই az3, ১০ ডিসেম্বর ২০২৬)।
 * ⓘ দুই ফ্রেম যথেষ্ট ছিল না: demo-তে x-show ঘর দেখাত ৩০০–১৫০০ ms পরে, লুকানো ঘরে focus() চুপচাপ ব্যর্থ হত
 *   (শেষ ৫-মাপ যাচাই, ১০ ডিসেম্বর ২০২৬)। rAF নয় — পেছনের ট্যাবে থেমে থাকে।
 */
export function whenShown(el, fn, left = 250) {
    if (el.style.display !== 'none' && !el.hidden) {
        fn();
    } else if (left > 0) {
        setTimeout(() => whenShown(el, fn, left - 1), 20);
    }
}

/*
 * ⭐ সার্ভার বিল ফেরালে কার্ট ফেরে (Abos CO, ১৮ ডিসেম্বর ২০২৬ — ডেমোতে walk-in না থাকায় বিল ফিরল, আর পুরো কার্ট মুছে গেল)।
 * ⓘ F9-এ বিল পাঠানোর ঠিক আগে কার্টের ছবি এই ট্যাবের sessionStorage-এ, বিলের একবারের চাবির (idempotency_key) সাথে।
 *   সার্ভার ভুল বলে ফেরালে পাতায় আগের চাবিটা আসে (old input, `cartBack`) — চাবি মিললে তবেই ছবিটা ফেরে; বিক্রি হলে বা নতুন
 *   পাতায় ছবিটা মুছে যায়। ⛔ অন্য ট্যাব/অন্য বিলের ছবি কখনো আসে না; আধা ঘণ্টার পুরনো ছবিও নয়।
 * ⓘ ফেরে: সারি (পিস/সিরিয়াল, ওয়ারেন্টি), অফার/বান্ডেল/কুপন, পয়েন্ট, গিফট কার্ড, রাউন্ডিং, পরিশোধের ভাগ (মেশিনের অনুমোদিত চার্জসহ —
 *   আবার কার্ড ঘষতে হয় না), কোম্পানির বিল, ডেলিভারি, বদলের পুরনো ফোনের ঘর। গ্রাহক ফেরে সার্ভারের old('customer_id') দিয়ে।
 *   ⓘ ফাইল (পুরনো ফোনের ছবি) ব্রাউজার ফেরাতে দেয় না — আবার তুলতে হয়। পুরনো কেনা (buy) নিজের পথে জমা, তাই এখানে নেই।
 */
export const CART_BACK = 'abos.pos.cart-back';
export const CART_BACK_KEYS = ['mode', 'lines', 'chosen', 'offerChoices', 'bundlesChosen', 'coupon', 'giftCode', 'giftAmount', 'giftInfo',
    'pointsInput', 'pointsInfo', 'roundingSign', 'roundingInput', 'splitting', 'payments', 'paid', 'tender', 'tenderGroup', 'emiPlanId',
    'cb', 'fulfil', 'trade', 'tradeChecks', 'tradeFrom', 'wholesale'];
const CART_BACK_MAX_MS = 30 * 60 * 1000;

export function saveCartBack(c, key, store = globalThis.sessionStorage, now = Date.now()) {
    if (!key || c.mode === 'buy') return;
    const cart = {};
    CART_BACK_KEYS.forEach((k) => { cart[k] = c[k]; });
    try {
        store.setItem(CART_BACK, JSON.stringify({ key: String(key), at: now, cart }));
    } catch {
        // ব্যক্তিগত উইন্ডো বা ভরা জায়গা — বিল তবুও যায়, কেবল ফেরত আসবে না
    }
}

/** ফেরত পাতায় — চাবি মিললে কার্টের ছবি, নাহলে null; যা-ই হোক ছবিটা মুছে যায় (একবারই ফেরে) */
export function takeCartBack(key, store = globalThis.sessionStorage, now = Date.now()) {
    let saved = null;
    try {
        saved = JSON.parse(store.getItem(CART_BACK) || 'null');
        store.removeItem(CART_BACK);
    } catch {
        return null;
    }
    if (!key || !saved || saved.key !== String(key) || !(now - Number(saved.at) < CART_BACK_MAX_MS) || !saved.cart) return null;

    return saved.cart;
}

/** ⓘ পাতার নিজের শাখার ছাপ — `@csrf` যে লুকানো `_branch` ঘর বসায়, সেটাই (বিলের ফর্মে থাকে) */
function branchStamp() {
    const el = typeof document !== 'undefined' ? document.querySelector('input[name="_branch"]') : null;

    return el ? String(el.value || '') : '';
}

/**
 * ⓘ দ্রুত পথে নতুন বিলেও যা থাকে ([[freshBill()]]) — পাতার/শিফটের অবস্থা, বিলের নয়: পণ্যের তালিকা ও তার নতুন-করার হিসাব, চলতি
 *   টাইমার, ঘড়ি ও শিফট, নেট আর অফলাইন সারি, ক্রেতার ডিসপ্লের শেষ ছবি, এই শিফটে যোগ হওয়া ডাক্তার, শেষ বিল, আর বিক্রি-শেষের পর্দা।
 */
const KEEP_ACROSS_BILLS = new Set([
    'catalogue', 'freshAt', 'freshening', 'freshTimer', 'walkinId', 'discountOn', 'methods', 'roundingOn', 'offerTimer', 'splitTimer',
    'oosTimer', 'stockTimer', 'displayLast', 'clock', 'shiftFor', 'features', 'tradeModels', 'tradeGrades', 'docList', 'netOn',
    'offSending', 'offStopped', 'emiPlans', 'custNewType', 'fastNext', 'lastBillNo', 'saleNote', 'done',
]);

export function pos(catalogue, walkinId, resumed, discountOn, methods, roundingOn = false, { urls = {}, texts = {}, devices = {}, emiPlans = [], custPhones = {}, custLimits = {}, custAddresses = {}, cardTerminals = [], qrMethodIds = [], features = {}, trade = null, shiftFrom = '', startMode = 'sale', custList = [], custNew = {}, cartBack = '', doctors = [], oldDelivery = {}, resumedCharge = '0' } = {}) {
    return {
        catalogue,
        freshAt: 0,
        freshening: false,
        freshTimer: null,
        walkinId,
        discountOn,
        methods,
        roundingOn,

        /*
         * ⭐ কাউন্টারে পয়সা মেলানো — চিহ্ন আর অঙ্ক আলাদা ঘরে।
         *
         * ── ⚠️ কেন একটা ঘরে নয় ──────────────────────────────────────
         * ⛔ প্রথম খসড়ায় একটাই ঘর ছিল যেখানে ঋণচিহ্ন হাতে লেখা যেত।
         * ⓘ সরাসরি বিক্রয়ের পর্দায় ঠিক ওই জিনিসটা **ইচ্ছা করে** বন্ধ
         * করা আছে, আর কারণটা ওখানেই লেখা: ভুলে `-৪৩০০` বসে যেতে পারে।
         *
         * ⚠️ কাউন্টারে ঝুঁকিটা আরও বেশি — ওখানে মানুষ ক্রেতার সামনে
         * দাঁড়িয়ে দ্রুত টাইপ করেন। ⭐ অঙ্কটা সবসময় ধনাত্মক, দিকটা একটা
         * বাছাই — ভুল করা কঠিন।
         */
        roundingSign: '+',
        roundingInput: '',

        /*
         * ভাগ করে পরিশোধ — শুরুতে বন্ধ।
         *
         * বেশিরভাগ বিক্রয় এক উপায়েই; ঘরগুলো খোলা রাখলে
         * প্রতিটা নগদ বিক্রয়ে বাড়তি ট্যাব চাপতে হত।
         */
        splitting: false,
        payments: [],

        /*
         * কি-বোর্ডের সাহায্য — F1।
         *
         * ── কেন এটা ছাড়া বাকি কি-গুলোর মানে নেই ─────────
         * দশটা শর্টকাট থাকা আর না থাকা সমান, যদি কেউ না
         * জানে কোনটা কী করে। নতুন ক্যাশিয়ার প্রথম দিনেই
         * F1 চেপে তালিকাটা দেখতে পান, আর তারপর আর লাগে না।
         */
        helping: false,

        /*
         * ⭐ পপআপ খুললে ফোকাস ভেতরের প্রথম ঘরে, বন্ধ হলে যেখান থেকে এসেছিল সেখানে (না থাকলে স্ক্যানের ঘরে)।
         * ⓘ প্রতিটা `.pos-modal`-এর `x-effect="panel($el, <খোলা?>)"`। আগে F1/F6/F8/F11/Ctrl+P/Ctrl+X-এ ফোকাস BODY-তে থাকত
         *   (POS gate, demo ১০ ডিসেম্বর ২০২৬; Ctrl+P-র $nextTick ঘর দেখা দেওয়ার আগেই চলত)। `aria-modal` তাই সত্যি হল।
         * ⓘ বন্ধের সময় ক্যাশিয়ার অন্য কোথাও চলে গেলে (অন্য পপআপ, অন্য ঘর) ফোকাস কাড়া হয় না।
         */
        panelBack: null,
        panelSeq: 0,
        panel(el, open) {
            const doc = el.ownerDocument;
            const inside = () => el.contains(doc.activeElement);

            if (open) {
                el._posOpen = true;
                const seq = ++this.panelSeq;
                if (!inside()) {
                    const a = doc.activeElement;
                    this.panelBack = a && a !== doc.body ? a : null;
                }
                whenShown(el, () => { if (seq === this.panelSeq && !inside()) firstField(el)?.focus(); });

                return;
            }

            if (!el._posOpen) return;   // ⓘ প্রথম চালুতে বন্ধ পপআপগুলো কিছু ফেরায় না
            el._posOpen = false;
            const back = this.panelBack;
            const seq = this.panelSeq;
            setTimeout(() => {
                // ⓘ এর মধ্যে আরেকটা পপআপ খুলেছে (closePanels → নতুনটা) — ফোকাস ওটার, ফেরানো নয়
                if (seq !== this.panelSeq) return;
                this.panelBack = null;
                const a = doc.activeElement;

                if (a && a !== doc.body && !el.contains(a)) return;
                (back && back.isConnected ? back : this.$refs?.search)?.focus();
            }, 0);
        },

        closePanels() {
            this.helping = false;
            this.returning = false;
            this.heldOpen = false;
            this.picking = false;
            this.depositing = false;
            this.checking = false;
            this.xOpen = false;
            this.voiding = null;
            this.weighing = false;
            this.couponOpen = false;
            this.pieceOpen = false;
            this.editAt = null;
            this.menuAt = null;
        },

        // ── কাউন্টার থেকেই ফেরত ──────────────────────────
        returning: false,
        billNo: '',
        bill: null,
        billError: '',
        refunding: true,
        // ⭐ টাকার পথ — যে পথে দিয়েছিল · গ্রাহকের জমায় · কিছু না (CounterRefunds)
        refundMode: 'way',

        isWayRefund() {
            return this.refundMode === 'way';
        },

        hasApprovers() {
            return Boolean(this.bill && Array.isArray(this.bill.approvers) && this.bill.approvers.length > 0);
        },

        openReturn() {
            this.returning = true;
            this.$nextTick(() => this.$refs.billNo?.focus());
        },

        /*
         * নম্বর ধরে বিলটা আনা।
         *
         * নেট গেলে কাউন্টার থামে না: ব্যর্থ হলে কেবল একটা
         * বার্তা দেখায়, ঝুড়ি ও বিক্রয় আগের মতোই চলে।
         */
        async findBill() {
            this.bill = null;
            this.billError = '';

            const no = String(this.billNo || '').trim();

            if (no === '') {
                return;
            }

            try {
                const response = await fetch(
                    `${urls.bill}?no=${encodeURIComponent(no)}`,
                    {headers: {Accept: 'application/json'}},
                );

                if (!response.ok) {
                    this.billError = texts.billNotFound;

                    return;
                }

                const bill = await response.json();

                // প্রতিটা সারিতে "কতটুকু ফেরত নিচ্ছি" — শুরুতে
                // খালি, কারণ বেশিরভাগ ফেরতে এক-দুইটা পণ্যই আসে
                bill.lines.forEach((l) => { l.take = ''; });
                bill.ways = Array.isArray(bill.ways) ? bill.ways : [];
                bill.approvers = Array.isArray(bill.approvers) ? bill.approvers : [];

                this.bill = bill;
            } catch {
                this.billError = texts.billNotFound;
            }
        },

        /** এই লাইনে আর কতটুকু ফেরত নেওয়া যায়। */
        roomOn(line) {
            return Math.max(0, Number(line.qty) - Number(line.returned || 0));
        },

        /*
         * তোলা বিলের সারিগুলো নিয়েই পর্দা খোলে।
         *
         * সার্ভার সারিগুলো পাঠায় লাইনের চেহারায় (product_id),
         * আর কার্ট চেনে id নামে — তাই এখানেই বদলে নেওয়া হয়।
         * না বদলালে সারিগুলো দেখা যেত, কিন্তু একই পণ্য আবার
         * চাপলে নতুন সারি হত আর রসিদে জিনিসটা দুইবার থাকত।
         */
        lines: (resumed || []).map(l => ({
            id: l.product_id,
            name: l.name,
            rate: l.rate,
            qty: Number(l.qty),
            discount: l.discount || '',
            // ⓘ রাখা বিল ফিরলে নম্বর-রাখা সারির পিস আবার বাছতে হয় — রাখার সময় পিস ধরে রাখা হয় না
            serial: !! l.serial,
            serials: [],
            warranty: '',
            vat: Number(l.vat) || 0,
            // ⓘ দাম অন্য পর্দার (বিউটি) — অফার চাওয়াই হয় না ([[PosService::pricedElsewhere()]])
            locked: !! l.locked,
        })),

        term: '',
        paid: '',

        /*
         * শেষ যে কোডটা খুঁজে পাওয়া যায়নি।
         *
         * নীরবে কিছু না করলে ক্যাশিয়ার দ্বিতীয়বার, তৃতীয়বার
         * স্ক্যান করতেন আর ভাবতেন স্ক্যানারটা নষ্ট। কোডটা
         * দেখিয়ে দিলে তিনি অন্তত জানেন যন্ত্র পড়েছে,
         * ব্যবস্থা চেনেনি।
         */
        notFound: '',

        // ⭐ মডেলের কোড স্ক্যান হলে "কোন রং?" — সার্ভারের ৪০৯ ({message, model, colours}); বাছলে রঙের কোডে আবার খোঁজা
        colourAsk: null,

        /*
         * ⭐ নমুনার বিক্রির পর্দা (মালিকের ok, ৮ ডিসেম্বর ২০২৬) — ভাগের বোতাম, ↑↓ দিয়ে বাছা সারি, টাকার উপায়, রাখা বিলের প্যানেল।
         * ⓘ সবই কেবল চোখ আর হাতের জন্য; টাকার হিসাব আগের মতোই সার্ভারে ([[PosService::checkout()]])।
         */
        cat: '',
        cursor: 0,
        tender: 'cash',
        heldOpen: false,
        picking: false,
        // ⭐ Alt+B ব্যাংকে জমা — টাকা তোলার একই ধাঁচ (মালিকের ok ১০ ডিসেম্বর ২০২৬), স্লিপ নম্বর বাধ্যতামূলক
        depositing: false,

        /*
         * ⭐ Ctrl+P দাম যাচাই · F11 মজুদ দেখা — নমুনার চাবি। ⓘ বিলে কিছু যোগ হয় না: ক্রেতা "এটার দাম কত?" জিজ্ঞেস করলে
         * স্ক্যান বা নাম লিখে দাম আর বিক্রয়যোগ্য মজুদ দেখা, তারপর Esc। ⓘ একই পণ্যতালিকা থেকে, সার্ভারে যায় না।
         */
        checking: false,
        checkTerm: '',

        /*
         * Ctrl+X — X রিপোর্ট ([[CounterDeskController::x()]])। ক্যাশিয়ার পান কেবল গোনা; নগদের অঙ্ক কেবল তত্ত্বাবধায়ক।
         * ⓘ লেখার ঘরে কিছু বাছা থাকলে Ctrl+X = কাটা (cut) — তখন চাবিটা ছেড়ে দেওয়া হয়।
         */
        xOpen: false,
        xData: null,
        xError: '',

        xKey(event) {
            const el = event.target;

            if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') && el.selectionStart !== el.selectionEnd) {
                return;
            }

            event.preventDefault();
            this.openX();
        },

        async openX() {
            this.closePanels();
            this.xOpen = true;
            this.xData = null;
            this.xError = '';

            if (!urls.x) {
                return;
            }

            try {
                const response = await fetch(urls.x, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': urls.csrf || '', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    this.xError = texts.xFailed || '';

                    return;
                }

                this.xData = await response.json();
            } catch {
                this.xError = texts.xFailed || '';
            }
        },

        openCheck() {
            this.checking = true;
            this.checkTerm = '';
            this.$nextTick(() => this.$refs.checkTerm?.focus());
        },

        get checked() {
            const t = String(this.checkTerm || '').trim().toLowerCase();

            if (t === '') return [];

            return this.catalogue.filter(p =>
                p.name.toLowerCase().includes(t)
                || p.code.toLowerCase().includes(t)
                || (p.barcode || '').toLowerCase() === t
            ).slice(0, 8);
        },

        /*
         * ⭐ Ctrl+D — বিক্রি ছাড়া ড্রয়ার খোলা: আগে শিফটের খাতায় ([[CounterDeskController::drawer()]]), তারপর প্রিন্টারে
         * ESC/POS কমান্ড (সেটিং "সিরিয়াল" হলে; [[pos-devices.js]])। ⛔ খাতায় না বসলে খোলে না।
         */
        deviceMsg: '',

        async openDrawer() {
            this.deviceMsg = '';

            try {
                const response = await fetch(urls.drawer, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': urls.csrf || '', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    this.deviceMsg = texts.drawerFailed || '';

                    return;
                }
            } catch {
                this.deviceMsg = texts.drawerFailed || '';

                return;
            }

            if (devices.drawer !== 'serial') {
                this.deviceMsg = texts.drawerLogged || '';

                return;
            }

            try {
                await kickDrawer(devices.drawerBaud || 9600);
                this.deviceMsg = texts.drawerOpened || '';
            } catch {
                this.deviceMsg = texts.drawerNoDevice || '';
            }
        },

        /*
         * ⭐ Alt+W — শেষ সারির পরিমাণ ওজন থেকে: মেশিন থাকলে সেখান থেকে পড়া (স্থির ওজন), নাহলে হাতে লেখা।
         * ⓘ ওজনের ছাপা লেবেল ([[ScaleBarcode]]) আলাদা পথ — এটা মেশিন সরাসরি কাউন্টারে লাগানো থাকলে।
         */
        weighing: false,
        weighInput: '',
        weighMsg: '',

        async openWeigh() {
            if (this.lines.length === 0) {
                return;
            }

            this.closePanels();
            this.weighing = true;
            this.weighInput = '';
            this.weighMsg = '';
            this.$nextTick?.(() => this.$refs.weighInput?.focus());

            if (devices.scale !== 'serial') {
                return;
            }

            try {
                const weight = await weighOnce(devices.scaleBaud || 9600);

                if (weight === null) {
                    this.weighMsg = texts.scaleUnstable || '';
                } else {
                    this.weighInput = String(weight);
                }
            } catch {
                this.weighMsg = texts.scaleNone || '';
            }
        },

        applyWeight() {
            const weight = readWeight(this.weighInput);
            const last = this.lines[this.lines.length - 1];

            if (weight === null || !last) {
                this.weighMsg = texts.weightBad || '';

                return;
            }

            last.qty = weight;
            last.weighed = true;
            this.weighing = false;
            // ⛔ ওজনও মজুদের বেশি নয় (MRG ২০ ডিসেম্বর ২০২৬)
            this.capQty(last);
        },

        /*
         * ⭐ "অফারে" চিপ — কার্ট বদলালে সার্ভার বলে কোন সারিতে কোন টাকার ছাড় খাটে ([[CounterOffers::forScreen()]])।
         * ⓘ বাছাটা সারির বাইরে রাখা (`chosen`, পণ্য ধরে) — সারির ভেতরে লিখলে সারির পাহারা আবার জিজ্ঞেস করত, চক্রে।
         * ⛔ অঙ্কটা কেবল চোখের: বিল পাকা হওয়ার সময় ইঞ্জিন আবার দাম বলে, আর না মিললে বিল থামে।
         */
        offerChoices: {},
        chosen: {},
        offerTimer: null,

        /** ⭐ ফেরত আসা বিল — কার্টটা ফিরল, ভুলটা ওপরে লাল; ঠিক করে আবার F9 */
        cartBackNote: false,

        restoreCart(store = globalThis.sessionStorage) {
            const cart = takeCartBack(cartBack, store);
            if (!cart) return false;
            CART_BACK_KEYS.forEach((k) => {
                if (k in cart && cart[k] !== undefined) this[k] = cart[k];
            });
            this.cartBackNote = (this.lines || []).length > 0;

            return true;
        },

        init() {
            // ⭐ দ্রুত পথের শেষ ধাপ — জানালায়, বুদবুদের শেষে: আগের সব শ্রোতা (এক-জমা, সব-শাখা, counter=1) চলে গেছে; কেউ থামালে এটাও থামে
            window.addEventListener('submit', (event) => {
                const at = this.fastNext;
                if (! at || event.defaultPrevented || event.target?.id !== 'pos-billform') return;
                event.preventDefault();
                this.sendBill(event.target, at);
            });
            this.restoreCart();
            this.reportPayTiming();
            // ⭐ নেট গেলে পাতা আবার খোলার জন্য — কাউন্টারের ঠিকানা পটভূমিতে রাখা ([[keepPageOffline()]]; অফলাইন বাধ্যতামূলক, ২১ ডিসেম্বর ২০২৬)
            keepPageOffline(window, document);
            // ⭐ তোলা বিলের খরচ (রেস্টুরেন্টের সার্ভিস চার্জ) — "খরচ" ঘরে, নইলে পরিশোধে ০ হয়ে যেত (গভীর অডিট ২১ ডিসেম্বর ২০২৬)
            if (Number(resumedCharge) > 0 && String(this.chargeInput || '') === '') {
                this.chargeInput = String(Number(resumedCharge));
            }
            // ⭐ পাতা খোলার পরে নতুন পণ্য — ট্যাবে ফিরলে, আর খোঁজায় কিছু না মিললে (মালিক, ২১ ডিসেম্বর ২০২৬)
            this.freshAt = Number(urls.loadedAt || 0);
            window.addEventListener('focus', () => this.freshen());
            document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') this.freshen(); });
            this.$watch('term', (t) => {
                clearTimeout(this.freshTimer);
                if (String(t || '').trim().length >= 2 && this.matching.length === 0) this.freshTimer = setTimeout(() => this.freshen(), 300);
            });
            // ⓘ ফেরা বা তোলা বিলের সারিরও ব্যাচ/মেয়াদ
            if (this.features.batch_guard) this.lines.forEach((l) => this.loadBatches(l.id));
            this.tick();
            setInterval(() => this.tick(), 30000);
            // ⓘ কাউন্টার ঠিক জানালার বাকি উচ্চতায় — উপরে নোটিশের পট্টি থাকলেও নিচের বোতামের সারি কাটে না
            const fitHeight = () => this.$el.style.setProperty('--pos-above', Math.max(0, Math.round(this.$el.getBoundingClientRect().top + window.scrollY)) + 'px');
            fitHeight();
            window.addEventListener('resize', fitHeight);
            this.$nextTick(() => this.syncCustomer());

            // ⓘ উপরের পট্টির "ফেরত" — পট্টিটা এই অংশের বাইরে, তাই সরাসরি শোনা (F8-এর একই কাজ)
            document.querySelector('[data-pos-mode=return]')?.addEventListener('click', () => this.openReturn());

            // ⓘ "অনলাইন" পিল — নেট গেলে লাল "অফলাইন" (পট্টিটা এই অংশের বাইরে)
            const net = document.querySelector('[data-pos-net]');
            const showNet = () => {
                if (! net) return;
                const on = navigator.onLine !== false;
                net.classList.toggle('is-off', ! on);
                net.querySelector('[data-on]').hidden = ! on;
                net.querySelector('[data-off]').hidden = on;
                this.netOn = on;
            };
            showNet();
            window.addEventListener('online', showNet);
            window.addEventListener('offline', showNet);

            // ⭐ অপেক্ষার বিল — নেট ফিরলেই, আর ৩০ সেকেন্ড পরপর পাঠানো ([[pos-offline.js]])
            this.paintOffline();
            window.addEventListener('online', () => this.sendOffline());
            window.addEventListener('offline', () => this.paintOffline());
            setInterval(() => this.sendOffline(), 30000);
            this.sendOffline();

            // ⭐ কাউন্টার সারাদিন খোলা থাকে — ৫ মিনিট পরপর সার্ভারকে "আছি" বলে, যাতে সেশন (১২০ মিনিট) ফুরিয়ে নতুন গ্রাহক বা
            //   বিল জমায় ৪১৯ না আসে; সাথে নতুন CSRF চাবিটা সব ফর্মে বসে (মালিকের ছবি, ১৭ ডিসেম্বর ২০২৬: "গ্রাহক বানানো গেল না")
            if (urls.alive) {
                setInterval(() => this.stayAlive(), 5 * 60 * 1000);
                document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') this.stayAlive(); });
            }

            if (urls.offers) {
                this.$watch?.('lines', () => this.queueOffers());
            }

            // ⭐ ক্রেতার ডিসপ্লে — কার্ট বদলালেই `abos:cart` ([[pos-display.js]]); বিক্রি শেষের পাতায় প্রথমে "পরিশোধ"
            const paid = paidOnPage(document);
            if (paid) {
                emitCart(paidState(paid), window, this.displayLast);
                // ⭐ ফেরত থাকলে বিল শেষের বড় পর্দা — "ফেরত দিন ৳৩০০" ([[pos-change.js]]; মালিক, ২০ ডিসেম্বর ২০২৬); খোঁজার ঘরের ফোকাসের পরে
                if (doneWithChange(paid)) {
                    this.done = paid;
                    setTimeout(() => document.getElementById('pos-done-new')?.focus(), 350);
                }
            } else {
                this.pushDisplay();
            }
            ['lines', 'pointsInput', 'pointsInfo', 'roundingInput', 'roundingSign', 'chosen'].forEach((k) => this.$watch?.(k, () => this.pushDisplay()));

            // ⭐ বিলের ভাগ (category · করযোগ্য · ভ্যাট) — সুইচ চালু থাকলে কার্ট বদলালেই আবার জিজ্ঞেস ([[BillSplit]])
            // ⓘ সুইচ বন্ধ থাকলেও করযোগ্য মূল্য আর ভ্যাটের জন্য জিজ্ঞেস — তখন ভাগ ফাঁকা আসে ([[BillSplit::taxes()]])
            if (urls.split) {
                ['lines', 'chosen'].forEach((k) => this.$watch?.(k, () => this.queueSplit()));
                this.queueSplit();
            }
        },

        /*
         * ⭐ বিলের ভাগ — মালিকের অ্যাপোলো তালিকার ১১ (সব দোকানের, `category_split`)।
         * ⛔ পর্দা ভ্যাট গোনে না — সার্ভার বিল বসানোর একই হিসাবে বলে ([[BillSplit::preview()]]); রসিদে বিলের রাখা অঙ্ক।
         * ⓘ সারির ছাড় = হাতের ছাড় + অফার + কুপন — সারির মোট ([[lineTotal()]]) যা, সার্ভারও তাই দেখে।
         */
        split: null,
        splitTimer: null,

        splitLines() {
            return this.lines.map((l) => ({
                id: l.id, qty: l.qty, rate: l.rate,
                discount: Math.max(0, this.lineBase(l) - this.lineTotal(l)).toFixed(2),
            }));
        },

        queueSplit() {
            clearTimeout(this.splitTimer);
            if (this.lines.length === 0) {
                this.split = null;

                return;
            }
            this.splitTimer = setTimeout(() => this.loadSplit(), 400);
        },

        async loadSplit() {
            if (! urls.split || this.lines.length === 0) return;
            try {
                const response = await fetch(cartUrl(urls.split, {}, this.splitLines()), { headers: { 'Accept': 'application/json' } });
                this.split = response.ok ? await response.json() : null;
            } catch {
                this.split = null; // নেট গেলে ভাগটা কেবল দেখা যায় না; বিল চলে
            }
        },

        get splitGroups() {
            return this.split && this.split.groups ? this.split.groups : [];
        },

        get splitVat() {
            return !! (this.split && this.split.vat_on);
        },

        get splitExempt() {
            return this.split ? Number(this.split.exempt) || 0 : 0;
        },

        displayLast: { key: '' },

        /** ⭐ বিল শেষের "ফেরত দিন" পর্দা — বিক্রি শেষের পাতায়, ফেরত থাকলে তবেই ([[pos-change.js]] doneWithChange) */
        done: null,

        pushDisplay() {
            const state = cartState(this, this.customerLabel());
            // ⭐ s14 — s10-এ বাংলা QR খোলা থাকলে গ্রাহকের পর্দাতেও একই QR (অঙ্কসহ) আর বিল নম্বর (নমুনা v2 s14 "খ বাংলা QR")
            if (this.s10.open && this.s10.side === 'qr' && this.s10.qrPayload) {
                state.qr = this.s10.qrPayload;
                state.bill_no = this.s10BillNo;
            }
            emitCart(state, window, this.displayLast);
        },

        /** ⓘ ক্রেতার নাম ডিসপ্লেতে — খুচরা ক্রেতা হলে ফাঁকা */
        customerLabel() {
            const select = document.querySelector('[name=customer_id]');
            if (!select || String(select.value) === String(this.walkinId) || select.value === '') {
                return '';
            }
            // ⓘ নমুনা v2-র পপআপ (১৮ ডিসেম্বর ২০২৬) — নাম লুকানো ঘরের data-label-এ; নইলে তালিকা থেকে
            if (select.dataset && select.dataset.posCustomerInput !== undefined) {
                const row = custList.find((c) => String(c.id) === String(select.value));
                return select.dataset.label || (row ? row.name : '');
            }
            // ⓘ খোঁজার পিকারে (১৬ ডিসেম্বর ২০২৬) নামটা পিকারের নিজের লেখায়; পুরনো `<select>`-এ বাছা option-এ
            if (!select.options) {
                const shown = select.closest('[x-data]')?.querySelector('[data-party-picked-label]');
                return shown ? String(shown.textContent || '').trim() : '';
            }
            const option = select.options[select.selectedIndex];
            return option ? String(option.textContent || '').trim() : '';
        },

        queueOffers() {
            clearTimeout(this.offerTimer);
            this.offerTimer = setTimeout(() => this.refreshOffers(), 350);
        },

        /** ⓘ F3 — গ্রাহকের খোঁজার পিকারে (১৬ ডিসেম্বর ২০২৬); পুরনো `<select>` থাকলে সেটাতেই */
        /*
         * ⭐ গ্রাহকের পপআপ — টপ বারের গ্রাহকে চাপলে বা F3 (মালিক, ১৭ ডিসেম্বর ২০২৬, নমুনা v2)। টপ বারে নাম আর ফোন নম্বর দেখায়।
         */
        custOpen: false,
        custName: '',
        // ⭐ গ্রাহকের পয়েন্ট (ছোট ঠিকানা) — নামের পাশে নয়, নিচের সরু সারিতে হলুদ চিপে (মালিক, ১৮ ডিসেম্বর ২০২৬)
        custPoint: '',
        custPhone: '',
        custId: '',
        custLimit: 0,
        clock: '',
        shiftFor: '',
        meOpen: false,

        /** ⓘ সদস্যের স্তর — পয়েন্টের তথ্যে থাকলে; নইলে ড্যাশ (বাঁধনে শর্ত নয়, getter — CSP) */
        get memberTier() {
            return this.pointsInfo && this.pointsInfo.tier ? this.pointsInfo.tier : '—';
        },

        /*
         * ⭐ বিক্রির ধরন — সাধারণ বিক্রি · বদল (পুরনো দিয়ে নতুন) · পুরনো কেনা (মালিক, ১৭ ডিসেম্বর ২০২৬; নমুনা s3/s4)।
         * ⓘ বদলে পুরনো ফোনের দাম বিলের একটা অংশ শোধ করে; পুরনো কেনায় বিল নেই, টাকা ড্রয়ার থেকে ক্রেতাকে।
         * ⛔ নিয়ম (NID, ঘোষণা, তথ্য মোছা, NEIR, গাইড, PIN) সার্ভারে — এখানে কেবল আগেভাগে দেখানো ([[TradeInService]])।
         */
        mode: ['swap', 'buy'].includes(startMode) && trade ? startMode : 'sale',

        /*
         * ⭐ পাইকারি বিক্রি (মালিক, MRG ২০ ডিসেম্বর ২০২৬) — "বিক্রির ধরন"-এর একটা বাছাই, সাধারণ বিক্রিরই আরেক রূপ (mode থাকে 'sale');
         *   সারির দর পণ্যের পাইকারি দরে, না থাকলে সাধারণ দামে আর সারিতে "পাইকারি দর নেই"। রাখা বিল পাইকারি থাকলে পাইকারিতেই খোলে।
         */
        wholesale: (resumed || []).some((l) => !! l.wholesale),
        tradeOpen: false,
        trade: { product_id: '', imei: '', imei2: '', grade_id: '', price: '', nid: '', declared: false, data_wiped: false, neir_checked: false, accessories: '', approver_id: '', approver_pin: '' },
        tradeModels: trade ? trade.models : [],
        tradeGrades: trade ? trade.grades : [],

        get tradeGuide() {
            const g = trade && trade.guides ? trade.guides[this.trade.product_id + ':' + this.trade.grade_id] : undefined;

            return g === undefined || g === null ? null : Number(g);
        },

        get tradeGuideText() {
            return this.tradeGuide === null ? (texts.tradeNoGuide || '—') : '৳' + taka(this.tradeGuide);
        },

        get tradeNeedsPin() {
            const price = Number(this.trade.price) || 0;
            if (price <= 0 || this.trade.product_id === '' || this.trade.grade_id === '') return false;
            if (this.tradeGuide === null || price > this.tradeGuide) return true;

            return this.mode === 'buy' && price > (Number(trade ? trade.limit : 0) || 0);
        },

        get tradeWalkin() {
            return this.custId === '' || this.custId === String(this.walkinId);
        },

        get tradeReady() {
            const t = this.trade;
            const base = t.product_id !== '' && String(t.imei).trim() !== '' && t.grade_id !== '' && (Number(t.price) || 0) > 0
                && (String(t.nid).trim() !== '' || this.buyNidKept) && t.declared && t.data_wiped && t.neir_checked;

            return base && !this.tradeWalkin && (!this.tradeNeedsPin || (t.approver_id !== '' && String(t.approver_pin).trim() !== ''));
        },

        get tradeCredit() {
            return this.mode === 'swap' && this.tradeReady ? Math.round((Number(this.trade.price) || 0) * 100) / 100 : 0;
        },

        get tradeOver() {
            return this.tradeCredit > 0 && this.tradeCredit > this.lineSum - this.pointsTaka + this.rounding;
        },

        get tradeModelName() {
            const m = this.tradeModels.find((x) => String(x.id) === String(this.trade.product_id));

            return m ? m.name : '';
        },

        get tradeGradeName() {
            const g = this.tradeGrades.find((x) => String(x.id) === String(this.trade.grade_id));

            return g ? (g.code || g.name) : '';
        },

        openTrade() {
            // ⓘ বদলে পপআপ নেই — বাঁয়ের ঘরই (নমুনা s3); IMEI-র ঘরে
            if (this.mode === 'swap') {
                this.$nextTick?.(() => this.$refs.tradeImei?.focus());
                return;
            }
            this.tradeOpen = true;
        },

        /*
         * ⭐ গিফট কার্ড / স্টোর ক্রেডিট — নম্বর দিয়ে ব্যালান্স দেখা, তারপর কতটা এই বিলে (১৮ ডিসেম্বর ২০২৬)।
         * ⓘ বদলের টাকার মতোই বিলের একটা অংশ; বাকিটা অন্য মাধ্যমে। ⛔ আসল যাচাই সার্ভারে ([[GiftCardService::redeem()]])।
         */
        giftOpen: false,
        giftCode: '',
        giftAmount: '',
        giftInfo: null,
        giftMsg: '',

        get giftBalance() {
            return this.giftInfo && this.giftInfo.ok ? Number(this.giftInfo.balance) || 0 : 0;
        },

        get giftCredit() {
            const want = Math.round((Number(this.giftAmount) || 0) * 100) / 100;

            return want > 0 && this.giftBalance > 0 ? Math.min(want, this.giftBalance) : 0;
        },

        async checkGift() {
            this.giftInfo = null;
            this.giftMsg = '';
            if (!urls.giftCard || String(this.giftCode).trim() === '') return;
            // ⓘ বিলের যা বাকি — বান্ডল আর খরচসহ; giftInfo এইমাত্র খালি, তাই total-এ পুরনো গিফট নেই
            const due = Math.max(0, this.total);
            try {
                // ⛔ PIN ঠিকানায় নয় — POST-এর দেহে, CSRF সহ; নইলে নম্বর+PIN সার্ভারের access log আর ইতিহাসে থাকত (লাইভ-পূর্ব রিভিউ)
                const r = await fetch(urls.giftCard, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': urls.csrf || '', 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ code: String(this.giftCode).trim(), pin: String(this.giftPin || '').trim() }),
                });
                const j = await r.json();
                this.giftInfo = j;
                this.giftMsg = j.message || '';
                if (j.ok) {
                    this.giftAmount = String(Math.min(Number(j.balance) || 0, due).toFixed(2));
                }
            } catch (e) {
                this.giftMsg = texts.giftFail || '';
            }
        },

        clearGift() {
            this.giftPin = '';
            this.giftCode = '';
            this.giftAmount = '';
            this.giftInfo = null;
            this.giftMsg = '';
            this.giftOpen = false;
        },

        clearTrade() {
            this.sellerWarn = '';
            this.trade = { product_id: '', imei: '', imei2: '', grade_id: '', price: '', nid: '', declared: false, data_wiped: false, neir_checked: false, accessories: '', approver_id: '', approver_pin: '' };
        },

        /*
         * ⭐ পুরনো কেনা — নমুনা s4-এর ঘর (১৮ ডিসেম্বর ২০২৬): বিক্রেতা কত চাইলেন, ১২টা যাচাই, ছবি, টাকার পথ।
         * ⛔ নিয়ম সার্ভারে ([[TradeInService::assertBuyBackEvidence()]]) — এখানে কেবল আগেভাগে বোতাম নেভানো।
         */
        buy: {
            // ⭐ PIN-এর বদলে ম্যানেজারের মোবাইলে (TradeInService::waitForThePhone)
            ask_phone: false,
            asked: '',
            checks: { power: '', screen: '', body: '', battery: '', camera: '', biometric: '', ports: '', network: '', water: '', opened: '', box: '', charger: '' },
            pay_by: 'cash',
            pay_method_id: '',
            pay_ref: '',
            photos: { nid: false, face: false, front: false, back: false, battery: false },
        },

        setCheck(key, answer) {
            this.buy.checks[key] = answer;
        },

        /** ⭐ বিক্রেতার মোবাইলের কোড ([[SellerOtp]]) — কেনার নিয়ম সার্ভারে; বিক্রেতা বদলালে আগের যাচাই খাটে না */
        buyOtp: { code: '', sent: false, for: '', busy: false, msg: '' },

        get buyOtpOk() {
            return this.buyOtp.for !== '' && this.buyOtp.for === String(this.custId || '');
        },

        async buyOtpAsk(url, body) {
            if (! url || this.buyOtp.busy) return null;
            const who = String(this.custId || '');
            this.buyOtp.busy = true;
            this.buyOtp.msg = '';
            let answer = null;
            try {
                answer = await this.ptsPost(url, Object.assign({ purpose: 'seller' }, body));
            } catch (e) {
                answer = { ok: false, message: texts.giftFail || '' };
            }
            this.buyOtp.busy = false;
            // ⓘ উত্তর আসার আগে বিক্রেতা বদলালে উত্তরটা নতুনজনের নয়
            if (who !== String(this.custId || '')) return null;
            this.buyOtp.msg = answer.message || '';

            return answer;
        },

        async buyOtpSend() {
            const answer = await this.buyOtpAsk(urls.pointsOtp, { phone: String(this.custPhone || '').trim() });
            if (answer && answer.ok) {
                this.buyOtp.sent = true;
                this.buyOtp.code = '';
            }
        },

        async buyOtpCheck() {
            const answer = await this.buyOtpAsk(urls.pointsVerify, { code: String(this.buyOtp.code || '').trim() });
            if (answer && answer.ok) this.buyOtp.for = String(this.custId || '');
        },

        pickPhoto(slot, event) {
            this.buy.photos[slot] = !!(event && event.target && event.target.files && event.target.files.length > 0);
        },

        get buyChecksDone() {
            return Object.entries(this.buy.checks).every(([k, v]) => k === 'battery'
                ? /^\d{1,3}$/.test(String(v).trim()) && Number(v) <= 100
                : String(v) !== '');
        },

        /** "ঠিক" উত্তর — প্রথম উত্তরটাই ঠিক ([[BuyBackChecks]]); ব্যাটারি ৮০% বা বেশি হলে ঠিক */
        get buyOkCount() {
            const good = { power: 'ok', screen: 'ok', body: 'ok', camera: 'ok', biometric: 'ok', ports: 'ok', network: 'ok', water: 'none', opened: 'no', box: 'yes', charger: 'full' };
            let n = Number(this.buy.checks.battery) >= 80 && String(this.buy.checks.battery).trim() !== '' ? 1 : 0;
            for (const [k, v] of Object.entries(good)) n += this.buy.checks[k] === v ? 1 : 0;

            return n;
        },

        get buyBatteryLow() {
            return String(this.buy.checks.battery).trim() !== '' && Number(this.buy.checks.battery) < 80;
        },

        chooseGrade(gradeId) {
            this.trade.grade_id = String(gradeId)
        },

        isGrade(gradeId) {
            return String(this.trade.grade_id) === String(gradeId) ? 'true' : 'false'
        },

        gradeGuideText(gradeId) {
            const g = trade && trade.guides ? trade.guides[this.trade.product_id + ':' + gradeId] : undefined;

            return g === undefined || g === null ? '—' : '৳' + taka(Number(g));
        },

        get buyMethods() {
            return ['mfs', 'bank'].includes(this.buy.pay_by) ? this.groupMethods(this.buy.pay_by) : [];
        },

        buyPayBy(way) {
            if ((way === 'mfs' || way === 'bank') && this.groupMethods(way).length === 0) return;
            this.buy.pay_by = way;
            const list = this.buyMethods;
            this.buy.pay_method_id = list.length > 0 ? String(list[0].id) : '';
        },

        get buyPayOk() {
            if (this.buy.pay_by === 'cash' || this.buy.pay_by === 'credit') return true;

            return this.buy.pay_method_id !== '' && String(this.buy.pay_ref).trim() !== '';
        },

        get buySplitText() {
            if (this.buy.pay_by === 'credit') return texts.buySplitCredit || '';
            if (this.buy.pay_by === 'cash') return texts.buySplitDrawer || '';
            const m = this.buyMethods.find((x) => String(x.id) === String(this.buy.pay_method_id));

            return (texts.buySplitTo || ':way').replace(':way', m ? m.label : '');
        },

        /** ⭐ এই বিক্রেতার আগের কেনায় রাখা NID (শেষ ৪ অঙ্ক) — না থাকলে খালি */
        get buyKeptNid() {
            const kept = this.tradeWalkin || !trade || !trade.kept_nid ? '' : trade.kept_nid[String(this.custId)];

            return kept || '';
        },

        /** রাখা পরিচয় চলছে — পুরনো কেনায়, NID-র ঘর খালি রাখলে; অন্য NID লিখলে নতুন ছবি লাগে */
        get buyNidKept() {
            return this.mode === 'buy' && this.buyKeptNid !== '' && String(this.trade.nid).trim() === '';
        },

        get buyIdOk() {
            return this.buyNidKept || (String(this.trade.nid).trim() !== '' && this.buy.photos.nid);
        },

        /** ধাপের চিপ — d = হয়ে গেছে, c = এখন এটা (নমুনা s4) */
        buyStep(step) {
            const done = {
                seller: !this.tradeWalkin && this.buyIdOk,
                imei: String(this.trade.imei).trim() !== '' && this.trade.product_id !== '' && this.trade.neir_checked,
                check: this.buyChecksDone,
                price: this.trade.grade_id !== '' && (Number(this.trade.price) || 0) > 0,
                pay: this.buyPayOk,
            };
            const order = ['seller', 'imei', 'check', 'price', 'pay'];
            const first = order.find((k) => !done[k]);

            return done[step] ? 'd' : (step === first ? 'c' : '');
        },

        /** নমুনা s4 "ঠিকানা" — বাছা বিক্রেতার খাতার ঠিকানা (কেবল দেখানো) */
        get buySellerAddress() {
            return this.tradeWalkin ? '—' : (custAddresses[String(this.custId)] || '—');
        },

        /** নমুনা s4 — এই বিক্রেতা আগে কতবার ফোন বেচেছেন (এই কোম্পানির পুরনো কেনার খাতা) */
        get buySellerNote() {
            const seen = this.tradeWalkin || !trade || !trade.sold_before ? null : trade.sold_before[String(this.custId)];
            if (!seen) return '';
            return (texts.buySoldBefore || '').replace(':n', String(seen.n)).replace(':date', seen.last || '—');
        },

        /** নমুনা s4 ওপরের বার — এবারেরটা এই বিক্রেতার কততম পুরনো বিক্রি (আগের পুরনো কেনা + ১); বিক্রেতা বাছা না হলে "—" */
        get buySoldNth() {
            if (this.tradeWalkin || !this.custId) return '—';
            const seen = trade && trade.sold_before ? trade.sold_before[String(this.custId)] : null;
            const n = (seen ? Number(seen.n) || 0 : 0) + 1;
            const list = Array.isArray(texts.soldNth) ? texts.soldNth : [];
            return list[n - 1] || (texts.soldNthMore || '').replace(':n', String(n));
        },

        /** নমুনা s4 r2 "সদস্য: যাচাই করা আইডি" — কেবল NID নম্বর আর NID-র ছবি পাওয়ার পরে (বিক্রেতার ধাপ হয়ে গেলে); তার আগে "—" */
        get buyIdShown() {
            return !this.tradeWalkin && this.buyIdOk ? (texts.idVerified || '') : '—';
        },

        /** Alt+P — পুরনো কেনায় গ্রেড/দামের ঘর (দামের তালিকার আলাদা পাতা নেই) */
        buyPriceKey() {
            document.querySelector('.pos-buy .pos-grade button')?.focus();
        },

        /** Alt+K — যে ছবির ঘর এখনও খালি, তার প্রথমটা খোলে (NID আগে) */
        buyPhotoKey() {
            const empty = ['nid', 'face', 'front', 'back', 'battery'].find((k) => !this.buy.photos[k]);
            document.querySelector('.pos-buy input[name="photos[' + (empty || 'nid') + ']"]')?.click();
        },

        get buyLedgerOpen() {
            return !!urls.sellerLedger && !this.tradeWalkin && String(this.custId || '') !== '';
        },

        /** Alt+L — বিক্রেতার খাতা নতুন ট্যাবে (অনুমতি থাকলে) */
        buyLedgerKey() {
            if (this.mode !== 'buy' || !this.buyLedgerOpen) return;
            window.open(urls.sellerLedger.replace('__ID__', encodeURIComponent(String(this.custId))), '_blank', 'noopener');
        },

        get buyReady() {
            return this.tradeReady && this.buyChecksDone && this.buyIdOk && this.buyPayOk;
        },

        /** ম্যানেজার লাগবে, কিন্তু PIN বাকি — বোতাম ধূসর "অনুমোদন চান" */
        get buyWaitsApproval() {
            return this.mode === 'buy' && this.tradeNeedsPin && (this.trade.approver_id === '' || String(this.trade.approver_pin).trim() === '');
        },

        /** ⭐ মোবাইলে পাঠানো যায় — PIN ছাড়া বাকি সব ঘর ঠিক (যাচাই, NID-র ছবি, টাকার পথ) */
        get buyPhoneReady() {
            return this.buyWaitsApproval && this.tradeReady && this.buyChecksDone && this.buyIdOk && this.buyPayOk;
        },

        /** ⭐ ম্যানেজারের মোবাইলে পাঠানো — কাগজ অপেক্ষায় বসে, কিছুই নড়ে না; সই এলে "টাকা দিন" */
        buyToPhone() {
            if (!this.buyPhoneReady) return;
            this.buy.ask_phone = true;
            this.$nextTick(() => document.getElementById('pos-buyform')?.requestSubmit());
        },

        bwState: 'waiting',
        bwText: '',

        /** ⭐ মোবাইলে পাঠানো পুরনো কেনার অবস্থা — ৩ সেকেন্ড পরপর, ৫ মিনিট; লেখা পাতার data-* থেকে */
        watchBuyApproval(el) {
            const url = el?.dataset?.url;
            if (!url) return;
            const t = el.dataset;
            const started = Date.now();
            this.bwText = t.waiting || '';
            const tick = async () => {
                let body = null;
                try {
                    const r = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    body = r.ok ? await r.json() : null;
                } catch {
                    body = null;
                }
                const secs = Math.floor((Date.now() - started) / 1000);
                const clock = Math.floor(secs / 60) + ':' + String(secs % 60).padStart(2, '0');
                this.bwState = body ? body.state : this.bwState;
                if (this.bwState === 'waiting') {
                    const who = body && body.signers && body.signers.length ? body.signers.join(', ') : '';
                    this.bwText = (t.waitingTo || '').replace(':who', who).replace(':t', clock);
                } else if (this.bwState === 'ready') {
                    this.bwText = t.ready || '';
                    return;
                } else if (this.bwState === 'rejected' || this.bwState === 'done') {
                    this.bwText = body && body.text ? body.text : '';
                    return;
                }
                if (secs < 300) {
                    setTimeout(tick, 3000);
                } else {
                    this.bwState = 'late';
                    this.bwText = t.late || '';
                }
            };
            tick();
        },

        /** ⓘ পুরনো কেনা — বিক্রেতাকে টাকা দিয়ে ফোন নেওয়া; জমা আলাদা ফর্মে (sales.pos.buy_back) */
        buyNow() {
            if (this.buyWaitsApproval) {
                this.$refs.buyApprover?.focus();

                return;
            }
            if (!this.buyReady) return;
            document.getElementById('pos-buyform')?.requestSubmit();
        },

        syncCustomer() {
            const select = document.querySelector('[name=customer_id]');
            const id = select ? String(select.value) : '';
            this.custName = this.customerLabel() || '';
            const pointRow = (id !== '' && id !== String(this.walkinId)) ? custList.find((c) => String(c.id) === id) : null;
            this.custPoint = pointRow && pointRow.point ? String(pointRow.point) : '';
            this.custPhone = (id !== '' && id !== String(this.walkinId)) ? (custPhones[id] || '') : '';
            // ⛔ গ্রাহক বদলালে আগের গ্রাহকের পয়েন্ট-সংখ্যা নতুনজনের খাতায় বসে না (বিলের বাক্স রিভিউ, ২০ ডিসেম্বর)
            // ⓘ প্রথম মেলানো (custId '') বাদ — ফেরত আসা বিলের (cart-back) পয়েন্ট থাকে
            if (this.custId !== '' && id !== this.custId) {
                this.pointsInput = '';
                this.ptsFor = '';
                this.ptsOtp = '';
                this.ptsSent = false;
                Object.assign(this.buyOtp, { code: '', sent: false, for: '', msg: '' });
            }
            this.custId = id;
            this.checkSeller();
            this.custLimit = Number(custLimits[id] || 0);
        },

        tick() {
            const now = new Date();
            const pad = (n) => String(n).padStart(2, '0');
            this.clock = pad(now.getDate()) + '/' + pad(now.getMonth() + 1) + '/' + now.getFullYear() + ', ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
            // ⓘ শিফট কতক্ষণ চলছে — নমুনার "10:00 থেকে · 4 ঘ 12 মি"
            const from = shiftFrom ? new Date(shiftFrom) : null;
            if (from && !isNaN(from.getTime())) {
                const mins = Math.max(0, Math.floor((now.getTime() - from.getTime()) / 60000));
                this.shiftFor = (texts.shiftFor || ':h ঘ :m মি').replace(':h', String(Math.floor(mins / 60))).replace(':m', String(mins % 60));
            }
        },

        focusCustomer() {
            this.custOpen = true;
            this.custSel = 0;
            this.$nextTick(() => {
                const target = this.$refs.custQ || document.querySelector('[data-pos-cust-search]');
                target?.focus?.();
            });
        },

        /*
         * ⭐ গ্রাহকের পপআপ, নমুনা v2 s1c হুবহু (মালিক, ১৮ ডিসেম্বর ২০২৬) — খোঁজা, ↑↓ বাছা, Enter বসানো, হাঁটা গ্রাহক, নতুন গ্রাহক।
         * ⓘ এই শাখার গ্রাহকই তালিকায় (কন্ট্রোলার inViewedBranch); প্রথম ৫০টা সারি।
         */
        custQ: '',
        custSel: 0,
        custNewPhone: '01',
        custNewCc: '+88',

        /** ⓘ বাংলাদেশ ছাড়া অন্য দেশে পতাকার জায়গায় দেশের দুই অক্ষর */
        get custCcFlag() {
            return { '+91': 'IN', '+966': 'SA', '+971': 'AE', '+974': 'QA', '+965': 'KW', '+968': 'OM', '+60': 'MY', '+65': 'SG', '+44': 'GB', '+1': 'US' }[this.custNewCc] || '';
        },

        /** ⓘ বাংলাদেশে ফিরলে ঘরে "01"; অন্য দেশে "01" থাকলে সরে যায় */
        custCcChanged() {
            const v = String(this.custNewPhone || '').trim();
            if (this.custNewCc === '+88' && v === '') this.custNewPhone = '01';
            if (this.custNewCc !== '+88' && v === '01') this.custNewPhone = '';
        },

        /** ⓘ সার্ভারে যা যায় — বাংলাদেশে আগের মতো "01…" (পুরনো গ্রাহকদের সাথে মেলে), অন্য দেশে "+কোড নম্বর" */
        get custNewPhoneFull() {
            const v = String(this.custNewPhone || '').trim();
            if (this.custNewCc === '+88') return v.replace(/^\+?88/, '');

            return this.custNewCc + v.replace(/^0+/, '');
        },
        custNewName: '',
        custNewType: Number(custNew.type) || 0,
        // ⭐ নতুন গ্রাহকের ঘর — বোতামে খোলে, সেভে বন্ধ; নতুন নাম তালিকায় বাছা থাকে, বিলে বসে বাছলে তবেই (মালিক, ১৮ ডিসেম্বর ২০২৬)
        custNewOpen: false,
        custNewBirth: '',
        custNewEmail: '',
        custNewAddress: '',
        custNewError: '',
        custNewBusy: false,

        get custRows() {
            const q = String(this.custQ || '').trim().toLowerCase();
            const digits = q.replace(/\D/g, '');
            const rows = q === '' ? custList : custList.filter((c) => (c.find || '').includes(q) || (digits.length >= 3 && (c.find || '').includes(digits)));
            return rows.slice(0, 50);
        },

        get custFoundText() {
            return (texts.custFound || ':n').replace(':n', String(this.custRows.length));
        },

        custRowClass(k) {
            return k === this.custSel ? 'is-sel' : '';
        },

        custDueClass(c) {
            return Number(c.due || 0) > 0 ? 'is-low' : '';
        },

        toggleCustNew() {
            this.custNewOpen = !this.custNewOpen;
            this.custNewError = '';
            if (this.custNewOpen) {
                // ⓘ খোঁজায় লেখা নম্বরটাই ফোনের ঘরে — আবার লিখতে হয় না
                const q = String(this.custQ || '').trim();
                if (['', '01'].includes(String(this.custNewPhone)) && /^\+?[0-9][0-9\-\s]{5,}$/.test(q)) this.custNewPhone = q.replace(/^\+?88(?=01)/, '');
                if (this.custNewCc === '+88' && String(this.custNewPhone) === '') this.custNewPhone = '01';
                this.$nextTick?.(() => this.$refs.custNewPhone?.focus());
            } else {
                this.$nextTick?.(() => this.$refs.custQ?.focus());
            }
        },

        /** Esc — নতুন গ্রাহকের ঘর খোলা থাকলে আগে সেটা বন্ধ, পর্দা থাকে; আবার Esc-এ পপআপ বন্ধ */
        custEscape() {
            if (this.custNewOpen) {
                this.toggleCustNew();
                return;
            }
            this.custOpen = false;
        },

        custNewTypeIs(id) {
            return this.custNewType === id ? 'true' : 'false';
        },

        custLast(c) {
            if (!c.last) return '—';
            const days = Math.floor((Date.now() - new Date(c.last + 'T00:00:00').getTime()) / 86400000);
            if (days <= 0) return texts.custToday || '—';
            return (texts.custDaysAgo || ':n').replace(':n', String(days));
        },

        custKey(event) {
            const n = this.custRows.length;
            if (event.key === 'ArrowDown') { event.preventDefault(); this.custSel = n ? (this.custSel + 1) % n : 0; }
            else if (event.key === 'ArrowUp') { event.preventDefault(); this.custSel = n ? (this.custSel - 1 + n) % n : 0; }
            else if (event.key === 'Enter') { event.preventDefault(); if (this.custRows[this.custSel]) this.pickCustomer(this.custRows[this.custSel]); }
        },

        setCustomer(id, label) {
            this.custDue = 0;
            const input = document.querySelector('[data-pos-customer-input]');
            if (!input) return;
            input.value = String(id || '');
            input.dataset.label = label || '';
            input.dispatchEvent(new Event('change', { bubbles: true }));
        },

        pickCustomer(c) {
            this.setCustomer(c.id, c.name);
            this.custDue = Number(c.due || 0) || 0;
            this.custQ = '';
        },

        pickWalkin() {
            this.setCustomer(this.walkinId || '', '');
            this.custQ = '';
        },

        /*
         * ⭐ নতুন গ্রাহকের ফোনের পাশে সবুজ লেখা — "১১ অঙ্ক ✓ · এই শাখায় নতুন" (নমুনা v2 s1c)।
         * ⓘ এই শাখার তালিকায় একই নম্বর থাকলে বলে দেয় (শাখা ধরে আলাদা গ্রাহক — মালিক, ১২ ডিসেম্বর); সার্ভার আবারও দেখে।
         */
        get custPhoneNote() {
            let d = String(this.custNewPhoneFull || '').replace(/\D/g, '');
            if (d.length <= 2) return { text: '', bad: false };
            if (this.custNewCc !== '+88') return { text: '', bad: d.length < 8 };
            if (d.startsWith('880')) d = d.slice(2);
            if (d.length !== 11 || ! d.startsWith('01')) return { text: texts.custPhoneBad || '', bad: true };
            const taken = custList.some((c) => String(c.phone || '').replace(/\D/g, '').endsWith(d));

            return taken ? { text: texts.custPhoneTaken || '', bad: true } : { text: texts.custPhoneOk || '', bad: false };
        },

        async saveNewCustomer() {
            if (this.custNewBusy) return;
            if (['', '01'].includes(String(this.custNewPhone).trim()) || String(this.custNewName).trim() === '') {
                this.custNewError = texts.custNewRequired || '';
                return;
            }
            // ⭐ নাম আর ফোন উল্টো ঘরে লেখা হলে (ফোনের ঘরে অক্ষর, নামের ঘরে নম্বর) — নিজেই অদলবদল করে নেয় (মালিকের ছবি, ১৭ ডিসেম্বর ২০২৬)
            const looksPhone = (v) => /^\+?[0-9][0-9\-\s]{5,30}$/.test(String(v || '').trim());
            if (! looksPhone(this.custNewPhone) && looksPhone(this.custNewName)) {
                const p = this.custNewName;
                this.custNewName = String(this.custNewPhone).replace(/^01(?=\D)/, '');
                this.custNewPhone = p.replace(/^\+?88(?=01)/, '');
            }
            if (this.custPhoneNote.bad && ! looksPhone(this.custNewPhone)) {
                this.custNewError = texts.custPhoneBad || '';
                return;
            }
            this.custNewBusy = true;
            this.custNewError = '';
            try {
                const response = await fetch(custNew.url, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': urls.csrf || '' },
                    credentials: 'same-origin',
                    // ⛔ শাখার ছাপ (`_branch`) — নইলে "এই ফর্মটা পুরনো পাতার" বলে থামে ([[KeepsAFormInItsOwnBranch]]; মালিক, ১৭ ডিসেম্বর)
                    body: JSON.stringify({ _branch: branchStamp(), phone: this.custNewPhoneFull, name: this.custNewName, address: this.custNewAddress || null,
                        party_type_id: this.custNewType || null, birth_date: this.custNewBirth || null, email: this.custNewEmail || null }),
                });
                const body = await response.json().catch(() => ({}));
                if (!response.ok) {
                    const errors = body.errors ? Object.values(body.errors).flat() : [];
                    // ⓘ কেন হলো না তা বলা — পাতা পুরনো (419), অনুমতি নেই (403), বেশি চেষ্টা (429), নয়তো সার্ভারের কথা
                    const why = response.status === 419 ? texts.custNewExpired : (response.status === 403 ? texts.custNewDenied : (response.status === 429 ? texts.custNewTooMany : ''));
                    this.custNewError = errors[0] || why || body.message || texts.custNewFailed || '';
                    return;
                }
                if (!custList.some((c) => String(c.id) === String(body.id))) {
                    custList.unshift({ id: body.id, name: body.name, phone: this.custNewPhoneFull, find: String(body.name + ' ' + this.custNewPhoneFull).toLowerCase(), points: '0', due: '0', last: null, code: '', type: '' });
                }
                custPhones[String(body.id)] = this.custNewPhoneFull;
                // ⓘ বিলে নিজে বসে না — তালিকায় নতুন নামটা বাছা থাকে, Enter বা চাপে বিলে (মালিক: "ওইখান থেকে সিলেক্ট করলে তখনই হবে")
                this.custQ = this.custNewPhoneFull;
                this.custSel = 0;
                this.custNewPhone = '01'; this.custNewCc = '+88'; this.custNewName = ''; this.custNewType = Number(custNew.type) || 0; this.custNewBirth = ''; this.custNewEmail = ''; this.custNewAddress = '';
                this.custNewOpen = false;
                this.$nextTick?.(() => this.$refs.custQ?.focus());
            } catch {
                this.custNewError = texts.custNewFailed || '';
            } finally {
                this.custNewBusy = false;
            }
        },

        customerChanged(event) {
            if (event?.target?.name === 'customer_id') {
                this.syncCustomer();
                this.custOpen = false;
                this.queueOffers();
                this.pushDisplay();
            }
        },

        async refreshOffers() {
            const asked = this.lines.filter((l) => Number(l.qty) > 0 && Number(l.rate) > 0);

            if (!urls.offers || asked.length === 0 || this.lines.some((l) => l.locked)) {
                this.offerChoices = {};
                this.bundleChoices = [];
                this.bundlesChosen = [];

                return;
            }

            try {
                const response = await fetch(cartUrl(urls.offers, {}, asked), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    return;
                }

                const body = await response.json();
                const found = body.lines || [];
                const choices = {};

                asked.forEach((l, k) => { choices[l.id] = found[k] || []; });
                this.offerChoices = choices;
                this.pointsInfo = body.points || null;
                // ⭐ বান্ডল/কম্বো — কার্ট বদলালে যে বান্ডল আর খাটে না, সেটা বাছাই থেকেও যায়
                // ⓘ "ফোনে লাগিয়ে দেওয়া" জোড়া — সার্ভারের সারির ক্রম (asked) থেকে কার্টের সারির id-তে (নমুনা v2 অমিল ২৯)
                this.bundleChoices = (body.bundles || []).map((b) => ({
                    ...b,
                    fit: (b.fitted || []).map(([a, h]) => [asked[a] ? asked[a].id : null, asked[h] ? asked[h].id : null]),
                }));
                this.bundlesChosen = this.bundlesChosen.filter((id) => this.bundleChoices.some((b) => b.id === id));
            } catch {
                // ⓘ জাল না পেলে চিপ আসে না — বিক্রি চলে, অফার ছাড়া
            }

            // ⓘ পরিমাণ বদলালে শতাংশের কুপনের অঙ্কও বদলায় — আবার জিজ্ঞেস, চুপচাপ
            if (this.coupon) {
                await this.checkCoupon(this.coupon.code, true);
            }
        },

        /*
         * ⭐ F7 কুপন — কোড লিখলে সার্ভার বলে কোন সারিতে কত ([[CounterOffers::couponForScreen()]]); বেশি ছাড়ের সারিটা নেওয়া।
         * ⛔ অঙ্কটা কেবল চোখের — বিল পাকা হওয়ার সময় কুপনের ডেস্ক সব পাহারা দিয়ে খাটায়, না মিললে বিল থামে।
         */
        couponOpen: false,
        couponInput: '',
        couponMsg: '',
        coupon: null,

        openCoupon() {
            this.closePanels();
            this.couponOpen = true;
            this.couponInput = this.coupon ? this.coupon.code : '';
            this.couponMsg = '';
            this.$nextTick?.(() => this.$refs.couponInput?.focus());
        },

        async checkCoupon(code, quiet = false) {
            const asked = this.lines.filter((l) => Number(l.qty) > 0 && Number(l.rate) > 0);
            const typed = String(code || '').trim();

            if (!urls.coupon || typed === '' || asked.length === 0) {
                return;
            }

            try {
                const response = await fetch(cartUrl(urls.coupon, { code: typed }, asked), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const body = await response.json().catch(() => ({}));

                if (!response.ok) {
                    this.coupon = null;
                    this.couponMsg = body.message || texts.couponFailed || '';

                    return;
                }

                this.takeCoupon(typed, body, asked);
            } catch {
                if (!quiet) {
                    this.couponMsg = texts.couponFailed || '';
                }
            }
        },

        /** সারির ক্রমে ছাড় থেকে সবচেয়ে বড়টা — কোনো সারিতে না খাটলে কুপন নেই */
        takeCoupon(code, found, asked) {
            let best = -1;

            (found.lines || []).forEach((worth, k) => {
                if (Number(worth) > 0 && (best < 0 || Number(worth) > Number(found.lines[best]))) {
                    best = k;
                }
            });

            if (best < 0) {
                this.coupon = null;
                this.couponMsg = texts.couponNone || '';

                return;
            }

            this.coupon = { code, name: found.name || '', productId: asked[best].id, worth: String(found.lines[best]) };
            this.couponMsg = '';
            this.couponOpen = false;
        },

        couponWorth(line) {
            return this.coupon && this.coupon.productId === line.id ? Number(this.coupon.worth) || 0 : 0;
        },

        removeCoupon() {
            this.coupon = null;
        },

        offersOf(line) {
            return this.offerChoices[line.id] || [];
        },

        chosenOffer(line) {
            const id = this.chosen[line.id];

            return id ? this.offersOf(line).find((o) => o.id === id) || null : null;
        },

        offerWorth(line) {
            const offer = this.chosenOffer(line);

            return offer ? Number(offer.worth) || 0 : 0;
        },

        isChosen(line, offer) {
            return this.chosen[line.id] === offer.id;
        },

        toggleOffer(line, offer) {
            this.chosen = { ...this.chosen, [line.id]: this.chosen[line.id] === offer.id ? null : offer.id };
        },

        /** Alt+T — টাকা তোলার প্যানেল, অঙ্কের ঘরে */
        openPickup() {
            this.picking = true;
            this.$nextTick(() => this.$refs.pickAmount?.focus());
        },

        /** Alt+B — ব্যাংকে জমার প্যানেল, অঙ্কের ঘরে ([[ShiftMovements::bankDeposit()]]) */
        openDeposit() {
            this.depositing = true;
            this.$nextTick(() => this.$refs.depAmount?.focus());
        },

        /** লেখা খোঁজার সাথে মেলে কি — নাম, কোড, বারকোড (আর ওষুধের জেনেরিক) */
        termHit(p, t) {
            return t === '' || p.name.toLowerCase().includes(t)
                || p.code.toLowerCase().includes(t)
                || (p.barcode || '').toLowerCase().includes(t)
                || (this.features.generic && (p.generic || '').toLowerCase().includes(t));
        },

        /** ভাগগুলো, প্রতিটায় কয়টা পণ্য — নমুনার "মুদি 136"; ⭐ লেখা থাকলে সেই খোঁজায় কয়টা (গভীর অডিট ২১ ডিসেম্বর ২০২৬: "সব ৪" খোঁজার সাথে বদলাত না) */
        get cats() {
            const counts = new Map();
            const t = this.term.trim().toLowerCase();

            for (const p of this.catalogue) {
                if (p.category && this.termHit(p, t)) counts.set(p.category, (counts.get(p.category) || 0) + 1);
            }

            return [...counts].map(([name, count]) => ({ name, count }));
        },

        /** "সব" বোতামের সংখ্যা — খোঁজার সাথে মেলা পণ্য */
        get allCount() {
            const t = this.term.trim().toLowerCase();

            return t === '' ? this.catalogue.length : this.catalogue.filter((p) => this.termHit(p, t)).length;
        },

        chooseCat(name) {
            this.cat = this.cat === name ? '' : name;
            this.cursor = 0;
        },

        /*
         * ⭐ নমুনার "প্রিয়" — এই কাউন্টারগুলোয় গত ৩০ দিনে সবচেয়ে বেশি বিক্রি হওয়া পণ্য (সার্ভার `fav` দেয়,
         * [[PosController::favourites()]])। ⓘ আলাদা চিহ্ন, যাতে "প্রিয়" নামের কোনো আসল ভাগের সাথে না মেশে।
         */
        get favCount() {
            return this.catalogue.filter(p => p.fav).length;
        },

        get isFav() {
            return this.cat === FAV;
        },

        chooseFav() {
            this.chooseCat(FAV);
        },

        get usedCount() {
            return this.catalogue.filter(p => p.used).length;
        },

        get isUsedCat() {
            return this.cat === USED;
        },

        chooseUsed() {
            this.chooseCat(USED);
        },

        /** নতুন/বদলানো/নতুন-মজুদের পণ্য এনে তালিকায় — একই id হলে বদলায়, নইলে যোগ */
        async freshen() {
            if (! urls.fresh || this.freshening || typeof fetch !== 'function') return 0;
            this.freshening = true;
            try {
                const r = await fetch(urls.fresh + (urls.fresh.includes('?') ? '&' : '?') + 'since=' + encodeURIComponent(String(this.freshAt || 0)), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (! r.ok) return 0;
                const data = await r.json();
                for (const p of data.catalogue || []) {
                    const at = this.catalogue.findIndex((x) => String(x.id) === String(p.id));
                    if (at >= 0) this.catalogue.splice(at, 1, p);
                    else this.catalogue.push(p);
                }
                if (data.now) this.freshAt = Number(data.now);
                return (data.catalogue || []).length;
            } catch (e) {
                return 0;
            } finally {
                this.freshening = false;
            }
        },

        get matching() {
            // ⭐ জেনেরিক বোতাম (অ্যাপোলো, ১৮ ডিসেম্বর ২০২৬) — একই জেনেরিক ও শক্তির সব ব্র্যান্ড, কম দাম আগে
            if (this.genericOf !== '') {
                return this.catalogue.filter((p) => p.generic === this.genericOf).sort((a, b) => Number(a.rate) - Number(b.rate));
            }

            const t = this.term.trim().toLowerCase();
            const inCat = this.cat === '' ? this.catalogue
                : this.cat === FAV ? this.catalogue.filter(p => p.fav)
                : this.cat === USED ? this.catalogue.filter(p => p.used)
                : this.catalogue.filter(p => p.category === this.cat);

            // খালি ঘরে সব পণ্য — কাউন্টারে বেশিরভাগ সময় লোকে
            // খোঁজে না, চোখে দেখে বেছে নেয়
            const typed = t === '' ? inCat : inCat.filter(p => this.termHit(p, t));

            return this.sorted(this.filtered(typed));
        },

        /*
         * ⭐ ছাঁকনি ও সাজানো — পণ্যের পপআপের ভেতরে (মালিকের ok করা নমুনা s7, ১১ ডিসেম্বর ২০২৬; ৬ ডিসেম্বরের নিয়ম: আলাদা চিপের সারি নয়,
         *   ছাঁকনি একটা বোতামে, পাশে কয়টা বাছা)। ⓘ কেবল তালিকায় সত্যিই যা আছে: ব্র্যান্ড, দাম, ধরন (নম্বর লাগে / সাধারণ), মজুদ।
         */
        popOpen: false,
        filterOpen: false,

        // ⭐ কাউন্টারের সুবিধার সুইচ (সার্ভার থেকে; ওষুধেরগুলো কেবল ফার্মেসি-ধরনে) — [[CounterFeatures]]
        features: features || {},

        // ⭐ স্টকে নেই (অ্যাপোলোর OOS, ১৮ ডিসেম্বর ২০২৬): খোঁজায় কিছু না মিললে সার্ভারে মজুদ-শূন্য মিল + অন্য শাখা
        oos: [],
        oosFor: '',
        oosTimer: null,
        f: { brands: [], min: '', max: '', cond: '', colours: [], kind: '', sort: 'best' },

        get brands() {
            const counts = new Map();

            for (const p of this.catalogue) {
                if (p.brand) counts.set(p.brand, (counts.get(p.brand) || 0) + 1);
            }

            return [...counts].map(([name, count]) => ({ name, count })).sort((a, b) => b.count - a.count);
        },

        /** ⭐ ছাঁকনির "অবস্থা"-য় গ্রেডের বোতাম — তালিকার পুরনো মালের মজুদে যে গ্রেডগুলো আছে (নমুনা v2 s7: গ্রেড A · B · C) */
        get usedGradeCodes() {
            const all = new Set();
            this.catalogue.forEach((p) => { if (p.used && p.grade) String(p.grade).split('/').forEach((g) => all.add(g)); });

            return [...all].sort();
        },

        condIs(key) {
            return this.f.cond === key ? 'true' : 'false';
        },

        pickCond(key) {
            this.f.cond = this.f.cond === key ? '' : key;
        },

        gradeKey(code) {
            return 'g:' + code;
        },

        gradeLabel(code) {
            return (texts.kindGrade || '') + ' ' + code;
        },

        get filterCount() {
            return this.f.brands.length + (this.f.min !== '' || this.f.max !== '' ? 1 : 0) + (this.f.cond !== '' ? 1 : 0)
                + this.f.colours.length + (this.f.kind !== '' ? 1 : 0) + (this.f.sort !== 'best' ? 1 : 0);
        },

        /** নমুনা s7 "রং" — তালিকার রং-পণ্যের রঙের নাম, বেশি থেকে কম */
        get colours() {
            const counts = new Map();
            for (const p of this.catalogue) {
                const name = p.colour && p.colour.name;
                if (name) counts.set(name, (counts.get(name) || 0) + 1);
            }

            return [...counts].map(([name, count]) => ({ name, count })).sort((a, b) => b.count - a.count);
        },

        isColour(name) {
            return this.f.colours.includes(name);
        },

        toggleColour(name) {
            this.f.colours = this.isColour(name) ? this.f.colours.filter((c) => c !== name) : [...this.f.colours, name];
            this.cursor = 0;
        },

        /** নমুনা s7-এর মাথা "ছাঁকনি — মোবাইল" — বাছা ভাগের নাম, নইলে কেবল "ছাঁকনি" */
        get filterTitle() {
            const cat = this.cat === '' || this.cat === FAV ? '' : (this.cat === USED ? (texts.kindUsed || '') : this.cat);

            return (texts.filterTitle || '') + (cat ? ' — ' + cat : '');
        },

        /** নমুনা s7 "বাছা 4টা: Samsung, ৳20,000–50,000, নতুন" — কিছু না বাছলে সাধারণ ইঙ্গিত */
        get filterPicked() {
            const parts = [...this.f.brands];
            if (this.f.min !== '' || this.f.max !== '') parts.push('৳' + (this.f.min || '0') + '–' + (this.f.max || '…'));
            if (this.f.cond !== '') parts.push(this.f.cond.startsWith('g:') ? (texts.kindGrade || '') + ' ' + this.f.cond.slice(2) : ((texts.filterCond || {})[this.f.cond] || this.f.cond));
            parts.push(...this.f.colours);
            if (this.f.kind !== '') parts.push((texts.filterKind || {})[this.f.kind] || this.f.kind);
            if (parts.length === 0) return texts.filterHint || '';

            return (texts.filterPicked || '').replace(':n', String(parts.length)).replace(':list', parts.join(', '));
        },

        filtered(rows) {
            const min = this.f.min === '' ? null : Number(this.f.min);
            const max = this.f.max === '' ? null : Number(this.f.max);

            return rows.filter((p) => (this.f.brands.length === 0 || this.f.brands.includes(p.brand))
                && (min === null || Number(p.rate) >= min)
                && (max === null || Number(p.rate) <= max)
                && (this.f.cond === '' || (this.f.cond.startsWith('g:') ? !! p.used && String(p.grade || '').split('/').includes(this.f.cond.slice(2)) : (this.f.cond === 'used') === !! p.used))
                && (this.f.colours.length === 0 || (p.colour && this.f.colours.includes(p.colour.name)))
                && (this.f.kind === '' || (this.f.kind === 'serial') === !! p.serial));
        },

        sorted(rows) {
            const by = {
                low: (a, b) => Number(a.rate) - Number(b.rate),
                high: (a, b) => Number(b.rate) - Number(a.rate),
                stock: (a, b) => Number(b.available) - Number(a.available),
                // ⓘ নমুনা s7 "নতুন এসেছে" — পরে খোলা পণ্য আগে (id বড় = নতুন)
                new: (a, b) => Number(b.id) - Number(a.id),
            }[this.f.sort];

            // ⓘ "বেশি বিক্রি" — প্রিয় (গত ৩০ দিনে বেশি বিক্রি) আগে, তারপর আগের ক্রম
            return by ? [...rows].sort(by) : [...rows].sort((a, b) => (b.fav ? 1 : 0) - (a.fav ? 1 : 0));
        },

        isBrand(name) {
            return this.f.brands.includes(name);
        },

        toggleBrand(name) {
            this.f.brands = this.isBrand(name) ? this.f.brands.filter((b) => b !== name) : [...this.f.brands, name];
            this.cursor = 0;
        },

        clearFilters() {
            this.f = { brands: [], min: '', max: '', cond: '', colours: [], kind: '', sort: 'best' };
            this.cursor = 0;
        },

        /** নমুনা-v2 s3: বদলে খোঁজার সারি কেবল পপআপ খোলা থাকলে (F2) */
        get scanRowShown() {
            return this.mode !== 'swap' || this.popOpen;
        },

        /** F2 / বারকোডের ঘরে চাপ — পণ্যের পপআপ খোলা, লেখার ঘরে */
        openPop() {
            this.popOpen = true;
            this.$nextTick?.(() => this.$refs.search?.focus());
        },

        closePop() {
            this.popOpen = false;
            this.filterOpen = false;
        },

        /* ⭐ পপআপ থেকে পণ্যে চাপ — বিলে যোগ, পপআপ বন্ধ, লেখা মুছে স্ক্যানের ঘরে ফেরা (মালিক, ১৯ ডিসেম্বর ২০২৬: "সিলেক্টের পরে চলে যাবে") */
        pickFromPop(p) {
            this.add(p);
            this.closePop();
            this.term = '';
            this.$nextTick?.(() => this.focusSearch());
        },

        /*
         * ⓘ খোঁজার ঘরে ফেরা। পপআপের সারি (x-for) থেকে বাছলে সেই বোতাম ততক্ষণে DOM-ছাড়া — Alpine তখন $refs-এ search
         *   পায় না (২২ ডিসেম্বর ২০২৬, rig-এ "reading 'focus'"), ফোকাস চুপচাপ হারাত আর পরের স্ক্যান ঘরে পড়ত না; তাই নিজে খুঁজে নিই।
         */
        focusSearch() {
            (this.$refs?.search || document.querySelector('input[x-ref="search"]'))?.focus();
        },

        get visible() {
            return this.matching.slice(0, 60);
        },

        /** ⭐ কিছু না মিললে বানান-ভুলের কাছাকাছি পণ্য — "আপনি কি এটা খুঁজছিলেন?" (মালিক, ২১ ডিসেম্বর ২০২৬; [[fuzzy.js]]) */
        get nearMiss() {
            const t = this.term.trim();
            if (t.length < 3 || this.matching.length > 0) return [];
            return nearest(this.catalogue, t, (p) => `${p.name} ${p.code}`);
        },

        /** খোঁজা মিলল না → শূন্য-মজুদ মিল আনো (একটু থেমে, একই কথা দুবার নয়); ⛔ বিলে যায় না */
        lookOos() {
            const term = this.term.trim();

            if (! this.features.oos || ! urls.oos || this.visible.length > 0 || term.length < 2) {
                if (this.oos.length > 0) this.oos = [];
                this.oosFor = '';

                return;
            }

            if (term === this.oosFor) return;

            clearTimeout(this.oosTimer);
            this.oosTimer = setTimeout(async () => {
                this.oosFor = term;

                try {
                    const response = await fetch(urls.oos + '?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } });
                    const rows = response.ok ? await response.json() : [];

                    if (this.term.trim() === term) this.oos = Array.isArray(rows) ? rows : [];
                } catch (e) {
                    this.oos = [];
                }
            }, 350);
        },

        /*
         * ⭐ কোম্পানির বিল (অ্যাপোলোর Corporate Billing, মালিক ১৮ ডিসেম্বর ২০২৬; [[InvoiceBilledFor]]) — বিলের গ্রাহক কোম্পানি,
         *   যিনি নিলেন তাঁর নাম/ফোন/রেফ বিলে; কোম্পানি পুরোটা দিলে বাকি, অংশ দিলে ক্রেতা বাকিটা নগদে দেন।
         * ⛔ গ্রাহক কোম্পানি না হলে সার্ভার ফেরায় ([[PosController::guardCompanyBill()]]); ক্রেডিট-সীমা বিলেই পাহারা দেয়।
         */
        cb: { open: false, on: false, id: '', name: '', phone: '', ref: '', mode: 'full', share: '', error: '' },

        get corpList() {
            return custList.filter((c) => c.corp);
        },

        /** ⓘ "আরও ⋯" মেনু থেকে কোম্পানির বিল — মেনুর একই ক্লিক যেন জানালার "বাইরে চাপ" হয়ে তখনই বন্ধ না করে, তাই পরের ধাপে খোলা */
        openCompanyBill() {
            this.moreOpen = false;
            setTimeout(() => {
                this.cb.open = true;
            }, 0);
        },

        toggleCompanyBill() {
            this.cb.open = ! this.cb.open;
        },

        cbFull() {
            this.cb.mode = 'full';
        },

        cbPart() {
            this.cb.mode = 'part';
        },

        get cbIsFull() {
            return this.cb.mode === 'full';
        },

        get cbIsPart() {
            return this.cb.mode === 'part';
        },

        applyCompanyBill() {
            const company = custList.find((c) => String(c.id) === String(this.cb.id));

            if (! company) {
                this.cb.error = texts.cbPick || '';

                return;
            }

            if (String(this.cb.name).trim() === '') {
                this.cb.error = texts.cbName || '';

                return;
            }

            const total = this.total;
            const share = this.cb.mode === 'full' ? total : Math.min(total, Math.max(0, Number(this.cb.share) || 0));

            if (share <= 0) {
                this.cb.error = texts.cbShare || '';

                return;
            }

            this.setCustomer(company.id, company.name);
            this.cb.on = true;
            this.cb.open = false;
            this.cb.error = '';

            if (share >= total) {
                this.useTender('credit');
            } else {
                this.useTender('cash');
                this.paid = (total - share).toFixed(2);
            }
        },

        cbReset() {
            this.cb = { open: false, on: false, id: '', name: '', phone: '', ref: '', mode: 'full', share: '', error: '' };
        },

        clearCompanyBill() {
            this.cbReset();
            this.setCustomer(this.walkinId || '', '');
            this.useTender('cash');
        },

        get cbSummary() {
            return this.cb.on ? String(this.cb.name) + (this.cb.ref ? ' · ' + this.cb.ref : '') : '';
        },

        /** ⭐ Alt+Q — কাউন্টারে পাঠান (রাখা বিল + কে পাঠালেন); সুইচ বন্ধ বা বিল খালি হলে কিছু না */
        toCounterKey() {
            if (! this.features.to_counter || this.lines.length === 0 || ! this.$refs.toCounter) return;

            this.$press(this.$refs.toCounter);
        },

        /*
         * ⭐ হাতের বিল পরে তোলা (১০) — নম্বর আর আসল তারিখ; ⓘ সার্ভার একই নম্বর দুবার নেয় না, ৭ দিনের বেশি পেছায় না।
         */
        manualOn: false,
        manualNo: '',
        manualDate: '',

        dayText(offset) {
            const d = new Date();
            d.setDate(d.getDate() + offset);

            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        },

        get manualMin() {
            return this.dayText(-7);
        },

        get manualMax() {
            return this.dayText(0);
        },

        toggleManual() {
            if (! this.features.manual_bill) return;

            this.manualOn = ! this.manualOn;
            this.manualNo = '';
            this.manualDate = this.manualOn ? this.dayText(0) : '';

            if (this.manualOn) this.$nextTick(() => this.$refs.manualNo?.focus());
        },

        /*
         * ⭐ ওষুধের বিল — ডাক্তার আর প্রেসক্রিপশনের ছবি (১২)। ⓘ `rxNeeded` = বিলে নিয়ন্ত্রিত ওষুধ আছে অথচ ডাক্তার/ছবি নেই —
         *   পাহারা ব্যাচ-পাহারার (১৪, `batch_guard`, [[rxNeeded]])।
         */
        /** ⭐ নেট আছে কি না — নেই হলে পরিশোধের উপরে সতর্কবার্তা ([[init()]]-এর showNet বসায়) */
        netOn: true,

        rxDoctor: '',
        rxDoctorId: '',
        rxPhoto: false,
        rxPatient: '',

        /*
         * ⭐ ডাক্তারের পপআপ — গ্রাহকের পপআপের মতো: খোঁজা (নাম/BMDC/ফোন/বিশেষজ্ঞতা), বাছা, নতুন যোগ (মালিক, ১৮ ডিসেম্বর ২০২৬)।
         * ⓘ বিলে "নাম, পদবি" যায় (`rx[doctor]`), সাথে তালিকার id (`rx[doctor_id]`)। তালিকায় না থাকলে খোঁজার লেখাই নাম।
         */
        docOpen: false,
        docTerm: '',
        docList: doctors.slice(),
        docNew: { open: false, name: '', designation: '', specialty: '', bmdc: '', chamber: '', phone: '', error: '', busy: false },

        get doctorShown() {
            return this.rxDoctor !== '' ? this.rxDoctor : (texts.docPick || '—');
        },

        get docFound() {
            const t = String(this.docTerm).trim().toLowerCase();
            const list = t === '' ? this.docList : this.docList.filter((d) => String(d.find || '').includes(t));

            return list.slice(0, 30);
        },

        get docNoneFound() {
            return this.docFound.length === 0;
        },

        docLabel(d) {
            return d.designation ? d.name + ', ' + d.designation : d.name;
        },

        docSub(d) {
            return [d.specialty, d.bmdc ? 'BMDC ' + d.bmdc : '', d.phone].filter(Boolean).join(' · ');
        },

        openDoctor() {
            this.docTerm = '';
            this.docNew.open = false;
            this.docNew.error = '';
            this.docOpen = true;
        },

        pickDoctor(d) {
            this.rxDoctor = this.docLabel(d);
            this.rxDoctorId = String(d.id);
            this.docOpen = false;
        },

        /** ⓘ তালিকায় নেই, তবু লেখা নামেই বিল — পরে তালিকায় তোলা যায় */
        useDoctorTyped() {
            const t = String(this.docTerm).trim();
            if (t === '') return;
            this.rxDoctor = t.slice(0, 120);
            this.rxDoctorId = '';
            this.docOpen = false;
        },

        clearDoctor() {
            this.rxDoctor = '';
            this.rxDoctorId = '';
        },

        clearDoctorClose() {
            this.clearDoctor();
            this.docOpen = false;
        },

        get docTyped() {
            return String(this.docTerm).trim() !== '';
        },

        /** ⓘ Enter — তালিকার প্রথম ডাক্তার; কেউ না মিললে লেখা নামটাই */
        docEnter() {
            if (this.docNoneFound) {
                this.useDoctorTyped();
            } else {
                this.pickDoctor(this.docFound[0]);
            }
        },

        startDoctorNew() {
            this.docNew = { open: true, name: String(this.docTerm).trim(), designation: '', specialty: '', bmdc: '', chamber: '', phone: '', error: '', busy: false };
        },

        async saveDoctor() {
            const n = this.docNew;
            if (String(n.name).trim() === '') {
                n.error = texts.docNeedName || '';

                return;
            }
            if (! urls.doctorQuick) {
                n.error = texts.docSaveFail || '';

                return;
            }
            n.busy = true;
            n.error = '';
            try {
                const body = new FormData();
                ['name', 'designation', 'specialty', 'chamber', 'phone'].forEach((k) => body.append(k, String(n[k] || '').trim()));
                body.append('bmdc_no', String(n.bmdc || '').trim());
                const r = await fetch(urls.doctorQuick, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': urls.csrf || '' }, body });
                const j = await r.json().catch(() => ({}));
                if (! r.ok || ! j.id) {
                    n.error = (j && j.message) || texts.docSaveFail || '';

                    return;
                }
                const d = { id: j.id, name: j.name, designation: j.designation || '', specialty: j.specialty || '', phone: j.phone || '', bmdc: j.bmdc_no || n.bmdc || '',
                    find: [j.name, j.designation, j.specialty, j.phone, j.bmdc_no].filter(Boolean).join(' ').toLowerCase() };
                if (! this.docList.some((x) => String(x.id) === String(d.id))) this.docList.unshift(d);
                this.pickDoctor(d);
            } catch (e) {
                n.error = texts.docSaveFail || '';
            } finally {
                n.busy = false;
            }
        },

        /*
         * ⭐ বিল কোথা থেকে (অ্যাপোলোর Tracking Ref) আর হোম ডেলিভারির ঠিকানা (নিচের ঠিকানার পট্টি) — ১৮ ডিসেম্বর ২০২৬।
         */
        billSource: 'walkin',
        deliverTo: oldDelivery.address || '',
        deliverPhone: oldDelivery.phone || '',

        /** ⓘ ডেলিভারি বাছলে গ্রাহকের জানা ঠিকানা আর ফোন আগে থেকে বসে — বদলানো যায় */
        chooseDelivery() {
            this.fulfil = 'delivery';
            if (this.deliverTo === '') this.deliverTo = custAddresses[String(this.custId)] || '';
            if (this.deliverPhone === '') this.deliverPhone = this.custPhone || '';
        },

        /** ⓘ সদস্যপদ কত দিন বাকি — পয়েন্টের তথ্যে `tier_days` থাকলে */
        get tierDaysText() {
            const d = this.pointsInfo && this.pointsInfo.tier_days !== undefined && this.pointsInfo.tier_days !== null ? Number(this.pointsInfo.tier_days) : null;
            if (d === null || Number.isNaN(d)) return '';

            return ' · ' + String(texts.tierDays || ':d').replace(':d', String(d));
        },

        /*
         * ⭐ টাকার উপায়ের পপআপ — প্রতিটা বোতামে নিজের ঘর (মালিকের ok করা পরিকল্পনা, ১৮ ডিসেম্বর ২০২৬):
         *   নগদ: কত দিলেন + ৫০০/১০০০/ঠিক + ফেরত · কার্ড: মেশিন/ব্যাংক, অঙ্ক, শেষ ৪ সংখ্যা, অনুমোদন কোড ·
         *   MFS: বিকাশ/নগদ/রকেট, অঙ্ক, পাঠানো নম্বর, লেনদেন নং · ব্যাংক: ব্যাংক, অঙ্ক, রেফারেন্স ·
         *   বাকি: সীমা, কত বাকি থাকবে, শোধের তারিখ · EMI: ব্যাংক × মেয়াদ · গিফট কার্ড: কোড, ব্যালান্স, কত।
         * ⓘ কার্ড/MFS/ব্যাংকে অঙ্ক মোটের কম দিলে বাকিটা নগদে (ভাগে পরিশোধ) — সার্ভার ভাগের যোগ = যা দিলেন ধরে ([[PosService::split()]])।
         */
        tp: { open: false, group: '', amount: '', last4: '', code: '', sender: '', txn: '', ref: '', cash: '' },
        creditDue: '',

        /** ⛔ খালি বিলে ("মোট বাকি ৳০") গিফট কার্ডের পপআপ খোলে না — কাটার কিছু নেই (গভীর অডিট, ২১ ডিসেম্বর ২০২৬) */
        get giftUsable() {
            return this.lines.length > 0 && this.total > 0;
        },

        openTender(group) {
            if (group === 'gift') {
                if (!this.giftUsable) return;
                this.tp = { open: true, group: 'gift', amount: '', last4: '', code: '', sender: '', txn: '', ref: '', cash: '' };

                return;
            }
            if (['card', 'mfs', 'bank'].includes(group) && this.groupMethods(group).length === 0) return;
            // ⓘ EMI প্ল্যান না থাকলেও পপআপ খোলে — কোথায় যোগ করতে হয় বলে (মালিক, ১৯ ডিসেম্বর ২০২৬)
            this.chooseGroup(group);
            const amt = group === 'cash' ? (String(this.paid).trim() !== '' && Number(this.paid) > 0 ? String(this.paid) : '') : (group === 'credit' ? '0' : this.total.toFixed(2));
            this.tp = { open: true, group, amount: amt, last4: '', code: '', sender: '', txn: '', ref: '', cash: '' };
        },

        tpIs(group) {
            return this.tp.group === group;
        },

        get tpTitle() {
            return (texts.tpTitles || {})[this.tp.group] || '';
        },

        get tpChange() {
            return Math.max(0, (Number(this.tp.amount) || 0) - this.total);
        },

        get tpRest() {
            return Math.max(0, this.total - (Number(this.tp.amount) || 0));
        },

        /** ⭐ ভাগে পরিশোধ — বাকিটা নগদে, ক্রেতা নগদে বেশি দিলে ফেরত (সার্ভার নগদের ভাগ থেকে কাটে) */
        get tpCashChange() {
            return Math.max(0, Math.round((cashPartFor(this.tpRest, this.tp.cash) - this.tpRest) * 100) / 100);
        },

        get tpCreditRoom() {
            return Math.max(0, (Number(this.custLimit) || 0));
        },

        get tpCreditOver() {
            return this.tp.group === 'credit' && this.tpRest > this.tpCreditRoom && this.tpCreditRoom > 0;
        },

        get tpCreditWalkin() {
            return this.tp.group === 'credit' && String(this.custId) === String(walkinId);
        },

        tpQuick(n) {
            this.tp.amount = n === 0 ? this.total.toFixed(2) : String((Number(this.tp.amount) || 0) + n);
        },

        get tpQuickNotes() {
            return [500, 1000];
        },

        tpApply() {
            const g = this.tp.group;
            const amount = Math.max(0, Number(this.tp.amount) || 0);

            if (g === 'cash') {
                this.paid = (amount > 0 ? amount : this.total).toFixed(2);
            } else if (g === 'credit') {
                this.paid = Math.min(amount, this.total).toFixed(2);
            } else if (g === 'gift') {
                if (this.giftCredit <= 0) {
                    this.giftMsg = this.giftMsg || texts.giftFail || '';

                    return;
                }
            } else if (g === 'emi') {
                // ⛔ প্ল্যান ছাড়া OK নয় — পপআপ খোলা থাকে, কারণসহ
                if (this.emiChosen === null || this.payments.length === 0) return;
                const ref = [this.tp.last4 ? '****' + this.tp.last4 : '', this.tp.code].map((b) => String(b || '').trim()).filter(Boolean).join(' · ');
                if (ref !== '') this.payments[0].reference = ref.slice(0, 100);
            } else if (['card', 'mfs', 'bank'].includes(g) && this.payments.length > 0) {
                const part = this.payments[0];
                // ⛔ পয়সায় গোনা — আধা পয়সার মোটে দুই ভাগের যোগ "যা দিলেন" থেকে ০.০১ সরে ৪২২ দিত (abos-64 রিভিউ)
                const total100 = Math.round(this.total * 100);
                const take100 = Math.min(Math.round((amount > 0 ? amount : this.total) * 100), total100);
                // ⛔ অঙ্ক বদলালে মেশিনের পুরনো অনুমোদন খাটে না — নতুন অনুমোদন চাইবে (s10)
                if (part.amount !== (take100 / 100).toFixed(2)) part.card_charge_id = '';
                const bits = g === 'card' ? [this.tp.last4 ? '****' + this.tp.last4 : '', this.tp.code]
                    : (g === 'mfs' ? [this.tp.txn, this.tp.sender] : [this.tp.ref]);
                const ref = bits.map((b) => String(b || '').trim()).filter(Boolean).join(' · ');
                if (ref !== '') part.reference = ref.slice(0, 100);
                part.amount = (take100 / 100).toFixed(2);
                this.payments = [part];
                let cash100 = 0;
                if (total100 - take100 > 0) {
                    // ⓘ বাকিটা নগদের ভাগে — পদ্ধতি ফাঁকা = নগদ ([[PosService::paymentMethod()]]); ক্রেতা বেশি দিলে যা দিলেন সেটাই,
                    //   ফেরতটা সার্ভার নগদের ভাগ থেকে কাটে ([[PosService::takeChangeFromCash()]]) — "নগদ জমা" আর "ফেরত দিন" বাক্সে
                    cash100 = Math.round(cashPartFor((total100 - take100) / 100, this.tp.cash) * 100);
                    this.payments.push({ method_id: '', amount: (cash100 / 100).toFixed(2), reference: '' });
                }
                // ⛔ "যা দিলেন" = ভাগের যোগ — সার্ভার দুটো মেলায় ([[PosService]] split_does_not_add_up)
                this.paid = ((take100 + cash100) / 100).toFixed(2);
            }
            this.tp.open = false;
            this.$nextTick(() => this.$refs.checkout && this.$refs.checkout.focus());
        },

        tpClose() {
            this.tp.open = false;
        },

        /** ⓘ ভাগের পট্টির নাম — পদ্ধতি ফাঁকা = নগদ */
        partLabel(part) {
            const m = this.methods.find((x) => String(x.id) === String(part.method_id));

            return m ? m.label : ((texts.tpTitles || {}).cash || '');
        },

        async stayAlive() {
            if (! urls.alive || navigator.onLine === false) return;
            try {
                const r = await fetch(urls.alive, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (! r.ok) return;
                const j = await r.json();
                if (j && j.csrf) {
                    urls.csrf = j.csrf;
                    document.querySelectorAll('input[name="_token"]').forEach((el) => { el.value = j.csrf; });
                    document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', j.csrf);
                }
            } catch (e) {
                // ⓘ নেট নেই — পরের বার আবার
            }
        },

        giftRemove() {
            this.clearGift();
            this.tp.open = false;
        },
        rxPhotoName: '',

        rxPicked(event) {
            const file = event.target.files && event.target.files[0];
            this.rxPhoto = !! file;
            this.rxPhotoName = file ? file.name : '';
        },

        get rxPhotoLabel() {
            return this.rxPhoto ? this.rxPhotoName : (texts.rxPhoto || '');
        },

        /** ⓘ ব্যাচ-পাহারা (১৪, [[rxGiven]]) এই নামেই পড়ে — ডাক্তারের ঘর আর ছবির ঘর এখানে */
        get rx() {
            return { doctor: this.rxDoctor, photo: this.rxPhoto };
        },

        set rx(value) {
            this.rxDoctor = String((value && value.doctor) || '');
            this.rxPhoto = !! (value && value.photo);
        },

        /*
         * ⭐ জেনেরিক (Alt+G) — বাছা সারির জেনেরিক ধরে তালিকা; আবার চাপলে আগের তালিকা। ⓘ জেনেরিক না থাকলে কিছু না।
         */
        genericOf: '',

        toggleGeneric() {
            if (! this.features.generic) return;

            if (this.genericOf !== '') {
                this.genericOf = '';
                this.restartCursor();

                return;
            }

            const row = this.visible[this.cursor];
            if (row && row.generic) {
                this.genericOf = row.generic;
                this.restartCursor();
            }
        },

        get genericOn() {
            return this.genericOf !== '';
        },

        /** ⭐ MRP লাইন — "MRP ৳১২০" আর ৯০ দিনের মধ্যে বদলালে পুরনোটা কাটা দাগে (১৫) */
        mrpText(p) {
            return p.mrp ? (texts.mrp || 'MRP') + ' ৳' + this.money(p.mrp) : '';
        },

        oldMrpText(p) {
            return p.old_mrp ? '৳' + this.money(p.old_mrp) : '';
        },

        oosWhere(o) {
            const list = (o.elsewhere || []).map((r) => r.branch + ' ' + r.qty);

            return list.length > 0 ? (texts.oosElsewhere || '') + ' ' + list.join(' · ') : (texts.oosNowhere || '');
        },

        /** ↑↓ দিয়ে সারি বাছা — বাছা সারি Enter-এ বিলে যায় */
        move(step) {
            const last = this.visible.length - 1;

            this.cursor = Math.min(Math.max(0, this.cursor + step), Math.max(0, last));
        },

        isCursor(i) {
            return i === this.cursor;
        },

        restartCursor() {
            this.cursor = 0;
        },

        /*
         * Enter চাপলে প্রথমটা ঝুড়িতে।
         *
         * বারকোড স্ক্যানার শেষে Enter পাঠায়, আর বারকোডে
         * সাধারণত একটাই পণ্য মেলে — তাই স্ক্যান করলেই সরাসরি
         * ঝুড়িতে চলে যায়, কোনো ক্লিক ছাড়াই।
         */
        takeFirst() {
            const scanned = this.term.trim();

            /*
             * ⭐ স্ক্যান আগে হুবহু মেলে — বারকোড বা কোড পুরোটাই এক হলে সেই পণ্য। ⛔ ৯ ডিসেম্বর ২০২৬: আগে আংশিক মিল
             * নিত, আর ওজনের মেশিনের বারকোড "2 30005 01250 5"-এর ভেতরে পণ্যের কোড 30005 থাকায় চিনি ১ কেজি ধরা পড়ত,
             * ১.২৫০ নয়। ১৩ অঙ্কের স্ক্যান কারও সাথে হুবহু না মিললে সার্ভার পড়ে ([[ScaleBarcode]], যাচাই অঙ্কসহ)।
             */
            const exact = scanned === '' ? null
                : this.catalogue.find(p => (p.barcode && p.barcode === scanned) || p.code === scanned);

            if (exact) {
                this.add(exact);
                return;
            }

            // ⭐ ১৩ অঙ্ক = ওজনের লেবেল, ১৫ অঙ্ক = ফোনের IMEI (গ্যাজেট কাউন্টার) — দুটোই সার্ভার পড়ে, আংশিক মিলে কোনো পণ্য নয়
            if (/^\d{13}$/.test(scanned) || /^\d{15}$/.test(scanned)) {
                this.askServer(scanned);
                return;
            }

            /*
             * ⭐ স্ক্যান পপআপ ছাড়াই সোজা কার্টে; লেখা নাম/কোড একটায় মিললে সেটাও। ⓘ পপআপ খোলা থাকলে ↑↓-এ বাছা সারি,
             *   বন্ধ থাকলে আর একাধিক মিললে পপআপ খোলে, ক্যাশিয়ার চোখে দেখে বাছেন (নমুনা s1b)।
             */
            if (! this.popOpen && scanned !== '' && this.matching.length > 1) {
                this.openPop();
                return;
            }

            if (! this.popOpen && scanned === '') {
                this.openPop();
                return;
            }

            const first = this.visible[this.cursor] ?? this.visible[0];

            if (first) {
                this.add(first);
                return;
            }

            /*
             * পাতার তালিকায় নেই — সার্ভারকে জিজ্ঞেস করা হয়।
             *
             * ── ওষুধের কার্টনে এটাই একমাত্র পথ ─────────────
             * GS1 DataMatrix স্ক্যান করলে স্ক্যানার পাঠায় গোটা
             * element string (পণ্য + লট + মেয়াদ একসাথে)। ওই
             * লেখাটা পাতার তালিকার নাম/কোড/বারকোডের কোনোটার
             * সাথেই মেলে না, তাই স্থানীয় খোঁজা সবসময় খালি
             * ফেরে — আর ক্যাশিয়ার দেখেন "পণ্য নেই", অথচ
             * প্যাকেটটা তাঁর হাতেই।
             *
             * সার্ভারের lookup বারকোডটা ভেঙে GTIN বের করে,
             * আর সাথে লট ও মেয়াদও ফেরত দেয়।
             */
            if (scanned === '') return;

            this.askServer(scanned);
        },

        pickColour(colour) {
            this.colourAsk = null;
            this.askServer(colour.code);
        },

        closeColourAsk() {
            this.colourAsk = null;
        },

        // ⓘ CSP-সংস্করণের Alpine-এ বাঁধনে লেখা জোড়া চলে না — তাই method
        colourSwatch(colour) {
            return colour.swatch ? 'background:' + colour.swatch : 'background:var(--color-surface-muted)';
        },

        colourEmpty(colour) {
            return Number(colour.available) <= 0;
        },

        async askServer(code) {
            try {
                const response = await fetch(
                    urls.lookup + '?code=' + encodeURIComponent(code),
                    { headers: { 'Accept': 'application/json' } },
                );

                if (response.status === 409) {
                    this.notFound = '';
                    this.colourAsk = await response.json();
                    return;
                }

                if (!response.ok) {
                    this.notFound = code;
                    return;
                }

                const product = await response.json();

                this.add({
                    id: product.id,
                    name: product.name,
                    rate: product.rate,
                    batch: product.scanned_batch,
                    expiry: product.scanned_expiry,
                    // ⓘ ওজনের বারকোডে মেশিনের ওজন; সাধারণ স্ক্যানে null = এক পিস
                    qty: product.qty,
                    serial: product.serial,
                    // ⭐ IMEI/সিরিয়াল স্ক্যান হলে সেই পিস — সারিতে বসে ([[PosController::lookup()]])
                    piece: product.piece,
                    // ⭐ পাইকারি দর (null = নেই)
                    wsale: product.wsale ?? null,
                    // ⭐ কাউন্টার-গুদামের মজুদ আর সেবা কি না — মজুদের বেশি বিলে ওঠে না (MRG ২০ ডিসেম্বর ২০২৬)
                    available: product.available,
                    service: product.service,
                });
            } catch {
                /*
                 * নেট গেলে কাউন্টার থামে না।
                 *
                 * খোঁজাটা ব্যর্থ হলে কেবল "পাওয়া গেল না"
                 * দেখায়; ঝুড়ি, মোট আর ছাপা সবই আগের মতো
                 * চলে। ব্যতিক্রম ছড়াতে দিলে Alpine-এর পুরো
                 * অংশটা থেমে যেত।
                 */
                this.notFound = code;
            }
        },

        add(product) {
            this.notFound = '';
            this.pieceMsg = '';

            const piece = product.piece ?? null;
            // ⭐ পুরনো যন্ত্র নিজের দামে নিজের সারিতে — একই দামের পুরনো পিস একই সারিতে, নতুন পিস নতুনের সারিতে (POS তালিকার ৬)
            const existing = this.lines.find(l => l.id === product.id && (l.usedPrice ?? null) === (piece?.price ?? null));

            /*
             * ⛔ পিস স্ক্যান — বিক্রিযোগ্য না হলে (QC বাকি, মেরামতে) বিলে ওঠে না, আর একই পিস দ্বিতীয়বার নয়
             *   (মালিকের ok করা নমুনা, ১১ ডিসেম্বর ২০২৬: "ভুল IMEI স্ক্যান হলে লাল দেখায় আর বিলে ওঠে না")।
             */
            if (piece && ! piece.sellable) {
                this.pieceMsg = (texts.pieceNotSellable || '').replace(':no', piece.imei1 || piece.number).replace(':state', piece.label || '');
                this.term = '';

                return;
            }

            if (piece && existing && (existing.serials || []).some(s => s.number === piece.number)) {
                this.pieceMsg = (texts.pieceTwice || '').replace(':no', piece.imei1 || piece.number);
                this.term = '';

                return;
            }

            // একই পণ্য দ্বিতীয়বার স্ক্যান করলে নতুন সারি নয়,
            // পরিমাণ এক বাড়ে — রসিদে একই জিনিস দুই সারিতে
            // দেখলে গ্রাহক ভাবেন দুইবার ধরা হয়েছে
            // ⓘ ওজনের বারকোড পরিমাণ সাথে আনে (1.250); নাহলে এক পিস। দশমিক যোগে ভাসমান-বিন্দুর লেজ কাটা হয় (3 ঘর)
            let step = product.qty != null && Number(product.qty) > 0 ? Number(product.qty) : 1;

            /*
             * ⛔ মজুদের বেশি বিলে নয় (মালিক, MRG ২০ ডিসেম্বর ২০২৬) — একই পণ্যের সব সারি মিলিয়ে; বেশি হলে মজুদেই থামে,
             *   বিপ আর "স্টকে আছে মাত্র N টা"; মজুদ শূন্য হলে সারিই ওঠে না। সেবা পণ্যে সীমা নেই। "মজুদের বেশি বেচতে দাও"
             *   চালু থাকলে শুধু বিপ আর নোটিশ। সার্ভারও বিল জমার সময় একই সীমা মানে ([[SalesInvoiceService::assertEnoughToSell()]])।
             */
            const fillsGap = piece && existing && existing.serial && this.pieceGap(existing) > 0;
            const stock = this.stockFor(product);
            const room = stock === null || fillsGap ? null : stock - this.inBill(product.id);

            if (room !== null && step > room + 0.0005) {
                this.stockWarn(stock);

                if (! this.features.allow_negative) {
                    if (room <= 0.0005 || piece) {
                        this.term = '';

                        return;
                    }

                    step = Math.round(room * 1000) / 1000;
                }
            }

            if (existing) {
                // ⓘ নম্বর-রাখা পণ্যে আগের সারির পিসের ঘর ভরা না থাকলে পিস সেখানেই বসে, পরিমাণ বাড়ে না
                if (! (piece && existing.serial && this.pieceGap(existing) > 0)) {
                    existing.qty = Math.round((Number(existing.qty) + step) * 1000) / 1000;
                }

                if (piece) (existing.serials ||= []).push(piece);
            } else {
                this.lines.push({
                    id: product.id,
                    name: product.name,
                    // ⓘ ক্রেতার ডিসপ্লের জন্য — কোড আর রং ([[pos-display.js]])
                    code: product.code || '',
                    colour: product.colour || null,
                    // ⓘ নম্বরের ধরন (মালিক, ১৭ ডিসেম্বর): 'serial' হলে শুধু সিরিয়াল — IMEI-2/লুন নেই
                    snkind: product.snkind || null,
                    // ⓘ খাতা দাম পাঠায় ৪ ঘরে ("110.0000") — ২ ঘরের পরের শূন্যগুলো ছাঁটা, মান একই থাকে;
                    //   সত্যিকারের ৪ ঘরের দাম (12.3456) যেমন আছে তেমন (POS gate, ১০ ডিসেম্বর ২০২৬: ঘরে "250.000" কাটা পড়ছিল)
                    // ⭐ পাইকারি বিক্রিতে পণ্যের পাইকারি দর, না থাকলে সাধারণ দাম (MRG ২০ ডিসেম্বর ২০২৬); পুরনো পিস নিজের দামেই
                    rate: this.plainRate(piece?.price ?? this.autoRate(product, this.wholesale)),
                    // ⓘ পুরনো যন্ত্রের দাম আর গ্রেড — সার্ভারও এই দামই চায় ([[PosService::assertUsedPiecePrice()]])
                    usedPrice: piece?.price ?? null,
                    grade: piece?.grade ?? null,
                    qty: step,
                    weighed: product.qty != null && Number(product.qty) > 0,
                    // ⓘ মজুদ (null = সীমা নেই: সেবা বা অজানা) — "মজুদ N · বিলে M" আর সীমার পাহারা
                    stock,
                    // ⓘ সাধারণ দাম আর পাইকারি দর — ধরন বদলালে দর নতুন করে বসাতে ([[reprice()]])
                    retail: product.rate ?? null,
                    wsale: this.wsaleOf(product),

                    // ছাড় শুরুতে খালি — শূন্য লিখলে ঘরটায়
                    // "0" বসে থাকত আর টাইপ করতে আগে মুছতে হত
                    discount: '',

                    /*
                     * স্ক্যানে পাওয়া লট ও মেয়াদ — কেবল
                     * দেখানোর জন্য, কার্টে পাঠানোর জন্য নয়।
                     *
                     * কোন লট বেরোবে সেটা FEFO ঠিক করে মাল
                     * বেরোনোর মুহূর্তে। এখানে সংখ্যাগুলো
                     * থাকে যাতে ক্যাশিয়ার হাতের প্যাকেটের
                     * সাথে মিলিয়ে নিতে পারেন — বিশেষত
                     * মেয়াদটা, যেটা ছোট ছাপায় পড়া কঠিন।
                     */
                    batch: product.batch ?? null,
                    expiry: product.expiry ?? null,

                    // ⭐ ওষুধ (ফার্মেসি-ধরন): নিয়ন্ত্রিত ওষুধ আর এক পাতায় কয়টা — স্ক্যানের উত্তরে না থাকলে তালিকার পণ্য থেকে
                    rx: !! (product.rx ?? this.catalogueItem(product.id).rx),
                    pack: Math.max(0, Math.floor(Number(product.pack ?? this.catalogueItem(product.id).pack) || 0)),
                    byPack: false,

                    // ⭐ নম্বর-রাখা পণ্য: পিসগুলো (Alt+I বা স্ক্যানে) আর ওয়ারেন্টির মাস — নম্বর বাকি থাকলে পরিশোধ বন্ধ
                    serial: !! product.serial,
                    serials: piece ? [piece] : [],
                    warranty: '',
                    // ⭐ দামের বাইরের ভ্যাট % — মোটে যোগ, যাতে পর্দা আর চালান এক ([[vatTaka]]); ভিতরের ভ্যাট = 0
                    vat: Number(product.vat ?? this.catalogueItem(product.id).vat) || 0,
                });
            }

            if (this.features.batch_guard) this.loadBatches(product.id);

            this.term = '';
            this.cursor = 0;
            this.$nextTick(() => this.focusSearch());
        },

        /*
         * ⭐ সারি মোছা = বাতিল, কারণসহ (নমুনার "বাতিল 11:39 · কারণ")। মোছা সারি বিলের সাথে যায় আর বিলের অডিটে বসে
         * ([[PosController::logVoided()]])। ⓘ Del — লেখার ঘরের বাইরে থাকলে শেষ সারি।
         */
        voided: [],
        voiding: null,

        // ⭐ দোকানে নেবেন / বাসায় পৌঁছানো (নমুনা) — ঠিকানার ঘর কেবল পৌঁছাতে হলে
        fulfil: 'pickup',

        /** ⋮ মেনুর "বাতিল" — মেনু বন্ধ করে কারণ চায় (CSP বাঁধনে ; দিয়ে দুই কাজ চলে না, তাই এক method) */
        voidFromMenu(index) {
            this.menuAt = null;
            this.remove(index);
        },

        remove(index) {
            if (index >= 0 && index < this.lines.length) {
                this.voiding = index;
                this.$nextTick?.(() => document.querySelector('.pos-void-reasons button')?.focus());
            }
        },

        /** কারণের জানালায় 1–4 চাপলে সেই কারণ */
        voidDigit(event, reasons) {
            if (this.voiding === null) {
                return;
            }

            const n = Number(event.key);

            if (Number.isInteger(n) && n >= 1 && n <= reasons.length) {
                event.preventDefault();
                this.voidWith(reasons[n - 1]);
            }
        },

        voidWith(reason) {
            const line = this.lines[this.voiding];

            if (line) {
                const now = new Date();
                const pad = (n) => String(n).padStart(2, '0');

                this.voided.push({
                    product_id: line.id,
                    name: line.name,
                    qty: String(line.qty),
                    rate: String(line.rate),
                    reason,
                    at: pad(now.getHours()) + ':' + pad(now.getMinutes()),
                    by: texts.me || '',
                    total: this.lineTotal(line),
                    // ⓘ ↶ চাপলে সারিটা যেমন ছিল তেমন ফেরে — পিস, ওয়ারেন্টি, ছাড় সহ
                    line,
                });
                this.lines.splice(this.voiding, 1);
            }

            this.voiding = null;
        },

        delKey(event) {
            const el = event.target;

            if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.tagName === 'SELECT')) {
                return;
            }

            event.preventDefault();
            // ⓘ সম্পাদনার পপআপ খোলা থাকলে সেই সারি
            if (this.editAt !== null) {
                this.voidFromEdit();

                return;
            }

            // ⓘ ⋮ মেনু খোলা থাকলে সেই সারি, নাহলে শেষ সারি
            const at = this.menuAt ?? this.lines.length - 1;
            this.menuAt = null;
            this.remove(at);
        },

        /*
         * ⭐ বাতিল সারি ফেরানো (↶) — মালিকের ok করা নমুনা, ১১ ডিসেম্বর ২০২৬: "মুছুন" মানে বাতিল চিহ্ন, পরে ফেরানো যায়।
         * ⓘ ফেরালে বাতিলের খাতা থেকেও ওঠে — বিল পাকা হলে কেবল যা বাতিল রইল তা-ই অডিটে যায় ([[PosController::logVoided()]])।
         */
        restore(k) {
            const v = this.voided[k];

            if (! v) return;

            this.voided.splice(k, 1);
            this.lines.push(v.line ?? { id: v.product_id, name: v.name, rate: v.rate, qty: Number(v.qty), discount: '', serial: false, serials: [], warranty: '', vat: Number(this.catalogueItem(v.product_id).vat) || 0 });
        },

        voidRibbon(v) {
            return (texts.voidRibbon || '').replace(':by', v.by || '—').replace(':at', v.at).replace(':reason', (texts.voidTexts || {})['void_' + v.reason] || v.reason);
        },

        // ── ⋮ সারির কাজ: সম্পাদনা (Enter) · অন্য শাখার মজুদ (Alt+S) · মুছুন (Del) ──
        menuAt: null,

        toggleMenu(i) {
            this.menuAt = this.menuAt === i ? null : i;
            this.$nextTick?.(() => document.querySelector('.pos-rmenu [role=menuitem]')?.focus());
        },

        /** − : এক কম; নম্বর-রাখা সারিতে শেষ বাছা পিসও ছাড়ে, যাতে পিস আর পরিমাণ সমান থাকে */
        less(line) {
            const step = this.qtyStep(line);
            line.qty = Math.max(step, (Number(line.qty) || step) - step);

            if (line.serial && (line.serials || []).length > line.qty) line.serials.splice(line.qty);
        },

        /** + : এক বেশি; নম্বর-রাখা সারিতে পিস বাছার পর্দা খোলে (বাছলে পরিমাণ নিজে বাড়ে) */
        more(line, i) {
            if (line.serial) {
                this.openPieces(i);

                return;
            }

            const step = this.qtyStep(line);
            const room = this.roomFor(line.id);

            // ⛔ মজুদের বেশি নয় — বাকি যতটুকু আছে ততটুকুই ওঠে, বিপ আর নোটিশ (MRG ২০ ডিসেম্বর ২০২৬)
            if (room !== null && step > room + 0.0005) {
                this.stockWarn(this.stockOf(line.id));

                if (! this.features.allow_negative) {
                    if (room > 0.0005) line.qty = Math.round(((Number(line.qty) || 0) + room) * 1000) / 1000;

                    return;
                }
            }

            line.qty = Math.round(((Number(line.qty) || 0) + step) * 1000) / 1000;
        },

        /** লিখে বসানো পরিমাণ — একই পণ্যের সব সারি মিলিয়ে মজুদের বেশি হলে মজুদে নামে; কিছুই না থাকলে সারিটা যায় */
        capQty(line) {
            const stock = this.stockOf(line.id);
            if (stock === null) return;

            const over = this.inBill(line.id) - stock;
            if (over <= 0.0005) return;

            this.stockWarn(stock);
            if (this.features.allow_negative) return;

            const left = Math.round(((Number(line.qty) || 0) - over) * 1000) / 1000;

            if (left > 0.0005) {
                line.qty = left;
            } else {
                this.lines.splice(this.lines.indexOf(line), 1);
            }
        },

        /** পণ্যের মজুদ — স্ক্যান/তালিকা যা পাঠায়, নাহলে তালিকার পণ্য থেকে; সেবা বা অজানা হলে null (সীমা নেই) */
        stockFor(product) {
            const item = this.catalogueItem(product.id);
            if (product.service || item.service) return null;

            const n = product.available ?? item.available ?? null;

            return n === null || n === '' || ! Number.isFinite(Number(n)) ? null : Number(n);
        },

        /** বিলের সারির মজুদ — সারিতে রাখা, নাহলে তালিকা থেকে (রাখা/ফেরানো বিল) */
        stockOf(id) {
            const line = this.lines.find((l) => l.id === id && l.stock != null);

            return line ? Number(line.stock) : this.stockFor({ id });
        },

        /** এই পণ্য বিলে কতটা — সব সারি মিলিয়ে */
        inBill(id) {
            return this.lines.filter((l) => l.id === id).reduce((sum, l) => sum + (Number(l.qty) || 0), 0);
        },

        roomFor(id) {
            const stock = this.stockOf(id);

            return stock === null ? null : stock - this.inBill(id);
        },

        qtyText(n) {
            return String(Math.round(Number(n) * 1000) / 1000);
        },

        stockNote(line) {
            const stock = this.stockOf(line.id);
            if (stock === null) return '';

            // ⓘ কেবল মজুদ — বিলে কত তা উপরের পরিমাণেই দেখা যায় (মালিক, MRG ২০ ডিসেম্বর ২০২৬)
            const note = (texts.stockLine || '').replace(':n', this.qtyText(stock));
            // ⭐ কারও জন্য ধরা থাকলে পাশে — "স্টক 10 · ধরা 2" (মালিক, MRG ২০ ডিসেম্বর ২০২৬); ধরা মাল মজুদের সংখ্যায় নেই
            const kept = Number(this.catalogueItem(line.id).kept ?? 0);

            return kept > 0 ? note + ' · ' + (texts.keptLine || '').replace(':n', this.qtyText(kept)) : note;
        },

        stockClass(line) {
            const room = this.roomFor(line.id);

            return room !== null && room <= 0.0005 ? 'is-full' : '';
        },

        /** বিপ (Web Audio, ফাইল ছাড়া) আর "স্টকে আছে মাত্র N টা" — কয়েক সেকেন্ড পরে নিজেই সরে */
        stockWarn(stock) {
            this.stockMsg = (texts.stockOnly || '').replace(':n', this.qtyText(stock));
            clearTimeout(this.stockTimer);
            this.stockTimer = setTimeout(() => { this.stockMsg = ''; }, 4000);

            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();

                osc.type = 'square';
                osc.frequency.value = 440;
                gain.gain.value = 0.08;
                osc.connect(gain).connect(ctx.destination);
                osc.start();
                osc.stop(ctx.currentTime + 0.18);
                osc.onended = () => ctx.close();
            } catch {
                // শব্দ না বাজলেও নোটিশ আছে, বিক্রি থামে না
            }
        },

        /*
         * ⭐ ওষুধের দোকান — ব্যাচ/মেয়াদ, নিয়ন্ত্রিত ওষুধ, পাতা/খুচরা (Abos CO, ১৮ ডিসেম্বর ২০২৬; মালিকের অ্যাপোলো তালিকার ১৪ আর ১৬)।
         * ⓘ সব কেবল ফার্মেসি-ধরনের কাউন্টারে, নিজের সুইচে ([[CounterFeatures]]: `batch_guard`, `loose`); বন্ধ থাকলে কিছুই আঁকে না।
         * ⓘ পরিমাণ সবসময় পিসে — দাম আর মজুদ পিসে গোনা; "পাতা" কেবল +/− এক পাতা করে বাড়ায়-কমায় আর কত পাতা কত পিস বলে।
         */
        batchInfo: {},
        rxBlock: false,

        /** "বিক্রির ধরন"-এর ঘরে কী বাছা — পাইকারি সাধারণ বিক্রিরই রূপ */
        get kindValue() {
            return this.mode === 'sale' && this.wholesale ? 'wholesale' : this.mode;
        },

        /** ধরন বদল — পাইকারি ↔ সাধারণ হলে বিলের সারির দর নতুন করে (হাতে বসানো দর ছোঁয়া হয় না) */
        kindChanged(event) {
            const value = String(event?.target?.value || 'sale');
            const was = this.wholesale;

            this.wholesale = value === 'wholesale';
            this.mode = value === 'wholesale' ? 'sale' : value;

            if (was !== this.wholesale) this.reprice(was);
        },

        /** ৪ ঘরের দামের শেষের বাড়তি শূন্য ছাঁটা ("110.0000" → "110.00"), মান একই */
        plainRate(value) {
            return String(value ?? '').replace(/^(-?\d+\.\d\d)0+$/, '$1');
        },

        /** পণ্যের পাইকারি দর — স্ক্যান যা পাঠায়, নাহলে তালিকার পণ্য থেকে; শূন্য বা খালি হলে null */
        wsaleOf(product) {
            const n = product.wsale ?? this.catalogueItem(product.id).wsale ?? null;

            return n === null || n === '' || ! (Number(n) > 0) ? null : n;
        },

        /** ধরন ধরে যে দর নিজে বসে — পাইকারিতে পাইকারি দর, না থাকলে সাধারণ দাম */
        autoRate(product, wholesale) {
            const retail = product.retail ?? product.rate ?? this.catalogueItem(product.id).rate ?? '';

            return wholesale ? (this.wsaleOf(product) ?? retail) : retail;
        },

        /** তালিকা আর F11-এ দেখানো দাম — পাইকারিতে পাইকারি দর */
        priceOf(p) {
            return this.wholesale ? (this.wsaleOf(p) ?? p.rate) : p.rate;
        },

        /** পাইকারি বিক্রিতে পণ্যের পাইকারি দর নেই — সারিতে ছোট নোট */
        wsaleMissing(line) {
            return this.wholesale && line.usedPrice == null && this.wsaleOf(line) === null;
        },

        /**
         * ধরন বদলালে বিলের সারির দর নতুন ধরনে। ⛔ যে সারির দর আগের ধরনের নিজে-বসা দর নয় (হাতে বদলানো, পুরনো পিস) — ছোঁয়া হয় না।
         */
        reprice(was) {
            this.lines.forEach((line) => {
                // ⛔ পুরনো পিসের নিজের দাম, আর অন্য পর্দার (বিউটি) দামে বাঁধা সারি — ধরন বদলেও ছোঁয়া হয় না
                if (line.usedPrice != null || line.locked) return;

                const retail = line.retail ?? this.catalogueItem(line.id).rate;
                if (retail === undefined || retail === null || retail === '') return;

                const probe = { id: line.id, wsale: line.wsale, retail };
                const before = this.autoRate(probe, was);
                if (Math.abs(Number(line.rate) - Number(before)) > 0.00005) return;

                line.rate = this.plainRate(this.autoRate(probe, this.wholesale));
            });
        },

        catalogueItem(id) {
            return (this.catalogue || []).find((p) => p.id === id) || {};
        },

        /*
         * ⭐ বিলে গিফট কার্ড (CO/মালিক, ২০ ডিসেম্বর ২০২৬; Pos-এর [[BillGiftCards]]) — জানালায় লেখা মূল্য কার্টের সারি হয়ে বসে।
         * ⓘ একই মূল্যের কার্ড একই সারিতে (পরিমাণ বাড়ে), ভিন্ন মূল্য আলাদা সারি; ছাড় নয়, ভ্যাট নয় — সার্ভারও তাই দেখে
         *   ([[CounterGiftCards::assertCardLines()]])। কার্ড খোলে বিল নিশ্চিত হলে, নম্বর আর গোপন কোড রসিদে।
         */
        cardSell: false,
        cardAmount: '',
        cardMsg: '',

        openCardSell() {
            this.cardAmount = '';
            this.cardMsg = '';
            this.cardSell = true;
        },

        closeCardSell() {
            this.cardSell = false;
        },

        addGiftCardLine() {
            const id = Number(this.features.gift_card_product || 0);
            const amount = Number(String(this.cardAmount).trim());
            if (! id || ! Number.isFinite(amount) || amount <= 0) {
                this.cardMsg = texts.cardBad || '';

                return;
            }
            const rate = amount.toFixed(2);
            const same = this.lines.find((l) => l.id === id && String(l.rate) === rate);
            if (same) {
                same.qty = Number(same.qty) + 1;
            } else {
                this.lines.push({
                    id, name: texts.cardLine || '', code: 'GIFT-CARD', colour: null, snkind: null, rate, usedPrice: null, grade: null,
                    qty: 1, weighed: false, discount: '', batch: null, expiry: null, rx: false, pack: 0, byPack: false,
                    serial: false, serials: [], warranty: '', vat: 0, giftCard: true,
                });
            }
            this.cardSell = false;
        },

        /** FEFO ক্রমে এই গুদামের ব্যাচ — একবার আনা, পণ্য ধরে রাখা ([[CounterBatchController]]) */
        async loadBatches(id) {
            if (! this.features.batch_guard || ! urls.batches || this.batchInfo[id]) return;
            this.batchInfo[id] = { list: [], expired: '0', loading: true };
            const wh = document.querySelector('#pos-billform [name=warehouse_id]');
            try {
                const response = await fetch(urls.batches + '?product_id=' + encodeURIComponent(id) + (wh && wh.value ? '&warehouse_id=' + encodeURIComponent(wh.value) : ''),
                    { headers: { 'Accept': 'application/json' } });
                const got = response.ok ? await response.json() : null;
                this.batchInfo[id] = { list: (got && got.list) || [], expired: String((got && got.expired) || '0'), loading: false };
            } catch {
                // নেট গেলে কাউন্টার থামে না — ব্যাচ কেবল দেখা যায় না; বিল পাকা হওয়ার সময় সার্ভার একই FEFO ক্রমে লট ধরে
                delete this.batchInfo[id];
            }
        },

        /*
         * সারির নিচের লেখা — "ব্যাচ B12 · মেয়াদ 03/2027" (+ পরের ব্যাচ), নাহলে লাল "মেয়াদ পেরোনো"।
         * ⛔ লাল কেবল যখন সত্যিই শুধু মেয়াদ-পেরোনো মাল — লটহীন পণ্য বা লট ছাড়া ঢোকা মজুদে কিছুই নয়
         *   (CO, mgo ডেমো ১৮ ডিসেম্বর ২০২৬: চানাচুর/টোস্টের প্রতি সারিতে লাল "কোনো ব্যাচে মজুদ নেই" আসছিল)।
         */
        batchNote(line) {
            const info = this.features.batch_guard ? this.batchInfo[line.id] : null;
            if (! info || info.loading) return '';
            if (info.list.length === 0) {
                return Number(info.expired) > 0 ? (texts.batchExpired || '') : '';
            }
            const first = info.list[0];
            let note = (texts.batchLine || ':no · :exp').replace(':no', first.no).replace(':exp', first.expiry || '—');
            if ((Number(line.qty) || 0) > Number(first.qty) && info.list[1]) {
                note += (texts.batchNext || ' + :no').replace(':no', info.list[1].no);
            }

            return note;
        },

        /** ⛔ লাল = বেচা যাবে না (ব্যাচে মাল নেই); হলুদ = ৯০ দিনের মধ্যে মেয়াদ শেষ */
        batchClass(line) {
            const info = this.batchInfo[line.id];
            if (! info || info.loading) return '';
            if (info.list.length === 0) return Number(info.expired) > 0 ? 'is-bad' : '';
            const days = info.list[0].days;

            return days !== null && days !== undefined && Number(days) <= 90 ? 'is-soon' : '';
        },

        /** পাতা বাছা থাকলে +/− এক পাতা (pack পিস), নাহলে এক পিস */
        qtyStep(line) {
            return this.features.loose && line.byPack && Number(line.pack) > 1 ? Number(line.pack) : 1;
        },

        hasPack(line) {
            return !! this.features.loose && Number(line.pack) > 1 && ! line.serial && ! line.weighed;
        },

        setPack(line, on) {
            line.byPack = !! on;
            // ⓘ পাতায় গেলে পরিমাণ পুরো পাতায় ওঠে (৩ পিস → ১ পাতা = ১০ পিস) — খুচরা থেকে পাতায় যাওয়ার মানেই সেটা
            if (on) {
                const pack = Number(line.pack);
                line.qty = Math.max(1, Math.ceil((Number(line.qty) || 1) / pack)) * pack;
                // ⛔ পুরো পাতা মজুদ ছাড়ালে মজুদে নামে (MRG ২০ ডিসেম্বর ২০২৬)
                this.capQty(line);
            }
        },

        isPack(line, on) {
            return !! line.byPack === !! on;
        },

        /** "= ২ পাতা ৩ পিস" — পরিমাণ পিসে, তাই দেখানোটা ভাগ করে; শূন্য অংশ লেখা হয় না ("১ পিস", "২ পাতা") */
        packText(line) {
            const pack = Number(line.pack);
            const qty = Math.max(0, Math.floor(Number(line.qty) || 0));
            if (! (pack > 1) || qty === 0) return '';
            const strips = Math.floor(qty / pack);
            const pcs = qty % pack;
            const parts = [];
            if (strips > 0) parts.push((texts.packStrips || ':s').replace(':s', String(strips)));
            if (pcs > 0) parts.push((texts.packPcs || ':p').replace(':p', String(pcs)));

            // ⓘ পাতা পুরো না হলে কেবল "১ পিস" — সমান চিহ্ন তখন বাড়তি (CO, ১৮ ডিসেম্বর ২০২৬)
            return strips === 0 ? parts.join(' ') : (texts.packEq || '= :v').replace(':v', parts.join(' '));
        },

        /** প্রেসক্রিপশন আছে কি — ডাক্তারের নাম বা ছবি (ঘরগুলো কাউন্টারের প্রেসক্রিপশন অংশের, তালিকার ১২) */
        get rxGiven() {
            const rx = this.rx || {};

            // ⓘ মালিক, ১৭ ডিসেম্বর: প্রেসক্রিপশনের ছবি, নয়তো রোগীর নাম — যেকোনো একটা থাকলেই চলে
            return String(rx.doctor || '').trim() !== '' || !! rx.photo || String(this.rxPatient || '').trim() !== '';
        },

        // ⭐ ডাক্তার/প্রেসক্রিপশন/রোগী কেবল বিক্রিতে — বদল আর পুরনো কেনায় ওষুধের ঘর লাগে না (মালিক, ১৯ ডিসেম্বর ২০২৬)
        get rxShown() {
            return !! this.features.doctor && this.mode === 'sale';
        },
        get genericShown() {
            return !! this.features.generic && this.mode === 'sale';
        },
        // ⭐ আবার কেনার SMS — বিলে পণ্য উঠলে তবেই; খালি কাউন্টার নমুনা v3-এর মতো
        get refillShown() {
            return !! this.features.doctor && !! this.features.refill && this.mode === 'sale' && this.lines.length > 0;
        },
        get rxNeeded() {
            return !! this.features.batch_guard && this.lines.some((l) => l.rx) && ! this.rxGiven;
        },

        // ── ২খ · সারি সম্পাদনা (মালিকের ok করা নমুনা s2b) ──
        editAt: null,
        editTab: 'piece',
        editBefore: [],
        elsewhere: [],
        elsewhereLoading: false,
        elsewhereErr: '',

        get editLine() {
            return this.editAt === null ? null : (this.lines[this.editAt] ?? null);
        },

        openEdit(i = null, tab = null) {
            const at = i ?? this.menuAt ?? this.lines.length - 1;
            const line = this.lines[at];

            if (! line) return;

            this.closePanels();
            this.editAt = at;
            this.pieceLine = at;
            this.editBefore = (line.serials || []).map((s) => s.number);
            // ⓘ প্রথম সম্পাদনার আগের পিসগুলো — বিল পাকা হলে "আগে → এখন" এর "আগে" (বারবার বদলালেও একটাই, A→B→C = A→C)
            line.swapBase ??= [...this.editBefore];
            this.showTab(tab ?? (line.serial ? 'piece' : 'price'));
        },

        showTab(tab) {
            this.editTab = tab;

            if (tab === 'piece' && this.editLine?.serial) this.loadPieces(this.editLine);
            if (tab === 'elsewhere') this.loadElsewhere(this.editLine);
        },

        isTab(tab) {
            return this.editTab === tab;
        },

        /** আপডেট — পিস বদল হলে কে, কখন, কোনটা থেকে কোনটা সারিতে লেখা থাকে (বিল পাকা হলে অডিটে) */
        saveEdit() {
            const line = this.editLine;

            if (line && line.serial) {
                const now = (line.serials || []).map((s) => s.number);
                const from = this.editBefore.filter((n) => ! now.includes(n));
                const to = now.filter((n) => ! this.editBefore.includes(n));

                if (from.length || to.length) {
                    const d = new Date();
                    const pad = (n) => String(n).padStart(2, '0');
                    (line.swaps ||= []).push({ from, to, by: texts.me || '', at: pad(d.getHours()) + ':' + pad(d.getMinutes()) });
                }

                if (this.pieceGap(line) !== 0) {
                    this.pieceErr = (texts.pieceGap || '').replace(':need', this.wholeQty(line)).replace(':have', line.serials.length);

                    return;
                }
            }

            this.editAt = null;
        },

        /** বিলের সাথে যাওয়া পিস বদল — সারিপ্রতি একটা, কেবল সত্যিই বদলালে */
        get pieceSwaps() {
            return this.lines.filter((l) => l.serial && l.swapBase).map((l) => {
                const now = (l.serials || []).map((s) => s.number);

                return { product_id: l.id, from: l.swapBase.filter((n) => ! now.includes(n)), to: now.filter((n) => ! l.swapBase.includes(n)) };
            }).filter((sw) => sw.from.length > 0 && sw.to.length > 0);
        },

        /** বাতিল সারির পিস — নম্বরগুলো বাতিলের খাতায় যায় (" · নম্বর: …") */
        voidedPieces(v) {
            return v.line?.serial ? (v.line.serials || []) : [];
        },

        voidFromEdit() {
            const at = this.editAt;
            this.editAt = null;
            this.remove(at);
        },

        get swapNote() {
            const line = this.editLine;

            if (! line) return '';

            const now = (line.serials || []).map((s) => s.number);
            const from = this.editBefore.filter((n) => ! now.includes(n));
            const to = now.filter((n) => ! this.editBefore.includes(n));

            // ⓘ নমুনা v2 s2b: "354812 116 6612 / 6620" — IMEI-1, তারপর IMEI-2-এর শেষ চার অঙ্ক (তালিকায় থাকলে)
            const named = (n) => {
                const p = this.pieceList.find((x) => x.number === n);

                return p && p.imei2 ? n + ' / ' + String(p.imei2).slice(-4) : n;
            };

            return from.length || to.length
                ? (texts.swapNote || '').replace(':from', from.map(named).join(', ') || '—').replace(':to', to.map(named).join(', ') || '—')
                : '';
        },

        async loadElsewhere(line) {
            this.elsewhere = [];
            this.elsewhereErr = '';

            if (! line || ! urls.elsewhere) return;

            this.elsewhereLoading = true;

            try {
                const response = await fetch(urls.elsewhere + '?product_id=' + encodeURIComponent(line.id), { headers: { 'Accept': 'application/json' } });

                this.elsewhere = response.ok ? await response.json() : [];

                if (! response.ok) this.elsewhereErr = texts.elsewhereFail || '';
            } catch {
                this.elsewhereErr = texts.elsewhereFail || '';
            } finally {
                this.elsewhereLoading = false;
            }
        },

        /** Alt+S — ⋮ মেনুর সারির (নাহলে শেষ সারির) অন্য শাখার মজুদ */
        openElsewhere() {
            if (this.lines.length > 0) this.openEdit(null, 'elsewhere');
        },

        // ── মোটের ঘর: তালিকার দাম · অফারে বাদ · ছাড় · রাউন্ডিং → দিতে হবে → আপনার সাশ্রয় ──
        offerOff(line) {
            return Math.min(this.offerWorth(line) + this.couponWorth(line), this.lineBase(line));
        },

        get offerLines() {
            return this.lines.filter((l) => this.offerOff(l) > 0).length;
        },

        get offersOff() {
            return this.lines.reduce((sum, l) => sum + this.offerOff(l), 0);
        },

        /** হাতের ছাড় আর পয়েন্ট — অফারের বাইরে যা কমল */
        get manualOff() {
            return Math.max(0, this.discountSum - this.offersOff) + this.pointsTaka;
        },

        get saving() {
            return this.discountSum + this.pointsTaka;
        },

        /** অফারের সারিতে একক দাম, অফারের পরে — কাটা তালিকার দামের পাশে */
        netRate(line) {
            const q = Number(line.qty) || 0;

            return q > 0 ? (this.lineBase(line) - this.offerOff(line)) / q : 0;
        },

        wholeQty(line) {
            return Math.round(Number(line?.qty) || 0);
        },

        pieceLeftText(line) {
            return (texts.pieceLeft || '').replace(':n', Math.abs(this.pieceGap(line)));
        },

        get pieceCountText() {
            const line = this.pieceLineNow;

            return line ? (texts.pieceCount || '').replace(':need', this.wholeQty(line)).replace(':have', (line.serials || []).length) : '';
        },

        get cartItems() {
            return this.lines.length;
        },

        /*
         * ⭐ টাকার উপায় — নমুনার চার বোতাম: নগদ · প্রতিটা উপায় (কার্ড, বিকাশ…) · বাকি।
         *
         * ⓘ উপায় বাছলে পুরো টাকা ঐ উপায়ে এক ভাগ হয়ে যায় (আগের "ভাগ করে দিন"-এর একই ঘর), তাই সার্ভারে নতুন কিছু লাগে না।
         * ⓘ "বাকি" মানে পাওয়া ০ — ধারের সীমা সার্ভার নিজেই মাপে ([[CreditExposure]]); নগদ খদ্দেরের সীমা ০, তাই সেখানে আটকায়।
         */
        /*
         * ⭐ ছয় বোতাম (মালিক, ১১ ডিসেম্বর ২০২৬ রাত): নগদ · কার্ড · MFS · ব্যাংক ট্রান্সফার · বাকি · EMI।
         * ⓘ কার্ড/MFS/ব্যাংক একেকটা দল — কোন উপায় কোন দলে তা পর্দা বলে দেয় (`methods[].group`, counter.blade)।
         *   দলে একটাই উপায় হলে সরাসরি সেটা; একাধিক হলে প্রথমটা বাছা থাকে, নিচের সারিতে বদলানো যায় (বিকাশ · নগদ · রকেট)।
         */
        tenderGroup: 'cash',

        groupMethods(group) {
            return this.methods.filter((m) => m.group === group);
        },

        /*
         * ⭐ EMI — কার্ডে কিস্তি (মালিক, ১৭ ডিসেম্বর ২০২৬)। প্ল্যান = ব্যাংকের কার্ড-পদ্ধতি × মেয়াদ × দোকানের চার্জ।
         * ⓘ পুরো টাকা ঐ পদ্ধতিতে এক ভাগ, সাথে `emi_plan_id`; চার্জ আলাদা খরচে বসায় সার্ভার ([[CounterEmiService]])।
         */
        emiPlans,
        emiPlanId: '',

        get hasEmi() {
            return this.emiPlans.length > 0;
        },

        emiFits(plan) {
            return this.total >= (Number(plan.min) || 0);
        },

        isEmi(id) {
            return this.emiPlanId === String(id);
        },

        useEmi(id) {
            const plan = this.emiPlans.find((p) => String(p.id) === String(id));

            if (! plan || ! this.emiFits(plan)) {
                return;
            }

            this.useTender(plan.method_id);
            this.tenderGroup = 'emi';
            this.emiPlanId = String(plan.id);
            this.payments = [{ method_id: String(plan.method_id), amount: this.total.toFixed(2), reference: '', emi_plan_id: plan.id }];
        },

        /** বাছা EMI প্ল্যান (না থাকলে null) — ডানের পট্টি আর টাকার ভাগে (নমুনা v2 s1) */
        get emiChosen() {
            return this.isGroup('emi') ? (this.emiPlans.find((p) => String(p.id) === this.emiPlanId) || null) : null;
        },

        /** বাংলা QR রাখা কোনো পদ্ধতি আছে কি না — থাকলে MFS-এর সবুজ নোট */
        get hasQr() {
            return qrMethodIds.length > 0;
        },

        /** ⭐ বাকি থাকবে — "বাকি" বাছলে বিলের যা নগদে এল না (নমুনা v2 s1-এর ঘর) */
        get dueLater() {
            return this.isGroup('credit') ? Math.max(0, this.total - (Number(this.paid) || 0)) : 0;
        },

        /** ⓘ প্ল্যান নিভে থাকার কারণ — বিলের অঙ্ক ন্যূনতমের নিচে */
        emiWhyNot(plan) {
            return this.emiFits(plan) ? '' : (texts.emiMin || '').replace(':min', this.money(Number(plan.min) || 0));
        },

        /** ⭐ মাসে কত — বিলের মোট ÷ মেয়াদ; গ্রাহক মোটের বেশি দেন না, চার্জ দোকানের */
        get emiPerMonthText() {
            const plan = this.emiChosen;

            if (! plan || ! plan.months) return '';

            return (texts.emiPerMonth || '').replace(':amount', this.money(this.total / plan.months)).replace(':months', plan.months);
        },

        get emiChargeText() {
            const plan = this.emiChosen;

            if (! plan) return '';

            return (texts.emiChargeShop || '').replace(':rate', plan.rate).replace(':charge', this.money(this.total * (Number(plan.rate) || 0) / 100));
        },

        get emiNote() {
            const plan = this.emiPlans.find((p) => String(p.id) === this.emiPlanId);

            if (! plan) {
                if (! this.hasEmi) return '';

                return this.emiPlans.some((p) => this.emiFits(p)) ? (this.tpIs('emi') ? (texts.emiPickFirst || '') : '') : (texts.emiTooSmall || '');
            }

            const charge = (this.total * (Number(plan.rate) || 0) / 100).toFixed(2);

            return (texts.emiCharge || '').replace(':rate', plan.rate).replace(':charge', charge);
        },

        chooseGroup(group) {
            if (group === 'emi') {
                const first = this.emiPlans.find((p) => this.emiFits(p));

                if (first) {
                    this.useEmi(first.id);
                } else if (this.hasEmi) {
                    this.tenderGroup = 'emi';
                }

                return;
            }

            this.emiPlanId = '';

            if (group === 'cash' || group === 'credit') {
                this.useTender(group);

                return;
            }

            const list = this.groupMethods(group);

            if (list.length === 0) {
                return;
            }

            if (! list.some((m) => this.isTender(m.id))) {
                this.useTender(list[0].id);
            }
        },

        isGroup(group) {
            return this.tenderGroup === group;
        },

        /** বাছা দলের উপায়গুলো — একাধিক হলে তবেই সারিটা দেখা যায় */
        get providers() {
            return ['card', 'mfs', 'bank'].includes(this.tenderGroup) ? this.groupMethods(this.tenderGroup) : [];
        },

        useTender(kind) {
            this.emiPlanId = '';
            this.tender = String(kind);
            const method = this.methods.find((m) => String(m.id) === this.tender);
            this.tenderGroup = method ? method.group : this.tender;

            if (this.tender === 'cash') {
                this.splitting = false;
                this.payments = [];

                return;
            }

            if (this.tender === 'credit') {
                this.splitting = false;
                this.payments = [];
                this.paid = '0';

                return;
            }

            this.splitting = true;
            this.payments = [{ method_id: this.tender, amount: this.total.toFixed(2), reference: '' }];
            this.paid = this.total.toFixed(2);
        },

        /*
         * ⭐ s10 — কার্ড মেশিন ও বাংলা QR (নমুনা v2, মালিকের ok)। পরিশোধে কোনো ভাগের পদ্ধতির মেশিন থাকলে বিল মেশিনের অনুমোদিত চার্জ
         *   ছাড়া পাকা হয় না ([[CardChargeService::requiresCharge()]]); পদ্ধতিতে ব্যাংকের বাংলা QR থাকলে বিলের অঙ্কসহ QR দেখায়।
         * ⓘ ক্যাশিয়ার অঙ্ক টাইপ করেন না — অঙ্ক মেশিনে সার্ভার পাঠায়; মেশিন চুপ থাকলে হাতে অনুমোদন নম্বর (সংযুক্ত মেশিনে ম্যানেজারের PIN)।
         */
        s10: { open: false, part: -1, side: 'card', terminal: '', charge: null, error: '', busy: false,
            code: '', last4: '', approver: '', pin: '', qrSvg: '', qrPayload: '', qrRef: '', qrError: '', how: 'qr' },

        s10TerminalsFor(methodId) {
            return cardTerminals.filter((t) => String(t.method_id) === String(methodId));
        },

        s10Needs(part) {
            if (!part || (Number(part.amount) || 0) <= 0) return '';
            if (this.s10TerminalsFor(part.method_id).length > 0 && !part.card_charge_id) return 'card';
            if (qrMethodIds.includes(String(part.method_id)) && String(part.reference || '').trim() === '') return 'qr';

            return '';
        },

        get s10Part() {
            return this.payments[this.s10.part] || null;
        },

        get s10Amount() {
            const part = this.s10Part;

            return part ? Number(part.amount) || 0 : 0;
        },

        get s10AmountText() {
            return '৳' + this.money(this.s10Amount);
        },

        /** মেশিন আর QR-এ যে বিল নম্বর যায় — কাউন্টারের এই বিলের একবারের চাবি থেকে, তাই দুবার চাপলেও একই */
        get s10BillNo() {
            const key = document.querySelector('[name=idempotency_key]');

            return 'POS-' + String(key ? key.value : '').replace(/-/g, '').slice(0, 8).toUpperCase();
        },

        get s10Title() {
            return (texts.s10Title || '').replace(':bill', this.s10BillNo).replace(':amount', this.s10AmountText);
        },

        get s10Terminals() {
            const part = this.s10Part;

            return part ? this.s10TerminalsFor(part.method_id) : [];
        },

        get s10Status() {
            return this.s10.charge ? this.s10.charge.status : '';
        },

        s10StepClass(step) {
            const status = this.s10Status;
            if (step === 1) return this.s10.charge ? 'is-done' : 'is-now';
            if (step === 2) return status === 'approved' ? 'is-done' : (status === 'sent' ? 'is-now' : '');

            return status === 'approved' ? 'is-done' : '';
        },

        get s10SentText() {
            return (texts.s10Sent || '').replace(':amount', this.s10AmountText).replace(':bill', this.s10BillNo);
        },

        get s10ByHandOpen() {
            return !!(this.s10.charge && this.s10.charge.status === 'sent' && this.s10.charge.by_hand_allowed);
        },

        get s10NeedsManager() {
            return !!(this.s10.charge && this.s10.charge.needs_manager);
        },

        openS10(p) {
            const side = this.s10Needs(this.payments[p]);
            const terms = this.s10TerminalsFor(this.payments[p] ? this.payments[p].method_id : '');
            this.s10 = { open: true, part: p, side: side || 'card', terminal: terms.length ? String(terms[0].id) : '', charge: null, error: '', busy: false,
                code: '', last4: '', approver: '', pin: '', qrSvg: '', qrPayload: '', qrRef: '', qrError: '', how: 'qr' };
            if (side === 'qr') this.s10LoadQr();
        },

        isS10Side(side) {
            return this.s10.side === side;
        },

        pickS10Terminal(id) {
            if (this.s10.charge) return;
            this.s10.terminal = String(id);
        },

        isS10Terminal(id) {
            return this.s10.terminal === String(id);
        },

        async s10Post(url, body) {
            const response = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': urls.csrf || '' },
                credentials: 'same-origin',
                body: JSON.stringify(body || {}),
            });
            const json = await response.json().catch(() => ({}));
            if (!response.ok) {
                const errors = json && json.errors ? Object.values(json.errors).flat() : [];
                throw new Error(errors[0] || (json && json.message) || texts.s10Failed || '');
            }

            return json.data || json;
        },

        /** অঙ্ক মেশিনে পাঠানো — তারপর মেশিনের উত্তরের অপেক্ষা (প্রতি ২ সেকেন্ডে দেখা) */
        async s10Send() {
            if (this.s10.busy || !this.s10.terminal || this.s10.charge) return;
            this.s10.busy = true;
            this.s10.error = '';
            try {
                this.s10.charge = await this.s10Post(urls.cardStart, { card_terminal_id: Number(this.s10.terminal), amount: this.s10Amount.toFixed(2), bill_no: this.s10BillNo });
                this.s10Watch();
            } catch (e) {
                this.s10.error = e.message;
            } finally {
                this.s10.busy = false;
            }
        },

        s10Watch() {
            const charge = this.s10.charge;
            if (!this.s10.open || !charge || charge.status !== 'sent') {
                this.s10Settle();

                return;
            }
            setTimeout(async () => {
                if (!this.s10.open || !this.s10.charge || this.s10.charge.charge !== charge.charge) return;
                try {
                    const response = await fetch((urls.cardShow || '').replace('__C__', charge.charge), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (response.ok) this.s10.charge = (await response.json()).data;
                } catch (e) {
                    // ⓘ নেট গেলে আবার দেখা — চার্জ সার্ভারে আছে
                }
                this.s10Watch();
            }, 2000);
        },

        /** অনুমোদিত হলে ভাগে চার্জ আর অনুমোদন নম্বর বসে, পরিশোধ আবার চলে; বাতিল/প্রত্যাখ্যানে বার্তা */
        s10Settle() {
            const charge = this.s10.charge;
            if (!charge) return;
            if (charge.status === 'approved' && this.s10Part) {
                this.s10Part.card_charge_id = String(charge.id);
                this.s10Part.reference = charge.approval_code || '';
                this.s10.open = false;
                this.pay();

                return;
            }
            if (charge.status === 'declined') this.s10.error = texts.s10Declined || '';
            if (charge.status === 'cancelled') this.s10.charge = null;
        },

        async s10ByHand() {
            const charge = this.s10.charge;
            if (!charge || this.s10.busy) return;
            this.s10.busy = true;
            this.s10.error = '';
            try {
                this.s10.charge = await this.s10Post((urls.cardByHand || '').replace('__C__', charge.charge), {
                    approval_code: this.s10.code.trim(), card_last4: this.s10.last4.trim(),
                    approver_id: this.s10.approver ? Number(this.s10.approver) : null, approver_pin: this.s10.pin || null,
                });
                this.s10Settle();
            } catch (e) {
                this.s10.error = e.message;
            } finally {
                this.s10.busy = false;
            }
        },

        async s10LoadQr() {
            const part = this.s10Part;
            if (!part) return;
            this.s10.qrSvg = '';
            this.s10.qrError = '';
            try {
                const q = new URLSearchParams({ payment_method_id: String(part.method_id), amount: this.s10Amount.toFixed(2), bill_no: this.s10BillNo });
                const response = await fetch(urls.billQr + '?' + q.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const json = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error((json && json.message) || texts.s10Failed || '');
                this.s10.qrSvg = json.src || '';
                this.s10.qrPayload = json.payload || '';
                this.pushDisplay();
            } catch (e) {
                this.s10.qrError = e.message;
            }
        },

        /*
         * ⭐ s10-এর ডান পাশ — "কোন হিসাবে জমা" (ব্যাংক/MFS-এর হিসাব) আর "কীভাবে এল" (বাংলা QR · পে-বিল/সরাসরি · ব্যাংক ট্রান্সফার), নমুনা v2।
         * ⓘ একটা হিসাব একবারই; "কীভাবে এল" কেবল রেফারেন্সের সাথে লেখা থাকে। QR কেবল যে হিসাবে ব্যাংক QR দিয়েছে — অন্যগুলোতে ধূসর।
         */
        get s10Accounts() {
            return this.methods.filter((m) => m.group === 'bank' || m.group === 'mfs');
        },

        get s10HasQr() {
            return !! this.s10Part && qrMethodIds.includes(String(this.s10Part.method_id));
        },

        isS10Account(id) {
            return this.s10Part && String(this.s10Part.method_id) === String(id) ? 'true' : 'false';
        },

        pickS10Account(id) {
            if (! this.s10Part) return;
            this.s10Part.method_id = String(id);
            if (! this.s10HasQr && this.s10.how === 'qr') this.s10.how = 'paybill';
            this.s10ShowHow();
        },

        s10HowIs(how) {
            return this.s10.how === how ? 'true' : 'false';
        },

        s10HowOff(how) {
            return how === 'qr' && ! this.s10HasQr ? 'true' : 'false';
        },

        pickS10How(how) {
            if (how === 'qr' && ! this.s10HasQr) return;
            this.s10.how = how;
            this.s10ShowHow();
        },

        /** QR বাছা থাকলে নতুন হিসাবের QR আনে; নাহলে গ্রাহকের পর্দা থেকেও QR সরায় */
        s10ShowHow() {
            if (this.s10.how === 'qr') {
                this.s10LoadQr();

                return;
            }
            this.s10.qrSvg = '';
            this.s10.qrPayload = '';
            this.s10.qrError = '';
            this.pushDisplay();
        },

        get s10IsQrHow() {
            return this.isS10Side('qr') && this.s10.how === 'qr';
        },

        /** QR-এ টাকা এল — ব্যাংকের SMS/অ্যাপের রেফারেন্স ভাগে বসে, পরিশোধ আবার চলে (ব্যাংকের API এলে এটা লাগবে না) */
        s10QrDone() {
            const ref = this.s10.qrRef.trim();
            if (ref === '' || !this.s10Part) return;
            // ⓘ "কীভাবে এল" QR না হলে রেফারেন্সের আগে লেখা থাকে (নমুনা v2: "কেবল সাথে লেখা থাকে")
            const how = this.s10.how !== 'qr' ? ((texts.s10How || {})[this.s10.how] || '') : '';
            this.s10Part.reference = (how !== '' ? how + ' · ' + ref : ref).slice(0, 100);
            this.s10.open = false;
            this.pay();
        },

        /** বন্ধ / অন্য উপায় — মেশিনে পাঠানো চার্জ থাকলে বাতিল করে যায় (মেশিন ঝুলে থাকে না) */
        async closeS10() {
            const charge = this.s10.charge;
            this.s10.open = false;
            this.s10.qrPayload = '';
            this.pushDisplay();
            if (charge && charge.status === 'sent') {
                try {
                    await this.s10Post((urls.cardCancel || '').replace('__C__', charge.charge), {});
                } catch (e) {
                    // ⓘ সার্ভার নিজেও পুরনো চার্জ ছাড়ে — এখানে কেবল চেষ্টা
                }
            }
            this.s10.charge = null;
        },

        isTender(kind) {
            return this.tender === String(kind);
        },

        /** পপআপের ধরন-ট্যাগ (নমুনা s1b) — IMEI ×2 · IMEI ×1 · সিরিয়াল */
        /** পুরনো মালের ট্যাগ — "পুরনো · গ্রেড B" (মজুদের পিসের গ্রেড; না থাকলে কেবল "পুরনো") */
        usedTagText(p) {
            const used = texts.kindUsed || '';

            return p && p.grade ? used + ' · ' + (texts.kindGrade || '') + ' ' + p.grade : used;
        },

        snKindText(p) {
            return p && p.snkind === 'imei2' ? 'IMEI ×2' : (p && p.snkind === 'imei1' ? 'IMEI ×1' : (texts.kindSerialNo || ''));
        },

        // ── s3 · বদলের বাঁয়ের ঘর — গ্রাহক যে পণ্য দিচ্ছেন (নমুনা v2 s3; মালিক, ১৮ ডিসেম্বর ২০২৬: "সেম টু সেম") ─────────────
        // ⓘ কোথাকার: আমাদের বিক্রি (মূল বিল খাতা থেকে) / বাইরের কেনা; IMEI খাতায় খোঁজা; অবস্থার যাচাই; গ্রেডের দর; ছবি।
        // ⛔ দাম, PIN আর নিয়মের আসল যাচাই সার্ভারে ([[TradeInService]]); এখানে কেবল দেখানো আর ঘর ভরা।
        tradeFrom: 'out',
        tradeLook: null,
        tradeLookBusy: false,
        tradeChecks: { screen: '', body: '', battery: '', camera: '', charging: '', box: '' },
        tradePhotoN: 0,

        setTradeFrom(v) {
            this.tradeFrom = v;
            this.$nextTick?.(() => this.$refs.tradeImei?.focus());
        },

        tradeFromIs(v) {
            return this.tradeFrom === v ? 'true' : 'false';
        },

        /** Alt+O — মূল বিল খুঁজুন: "আমাদের বিক্রি" বেছে IMEI-র ঘরে */
        originKey() {
            if (this.mode === 'swap') this.setTradeFrom('ours');
        },

        sellerWarn: '',

        /**
         * ⭐ একই NID বারবার — NID লিখলে, বা রাখা পরিচয়ের বিক্রেতা বাছলে সার্ভারে জিজ্ঞেস; সীমা বন্ধ থাকলে কোনো ডাক নেই।
         * ⓘ কেবল সতর্কতা, কেনা থামে না। ⛔ দেরিতে আসা পুরনো উত্তর নতুন মানুষের গায়ে বসে না।
         */
        async checkSeller() {
            this.sellerWarn = '';
            const nid = String(this.trade.nid || '').trim();
            const cust = this.tradeWalkin ? '' : String(this.custId);
            if (!urls.sellerCheck || (nid === '' && (cust === '' || !this.buyNidKept))) return;
            try {
                const r = await fetch(urls.sellerCheck, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': urls.csrf || '', 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ nid, customer_id: nid === '' ? cust : null }),
                });
                if (!r.ok) return;
                const d = await r.json();
                const same = nid === String(this.trade.nid || '').trim() && cust === (this.tradeWalkin ? '' : String(this.custId));
                if (same) this.sellerWarn = (d && d.warning) || '';
            } catch (e) {
                this.sellerWarn = '';
            }
        },

        async lookTrade() {
            const imei = String(this.trade.imei || '').trim();
            this.tradeLook = null;
            if (imei.length < 6 || !urls.tradeLookup) return;
            this.tradeLookBusy = true;
            try {
                const r = await fetch(urls.tradeLookup + '?imei=' + encodeURIComponent(imei), { headers: { Accept: 'application/json' } });
                if (!r.ok) return;
                const d = await r.json();
                this.tradeLook = d;
                if (d && d.found && d.model_id && this.tradeModels.some((m) => String(m.id) === String(d.model_id))) {
                    this.trade.product_id = String(d.model_id);
                }
                if (d && d.found && d.bill && !d.in_stock) this.tradeFrom = 'ours';
            } catch (e) {
                this.tradeLook = null;
            } finally {
                this.tradeLookBusy = false;
            }
        },

        get tradeImeiTag() {
            const d = String(this.trade.imei || '').replace(/\D/g, '');
            if (d.length !== 15) return '';
            let sum = 0;
            for (let i = 0; i < 15; i++) {
                let n = Number(d[i]);
                if (i % 2 === 1) { n *= 2; if (n > 9) n -= 9; }
                sum += n;
            }
            return sum % 10 === 0 ? (texts.pieceLuhnOk || '') : (texts.pieceLuhnBad || '');
        },

        get tradeImeiClass() {
            return this.tradeImeiTag === (texts.pieceLuhnOk || '_') ? 'is-ok' : '';
        },

        /** মডেল — IMEI থেকে চেনা হলে কেবল দেখানো, নইলে তালিকা */
        get tradeModelKnown() {
            const d = this.tradeLook;
            return !!(d && d.found && String(d.model_id) === String(this.trade.product_id));
        },

        get tradeModelLabel() {
            const d = this.tradeLook;
            if (!this.tradeModelKnown) return '';
            return d.model + (d.colour ? ' · ' + d.colour : '');
        },

        get tradeLookText() {
            const d = this.tradeLook;
            if (this.tradeLookBusy) return texts.swapLooking || '';
            if (!d) return texts.swapLookHint || '';
            if (!d.found) return texts.swapNotOurs || '';
            if (d.in_stock) return texts.swapInStock || '';
            if (d.bill) {
                return (texts.swapOurBill || '').replace(':no', d.bill.no).replace(':date', d.bill.date || '—')
                    .replace(':days', d.bill.days === null ? '—' : String(d.bill.days))
                    .replace(':paid', d.bill.paid ? '৳' + taka(Number(d.bill.paid)) : '—');
            }
            return texts.swapKnown || '';
        },

        get tradeLookClass() {
            const d = this.tradeLook;
            return d && d.found && d.in_stock ? 'is-r' : 'is-g';
        },

        toggleTradeFlag(k) {
            this.trade[k] = !this.trade[k];
        },

        tradeFlagPressed(k) {
            return this.trade[k] ? 'true' : 'false';
        },

        swapCheck(k, v) {
            this.tradeChecks[k] = this.tradeChecks[k] === v ? '' : v;
        },

        swapCheckPressed(k, v) {
            return this.tradeChecks[k] === v ? 'true' : 'false';
        },

        /** "অবস্থার যাচাই — ৬টার nটা ঠিক" — ব্যাটারি ৮০%-এর ওপরে আর বাক্স+চার্জার = ঠিক */
        get tradeChecksText() {
            const c = this.tradeChecks;
            let ok = ['screen', 'body', 'camera', 'charging'].filter((k) => c[k] === 'ok').length;
            if (Number(c.battery) >= 80) ok++;
            if (c.box === 'full') ok++;
            return (texts.swapChecks || '').replace(':n', String(ok));
        },

        tradeGradeGuide(g) {
            const v = trade && trade.guides ? trade.guides[this.trade.product_id + ':' + g.id] : undefined;
            return v === undefined || v === null ? null : Number(v);
        },

        tradeGradeText(g) {
            const v = this.tradeGradeGuide(g);
            return v === null ? '—' : '৳' + taka(v);
        },

        tradeGradeOn(g) {
            return String(this.trade.grade_id) === String(g.id) ? 'is-on' : '';
        },

        pickGrade(g) {
            this.trade.grade_id = String(g.id);
            const v = this.tradeGradeGuide(g);
            if (v !== null) this.trade.price = String(v);
        },

        /** Alt+P — দামের তালিকা: গ্রেডের দরের সারিতে */
        priceListKey() {
            if (this.mode === 'buy') return this.buyPriceKey();
            if (this.mode !== 'swap') return;
            document.querySelector('.pos-swap .pos-grade button')?.focus();
        },

        get tradeGuideLine() {
            return (texts.swapGuideLine || '').replace(':grade', this.tradeGradeName || '—');
        },

        get tradeAdjust() {
            if (this.tradeGuide === null) return 0;
            return Math.round(((Number(this.trade.price) || 0) - this.tradeGuide) * 100) / 100;
        },

        get tradeAdjustText() {
            const a = this.tradeAdjust;
            return (a < 0 ? '−' : (a > 0 ? '+' : '')) + '৳' + taka(Math.abs(a));
        },

        get tradeAdjustClass() {
            return this.tradeAdjust < 0 ? 'is-neg' : '';
        },

        /** Alt+K — ছবি তুলুন */
        photoKey() {
            if (this.mode === 'buy') return this.buyPhotoKey();
            if (this.mode === 'swap') this.$refs.tradePhotos?.click();
        },

        photosPicked(e) {
            this.tradePhotoN = e && e.target && e.target.files ? e.target.files.length : 0;
        },

        get tradePhotoText() {
            return this.tradePhotoN > 0 ? (texts.swapPhotos || '').replace(':n', String(this.tradePhotoN)) : (texts.swapPhotoAdd || '');
        },

        get tradePhotoClass() {
            return this.tradePhotoN > 0 ? 'is-has' : '';
        },

        get tradeAccessoriesOut() {
            return this.trade.accessories || (texts['swapBox_' + this.tradeChecks.box] || '');
        },

        /** বিলের মাথায় "নেওয়া হলো" সারি — মডেল আর দাম বসলে */
        get gotRows() {
            return this.mode === 'swap' && this.trade.product_id !== '' && (Number(this.trade.price) || 0) > 0 ? 1 : 0;
        },

        get gotName() {
            return (texts.swapGot || '') + ' · ' + (this.tradeModelKnown ? this.tradeModelLabel : this.tradeModelName.split(' · ')[0]);
        },

        get gotImeiTag() {
            const d = String(this.trade.imei || '');
            return 'IMEI ' + (d.length > 10 ? d.slice(0, 6) + '…' + d.slice(-4) : d);
        },

        get gotPriceText() {
            return '−৳' + taka(Number(this.trade.price) || 0);
        },

        get swapRowsText() {
            return (texts.swapRows || '').replace(':n', String(this.lines.length + this.gotRows));
        },

        get swapFootText() {
            return (texts.swapFoot || '').replace(':t', String(this.gotRows)).replace(':n', String(this.lines.length));
        },

        /** ক্যাশিয়ারের সীমা — বদলে পুরনো ফোনের দাম গাইডের ভেতরে হলে ম্যানেজার লাগে না */
        get swapLimitText() {
            return this.tradeNeedsPin ? (texts.swapLimitOver || '') : (texts.swapLimitOk || '');
        },

        // ── Alt+I · পিস বাছুন (গ্যাজেট কাউন্টার, মালিকের ok করা নমুনা, ১১ ডিসেম্বর ২০২৬) ─────────────
        pieceOpen: false,
        pieceLine: null,
        pieceList: [],
        pieceLoading: false,
        pieceErr: '',
        pieceScan: '',
        pieceMsg: '',
        stockMsg: '',
        stockTimer: null,

        /** সারিতে আর কয়টা পিসের নম্বর লাগবে — ঋণাত্মক মানে বেশি বাছা (পরিমাণ কমানো হয়েছে) */
        pieceGap(line) {
            if (! line || ! line.serial) return 0;

            return Math.round(Number(line.qty) || 0) - (line.serials || []).length;
        },

        /** কোনো নম্বর-রাখা সারির পিস না মিললে পরিশোধ বন্ধ — সার্ভারও ফেরায় ([[PosService::assertSerialsCover()]]) */
        get piecesMissing() {
            return this.lines.filter(l => this.pieceGap(l) !== 0).length;
        },

        get piecesMatched() {
            return this.lines.reduce((n, l) => n + (l.serial ? (l.serials || []).length : 0), 0);
        },

        get hasTracked() {
            return this.lines.some(l => l.serial);
        },

        /** ওয়ারেন্টি শেষের তারিখ — আজ থেকে মাস গুনে, দিন-মাস-বছর */
        warrantyEnd(line) {
            const months = parseInt(line?.warranty, 10);

            if (! Number.isInteger(months) || months <= 0) return '';

            const d = new Date();
            const day = d.getDate();
            d.setDate(1);
            d.setMonth(d.getMonth() + months);
            d.setDate(Math.min(day, new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate()));
            const pad = (n) => String(n).padStart(2, '0');

            return pad(d.getDate()) + '-' + pad(d.getMonth() + 1) + '-' + d.getFullYear();
        },

        /** লম্বা নম্বরের মাথা আর লেজ — কার্টে "354812…6612" */
        shortNo(no) {
            const s = String(no ?? '');

            return s.length > 12 ? s.slice(0, 6) + '…' + s.slice(-4) : s;
        },

        async openPieces(index = null) {
            let at = index;

            if (at === null) {
                at = this.lines.findIndex(l => this.pieceGap(l) !== 0);
            }

            if (at === null || at < 0) {
                for (let i = this.lines.length - 1; i >= 0; i--) {
                    if (this.lines[i].serial) { at = i; break; }
                }
            }

            const line = this.lines[at];

            if (! line || ! line.serial) {
                this.pieceMsg = texts.pieceNoLine || '';

                return;
            }

            this.closePanels();
            this.pieceOpen = true;
            this.pieceLine = at;
            this.$nextTick?.(() => this.$refs.pieceScan?.focus());
            await this.loadPieces(line);
        },

        /** এই পণ্যের এই গুদামের পিস — বাছার পর্দা আর সম্পাদনার "পিস ও IMEI" দুটোই এখান থেকে */
        async loadPieces(line) {
            this.pieceList = [];
            this.pieceErr = '';
            this.pieceScan = '';
            this.pieceLoading = true;

            try {
                const warehouse = document.querySelector('[name=warehouse_id]')?.value || '';
                const response = await fetch(
                    urls.pieces + '?product_id=' + encodeURIComponent(line.id) + '&warehouse_id=' + encodeURIComponent(warehouse),
                    { headers: { 'Accept': 'application/json' } },
                );

                this.pieceList = response.ok ? await response.json() : [];

                if (! response.ok) this.pieceErr = texts.pieceLoadFail || '';
            } catch {
                this.pieceErr = texts.pieceLoadFail || '';
            } finally {
                this.pieceLoading = false;
            }
        },

        get pieceLineNow() {
            return this.pieceLine === null ? null : (this.lines[this.pieceLine] ?? null);
        },

        // ⓘ "আগে এটা দিন" — প্রথম বিক্রিযোগ্য পিস (তালিকা আগে-আসা-আগে); QC-র পিস প্রথমে থাকলেও চিহ্নটা হারায় না
        get firstSellable() {
            const want = this.pieceLineNow?.usedPrice ?? null;
            const piece = this.pieceList.find((p) => p.sellable && (p.price ?? null) === want);

            return piece ? piece.number : null;
        },

        /** পুরনো যন্ত্রের সারিতে দোকানের ওয়ারেন্টির দিন — নাহলে '' (CSP: বাঁধনে `?.` নয়) */
        usedWarranty(line) {
            const days = line.usedPrice != null && line.serials && line.serials.length ? line.serials[0].warranty_days : null;

            return days == null ? '' : String(days);
        },

        isPicked(piece) {
            return (this.pieceLineNow?.serials || []).some(s => s.number === piece.number);
        },

        /*
         * ⭐ নমুনা v2 s2-র ঘরগুলো (মালিক, ১৮ ডিসেম্বর ২০২৬) — শেষ বাছা পিস (IMEI-2 নিজে আসে, সবুজ নোটে উৎস),
         * IMEI-1-এর অঙ্ক আর লুন-যাচাই, *#06# মেলানো (ঐচ্ছিক), FIFO-র দিন, অবস্থার রং।
         */
        piece06: false,

        get piecePicked() {
            const list = this.pieceLineNow?.serials || [];
            return list.length ? list[list.length - 1] : null;
        },

        get pieceImei1() {
            const p = this.piecePicked;
            return p ? String(p.imei1 || p.number || '') : '';
        },

        get pieceImei2() {
            const p = this.piecePicked;
            return p && p.imei2 ? String(p.imei2) : '';
        },

        get pieceIsSerial() {
            return (this.pieceLineNow?.snkind ?? null) === 'serial';
        },

        get pieceNoLabel() {
            return this.pieceIsSerial ? (texts.kindSerialNo || '') : 'IMEI-1';
        },

        get pieceLuhn() {
            if (this.pieceIsSerial) return '';
            const d = this.pieceImei1.replace(/\D/g, '');
            if (d.length !== 15) return '';
            let sum = 0;
            for (let i = 0; i < 15; i++) {
                let n = Number(d[i]);
                if (i % 2 === 1) { n *= 2; if (n > 9) n -= 9; }
                sum += n;
            }
            return sum % 10 === 0 ? (texts.pieceLuhnOk || '') : (texts.pieceLuhnBad || '');
        },

        get pieceFromText() {
            const p = this.piecePicked;
            if (!p) return '';
            const from = p.from || null;
            return (texts.pieceFrom || '')
                .replace(':date', p.received || '—')
                .replace(':supplier', from && from.supplier ? from.supplier : '—')
                .replace(':doc', from && from.doc ? from.doc : '—');
        },

        get pieceFifoText() {
            const first = this.pieceList.find((x) => x.number === this.firstSellable);
            // ⓘ পিসই না থাকলে FIFO-র কথা নেই — "(— দিন)" দেখাত
            if (!first) return '';
            const days = first.days != null ? String(first.days) : '—';
            return (texts.pieceFifo || '').replace(':days', days);
        },

        get pieceHistoryUrl() {
            const p = this.piecePicked;
            return (urls.serials || '') + (p ? '?serial=' + encodeURIComponent(p.imei1 || p.number) : '');
        },

        openPieceHistory() {
            if (this.pieceHistoryUrl) window.open(this.pieceHistoryUrl, '_blank', 'noopener');
        },

        pieceTagClass(piece) {
            // ⓘ হলুদ: QC বাকি, বা অন্য রাখা বিলে (নমুনা v2 অমিল ৩৬); লাল: মেরামত ইত্যাদি
            return piece.sellable ? 'is-ok' : (piece.status === 'in_qc' || piece.held_on ? 'is-warn' : 'is-bad');
        },

        pieceRowClass(piece) {
            return (this.isPicked(piece) ? 'is-cur ' : '') + (piece.sellable ? 'is-pickable' : 'is-locked');
        },

        pieceColour(piece) {
            return piece.color || '—';
        },

        /** গুদামে কত দিন — 0 দিনও দেখায়; নেই হলে — (CSP বাঁধনে ?? চলে না, তাই এখানে) */
        pieceDays(piece) {
            return piece.days === null || piece.days === undefined ? '—' : piece.days;
        },

        /** বিক্রিযোগ্য পিস — বাছা/ছাড়া; পরিমাণের বেশি বাছলে পরিমাণ বাড়ে, যাতে পিস আর পরিমাণ সবসময় সমান থাকে */
        togglePiece(piece) {
            const line = this.pieceLineNow;

            if (! line || ! piece.sellable) return;

            const at = line.serials.findIndex(s => s.number === piece.number);

            // ⛔ অন্য দামের পুরনো যন্ত্র (বা নতুনের সারিতে পুরনো) এই সারিতে নয় — স্ক্যান করলে নিজের সারি পায়
            if (at < 0 && (piece.price ?? null) !== (line.usedPrice ?? null)) {
                this.pieceErr = texts.pieceOtherPrice || '';

                return;
            }

            if (at >= 0) {
                line.serials.splice(at, 1);

                return;
            }

            line.serials.push(piece);

            if (line.serials.length > Math.round(Number(line.qty) || 0)) {
                line.qty = line.serials.length;
            }
        },

        /** পপআপের ঘরে IMEI/সিরিয়াল স্ক্যান — তালিকার কোনো নম্বরে মিললে সেই পিস বাছা */
        scanPiece() {
            const want = String(this.pieceScan).replace(/[\s-]/g, '').toUpperCase();

            if (want === '') return;

            const hit = this.pieceList.find(p => [p.number, p.imei1, p.imei2].some(n => n && String(n).toUpperCase() === want));

            if (! hit) {
                this.pieceErr = (texts.pieceUnknown || '').replace(':no', this.pieceScan);
            } else if (! hit.sellable) {
                this.pieceErr = (texts.pieceNotSellable || '').replace(':no', this.pieceScan).replace(':state', hit.label || '');
            } else {
                this.pieceErr = '';
                if (! this.isPicked(hit)) this.togglePiece(hit);
            }

            this.pieceScan = '';
        },

        /** Enter — এই সারির পিস ঠিক থাকলে পপআপ বন্ধ; নাহলে পরের নম্বর-বাকি সারি */
        donePieces() {
            const line = this.pieceLineNow;

            if (line && this.pieceGap(line) !== 0) {
                this.pieceErr = (texts.pieceGap || '').replace(':need', Math.round(Number(line.qty) || 0)).replace(':have', line.serials.length);

                return;
            }

            this.pieceOpen = false;
        },

        /** F9 / সবুজ বোতাম — টাকার ঘর খালি থাকলে ঠিক মোটটা ধরে, তারপর বিল জমা */
        pay() {
            // ⭐ পুরনো কেনায় F9 = ক্রেতাকে টাকা দিয়ে ফোন নেওয়া
            if (this.mode === 'buy') {
                this.buyNow();

                return;
            }
            if (this.lines.length === 0) return;
            // ⛔ বদলে পুরনো ফোনের ঘর অসম্পূর্ণ — আগে ঘরটা খোলে
            if (this.mode === 'swap' && !this.tradeReady) {
                this.openTrade();

                return;
            }

            // ⛔ নম্বর বাকি থাকলে পরিশোধ বন্ধ — প্রথম নম্বর-বাকি সারির পিস বাছতে খোলে
            if (this.piecesMissing > 0) {
                this.openPieces();

                return;
            }

            // ⛔ নিয়ন্ত্রিত ওষুধ — প্রেসক্রিপশন ছাড়া পরিশোধ বন্ধ (সার্ভারেও [[CounterRx]])
            this.rxBlock = this.rxNeeded;
            if (this.rxBlock) return;

            // ⭐ কোম্পানির বিলের অংশ — কোম্পানির ভাগ বাছার পরে কার্ট বদলালে নগদটা পুরনো থাকত, আর বাড়তিটা নীরবে কোম্পানির
            //   ভাগে উঠত (সার্ভার ভাগ = মোট − শোধ)। F9-এ নগদ = এখনকার মোট − বাছা ভাগ (Apollo রিভিউ, ১৮ ডিসেম্বর ২০২৬)
            if (this.cb.on && this.cb.mode === 'part' && ! this.splitting) {
                this.paid = Math.max(0, this.total - Math.min(this.total, Math.max(0, Number(this.cb.share) || 0))).toFixed(2);
            }

            if (String(this.paid).trim() === '' && this.tender !== 'credit') {
                this.paid = this.total.toFixed(2);
            }

            if (this.splitting && this.payments.length === 1) {
                this.payments[0].amount = this.total.toFixed(2);
                this.paid = this.total.toFixed(2);
            }

            // ⭐ কার্ড/MFS/ব্যাংকে অংশ + বাকিটা নগদ (টাকার পপআপ) — কার্ট বদলালে নগদের ভাগ এখনকার মোট ধরে
            if (this.splitting && this.payments.length === 2 && String(this.payments[1].method_id) === '') {
                const total100 = Math.round(this.total * 100);
                const first100 = Math.min(Math.round((Number(this.payments[0].amount) || 0) * 100), total100);
                if (this.payments[0].amount !== (first100 / 100).toFixed(2)) this.payments[0].card_charge_id = '';
                this.payments[0].amount = (first100 / 100).toFixed(2);
                this.payments[1].amount = ((total100 - first100) / 100).toFixed(2);
                this.paid = (total100 / 100).toFixed(2);
            }

            // ⭐ s10 — মেশিনের চার্জ বা QR-এর রেফারেন্স বাকি থাকলে আগে সেই পর্দা; সেখানে শেষ হলে এখানে আবার আসে
            const waiting = this.payments.findIndex((part) => this.s10Needs(part) !== '');
            if (waiting >= 0) {
                this.openS10(waiting);

                return;
            }

            // ⭐ পাঠানোর ঠিক আগে কার্টের ছবি — সার্ভার ফেরালে ফেরত পাতায় কার্ট ফেরে ([[saveCartBack]])
            const key = document.querySelector('#pos-billform [name=idempotency_key]');
            saveCartBack(this, key ? key.value : '');
            // ⭐ নেট না থাকলে বিল এই কম্পিউটারে, কাউন্টার খালি পরের ক্রেতার জন্য; নেট ফিরলে নিজে যায় ([[pos-offline.js]], গভীর অডিট ২১ ডিসেম্বর ২০২৬)
            this.$nextTick(async () => {
                const btn = this.$refs.checkout;
                const form = btn?.form;
                if (! form) return;
                const askedAt = Date.now();
                /*
                 * ⭐ দ্রুত পথ (লাইভ মাপ, ২২ ডিসেম্বর ২০২৬: পরিশোধ ২.৮ সে — alive ০.৩৮ + POST ১.০৬ + নতুন কাউন্টারের GET ০.৮৮ + ব্রাউজার ০.৩):
                 *   বিল fetch-এ যায় ([[sendBill()]]), কাউন্টার এই পাতাতেই খালি হয় — alive-এর আগাম প্রশ্ন আর পাতা আবার আনা দুটোই বাদ।
                 *   ⓘ নেট গেছে কিনা এখন পাঠানোটাই বলে: পৌঁছাল না = অফলাইন সারি, একই চাবিতে (আগে alive "আছে" বলার পরে নেট গেলে
                 *   বিলটা ব্রাউজারের ভুলের পাতায় হারাত)। ⛔ তোলা খসড়া, বদল/পুরনো কেনা আর fetch-হীন ব্রাউজারে আগের পুরো পথ।
                 */
                const fast = this.fastAllowed();
                if (! fast && urls.alive && ! (await reachable(urls.alive, { ms: 2500 }))) {
                    this.keepOffline(form);

                    return;
                }
                if (fast && navigator.onLine === false) {
                    this.keepOffline(form);

                    return;
                }
                // ⓘ সময় মাপা — পরিশোধ থেকে পরের কাউন্টার তৈরি পর্যন্ত ([[reportPayTiming()]]; মালিক, ২১ ডিসেম্বর ২০২৬: "১০–১৫ সেকেন্ড")
                try { globalThis.sessionStorage?.setItem('pos.payAt', JSON.stringify({ at: askedAt, alive: Date.now() - askedAt })); } catch (e) { /* ⓘ জায়গা না থাকলে মাপা নয় */ }
                // ⓘ জমার সব শ্রোতা আগের মতোই চলে (এক-জমা, সব-শাখার পাহারা, counter=1) — শেষে জানালার শ্রোতা fetch-এ পাঠায় ([[init()]])
                this.fastNext = fast ? askedAt : 0;
                form.requestSubmit(btn);
                this.fastNext = 0;
            });
        },

        /**
         * ⭐ পরিশোধের পরের অপেক্ষা মাপা — আসল দোকানের কম্পিউটারে কোথায় সময় যায় (সার্ভারে সব ১ সেকেন্ডের নিচে মাপা, অথচ দোকানে
         *   ১০–১৫ সেকেন্ড; মালিক, ২১ ডিসেম্বর ২০২৬)। ⓘ কেবল সংখ্যা (মিলিসেকেন্ড), কোনো বিল বা গ্রাহকের তথ্য নয়; একবার পাঠিয়ে মোছে।
         */
        reportPayTiming() {
            let mark = null;
            try { mark = JSON.parse(globalThis.sessionStorage?.getItem('pos.payAt') || 'null'); globalThis.sessionStorage?.removeItem('pos.payAt'); } catch (e) { mark = null; }
            if (! mark || ! urls.timing || typeof fetch !== 'function') return;
            const send = () => {
                const n = performance.getEntriesByType('navigation')[0] || {};
                const r = (v) => Math.max(0, Math.round(Number(v) || 0));
                const body = {
                    total: r(Date.now() - mark.at), alive: r(mark.alive),
                    ttfb: r(n.responseStart - n.requestStart), download: r(n.responseEnd - n.responseStart),
                    dom: r(n.domContentLoadedEventEnd), load: r(n.loadEventEnd), redirect: r(n.redirectEnd - n.redirectStart),
                };
                fetch(urls.timing, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': urls.csrf || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' }, body: JSON.stringify(body) }).catch(() => {});
            };
            if (document.readyState === 'complete') setTimeout(send, 0);
            else window.addEventListener('load', () => setTimeout(send, 0), { once: true });
        },

        /** দ্রুত পথ চলবে কি না — কেবল নতুন বিক্রি (তোলা খসড়া নয়, বদল/পুরনো কেনা নয়), আর ব্রাউজার fetch জানলে */
        fastAllowed() {
            if (typeof fetch !== 'function' || typeof FormData !== 'function' || this.mode !== 'sale') return false;
            if ((resumed || []).length > 0) return false;
            try {
                if (new URL(window.location.href).searchParams.has('resume')) return false;
            } catch (e) {
                return false;
            }

            return true;
        },

        fastNext: 0,
        lastBillNo: urls.lastNo || '',
        saleNote: null,

        get saleText() {
            return this.saleNote ? this.saleNote.text : '';
        },

        get saleGift() {
            return this.saleNote ? this.saleNote.gift : '';
        },

        /**
         * ⭐ বিল fetch-এ — উত্তর বুঝে তিন পথ:
         *   · সফল (JSON `ok`) — এই পাতাতেই নতুন বিল ([[afterFastSale()]])
         *   · সার্ভার অন্য পাতায় পাঠাল (ভুল, সইয়ের অপেক্ষা, আগেই জমা …) — সেই পাতাটাই খোলা, আগের মতো; কার্ট ফেরে ([[saveCartBack]])
         *   · পৌঁছাল না (নেট, ২৫ সেকেন্ডেও উত্তর নেই) — অফলাইন সারিতে, একই চাবিতে; সার্ভারে পৌঁছে থাকলে চাবিই দ্বিতীয়টা চেনে
         *   · অন্য কিছু (৪১৯, ৫০০) — আগের পুরো পথে আবার জমা; একই চাবি, তাই বিল দুবার নয়
         */
        async sendBill(form, at) {
            const ctl = typeof AbortController !== 'undefined' ? new AbortController() : null;
            const timer = setTimeout(() => ctl?.abort(), 25000);
            let res;
            try {
                res = await fetch(form.getAttribute('action') || window.location.href, {
                    method: 'POST', body: new FormData(form), credentials: 'same-origin', redirect: 'manual', signal: ctl?.signal,
                    headers: { 'X-Counter-Fast': '1', Accept: 'text/html,application/json' },
                });
            } catch (e) {
                this.unlockForm(form);
                this.keepOffline(form);

                return;
            } finally {
                clearTimeout(timer);
            }
            const sentMs = Date.now() - at;
            if (res.type === 'opaqueredirect' || (res.status >= 300 && res.status < 400)) {
                this.goTo(window.location.href);

                return;
            }
            let data = null;
            if (res.ok && (res.headers.get('content-type') || '').includes('json')) {
                try { data = await res.json(); } catch (e) { data = null; }
            }
            if (! data || data.ok !== true) {
                this.unlockForm(form);
                this.submitOldWay(form);

                return;
            }
            this.afterFastSale(form, data);
            this.sendFastTiming(at, sentMs);
        },

        /** সার্ভারের পাঠানো পাতা খোলা — ভুলের লেখা আর ফেরা কার্ট সেখানে ([[restoreCart()]]) */
        goTo(url) {
            window.location.assign(url);
        },

        /** আগের পুরো পথে জমা — শ্রোতা ছাড়া (এক-জমার পাহারা আগেই দেখেছে); একই চাবি, তাই বিল দুবার নয় */
        submitOldWay(form) {
            HTMLFormElement.prototype.submit.call(form);
        },

        /** এক-জমার পাহারার ছাপ তোলা ([[one-submit.js]]) — পাতা থাকছে, পরের বিল জমা হবে */
        unlockForm(form) {
            delete form.dataset.submitted;
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((b) => {
                b.disabled = false;
                b.removeAttribute('aria-busy');
            });
        },

        /**
         * ⭐ বিক্রি হলো — পাতা আবার না এনে নতুন বিল, ঠিক যেমন নতুন খোলা পাতায়: বিলের সব ঘর `pos()`-এর শুরুর মানে ([[freshBill()]]),
         *   নতুন চাবি আর নতুন `_once`, F10/F12 এই বিলে, গ্রাহকের বাকি/পয়েন্ট নতুন, ছাপা এই পাতাতেই, ক্রেতার ডিসপ্লেতে "পরিশোধ",
         *   ফেরত থাকলে বড় পর্দা, বেচা পণ্যের মজুদ নতুন করে।
         */
        afterFastSale(form, data) {
            this.unlockForm(form);
            freshKey(form);
            const once = form.querySelector('input[name="_once"]');
            if (once && data.once) once.value = String(data.once);
            form.reset();
            form.querySelectorAll('input[type="file"]').forEach((i) => { i.value = ''; });
            this.done = null;
            this.freshBill();
            // ⛔ গ্রাহকের ঘরটা লুকানো (hidden) — `reset()` তাকে ফেরায় না (hidden-এ মান বসানো মানেই নতুন শুরুর মান); না ফেরালে পরের
            //   ক্রেতার বিল আগের গ্রাহকের নামে যেত। নতুন পাতার মতোই হাঁটা গ্রাহক ([[pickWalkin()]])
            this.setCustomer(this.walkinId || '', '');
            document.querySelectorAll('[data-pos-flash]').forEach((el) => el.remove());

            if (data.last) {
                urls.lastPrint = String(data.last.print || '');
                urls.lastShow = String(data.last.show || '');
                this.lastBillNo = String(data.last.no || '');
            }
            if (data.customer && data.customer.id) {
                const row = custList.find((c) => String(c.id) === String(data.customer.id));
                if (row) ['points', 'due', 'last', 'type', 'code'].forEach((k) => { if (k in data.customer) row[k] = data.customer[k]; });
            }
            this.saleNote = { text: String(data.saved || ''), gift: String(data.gift_slip_url || '') };
            this.$nextTick(() => this.syncCustomer());
            if (data.print_url) printInFrame(String(data.print_url));

            const paid = data.display_paid && typeof data.display_paid === 'object' ? data.display_paid : null;
            if (paid) {
                emitCart(paidState(paid), window, this.displayLast);
                if (doneWithChange(paid)) {
                    this.done = paid;
                    setTimeout(() => document.getElementById('pos-done-new')?.focus(), 350);
                }
            }
            if (this.done === null) this.$nextTick(() => this.$refs.search?.focus());
            this.freshen();
        },

        /** বিলের সব ঘর শুরুর মানে — একই `pos()` থেকে; পাতার/শিফটের ঘর (পণ্যের তালিকা, ঘড়ি, নেট, অফলাইন সারি, টাইমার) যেমন ছিল */
        freshBill() {
            const start = pos(this.catalogue, walkinId, [], discountOn, methods, roundingOn, {
                urls, texts, devices, emiPlans, custPhones, custLimits, custAddresses, cardTerminals, qrMethodIds, features, trade, shiftFrom,
                startMode: 'sale', custList, custNew, cartBack: '', doctors, oldDelivery: {}, resumedCharge: '0',
            });
            for (const k of Object.keys(start)) {
                if (KEEP_ACROSS_BILLS.has(k)) continue;
                const d = Object.getOwnPropertyDescriptor(start, k);
                if (! d || ! ('value' in d) || typeof d.value === 'function') continue;
                this[k] = d.value;
            }
        },

        /** দ্রুত পথের মাপ — একই খাতায় ([[PosController::timing()]]): ttfb = বিল যেতে-আসতে, dom = পাতা খালি হতে; redirect আর GET নেই */
        sendFastTiming(at, sentMs) {
            try { globalThis.sessionStorage?.removeItem('pos.payAt'); } catch (e) { /* ⓘ */ }
            if (! urls.timing) return;
            const r = (v) => Math.max(0, Math.round(Number(v) || 0));
            this.$nextTick(() => {
                const body = { total: r(Date.now() - at), alive: 0, ttfb: r(sentMs), download: 0, dom: r(Date.now() - at - sentMs), load: 0, redirect: 0 };
                fetch(urls.timing, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': urls.csrf || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' }, body: JSON.stringify(body) }).catch(() => {});
            });
        },

        /** নেট নেই — বিলটা রাখা, নতুন চাবি, কাউন্টার খালি */
        keepOffline(form) {
            const r = queueBill(globalThis.localStorage, form, { total: this.total, lines: this.lines.length });
            if (r.hasFiles) {
                window.alert(texts.offNoFiles || '');

                return;
            }
            if (! r.saved) {
                window.alert(texts.offNoRoom || '');

                return;
            }
            // ⭐ অস্থায়ী রসিদ — নম্বর ছাড়া, "অস্থায়ী" লেখা; বিল রাখার আগের সারি থেকে ([[offlineSlipHtml()]])
            const slip = offlineSlipHtml({
                company: urls.companyName || document.title || '',
                lines: this.lines.map((l) => ({ name: l.name, qty: l.qty, total: this.lineTotal(l) })),
                total: this.total,
                key: r.saved && r.saved.key ? r.saved.key : '',
                at: new Date(),
                t: { provisional: texts.offSlipMark || '', ref: texts.offSlipRef || '', total: texts.offSlipTotal || '', note: texts.offSlipNote || '' },
                nonce: document.querySelector('script[nonce]')?.nonce || '',
            });
            freshKey(form);
            this.resetBill();
            this.paintOffline();
            if (window.confirm((texts.offKept || '').replace(':n', String(counts(globalThis.localStorage).waiting)) + '\n\n' + (texts.offSlipAsk || ''))) {
                printSlip(slip, document);
            }
        },

        /** নেট ফিরলে অপেক্ষার বিল পাঠানো — একবারে একটাই চলে */
        async sendOffline() {
            // ⓘ চিপ প্রতিবার আবার আঁকা — উপরের পট্টি নিজে আঁকা হলে বাইরের জিনিস মুছে যায় (ডেমোতে দেখা)
            this.paintOffline();
            if (this.offSending || counts(globalThis.localStorage).waiting === 0) return;
            this.offSending = true;
            try {
                if (urls.alive && ! (await reachable(urls.alive, { ms: 2500 }))) return;
                const csrf = urls.csrf || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await sendQueue(globalThis.localStorage, { csrf });
                this.offStopped = res.stopped || '';
            } finally {
                this.offSending = false;
                this.paintOffline();
            }
        },

        offSending: false,
        offStopped: '',

        /** উপরের পট্টিতে "অপেক্ষায় N · ফেরানো M" — চাপলে ফেরানো বিলের কারণ, হাতে মোছা */
        paintOffline() {
            const net = document.querySelector('[data-pos-net]');
            if (! net) return;
            let badge = document.querySelector('[data-pos-offq]');
            const c = counts(globalThis.localStorage);
            if (c.waiting === 0 && c.failed === 0) {
                badge?.remove();

                return;
            }
            if (! badge) {
                badge = document.createElement('button');
                badge.type = 'button';
                badge.className = 'pos-top-chip is-offq';
                badge.setAttribute('data-pos-offq', '');
                badge.addEventListener('click', () => this.showOffline());
                net.insertAdjacentElement('afterend', badge);
            }
            const parts = [];
            if (c.waiting > 0) parts.push((texts.offWaiting || '').replace(':n', String(c.waiting)));
            if (c.failed > 0) parts.push((texts.offFailed || '').replace(':n', String(c.failed)));
            if (this.offStopped === 'session') parts.push(texts.offSession || '');
            badge.textContent = parts.join(' · ');
        },

        /** ফেরানো বিলগুলো — কারণসহ; প্রতিটা দেখে মোছা */
        showOffline() {
            const store = globalThis.localStorage;
            const failed = readQueue(store).filter((b) => b.state === 'failed');
            if (failed.length === 0) {
                this.sendOffline();

                return;
            }
            for (const b of failed) {
                const at = new Date(b.at);
                const when = String(at.getHours()).padStart(2, '0') + ':' + String(at.getMinutes()).padStart(2, '0');
                const msg = (texts.offFailedOne || '').replace(':time', when).replace(':total', taka(Number(b.total) || 0)).replace(':why', b.error || '—');
                if (window.confirm(msg)) dropBill(store, b.key);
            }
            this.paintOffline();
        },

        /** বিল খালি — "সব মুছুন"-এর একই কাজ, প্রশ্ন ছাড়া (রাখা বা পাঠানো বিলের পরে) */
        resetBill() {
            this.lines = [];
            this.paid = '';
            this.billDiscInput = '';
            this.chargeInput = '';
            this.chargeNote = '';
            this.useTender('cash');
            this.cbReset();
            this.rxReset();
            this.rxDoctorId = '';
            this.billSource = 'walkin';
            this.fulfil = 'pickup';
            this.deliverTo = '';
            this.deliverPhone = '';
            this.creditDue = '';
            this.clearGift();
        },

        /**
         * Esc — কেবল পিছিয়ে আসা: খোঁজার লেখা, খোলা প্যানেল, পপআপ। ⛔ বিল কখনো মোছে না (মালিক, ২২ ডিসেম্বর ২০২৬: আন্তর্জাতিক POS-এর
         *   মতো — মানুষ দুবার Esc চাপেন, আর আগে শেষ Esc-এর প্রশ্নের "হ্যাঁ" ছিল Enter-এ, তাই বিল মুছে যেত)। বিল মোছা Ctrl+Del-এ ([[clearAll()]])।
         */
        escape() {
            if (this.clearAsking) {
                this.clearAsking = false;

                return;
            }
            if (this.done !== null) {
                this.closeDone();

                return;
            }
            if (this.s10.open) {
                this.closeS10();

                return;
            }
            if (this.tradeOpen) {
                this.tradeOpen = false;

                return;
            }
            if (this.meOpen) {
                this.meOpen = false;

                return;
            }
            if (this.custOpen) {
                this.custOpen = false;

                return;
            }

            if (this.tp.open || this.docOpen) {
                this.tp.open = false;
                this.docOpen = false;

                return;
            }

            if (this.term) {
                this.term = '';

                return;
            }

            if (this.helping || this.returning || this.heldOpen || this.picking || this.depositing || this.checking || this.xOpen || this.voiding !== null || this.weighing || this.couponOpen || this.pieceOpen
                || this.editAt !== null || this.menuAt !== null) {
                this.closePanels();

                return;
            }

            // ⓘ ছাঁকনি আগে, তারপর পণ্যের পপআপ — শেষে বিল (নমুনা s1b/s7: "Esc বন্ধ")
            if (this.filterOpen) {
                this.filterOpen = false;

                return;
            }

            if (this.popOpen) {
                this.closePop();
            }
        },

        /** ⓘ বিল মোছার প্রশ্ন খোলা — পাতার নিজের ছোট জানালা; Enter-এ "হ্যাঁ" নয় (ব্রাউজারের confirm-এ OK থাকত Enter-এ) */
        clearAsking: false,
        // ⓘ "রাখুন" বোতামে চোখ — প্রশ্ন খুললেই (CSP-Alpine তীর-ফাংশন পড়ে না, তাই পর্দার x-effect এখানে ডাকে)
        focusKeepWhenAsking(el) {
            if (this.clearAsking) {
                this.$nextTick(function () { el.focus(); });
            }
        },

        /** ⭐ "সব মুছুন" — বারকোডের ডানের বোতাম আর Ctrl+Del: জিজ্ঞেস করে পুরো বিল খালি; উত্তর মাউসে বা Y/N-এ */
        clearAll() {
            if (this.lines.length > 0) {
                this.clearAsking = true;
            }
        },

        /** ⓘ "হ্যাঁ, মুছুন" — জানালার বোতাম বা Y */
        confirmClear() {
            this.clearAsking = false;
            this.resetBill();
        },

        /** ⓘ বিল মোছার জানালা খোলা থাকলে Y = মুছুন, N = রাখুন; Enter কিছুই করে না */
        clearKey(event) {
            if (!this.clearAsking) {
                return;
            }
            const k = String(event.key || '').toLowerCase();
            if (k === 'y') {
                event.preventDefault();
                this.confirmClear();
            } else if (k === 'n') {
                event.preventDefault();
                this.clearAsking = false;
            } else if (k === 'enter') {
                event.preventDefault();
            }
        },

        /** ⓘ সব মুছুন = আগের রোগীর ডাক্তার, নাম আর প্রেসক্রিপশনের ছবিও যায় — পরের গ্রাহকের বিলে আগেরজনের কাগজ না ঢোকে */
        rxReset() {
            this.rxDoctor = '';
            this.rxPatient = '';
            this.rxPhoto = false;
            this.rxPhotoName = '';
            const root = this.$root;
            if (! root) return;
            const photo = root.querySelector('input[name="rx_photo"]');
            if (photo) photo.value = '';
            const patient = root.querySelector('input[name="rx[patient]"]');
            if (patient) patient.value = '';
        },

        /*
         * ⭐ ম্যানেজারের মোবাইলে অনুমোদন — অপেক্ষার ফিতা (নমুনা v2 অমিল ৯৪, মালিক ১৭ ডিসেম্বর ২০২৬)।
         * ⓘ অনুরোধ জন্মানোর মুহূর্তেই সইকারীর ফোনে খবর গেছে ([[ApprovalEngine::tellSigners()]]); এখানে কেবল দেখা —
         *   ৩ সেকেন্ড পরপর, ৫ মিনিট পর্যন্ত। সই হলে "F9 চাপুন", ফেরত দিলে কারণ, বিল পাকা হয়ে গেলে নম্বর।
         */
        apState: 'waiting',
        apText: '',
        apStarted: 0,

        watchApproval(url) {
            if (! url) {
                return;
            }
            this.apStarted = Date.now();
            this.apText = texts.apWaiting || '';
            const tick = async () => {
                let body = null;
                try {
                    const r = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    body = r.ok ? await r.json() : null;
                } catch {
                    body = null;
                }
                const secs = Math.floor((Date.now() - this.apStarted) / 1000);
                const clock = Math.floor(secs / 60) + ':' + String(secs % 60).padStart(2, '0');
                const state = body ? body.state : this.apState;
                this.apState = state;
                if (state === 'waiting') {
                    const who = body && body.signers && body.signers.length ? body.signers.join(', ') : '';
                    this.apText = (texts.apWaitingTo || '').replace(':who', who).replace(':t', clock);
                } else if (state === 'ready') {
                    this.apText = texts.apReady || '';
                    return;
                } else if (state === 'done') {
                    this.apText = body.text || '';
                    return;
                } else if (state === 'rejected') {
                    this.apText = (texts.apRejected || '') + (body && body.text ? ' — ' + body.text : '');
                    return;
                }
                if (secs < 300) {
                    setTimeout(tick, 3000);
                } else {
                    this.apState = 'late';
                    this.apText = texts.apLate || '';
                }
            };
            tick();
        },

        toggleHeld() {
            this.heldOpen = ! this.heldOpen;
        },

        /** Ctrl+H — না-দেখে গুনে বন্ধের পর্দা ([[CounterDeskController::closing()]]) */
        closeShift() {
            if (urls.close) window.location.assign(urls.close);
        },

        /** F10 — এই শিফটে আমার শেষ পোস্ট হওয়া বিল আবার ছাপা (80mm); F12 — সেই বিলটা খোলা। দুটোই নতুন ট্যাবে, কাউন্টার থাকে। */
        printLast() {
            // ⭐ এই পাতাতেই ছাপা, নতুন ট্যাব নয় (মালিক, ২১ ডিসেম্বর ২০২৬; [[print-frame.js]]); দ্রুত পথে এই বিলের ঠিকানা ([[afterFastSale()]])
            if (urls.lastPrint) printInFrame(urls.lastPrint);
        },

        openLast() {
            if (urls.lastShow) window.open(urls.lastShow, '_blank', 'noopener');
        },

        /*
         * ⭐ নমুনার চাবির সারি (s1/s3/s4, ১৮ ডিসেম্বর ২০২৬) — "আরও ▾" মেনু আর গ্যাজেটের নতুন চাবি।
         * ⓘ পাতার ঠিকানা Blade থেকে আসে (চাবি না থাকলে বোতামই নিভে থাকে); পিসের নম্বর বিলের শেষ পিস থেকে।
         */
        moreOpen: false,

        toggleMore() {
            this.moreOpen = !this.moreOpen;
        },

        /** বিলের শেষ নম্বর-রাখা পিস (IMEI-1 না থাকলে সিরিয়াল), না থাকলে '' */
        get lastPieceNo() {
            for (let i = this.lines.length - 1; i >= 0; i--) {
                const pieces = this.lines[i].serials || [];
                if (pieces.length > 0) return String(pieces[pieces.length - 1].number || '');
            }

            return '';
        },

        /** Alt+H — পিসের ইতিহাস (মজুদের সিরিয়াল খাতা), নতুন ট্যাবে; Alt+R — ওয়ারেন্টির খাতা, সেখান থেকে মেরামতের টিকিট */
        openPieceBook(url, key) {
            if (!url) return;
            const no = this.lastPieceNo;
            window.open(no ? url + (url.includes('?') ? '&' : '?') + key + '=' + encodeURIComponent(no) : url, '_blank', 'noopener');
        },

        /** Alt+E — কিস্তি: পরিশোধে EMI বাছা (প্ল্যান না থাকলে কিছুই নয়) */
        emiKey() {
            if (this.mode === 'sale' && this.hasEmi && this.lines.length > 0) this.chooseGroup('emi');
        },

        /** Alt+C অবস্থার যাচাই · Alt+N NEIR — পুরনো ফোনের ঘরের যাচাইয়ের টিক (বদলে বাঁয়ের কলামে) */
        focusTradeCheck(which) {
            if (this.mode === 'sale') return;
            if (this.mode === 'swap') {
                document.querySelector('.pos-swap .pos-ck button')?.focus();
                return;
            }
            // ⓘ পুরনো কেনায় Alt+C = ১২টা অবস্থার প্রশ্নের প্রথমটা (নমুনা s4); Alt+N = NEIR-এর টিক
            if (which !== 'neir') {
                setTimeout(() => document.querySelector('.pos-buy .pos-ck button')?.focus(), 60);

                return;
            }
            const box = '.pos-buy';
            const at = which === 'neir' ? 2 : 0;
            setTimeout(() => document.querySelectorAll(box + ' .pos-trade-checks input')[at]?.focus(), 60);
        },

        /** F4 — শেষ সারির "দাম বদল" ট্যাব, ছাড়ের ঘরে (নমুনা s2b: দাম আর ছাড় সারির সম্পাদনায়, অনুমোদন লাগে) */
        focusDiscount() {
            if (this.lines.length === 0) return;

            this.openEdit(this.lines.length - 1, 'price');
            this.$nextTick?.(() => setTimeout(() => document.getElementById('pos-edit-disc')?.focus(), 60));
        },

        /** MRP মোট — ছাড়ের আগে */
        get grossSum() {
            return this.lines.reduce((sum, l) => sum + this.lineBase(l), 0);
        },

        /** ছাড়ের মোট — প্রতি সারিতে সারির চেয়ে বেশি নয় */
        get discountSum() {
            return this.grossSum - this.lineSum;
        },

        /**
         * বিলের পাদটীকা — কয় সারি, মোট কয়টা।
         * ⛔ ওজনের সারি (১.২৫০ কেজি) পিসে যোগ হয় না — সেটা এক প্যাকেট গোনা হয়; নইলে "৩ পিস + ১.২৫ কেজি = মোট ৪.২৫" (গেট ১০ ডিসেম্বর ২০২৬)
         */
        get pieces() {
            return this.lines.reduce((sum, l) => sum + (l.weighed ? 1 : (Number(l.qty) || 0)), 0);
        },

        get change() {
            return Math.max(0, (Number(this.paid) || 0) - this.total);
        },

        /*
         * ⭐ ফেরত দিন — বিলের হিসাবের বাক্সে, "মোট দেয়"-এর নিচে (মালিক, ২০ ডিসেম্বর ২০২৬): নগদ জমা, তারপর সবচেয়ে বড় লেখায় ফেরত।
         *   ভাগে পরিশোধে নগদের ভাগ কত লাগত তাও ([[pos-change.js]] cashChange — সার্ভারের একই নিয়ম)।
         */
        get cashTender() {
            return cashChange({ total: this.total, paid: this.paid, payments: this.payments });
        },

        get changeDue() {
            return this.cashTender.change;
        },

        get cashGiven() {
            return this.cashTender.given;
        },

        get cashPartText() {
            return this.cashTender.split ? String(texts.cashPart || '').replace(':amount', '৳' + taka(this.cashTender.part)) : '';
        },

        /** বিল শেষের পর্দা বন্ধ — পরের ক্রেতার জন্য খোঁজার ঘরে */
        closeDone() {
            this.done = null;
            this.$nextTick?.(() => this.$refs.search?.focus());
        },

        get doneChange() {
            return this.done ? '৳' + taka(Number(this.done.change) || 0) : '';
        },

        get doneBill() {
            return this.done ? String(this.done.bill_no || '') : '';
        },

        /*
         * ভাগ করে দেওয়া শুরু — প্রথম সারিতে পুরো টাকাটাই।
         *
         * খালি সারি দিয়ে শুরু করলে ক্যাশিয়ারকে দুইবার টাইপ
         * করতে হত: একবার মোট, একবার প্রথম ভাগ। পুরোটা বসিয়ে
         * দিলে তিনি কেবল দ্বিতীয় সারিতে যতটা সরাতে চান
         * ততটুকুই লেখেন।
         */
        startSplit() {
            this.splitting = true;

            if (this.payments.length === 0) {
                this.payments = [
                    {method_id: '', amount: (this.paid || this.total.toFixed(2)), reference: ''},
                    {method_id: '', amount: '', reference: ''},
                ];
            }
        },

        get splitTotal() {
            return this.payments.reduce((sum, p) => sum + (Number(p.amount) || 0), 0);
        },

        needsReference(part) {
            const found = this.methods.find((m) => String(m.id) === String(part.method_id));

            return Boolean(found && found.needs_reference);
        },

        lineBase(line) {
            return (Number(line.qty) || 0) * (Number(line.rate) || 0);
        },

        /*
         * ছাড় বাদ দিয়ে লাইনের টাকা।
         *
         * ছাড় লাইনের চেয়ে বেশি হতে পারে না — সেবাটাও সেটা
         * আটকায়, কিন্তু পর্দায় ঋণাত্মক সংখ্যা দেখানো মানে
         * ক্রেতাকে ভুল মোট দেখানো, আর সেটা সংশোধনের আগেই
         * বলা হয়ে যায়।
         */
        lineTotal(line) {
            const base = this.lineBase(line);
            const off = Math.min((Number(line.discount) || 0) + this.offerWorth(line) + this.couponWorth(line), base);

            return base - off;
        },

        /*
         * ⭐ পয়সা মেলানোর অঙ্কটা মোটের ভিতরে — ২৩ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ মালিক: *"সুইচ দাও রাউন্ডিং এর জন্য"*। ⚠️ ঋণাত্মকও বৈধ —
         * কাজটাই দুই দিকে মেলানো (৯৯.৬০ → ১০০, আবার ১০০.৪০ → ১০০)।
         *
         * ⛔ সংখ্যাটা এখানে কেবল **চোখের জন্য**: আসল মোট সার্ভারে আবার
         * কষা হয় ([[SalesInvoiceService::replaceLines]])। ⓘ তাই দুইটা
         * আলাদা হলে ক্যাশিয়ার যা দেখেছেন আর খাতায় যা বসেছে তার তফাত
         * হত — আর ঐ জোড়াটা একটা পরীক্ষা ধরে রাখে।
         */
        get lineSum() {
            return this.lines.reduce((sum, l) => sum + this.lineTotal(l), 0);
        },

        /* সার্ভারে চিহ্নসহ একটাই সংখ্যা যায় — দুইটা ঘর কেবল চোখের */
        /*
         * ⭐ রাউন্ডিং নিজে থেকে (মালিক, ১৯ ডিসেম্বর ২০২৬): ৫০ পয়সা বা বেশি হলে ওপরের টাকায়, কম হলে নিচে।
         * ⓘ হাতের +/− নেই — বাড়তি কমাতে চাইলে বিলের ছাড়। হিসাব পয়সায়, float-এর ভুল এড়াতে।
         */
        /*
         * ⭐ দামের বাইরের ভ্যাট (লাইভ-পূর্ব রিভিউ, ২০ ডিসেম্বর ২০২৬) — বিলের নিয়মে: সারির নিট (পয়েন্ট আর বান্ডল সারিতে
         * ভাগ হয়ে ছাড় হয়, তাই অনুপাতে বাদ) × হার, সারিপ্রতি পয়সায় গোল। ⓘ খাতার হিসাবই চূড়ান্ত — রাউন্ডিং সার্ভার কষে।
         */
        get vatTaka() {
            const sum = this.lineSum;
            const off = this.pointsTaka + this.bundleTaka;
            let paisa = 0;
            for (const l of this.lines) {
                const rate = Number(l.vat) || 0;
                if (rate <= 0) continue;
                const net = this.lineTotal(l);
                const share = sum > 0 ? off * net / sum : 0;
                paisa += Math.round(Math.max(0, net - share) * rate);
            }

            return paisa / 100;
        },

        /* ⓘ রাউন্ডিং চালানের মোটে — বদল আর গিফট পরিশোধ, মোট কমায় না (খাতাও তাই কষে: [[SalesInvoiceService::wholeTaka()]]) */
        get roundingValue() {
            const base = this.lineSum - this.pointsTaka - this.bundleTaka + this.vatTaka + this.chargeTaka;
            const paisa = Math.round(base * 100);
            const off = Math.round(paisa / 100) * 100 - paisa;

            return off / 100;
        },

        get rounding() {
            return roundingOn ? this.roundingValue : 0;
        },

        get total() {
            // ⓘ পয়সায় গোল — float-এর 100.00000000000001 যেন "বাকি" বা তুলনায় না ঢোকে
            const t = this.lineSum - this.pointsTaka - this.bundleTaka + this.vatTaka + this.chargeTaka + this.rounding - this.tradeCredit - this.giftCredit;

            return Math.round(t * 100) / 100;
        },

        /*
         * ⭐ বান্ডল/কম্বো (Retail, ১৮ ডিসেম্বর ২০২৬) — কার্টে যে বান্ডল খাটে তার চিপ; চাপলে বিল থেকে বাদ।
         * ⓘ অঙ্ক কেবল চোখের — সার্ভার নিজে আবার দেখে, সারিতে ভাগ করে বসায় ([[CounterOffers::bundleQuote()]])।
         */
        bundleChoices: [],
        bundlesChosen: [],

        /** ⭐ "লাগিয়ে দেওয়া — সারি n-এর ফোনে" — বাছা কম্বোর আনুষাঙ্গিক যে ফোনে লাগে (নমুনা v2 অমিল ২৯); না হলে '' */
        fittedTo(line) {
            for (const b of this.bundleChoices) {
                if (! this.bundlesChosen.includes(b.id)) {
                    continue;
                }
                const pair = (b.fit || []).find(([a]) => a === line.id);
                const at = pair ? this.lines.findIndex((l) => l.id === pair[1]) : -1;
                if (at >= 0) {
                    return (texts.fittedTo || '').replace(':n', String(at + 1));
                }
            }

            return '';
        },

        get bundleTaka() {
            return this.bundleChoices
                .filter((b) => this.bundlesChosen.includes(b.id))
                .reduce((sum, b) => sum + (Number(b.worth) || 0), 0);
        },

        get hasBundles() {
            return this.bundleChoices.length > 0;
        },

        isBundleOn(bundle) {
            return this.bundlesChosen.includes(bundle.id);
        },

        toggleBundle(bundle) {
            this.bundlesChosen = this.isBundleOn(bundle)
                ? this.bundlesChosen.filter((id) => id !== bundle.id)
                : [...this.bundlesChosen, bundle.id];
        },

        bundleLabel(bundle) {
            return bundle.name + ' −৳' + taka(bundle.worth);
        },

        /*
         * ⭐ পয়েন্টে দেওয়া — নমুনার "1,240 পয়েন্ট = ৳124"। টাকাটা সার্ভারে সারিগুলোতে ভাগ হয়ে ছাড়ে যায়
         * ([[CounterOffers::spreadPoints()]]); এখানে কেবল মোট থেকে বাদ, ব্যালান্স আর বিলের চেয়ে বেশি নয়।
         */
        pointsInfo: null,
        pointsInput: '',

        get pointsRate() {
            const p = this.pointsInfo ? Number(this.pointsInfo.points) : 0;

            return p > 0 ? Number(this.pointsInfo.worth) / p : 0;
        },

        /** ⓘ পর্দার শর্ত getter-এ — Alpine CSP বাঁধনে `Number()` ডাকা যায় না (NoAlpineBindingCallsAGlobalTest) */
        get pointsCanSpend() {
            return this.pointsInfo !== null && Number(this.pointsInfo.points) > 0;
        },

        get pointsWillEarn() {
            return this.pointsInfo !== null && Number(this.pointsInfo.earn) > 0;
        },

        // ⛔ এক্সট্রা ছাড় সীমা ছাড়িয়েছে — এই বিলে পয়েন্ট নেই (১৫ ডিসেম্বর ২০২৬)
        get pointsBlocked() {
            return this.pointsInfo !== null && this.pointsInfo.over_cap === true;
        },

        get pointsTaka() {
            const asked = Math.min(Number(this.pointsInput) || 0, this.pointsInfo ? Number(this.pointsInfo.points) || 0 : 0);

            // ⓘ বান্ডলের পরে যা থাকে তার বেশি নয় — নইলে মোট শূন্যের নিচে নামে
            return Math.min(Math.round(asked * this.pointsRate * 100) / 100, Math.max(0, this.lineSum - this.bundleTaka));
        },

        /*
         * ⭐ বিলের হিসাবের বাক্স (নমুনা v3, মালিক ১৭ ডিসেম্বর) — কেবল দেখানো; হিসাব আগের getter-গুলোই।
         * গিফট কার্ড আর পয়েন্ট পরিশোধের মতো: "মোট দেয়" কমায় না, "বাকি দিতে হবে" (= total) কমায়।
         */
        pointsOpen: false,
        bundlesOpen: false,
        custDue: 0,

        get discountOnly() {
            return Math.max(0, this.discountSum - this.offersOff);
        },

        get billDue() {
            return this.total + this.giftCredit + this.pointsTaka;
        },

        get collected() {
            if (this.payments.length > 0) {
                return this.payments.reduce((sum, p) => sum + (Number(p.amount) || 0), 0);
            }

            return Math.min(Number(this.paid) || 0, Math.max(0, this.total));
        },

        get paidIn() {
            return this.collected + this.giftCredit + this.pointsTaka;
        },

        get billLeft() {
            return Math.max(0, Math.round((this.total - this.collected) * 100) / 100);
        },

        get totalOwed() {
            return this.custDue + this.billLeft;
        },

        get bsLinesText() {
            return String(texts.bsLines || '').replace(':n', String(this.lines.length));
        },

        get bsVatSaveText() {
            const vat = this.split ? taka(this.split.vat) : '—';

            return String(texts.bsVatSave || '').replace(':vat', vat).replace(':save', taka(this.saving));
        },

        // ── নমুনা v3-এর হুবহু ঘর (মালিক, ১৭ ডিসেম্বর: "১০০% মিলাইবা") ──
        billDiscInput: '',
        /* ⭐ খরচ — গ্রাহকের বিলে যোগ (ডেলিভারি, সার্ভিস চার্জ …): "টাকা বা %", কারণসহ; সার্ভারে `freight_charge` (মালিক, ১৯ ডিসেম্বর ২০২৬) */
        chargeInput: '',
        chargeNote: '',
        chargeDraft: '',
        chargeNoteDraft: '',

        get chargeTaka() {
            const raw = String(this.chargeInput || '').trim();
            if (raw === '' || this.lines.length === 0) return 0;
            const pct = raw.endsWith('%');
            // ⓘ "1,000" — কমা বাদ, বিলের ছাড়ের মতোই
            const n = Number(raw.replace('%', '').replace(/,/g, '').trim());
            if (! Number.isFinite(n) || n <= 0) return 0;
            const t = pct ? (this.lineSum * n) / 100 : n;

            return Math.round(t * 100) / 100;
        },

        bsChargeOk() {
            this.chargeInput = this.chargeDraft;
            this.chargeNote = this.chargeNoteDraft;
            this.bsClose();
        },


        /** বিলের ছাড় — "500" টাকা বা "5%"; সারির ভাগে পয়সায় ছড়ায় (অফারের পরের টাকা ধরে), শেষ সারি বাকিটা নেয়। অনুমোদন সার্ভারে আগের মতো। */
        applyBillDiscount() {
            const raw = String(this.billDiscInput || '').trim();
            const rows = this.lines.filter((l) => ! l.void);
            const bases = rows.map((l) => Math.max(0, Math.round((this.lineBase(l) - this.offerOff(l)) * 100)));
            const all = bases.reduce((a, b) => a + b, 0);
            if (all <= 0) return;
            let want = 0;
            if (raw !== '') {
                const pct = raw.endsWith('%');
                const n = Number(raw.replace('%', '').replace(/,/g, '')) || 0;
                want = Math.min(all, Math.max(0, Math.round(pct ? all * n / 100 : n * 100)));
            }
            let left = want;
            rows.forEach((l, k) => {
                const share = k === rows.length - 1 ? left : Math.floor(want * bases[k] / all);
                left -= share;
                l.discount = share > 0 ? (share / 100).toFixed(2) : '';
            });
        },

        bsMinus(v) {
            return v > 0 ? '−৳' + taka(v) : '—';
        },

        bsSigned(v) {
            return v === 0 ? '—' : (v > 0 ? '+৳' : '−৳') + taka(Math.abs(v));
        },

        get bsOfferText() {
            return this.offerLines > 0 ? String(texts.bsOfferLines || '').replace(':n', String(this.offerLines)) : '';
        },

        get bsGiftNote() {
            if (this.giftCredit <= 0) return this.giftMsg || '';

            return String(texts.bsGiftNote || '').replace(':had', taka(this.giftBalance)).replace(':took', taka(this.giftCredit)).replace(':rest', taka(Math.max(0, this.giftBalance - this.giftCredit)));
        },

        get bsPointsNote() {
            const have = this.pointsInfo ? Number(this.pointsInfo.points) || 0 : 0;
            const used = Math.min(Number(this.pointsInput) || 0, have);

            return String(texts.bsPointsNote || '').replace(':p', String(have)).replace(':r', taka(this.pointsRate)).replace(':after', String(have - used));
        },

        /* ⭐ বিলের বাক্সের পপআপ (মালিক, ১৯ ডিসেম্বর ২০২৬) — সারিতে চাপলে খোলে, OK দিলে অঙ্ক বাক্সে বসে */
        bsDlg: '',
        bsDiscDraft: '',
        giftPin: '',
        ptsPhone: '',
        ptsOtp: '',
        ptsSent: false,
        ptsFor: '',
        ptsBusy: false,
        ptsMsg: '',

        get ptsOk() {
            // ⓘ কোডের সুইচ বন্ধ (শুরুতে তাই) — ক্যাশিয়ার নিজেই ভাঙান
            if (! this.features.points_otp) return true;

            return this.ptsFor !== '' && this.ptsFor === String(this.custId || '');
        },

        get bsDlgTitle() {
            return ({ disc: texts.bsDlgDisc, chg: texts.bsDlgChg, gift: texts.bsDlgGift, pts: texts.bsDlgPts })[this.bsDlg] || '';
        },

        bsOpen(kind) {
            if (kind === 'gift' && !this.giftUsable) return;
            this.bsDlg = kind;
            if (kind === 'disc') this.bsDiscDraft = this.billDiscInput;
            if (kind === 'chg') {
                this.chargeDraft = this.chargeInput;
                this.chargeNoteDraft = this.chargeNote;
            }
            if (kind === 'pts') {
                this.ptsMsg = '';
                if (! this.ptsOk) {
                    this.ptsPhone = this.custPhone || '';
                    this.ptsOtp = '';
                    this.ptsSent = false;
                }
            }
        },

        bsClose() {
            this.bsDlg = '';
        },

        bsDiscOk() {
            // ⛔ বিলের ছাড় আগেও ফাঁকা, এখনও ফাঁকা — সারির হাতের ছাড় মুছে দেবে না
            const was = String(this.billDiscInput || '').trim();
            this.billDiscInput = this.bsDiscDraft;
            if (was !== '' || String(this.bsDiscDraft || '').trim() !== '') this.applyBillDiscount();
            this.bsClose();
        },

        bsLineDisc() {
            this.bsClose();
            this.focusDiscount();
        },

        async bsGiftOk() {
            await this.checkGift();
            if (this.giftCredit > 0) this.bsClose();
        },

        bsGiftClear() {
            this.clearGift();
        },

        async ptsPost(url, body) {
            const r = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': urls.csrf || '', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(Object.assign({ _branch: branchStamp(), customer_id: String(this.custId || '') }, body)),
            });

            return r.json().catch(() => ({}));
        },

        async ptsSendOtp() {
            if (! urls.pointsOtp || this.ptsBusy) return;
            this.ptsBusy = true;
            this.ptsMsg = '';
            try {
                const j = await this.ptsPost(urls.pointsOtp, { phone: String(this.ptsPhone || '').trim() });
                this.ptsSent = !! j.ok;
                this.ptsMsg = j.message || '';
            } catch (e) {
                this.ptsMsg = texts.giftFail || '';
            }
            this.ptsBusy = false;
        },

        async ptsCheckOtp() {
            if (! urls.pointsVerify || this.ptsBusy) return;
            this.ptsBusy = true;
            this.ptsMsg = '';
            try {
                const j = await this.ptsPost(urls.pointsVerify, { code: String(this.ptsOtp || '').trim() });
                if (j.ok) {
                    this.ptsFor = String(this.custId || '');
                    this.pointsAll();
                }
                this.ptsMsg = j.message || '';
            } catch (e) {
                this.ptsMsg = texts.giftFail || '';
            }
            this.ptsBusy = false;
        },

        pointsAll() {
            this.pointsInput = this.pointsInfo ? String(this.pointsInfo.points) : '';
        },

        get bsPaidText() {
            const parts = [];
            if (this.giftCredit > 0) parts.push((texts.bsGiftShort || '') + ' ৳' + taka(this.giftCredit));
            if (this.pointsTaka > 0) parts.push((texts.bsPointsShort || '') + ' ৳' + taka(this.pointsTaka));
            this.payments.forEach((p) => { if (Number(p.amount) > 0) parts.push(this.partLabel(p) + ' ৳' + taka(Number(p.amount))); });
            if (this.payments.length === 0 && this.collected > 0) parts.push(((texts.tpTitles || {}).cash || '') + ' ৳' + taka(this.collected));

            return parts.join(' + ');
        },

        get bsPointsHaveText() {
            return String(texts.bsPointsHave || '').replace(':p', this.pointsInfo ? String(this.pointsInfo.points) : '0');
        },

        money(v) {
            return taka(v);
        },

        qty(v) {
            return String(Number(v || 0));
        },
    };
}
