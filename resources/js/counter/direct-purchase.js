/**
 * কাউন্টারে সরাসরি ক্রয় — পর্দার পুরো যুক্তি।
 *
 * ── ⭐ কেন ফাইলে, ব্লেডের ভিতরে নয় — ১৮ সেপ্টেম্বর ২০২৬ ───────────────
 * নিরীক্ষার ধাপ ৪.১। ব্লেড ফাইলটা ছিল ৩,৭৩৫ লাইন, তার ভিতরে ১,৩৪৭ লাইন JS।
 *
 * ⚠️ বিক্রয়ের কাউন্টারের সাথে এর যুক্তি প্রায় এক, আর নিরীক্ষায় দেখা
 * গেছে **একই বাগ চার জায়গায়** পাওয়া গেছে (কমিট 9197153)। ⓘ দুইটা এখন
 * পাশাপাশি ফাইলে ([[direct-sale.js]]), তাই মিলটা অন্তত **দেখা যায়** —
 * আগে দুই ব্লেডের দুই প্রান্তে লুকানো ছিল।
 *
 * ⛔ এখনো এক করা হয়নি, আর সেটা ইচ্ছাকৃত: দুইটা পর্দাই রোজ চলে, আর
 * এক ধাপে সব করলে ভাঙলে কারণ খুঁজে পাওয়া যেত না। ⭐ নিরীক্ষার নিজের
 * কথা: *"একবারে সব নয় — ছোট ছোট টুকরায় সরান।"*
 */

import { taka } from '../components/money.js'
import { reprice, wreprice } from '../pricing.js'

/*
 * সরাসরি ক্রয়ের পর্দা।
 *
 * দর নির্ধারণের অঙ্কটা এখানে লেখা নেই — window.abos.reprice
 * (resources/js/pricing.js) সেটা করে, আর ওটার নিজের ১৪টা
 * পরীক্ষা আছে। Blade-এর ভেতরে লিখলে ওই অঙ্কটার কোনো পরীক্ষা
 * লেখা যেত না, অথচ সেটাই প্রতিটা পণ্যের বিক্রয়মূল্য ঠিক করে।
 */
/** ⓘ ১৯২০-এর এক মাপের zoom (layouts/app-এর ছোট স্ক্রিপ্ট); না থাকলে ১ */
const pageZoom = () => parseFloat(document.documentElement.style.zoom) || 1;

export default function directPurchase({
    catalogue, vatEnabled, lastRatesUrl,
    depositMethods, moneyAccounts, carriers, packs, packDefaults, suppliers,
    paymentTermDefault, draftKey, hasErrors, accountCodes, texts, lotErrors, lotHint,
    unloadRate, unloadStart, unloadRequired,
}) {
    return {
        catalogue,
        vatEnabled,
        lastRatesUrl,
        busy: false,
        term: '',
        picked: null,
        entry: {},
        lines: [],
        paidNow: '',
        nextKey: 1,

        /* ── লট — কেবল লট ধরা পণ্যের সারিতে ─────────────────
           ⓘ সার্ভার কোনো সারির লট ফিরিয়ে দিলে বার্তাটা এখানে আসে,
           সারির ক্রম ধরে (`lines.{i}.batch_no`)।
           ⭐ ৫ অক্টোবর ২০২৬ থেকে খালি লট আটকায় না — সংরক্ষণে নিজে
           বসে, কাগজের তারিখে (`PurchaseLots`, মালিকের আদেশ)। `lotHint`
           পরের নম্বরটা কেবল দেখায় (`051026/01-LOT`), খরচ করে না। */
        lotErrors: lotErrors || {},
        lotHint: lotHint || '',

        /*
         * ⭐ পাঠানো কেন থামল — এক বাক্যে, পর্দার উপরে।
         *
         * ⛔ আগে `guard()` তিন জায়গায় চুপ করে থামত, আর কাউন্টারে
         * দাঁড়ানো মানুষটার কাছে তার মানে একটাই: **বোতাম চাপলে কিছুই
         * হয় না**। ⚠️ লট-এরটায় সারির নিচে একটা ছোট বার্তা বসত, কিন্তু
         * সারিটা স্ক্রলের বাইরে থাকলে সেটাও চোখে পড়ত না।
         *
         * ⓘ এটা নিরাপত্তা নয়, ভদ্রতা — তিনটা নিয়মই সার্ভারেও আছে
         * (`lines` required·min:1, `demandLots()`, `carrier_id`-এর
         * `Rule::requiredIf`)। ⭐ পর্দা কেবল আগেই বলে দেয়।
         */
        stopped: '',

        /* ⭐ কার্টে না ঢোকার কারণ — এন্ট্রির ঠিক নিচে (মালিক, ৩ অক্টোবর ২০২৬: "0 price e add hobe na") */
        entryError: '',

        /* সরবরাহকারীর আগের বকেয়া — সার্ভার থেকে আসে বাছাইয়ের
           মুহূর্তে ([[loadLastRates]])।

           ⓘ ঋণাত্মক মানে অগ্রিম, আর তখন পর্দার লেবেলটাই
           বদলে যায় — "আগের বকেয়া" নয়, "আগের অগ্রিম"। */
        previousDue: 0,

        /* ⭐ ক্রেডিট লিমিট আর "আর কত টাকার বিল করা যাবে" — সরবরাহকারী বাছলে আসে ([[loadLastRates]]; মালিক, ২৬ নভেম্বর ২০২৬)।
           ⓘ `creditRoom` null = সীমা নেই; ঋণাত্মক = লিমিট ছাড়িয়েছে। মাপ সার্ভারের (দেনা + বিল-না-আসা মাল)। */
        creditLimit: 0,
        creditRoom: null,

        /* ══ আনলোডিং বিল — পপআপ, পর্দার মাঝে (মালিক, ২৬ নভেম্বর ২০২৬, নমুনা v9) ══════════════
           ⓘ দুই রকম: `whole` — পুরো চালানে একটা অঙ্ক (খালি = কার্টন × দর, সার্ভার কার্টন ধরে ভাগ করে);
           `product` — প্রতিটা সারির কার্টনপ্রতি হার (`line.unload_rate`), অঙ্ক = হারগুলোর যোগফল।
           ⚠️ কার্টনের মাপ সার্ভারের হুবহু ([[UnloadingSplit::cartonFactors()]] → `catalogue[].carton`), তাই পর্দার ভাগ = খাতার ভাগ। */
        unloadRate: Number(unloadRate) || 0,
        unloadRequired: unloadRequired !== false,
        unloadOpen: false,
        unloadMode: (unloadStart && unloadStart.mode) || '',
        unloadSplit: (unloadStart && unloadStart.split === 'product') ? 'product' : 'whole',
        unloadAmount: (unloadStart && unloadStart.amount) || '',
        unloadAccountId: (unloadStart && unloadStart.account) || '',
        unloadContractorId: (unloadStart && unloadStart.contractor) || '',
        unloadReason: (unloadStart && unloadStart.reason) || '',
        /* ⭐ নগদে কাকে দিলেন — তালিকায় না থাকলে হাতে নাম (মালিক, ২৬ নভেম্বর ২০২৬) */
        unloadPayee: (unloadStart && unloadStart.payee) || '',
        unloadSame: '',
        unloadProblem: '',

        /* ── জমা ─────────────────────────────────────────────
           এক বিলের টাকা এক পথে যায় না — কিছু নগদ, বাকিটা চেকে
           বা bKash-এ। প্রতিটা সারি নিজের উপায় ও নিজের খাত নিয়ে
           বসে, আর সার্ভারে আলাদা পরিশোধ হয়। */
        deposits: [],
        depositMethods,
        /* ⚠️ খাতের ধরনটা `is_cash`/`is_bank` থেকে নেওয়া যায় না।

           মেপে দেখা গেছে বিকাশের খাতটা দুইটার কোনোটাই নয়, তাই
           ওই হিসাবে MFS-এর ছাঁকনি **একটাও খাত পেত না** আর
           নীরবে সব খাত দেখাত — অর্থাৎ ছাঁকনিটা ছিল, কাজ করত না।

           ⭐ আসল উত্তর মায়ের কোডে: ১১০১ নগদ · ১১০২ ব্যাংক ·
           ১১০৫ মোবাইল মানি। বিক্রয়ের দিকেও এভাবেই করা। */
        moneyAccounts,
        depositDraft: { methodId: '', accountId: '', amount: '', reference: '', refDate: '', narration: '', chargeAmount: '' },

        /* ── কে মালটা আনল ─────────────────────────────────
           তালিকাটা পক্ষের ধরন ধরে ছাঁকা (TRANSPORT), তাই এখানে
           কোনো প্রতিষ্ঠানের নাম লেখা নেই। */
        carriers,
        carrierId: '',
        carrierName: '',
        transportCost: '',
        vehicleNo: '',

        /* গোটা বিলের ছাড় — টাকায় বা শতাংশে (মালিকের সিদ্ধান্ত ক, ২৭ সেপ্টেম্বর ২০২৬)।
           ⓘ ছাড়টা সারিগুলোর খরচে ভাগ হয় — `billShares`, সার্ভারের
           [[DirectPurchaseService::spreadBillDiscount()]]-এর হুবহু। */
        billDiscount: '',
        billDiscountMode: 'amount',
        /* ⭐ বিক্রয়ের মতো এক ঘর — "500" টাকা, "2%" শতাংশ ([[readBillDiscount()]]); সার্ভারে আগের দুই ঘরই যায় */
        billDiscountText: '',
        driverName: '',

        /* এই সরবরাহকারীর কাছ থেকে কোন পণ্য গতবার কত দরে —
           পণ্যের আইডি ধরে। সরবরাহকারী বাছার সাথে সাথে একবারে
           আসে; সারি ধরে ধরে নয়, নাহলে বিশ লাইনের কার্টে বিশটা
           রাউন্ড-ট্রিপ হত আর কাউন্টারে সেটা টের পাওয়া যেত। */
        lastRates: {},
        supplierChosen: false,

        /* ══ অনেক পণ্য — পুরো পর্দার শীট (মালিকের ok, ৩০ নভেম্বর ২০২৬; নমুনা "ক্রয়-অনেক-পণ্য-শীট-নমুনা-৩০-নভেম্বর") ══
           ⓘ চালান হাতে উপর থেকে নিচে কেবল পরিমাণ লেখা — দর এই সরবরাহকারীর শেষ দর থেকে, বিক্রয়দর পণ্যের চলতি দাম থেকে।
           ⭐ "কার্টে দিন" না চাপা পর্যন্ত কাগজে কিছু বসে না; চাপলে প্রতিটা সারি **একই পথে** কার্টে যায় ([[addToCart()]]) —
           তাই দর ০, বিক্রয়দর, লট, প্যাক — সব পাহারা হুবহু খাটে। ⚠️ একটা সারি আটকালে শীট খোলা থাকে, কোনটা আটকাল তা লেখা। */
        manyOpen: false,
        manyRows: {},
        manyFilter: 'supplier',
        manySearch: '',
        manyError: '',

        /* ── প্যাকের তালিকা — পণ্যের আইডি ধরে ────────────────
           ⓘ উৎস `PackConversion::optionsFor`, আর সুইচটা
           `inventory.pack_entry_enabled`। ⚠️ লাইন-এডিটরও হুবহু
           এই ডাকটাই ব্যবহার করে; দুই পর্দায় দুই তালিকা হলে
           একই পণ্য এখানে বাক্সে আর বিলে পিসে লিখতে হত। */
        packs,

        /* ⭐ কোন প্যাকটা আগে থেকে বসবে — মালিকের বাছাই ("কাউন্টারে"),
           ধাপ ৫। ⓘ কিছু না বাছা থাকলে খালি, আর তখন সার্ভার পণ্যের নিজের
           একক ধরে — আজকের আচরণ হুবহু। */
        packDefaults: packDefaults || {},

        /* ── সরবরাহকারীর কার্ডের চারটা লাইন ────────────────
           ⓘ তথ্যগুলো আগেই ছিল, দেখানো হত না। ⚠️ আইডিটা
           স্ট্রিং করা হয়েছে ইচ্ছে করে: `<select>`-এর মান
           সবসময় স্ট্রিং, আর `===` মেলাতে গিয়ে একদিন
           কার্ডটা চিরকাল খালি থাকত। */
        suppliers,
        supplierId: '',

        /* ⓘ দুইটা তালিকার খোলা-বন্ধ — বিক্রয়ের কাউন্টারের মতো।
           ⚠️ `browsing` মানে "চিহ্নে চাপা হয়েছে", অর্থাৎ কিছু
           টাইপ না করলেও পুরো তালিকা দেখানো হবে। */
        supplierPickerOpen: false,
        supplierTerm: '',
        browsing: false,

        /*
         * ⭐ কার্টের যে সারিটা এখন উপরের বাক্সে খোলা — মালিক, ৩ অক্টোবর ২০২৬:
         * কার্টে লেখার ঘর নয়, সম্পাদনা (✎) চাপলে সারিটা উপরে ফেরে, আর বোতাম হয় "হালনাগাদ করুন"।
         * ⓘ `null` মানে নতুন সারি; নইলে সারির `key` — ক্রম নয়, কারণ মাঝের সারি মুছলে ক্রম সরে।
         */
        editingKey: null,

        /*
         * পণ্যটা বাছার সময় ক্রয়দর কত ছিল।
         *
         * ⓘ "বদলেছে" বলতে গেলে **কীসের তুলনায়** তা জানা লাগে।
         * ⚠️ পণ্যের `last_rate`-এর সাথে তুলনা করলে হত না: মানুষ
         * একবার দর বদলে প্রস্তাব ফিরিয়ে দিলে প্রতিটা কি-স্ট্রোকে
         * সে আবার জিজ্ঞেস করত।
         */
        lastKnownRate: '',

        /*
         * দাম বদলানোর প্রস্তাব — বসানো নয়, জিজ্ঞাসা।
         *
         * ⓘ `null` মানে কোনো প্রশ্ন নেই। ⚠️ মালিকের সিদ্ধান্ত:
         * *"জিজ্ঞেস করে বদলাবে"* — তাই এখানে কেবল প্রস্তাবটা
         * থাকে, আর বসে মানুষের এক চাপে।
         */
        priceAsk: null,

        /* ── দুইটা প্যানেল ──────────────────────────────────
           ⓘ দুইটাই বন্ধ অবস্থায় শুরু হয়, আর একসাথে দুইটাই খোলা
           থাকতে পারে — কেউ দরের তালিকা খুলে রেখে খরচের হিসাব
           দেখতে চাইলে বাধা দেওয়ার কারণ নেই। */
        /* ── কত দিনের বাকিতে ────────────────────────────────
           ⓘ তালিকাটা `mdm_payment_terms`-এর সারি। ⚠️ বাছাইটা
           নিজে সংরক্ষিত হয় না — তার ফল (`due_on`) হয়। */
        /* ⓘ ঘরটার একটাই মান: হয় দিনের সংখ্যা ('7'), হয় খালি
           ('নগদ'), নয় 'date' — আর শেষেরটা বাছলে ঘরটাই
           তারিখের ঘর হয়ে যায়। ⚠️ দুইটা আলাদা মান রাখলে
           আবার দুইটা বাক্স হয়ে যেত, শুধু চোখের আড়ালে। */
        /* ⓘ ঘরটার একটাই মান: `cash` · `credit:7` ·
           `month_end` · `fixed`। ⚠️ কোলনের পরের সংখ্যাটা কেবল
           `credit`-এ, আর সার্ভারে যায় কেবল কোলনের **আগের**
           অংশটা — দিনসংখ্যাটা তারিখ হয়ে যায়। */
        termChoice: paymentTermDefault,
        dueOn: '',

        chartOpen: false,
        depositOpen: false,
        transportOpen: false,
        noteOpen: false,
        shipmentOpen: false,

        /* ── খসড়া ────────────────────────────────────────────

           গাড়ি গেটে দাঁড়ানো, বিশ লাইন টাইপ করা — পর্দা হারানো
           মানে পুরোটা আবার। বিক্রয়ে এই ব্যবস্থা আগেই আছে, আর
           এখানে সেটার গড়নই নেওয়া হয়েছে, ওদের শেখা ভুলগুলোসহ।

           ⚠️ চাবিটা **ক্রয়ের নিজস্ব** — বিক্রয়েরটা থেকে আলাদা।
           এক চাবি হলে বিক্রয়ের কার্ট ক্রয়ের পর্দায় খুলত, আর
           কেউ না বুঝে সেটার উপরেই কিনতে বসতেন। */
        draftKey,
        draftFound: false,
        draftAt: '',

        /* সরবরাহকারী · গুদাম · বিল নম্বর — এগুলো Alpine-এর ঘরে
           নেই, সাধারণ DOM ঘর। তাই খসড়ায় বসানোর সময় পর্দা থেকেই
           পড়া হয়, আর ফেরানোর সময় পর্দাতেই লেখা হয়। */
        /* ⚠️ `$root`, `$el` নয়।

           `$el` মানে **যে এলিমেন্টের ভিতর থেকে ডাকা হয়েছে**।
           `init()`-এ ওটা ফর্ম, কিন্তু `@click="restoreDraft()"`
           থেকে ডাকলে ওটা **বোতামটা** — আর বোতামের ভিতরে
           `[name=...]` কিছুই নেই।

           ⛔ ফলটা নীরব ছিল: খসড়া ফিরত, সারিগুলোও ফিরত, কিন্তু
           সরবরাহকারী আর বিল নম্বর **ফাঁকা** থেকে যেত — আর কেউ
           ভুল সরবরাহকারীর নামে বিলটা নিশ্চিত করে ফেলতে পারতেন।
           ⓘ ব্রাউজারে চাপ দিয়ে ধরা পড়েছে, কোড পড়ে নয়। */
        box(name) {
            return this.$root.querySelector('[name="' + name + '"]');
        },

        boxValue(name) {
            const el = this.box(name);

            return el ? el.value : '';
        },

        setBox(name, value) {
            const el = this.box(name);

            if (el) el.value = value ?? '';
        },

        /* ⚠️ কার্ট খালি হলে খসড়া মুছে যায়, রাখা হয় না — খালি
           খসড়া ফেরানোর প্রস্তাব মানে প্রতিদিন একটা অর্থহীন
           প্রশ্ন। */
        saveDraft() {
            /* ⚠️ প্রস্তাব পর্দায় থাকা অবস্থায় লেখা বা মোছা নয়।

               এই লাইনটা ছাড়া বাগটা নীরব হত: পাতা খোলার সাথে
               সাথেই `x-effect` একবার চলে, আর তখন কার্ট খালি —
               অর্থাৎ খসড়াটা মুছে যেত ঠিক সেই মুহূর্তে যখন
               ফেরানোর প্রস্তাব দেখানো হচ্ছে। বোতামটা থাকত,
               চাপলে কিছুই ফিরত না। ⓘ বিক্রয়ে এটা শেখা হয়েছে। */
            if (this.draftFound) return;

            try {
                if (this.lines.length === 0) {
                    localStorage.removeItem(this.draftKey);

                    return;
                }

                localStorage.setItem(this.draftKey, JSON.stringify({
                    at: new Date().toISOString(),
                    supplierId: this.boxValue('supplier_id'),
                    warehouseId: this.boxValue('warehouse_id'),
                    supplierBillNo: this.boxValue('supplier_bill_no'),
                    lines: this.lines,
                    paidNow: this.paidNow,
                    deposits: this.deposits,
                    carrierId: this.carrierId,
                    carrierName: this.carrierName,
                    transportCost: this.transportCost,
                    billDiscount: this.billDiscount,
                    billDiscountMode: this.billDiscountMode,
                    vehicleNo: this.vehicleNo,
                    driverName: this.driverName,
                    nextKey: this.nextKey,
                }));
            } catch {
                /* ⚠️ চুপ করে থাকা ইচ্ছাকৃত — localStorage বন্ধ
                   থাকতে পারে (ব্যক্তিগত উইন্ডো, সাইট-ডেটা বন্ধ
                   করা ব্রাউজার), আর তখন লেখা ব্যতিক্রম ছোঁড়ে।
                   কিন্তু ওটা ক্রয় থামানোর কারণ নয়। */
            }
        },

        /** পাতা খোলার সময় — আছে কিনা দেখা, নিজে থেকে ফেরানো নয়। */
        lookForDraft() {
            try {
                const parked = localStorage.getItem(this.draftKey + '.pending');

                if (parked) {
                    localStorage.removeItem(this.draftKey + '.pending');

                    /* ⚠️ সার্ভার ফিরিয়ে দিয়েছে — তাই প্রশ্ন নয়,
                       সরাসরি ফেরানো। ব্যবহারকারী "নতুন ক্রয়"
                       চাননি, তিনি এইটাই পাঠিয়েছিলেন। */
                    if (hasErrors) {
                        this.applyDraft(parked);

                        return;
                    }
                }

                const raw = localStorage.getItem(this.draftKey);

                if (! raw) return;

                const d = JSON.parse(raw);

                if (! d || ! Array.isArray(d.lines) || d.lines.length === 0) return;

                this.draftFound = true;
                this.draftAt = d.at ? new Date(d.at).toLocaleString() : '';
            } catch {
                localStorage.removeItem(this.draftKey);
            }
        },

        /* ⚠️ ফেরানো **কেবল চাপ দিলে** — নিজে থেকে নয়।

           নিজে থেকে ফেরালে সবচেয়ে বিপজ্জনক জিনিসটা ঘটত: কেউ নতুন
           ক্রয় লিখতে এসে আগের অসমাপ্ত বিলটা পেয়ে যেতেন, না বুঝে,
           আর তার উপরেই নতুন সারি যোগ করে নিশ্চিত করতেন। ⛔ **ভুল
           সরবরাহকারীর নামে ভুল মাল, আর ভুল দেনা।** */
        restoreDraft() {
            this.applyDraft(localStorage.getItem(this.draftKey));
            this.draftFound = false;
        },

        discardDraft() {
            try {
                localStorage.removeItem(this.draftKey);
            } catch {
                // মুছতে না পারলেও প্রস্তাবটা সরিয়ে দেওয়াই যথেষ্ট
            }

            this.draftFound = false;
        },

        /** খসড়াটা পর্দায় বসানো — কোথা থেকে এল তা জানার দরকার নেই। */
        applyDraft(raw) {
            try {
                const d = JSON.parse(raw || '{}');

                this.setBox('supplier_id', d.supplierId);
                this.setBox('warehouse_id', d.warehouseId);
                this.setBox('supplier_bill_no', d.supplierBillNo);

                this.lines = Array.isArray(d.lines) ? d.lines : [];
                this.paidNow = d.paidNow ?? '';
                this.deposits = Array.isArray(d.deposits) ? d.deposits : [];
                this.carrierId = d.carrierId ?? '';
                this.carrierName = d.carrierName ?? '';
                this.transportCost = d.transportCost ?? '';
                this.billDiscount = d.billDiscount ?? '';
                this.billDiscountMode = d.billDiscountMode === 'percent' ? 'percent' : 'amount';
                this.billDiscountText = this.discountTextOf(this.billDiscount, this.billDiscountMode);
                this.vehicleNo = d.vehicleNo ?? '';
                this.driverName = d.driverName ?? '';
                this.nextKey = d.nextKey ?? (this.lines.length + 1);

                /* ⚠️ গতবারের দরগুলো আবার আনতে হয়। সরবরাহকারীর
                   ঘরটা কোড দিয়ে বসানো হয়েছে, তাই `change` ঘটে
                   না — আর তখন কার্টে সারি আছে অথচ "গতবার কত"
                   কলামটা ফাঁকা থাকত, ঠিক দরাদরির মুহূর্তে। */
                if (d.supplierId) this.supplierPicked(d.supplierId);
            } catch {
                // ভাঙা খসড়া — ফেরানোর চেয়ে বাদ দেওয়াই নিরাপদ
            }
        },

        /* ── সাবমিটে খসড়া মোছা হয় না, সরিয়ে রাখা হয় ──────────

           ⚠️ বিক্রয়ে এটা মালিকের অভিযোগে শেখা (৪ সেপ্টেম্বর
           ২০২৬): *"এই warning-এ আমার সব entry হারিয়ে গেল"*।

           সাবমিটে খসড়া মুছে দিলে, আর তার পরেই সার্ভার বিলটা
           ফিরিয়ে দিলে (মজুদ কম, নম্বর নেওয়া, যাচাই — যা-ই হোক)
           পাতাটা **খালি হয়ে ফিরত**: বিশ লাইনের কার্ট,
           সরবরাহকারী, জমা — সব শেষ। ⓘ তাই খসড়াটা `.pending`-এ
           সরে যায়, আর পাতাটা ভুলের বার্তাসহ ফিরলে ওটা নিজে
           থেকেই ফিরে আসে, প্রশ্ন ছাড়াই। */
        parkDraft() {
            try {
                const raw = localStorage.getItem(this.draftKey);

                if (raw) {
                    localStorage.setItem(this.draftKey + '.pending', raw);
                    localStorage.removeItem(this.draftKey);
                }
            } catch {
                // সরাতে না পারলে খসড়াটা যেখানে আছে সেখানেই থাক
            }
        },

        get visible() {
            /*
             * ── ⛔ পক্ষ আগে, পণ্য পরে — মালিকের নিয়ম, ৬ সেপ্টেম্বর ২০২৬ ──
             *
             * *"সরবরাহকারী আগে সিলেক্ট করলে পরে প্রোডাক্ট সার্চ হবে,
             * সরবরাহকারী না দিলে প্রোডাক্ট শো করবে না।"*
             *
             * ── কেন এটা কেবল ক্রম নয় ─────────────────────────
             * ⚠️ **দর সরবরাহকারীভেদে আলাদা** — একই পণ্য এক সরবরাহকারীর কাছে এক দরে, আরেকজনের কাছে আরেক দরে। পণ্য আগে বাছলে
             * পর্দা এমন একটা দর বসাত যেটা এখনো জানা যায়নি কার
             * জন্য, আর সরবরাহকারী বাছার পর সেটা **নীরবে ভুল** হয়ে থাকত।
             *
             * ⓘ কার্টে লাইন বসানোর পর সরবরাহকারী বদলালে ঐ দরগুলো আর
             * নিজে থেকে ঠিক হয় না — অর্থাৎ ভুলটা কাগজ পর্যন্ত যেত।
             *
             * ⭐ তাই তালিকাটা খালি থাকে, আর নিচের বার্তাটা বলে দেয়
             * **কী করতে হবে** — শুধু "পারবেন না" নয় (নিয়ম ১)।
             */
            if (! this.supplierId) return [];

            const t = this.term.trim().toLowerCase();

            /*
             * ⛔ আগে এখানে খালি লেখায় **খালি তালিকা** ফিরত, তাই
             * খোঁজার চিহ্নে চেপে কিছুই হত না — মালিক ঠিকই
             * বলেছেন *"Product aseo na"*।
             *
             * ⭐ এখন চিহ্নে চাপলে (`browsing`) পুরো তালিকা,
             * আর টাইপ করলে ছাঁকা — বিক্রয়ের কাউন্টারের নিয়ম।
             */
            if (t === '') return this.browsing ? this.catalogue.slice(0, 30) : [];

            // ⓘ দুইটা নামই — সরবরাহকারীর ঘরের একই কারণে (৭ সেপ্টেম্বর ২০২৬)
            return this.catalogue.filter(p =>
                p.name.toLowerCase().includes(t)
                || (p.name_en || '').toLowerCase().includes(t)
                || (p.name_bn || '').toLowerCase().includes(t)
                || p.code.toLowerCase().includes(t)
            ).slice(0, 30);
        },

        blankEntry() {
            return {
                qty: '', free_qty: '', rate: '', discount: '', tax: '',
                markup: '', margin: '', sales_price: '', anchor: '',
                // ⭐ the wholesale price beside it, with its own markup and margin (owner, 20 Dec 2026)
                wholesale_price: '', wmarkup: '', wmargin: '', wanchor: '',

                /* ── প্যাকের দুইটা ঘর ─────────────────────────
                   ফাঁকা মানে পণ্যের নিজের একক, অর্থাৎ আগের মতোই।
                   ⓘ ফ্রি-রটা আলাদা: মিল কার্টনে বেচে, ফ্রি দেয়
                   পিসে। */
                unit_id: '', free_unit_id: '',

                /* ⭐ লট — পণ্যের ডানের হলুদ বাক্স (নমুনা v9); খালি রাখলে সংরক্ষণে নিজে বসে ([[PurchaseLots]]) */
                batch_no: '', expiry_date: '', mrp: '',

                /* ছাড়টা কীভাবে লেখা হচ্ছে — টাকায় নাকি শতাংশে।
                   ⚠️ **সংরক্ষিত হয় সবসময় টাকায়**; এটা কেবল লেখার
                   ভঙ্গি। ⓘ ডিফল্ট টাকা, কারণ সরবরাহকারীর কাগজে
                   ছাড়টা টাকাতেই ছাপা থাকে। */
                discount_mode: 'amount',

                /* ভ্যাট কোন নিয়মে — pick()-এ পণ্য দেখে বসে */
                vat_mode: 'amount',
            };
        },

        /* ⭐ সারির ⋯ — তালিকা পর্দার উপরে ভাসে (fixed), তাই তালিকার ঘরে কেটে যায় না; নিচে জায়গা না থাকলে উপরে খোলে */
        toggleActs(event) {
            const button = event.currentTarget;
            const menu = button.nextElementSibling;
            const wasOpen = menu && ! menu.hidden;

            this.closeActs();

            if (! menu || wasOpen) return;

            menu.hidden = false;
            const r = button.getBoundingClientRect();
            const h = menu.offsetHeight || 120;
            const w = menu.offsetWidth || 176;
            const below = r.bottom + 4 + h * pageZoom() <= window.innerHeight;

            const z = pageZoom();
            menu.style.left = Math.max(8, r.right - w * z) / z + 'px';
            menu.style.top = (below ? r.bottom + 4 : Math.max(8, r.top - h * z - 4)) / z + 'px';

            const away = (e) => {
                if (menu.contains(e.target) || button.contains(e.target)) return;
                this.closeActs();
                document.removeEventListener('click', away, true);
                window.removeEventListener('scroll', closeOnScroll, true);
            };
            const closeOnScroll = () => { this.closeActs(); window.removeEventListener('scroll', closeOnScroll, true); };

            setTimeout(() => {
                document.addEventListener('click', away, true);
                window.addEventListener('scroll', closeOnScroll, true);
            }, 0);
        },

        closeActs() {
            /* ⓘ বাইরের ক্লিকের শ্রোতা থেকে ডাকলে `$root` থাকে না — তখন গোটা পাতা */
            (this.$root || document).querySelectorAll('[data-acts-menu]').forEach((m) => { m.hidden = true; });
        },

        /* ⭐ পণ্যের তালিকা পর্দার নিচ পর্যন্ত — ফাঁকা থাকে না (মালিক, ২৬ নভেম্বর ২০২৬); উপরের অংশ বড়-ছোট হলেও মেলে */
        fitCart() {
            const box = this.$root.querySelector('[data-cart-scroll]');

            if (! box || window.innerWidth < 1024) return;

            // ⓘ ১৯২০-এর এক মাপে পাতা zoom পায়: মাপা জায়গা দেখা-পিক্সেলে, লেখা দৈর্ঘ্য পাতার পিক্সেলে — তাই zoom দিয়ে ভাগ
            const z = pageZoom();
            const top = box.getBoundingClientRect().top + window.scrollY;
            box.style.maxHeight = 'none';
            box.style.height = Math.max(192, (window.innerHeight - top) / z - 20) + 'px';
            // ⓘ তালিকার নিচে যা আছে (ফুটার, ফাঁক) মাপা হয়, আন্দাজ নয় — পাতা নিজে স্ক্রল করবে না (আগে ১০০%-এও ৫১px বাড়তি স্ক্রল ছিল)
            const page = document.scrollingElement || document.documentElement;
            const over = page.scrollHeight - page.clientHeight;
            if (over > 0) box.style.height = Math.max(192, parseFloat(box.style.height) - Math.ceil(over / z)) + 'px';
        },

        init() {
            this.entry = this.blankEntry();

            /* ⓘ তালিকার উচ্চতা — খোলার সময়, পর্দা বদলালে, আর উপরের অংশ বড়-ছোট হলে (পণ্য বাছা, লটের বাক্স) */
            const fit = () => this.$nextTick(() => this.fitCart());
            window.addEventListener('resize', fit);
            this.$watch('picked', fit);
            this.$watch('editingKey', fit);
            setTimeout(fit, 50);
            if (window.ResizeObserver) {
                const head = this.$root.querySelector('[data-direct-entry]');
                if (head) new ResizeObserver(fit).observe(head);
            }

            /* ⓘ সার্ভারের আনলোডিং-ভুল নিয়ে পাতা ফিরলে পপআপটাই খোলা — ভুলটা তার ঘরের পাশেই */
            if (unloadStart && unloadStart.failed) this.unloadOpen = true;

            /* ⚠️ খসড়া খোঁজা **সবার আগে** — নাহলে নিচের
               `loadLastRates` খসড়ার সরবরাহকারীকে নয়, পর্দার
               পুরনো মানটাকে ধরে বসত। */
            this.lookForDraft();

            /* যাচাই ব্যর্থ হয়ে পাতাটা ফিরে এলে সরবরাহকারী আগে
               থেকেই বাছা থাকে, অথচ `change` আর ঘটে না। তখন
               গতবারের দরগুলো উধাও থাকত — ঠিক যখন মানুষটা ভুল
               শুধরে আবার দেখছেন। */
            const chosen = this.$root.querySelector('[name="supplier_id"]');

            /* ⚠️ `supplierPicked`, `loadLastRates` নয় — কার্ডের
               চারটা লাইন (মোবাইল · ঠিকানা · স্বত্বাধিকারী)
               `supplierId` ধরে বসে। ⓘ কেবল দরগুলো আনলে যাচাই
               ব্যর্থ হয়ে ফেরা পাতায় সরবরাহকারী বাছা থাকত অথচ
               কার্ডটা ফাঁকা — আর মানুষটা ভাবতেন বাছাই হারিয়ে
               গেছে। */
            if (chosen && chosen.value) this.supplierPicked(chosen.value);

            /* ⚠️ ডিফল্ট মেয়াদটা পাতা খোলার সময়েই তারিখ হয়ে বসে।
               ⛔ না বসালে ঘরটা "৩ দিন" দেখাত অথচ `due_on` খালি
               যেত — পর্দা এক কথা বলত, খাতা আরেক।

               ⓘ অপশনগুলো সার্ভারে আঁকা, তাই এখানে আর কোনো
               `$nextTick`-এর কসরত লাগে না — মানটা আগে থেকেই বসা। */
            this.termPicked();
        },

        /**
         * এই সরবরাহকারীর গতবারের দরগুলো আনা।
         *
         * ⚠️ ব্যর্থ হলে তালিকাটা **খালি** করা হয়, পুরনোটা রাখা
         * হয় না। রেখে দিলে পর্দায় অন্য একজনের দর "এই
         * সরবরাহকারীর গতবার" নামে বসে থাকত — চুপচাপ, আর ঠিক
         * দরাদরির মুহূর্তে।
         */
        async loadLastRates(supplierId) {
            const id = Number(supplierId) || 0;

            this.supplierChosen = id > 0;
            this.lastRates = {};

            /* ⚠️ বকেয়াটাও এখানেই শূন্য হয়, দরগুলোর সাথে।
               সরবরাহকারী বদলে পুরনো সংখ্যাটা রেখে দিলে পর্দায়
               **অন্য একজনের বকেয়া** এই একজনের নামে বসে থাকত —
               ঠিক যে ভুলটা দরের বেলায় উপরে ঠেকানো হয়েছে। */
            this.previousDue = 0;
            this.creditLimit = 0;
            this.creditRoom = null;

            if (id <= 0) return;

            try {
                const res = await fetch(this.lastRatesUrl.replace(/0$/, String(id)), {
                    headers: { 'Accept': 'application/json' },
                });

                if (! res.ok) return;

                const payload = await res.json();

                this.lastRates = payload.rates ?? {};
                this.previousDue = Number(payload.due) || 0;
                this.creditLimit = Number(payload.limit) || 0;
                this.creditRoom = payload.room === null || payload.room === undefined ? null : (Number(payload.room) || 0);
            } catch {
                /* নীরবে ছেড়ে দেওয়া — সংখ্যাটা সুবিধার, বাধ্যতামূলক
                   নয়। ওটা না এলে ক্রয় থেমে যাওয়া অনেক বড় ক্ষতি। */
            }
        },

        /** এই সারির পণ্যের গতবারের দর — না থাকলে null। */
        lastRateFor(line) {
            return this.lastRates[line.id] || null;
        },

        /** এই সারির সাথে একটা উপহার। */
        addGift(line) {
            if (! Array.isArray(line.gifts)) line.gifts = [];

            line.gifts.push({
                key: this.nextKey++,
                product_id: '',
                qty: '',
                remarks: '',
            });
        },

        pick(product) {
            this.picked = product;
            this.entry = this.blankEntry();

            /* ⓘ Enter-এ বাছলেও তালিকা বন্ধ — নাহলে পরের সারির জন্য ঘরে ফিরলে আগের খোলা তালিকা বসে থাকত।
               ⚠️ সম্পাদনার মাঝে অন্য পণ্য খুঁজে বাছা মানে নতুন সারি — খোলা সারিটা যেমন ছিল তেমনই থাকে। */
            this.browsing = false;
            this.editingKey = null;
            this.entry.qty = '1';
            this.entry.unit_id = this.defaultUnit(product.id);

            /*
             * শেষ ক্রয়দর আর চলতি বিক্রয়মূল্য বসিয়ে দেওয়া হয়,
             * কিন্তু নোঙর ফাঁকাই থাকে।
             *
             * নোঙর বসালে ঘরগুলো নিজে থেকেই একটা দর "বলত" যা
             * কেউ বেছে নেয়নি, আর সেটাই সেভ হয়ে যেত। মানুষটা
             * তিনটার একটায় হাত দিলে তবেই অঙ্ক শুরু হয়।
             */
            if (product.last_rate > 0) this.entry.rate = String(product.last_rate);
            if (product.sales_price > 0) this.entry.sales_price = String(product.sales_price);

            /*
             * ── পণ্যের **নীতি** ফিরিয়ে আনা, ৬ সেপ্টেম্বর ২০২৬ ──
             *
             * মালিকের শর্ত: *"পরের বার আর বসাতে হবে না।"* ⓘ আগে
             * দাম দুইটা ফিরত, কিন্তু নীতি ফিরত না — তাই ক্রয়দর
             * বদলালে ব্যবস্থা জানত না নতুন দাম কত হওয়া উচিত।
             *
             * ⚠️ নোঙরটা বসে **শেষে**, markup/margin বসানোর পরে:
             * `reprice()` নোঙর দেখে কাজ করে, আর আগে বসালে সে
             * খালি শতাংশ নিয়ে হিসাব করতে যেত।
             *
             * ⓘ নীতি না থাকলে (`''`) কিছুই বসে না — পুরনো পণ্যের
             * নোঙর `null`, আর তখন আচরণ আগের মতোই: দাম ফেরে,
             * ক্রয়দর বদলালে কিছু হয় না। ⭐ প্রথম যেদিন কেউ
             * markup বা margin লিখে বিল নিশ্চিত করবেন, সেদিন
             * থেকে ঐ পণ্যের নীতি চালু।
             */
            this.entry.markup = '';
            this.entry.margin = '';
            this.entry.anchor = '';
            // ⭐ the product's wholesale price comes back too; its markup and margin follow from the rate
            this.entry.wholesale_price = Number(product.wholesale_price) > 0 ? String(Number(product.wholesale_price)) : '';
            this.entry.wmarkup = '';
            this.entry.wmargin = '';
            this.entry.wanchor = this.entry.wholesale_price !== '' ? 'wholesale_price' : '';
            Object.assign(this.entry, wreprice(this.entry, 'rate'));
            this.lastKnownRate = product.last_rate > 0 ? String(product.last_rate) : '';

            if (product.pricing_anchor) {
                if (product.pricing_anchor === 'markup') this.entry.markup = String(product.pricing_pct);
                if (product.pricing_anchor === 'margin') this.entry.margin = String(product.pricing_pct);

                this.entry.anchor = product.pricing_anchor;
            }

            /*
             * ── ভ্যাটের ধরনটা পণ্য দেখে বসে ───────────────────
             *
             * পণ্যের নিজের হার বসানো থাকলে "পণ্য অনুযায়ী", নাহলে
             * "অঙ্ক লিখুন"।
             *
             * ⚠️ কেন সবসময় "পণ্য অনুযায়ী" নয়: হার বসানো না থাকলে
             * ওই ধরনটা সবসময় ০ দিত, আর ঘরটা হত একটা **নীরব
             * শূন্য** — মানুষ ভাবতেন ভ্যাট ধরা হয়েছে, অথচ হয়নি।
             *
             * ⓘ আর কেন সবসময় "অঙ্ক লিখুন" নয়: তাহলে যে পণ্যের হার
             * সত্যিই বসানো আছে তার ভ্যাটও প্রতিবার হাতে লিখতে হত,
             * আর একদিন কেউ ভুল লিখতেন। ⭐ হারটা যাঁর আছে, তাঁর
             * ব্যবস্থাটাই কাজে লাগে।
             */
            this.entry.vat_mode = (Number(product.tax_rate) || 0) > 0 ? 'product' : 'amount';

            this.term = '';
        },

        /** সরবরাহকারী বাছা হলো — দর, বকেয়া আর কার্ডের লাইনগুলো। */
        supplierPicked(id) {
            this.supplierId = String(id || '');
            this.loadLastRates(id);
        },

        /** কার্ডের চারটা লাইনের উৎস — বাছা সরবরাহকারীর সারি। */
        get supplier() {
            return this.suppliers.find(s => s.id === this.supplierId) || null;
        },

        /** টাইপের সাথে ছাঁকা — খালি হলে সবাই। */
        get supplierMatches() {
            const t = this.supplierTerm.trim().toLowerCase();

            if (t === '') return this.suppliers.slice(0, 40);

            /*
             * ⓘ দুইটা নামই দেখা হয়, দেখানো হয় চলতি ভাষারটা।
             *
             * ⚠️ শুধু `name` দেখলে যাঁর কীবোর্ড ইংরেজিতে তিনি
             * নিজের সরবরাহকারীকেই খুঁজে পেতেন না — মাপা লাইভে,
             * ৭ সেপ্টেম্বর ২০২৬।
             */
            return this.suppliers.filter(x =>
                (x.name || '').toLowerCase().includes(t)
                || (x.name_en || '').toLowerCase().includes(t)
                || (x.name_bn || '').toLowerCase().includes(t)
                || (x.phone || '').toLowerCase().includes(t)
            ).slice(0, 40);
        },

        chooseSupplier(id) {
            this.supplierPicked(id);
            this.supplierId = String(id);
            this.supplierTerm = '';
            this.supplierPickerOpen = false;
        },

        /**
         * ⭐ 🎁 GIFT ITEM — সারিটা কার্টে বসিয়ে তার সাথেই উপহার।
         *
         * ── কেন দুইটা কাজ এক বোতামে ─────────────────────────
         * উপহার সবসময় **কোনো একটা পণ্যের বিপরীতে** বসে
         * (`against_product_id`), আর জোড়াটা ছাড়া *"সাবানের আসল
         * ক্রয়দর কত পড়ল"* হিসাবটাই করা যায় না। ⛔ কিন্তু চলতি
         * এন্ট্রিটা এখনো কার্টে নেই, তাই জোড়া লাগানোর মতো কিছুই
         * নেই — বোতামটা তাই আগে সারিটা বসায়, তারপর তার নিচে
         * উপহারের ঘর খোলে।
         *
         * ⓘ কার্টের সারিতে "উপহার যোগ" বোতামটা আগের মতোই আছে —
         * পরে মনে পড়লে ওখান থেকেও যোগ করা যায়।
         */
        giftForThisLine() {
            if (! this.picked) return;

            this.addToCart();

            const line = this.lines[this.lines.length - 1];

            if (line) this.addGift(line);
        },

        /** এককের নাম — আইডি না থাকলে পণ্যের নিজেরটা। */
        unitName(unitId, line) {
            const options = this.packs[line.id] ?? [];
            const found = options.find(u => String(u.id) === String(unitId));

            return found ? found.label : (line.unit || '');
        },

        /* ── দরের তালিকা ────────────────────────────────────
           ⓘ `lastRates` ইতিমধ্যেই সরবরাহকারী বাছার মুহূর্তে চলে
           আসে — তালিকাটা নতুন কোনো ডাক করে না, কেবল যা আছে তা
           পড়ার মতো করে সাজায়। */
        openChart() {
            this.chartOpen = ! this.chartOpen;
        },

        get chartRows() {
            return Object.entries(this.lastRates).map(([id, row]) => {
                const product = this.catalogue.find(p => String(p.id) === String(id));

                return {
                    id,
                    name: product?.name ?? '',
                    rate: row.rate,
                    on: row.on,
                };
            }).filter(row => row.name !== '');
        },

        /** তালিকা থেকে সরাসরি এন্ট্রিতে — গতবারের দর বসানো অবস্থায়। */
        pickFromChart(row) {
            const product = this.catalogue.find(p => String(p.id) === String(row.id));

            if (! product) return;

            this.pick(product);
            this.entry.rate = String(row.rate);
            this.chartOpen = false;
        },

        /* ── অনেক পণ্য ─────────────────────────────────────────────────────────── */

        /** শীট খোলা — আগে সরবরাহকারী, কারণ দর তাঁর শেষ দর থেকে আসে (নমুনার প্রথম কথা) */
        openMany() {
            this.manyError = '';

            if (! this.supplierId) {
                // ⓘ সরবরাহকারীর খোঁজার ঘরটাই খুলে দেওয়া — কারণটা এন্ট্রির নিচে
                this.entryError = texts.manyNeedSupplier || '';
                this.supplierPickerOpen = true;

                return;
            }

            this.manyOpen = true;
        },

        closeMany() {
            this.manyOpen = false;
        },

        /** পণ্যের ঘর — প্রথম ছোঁয়ায় তৈরি: দর এই সরবরাহকারীর শেষ দর (না থাকলে পণ্যের শেষ দর), বিক্রয়দর চলতি দাম */
        manyBox(id) {
            const key = String(id);

            if (! this.manyRows[key]) {
                const product = this.catalogue.find(p => String(p.id) === key) || {};
                const last = this.lastRates[key];
                const rate = last && Number(last.rate) > 0 ? last.rate : (Number(product.last_rate) > 0 ? product.last_rate : '');

                this.manyRows[key] = {
                    qty: '', free_qty: '', discount: '', batch_no: '', expiry_date: '',
                    // ⓘ Number(...) — সার্ভারের '100.0000' ঘরে '100' হয়ে বসে (চার শূন্যের লেজ চোখে বাধা, ব্রাউজার-গেট ১ ডিসেম্বর)
                    rate: rate === '' ? '' : String(Number(rate)),
                    sales_price: Number(product.sales_price) > 0 ? String(Number(product.sales_price)) : '',
                };
            }

            return this.manyRows[key];
        },

        /** এই সরবরাহকারীর শেষ দর — পাশে ছোট করে, আর দর বদলালে কত বাড়ল/কমল */
        manyLastRate(id) {
            const last = this.lastRates[String(id)];

            return last && Number(last.rate) > 0 ? Number(last.rate) : 0;
        },

        manyRateMoved(id) {
            const last = this.manyLastRate(id);
            const now = Number(this.manyBox(id).rate) || 0;

            return last > 0 && now > 0 && Math.abs(now - last) >= 0.005 ? now - last : 0;
        },

        manyTyped(id) {
            const row = this.manyRows[String(id)];

            return !! row && ((Number(row.qty) || 0) > 0 || (Number(row.free_qty) || 0) > 0);
        },

        manyAmount(id) {
            const row = this.manyBox(id);
            const amount = (Number(row.qty) || 0) * (Number(row.rate) || 0) - (Number(row.discount) || 0);

            return Math.round(amount * 100) / 100;
        },

        /* ⓘ পর্দার লেখাগুলো এখানে — CSP-Alpine-এর প্রকাশে regex বা `??` চলে না ([[csp-expressions.test.js]]) */
        manyCount(v) {
            return this.money(v).replace(/\.00$/, '');
        },

        manyStockText(p) {
            return p && p.on_hand !== undefined && p.on_hand !== null ? this.manyCount(p.on_hand) : '—';
        },

        manyLineText(id) {
            return this.manyTyped(id) ? this.money(this.manyAmount(id)) : '—';
        },

        manyHint(id) {
            const last = this.manyLastRate(id);
            if (last <= 0) return '';

            const moved = this.manyRateMoved(id);
            const tail = moved > 0 ? ' ↑ ' + this.money(moved) : (moved < 0 ? ' ↓ ' + this.money(-moved) : '');

            return (texts.manyLast || '') + ' ' + this.money(last) + tail;
        },

        manyHintClass(id) {
            const moved = this.manyRateMoved(id);

            return moved > 0 ? 'is-up' : (moved < 0 ? 'is-down' : '');
        },

        get manyApplyText() {
            return '(' + this.manyTotals.items + ' · ৳' + this.money(this.manyTotals.amount) + ')';
        },

        get manyList() {
            const t = this.manySearch.trim().toLowerCase();

            return this.catalogue.filter((p) => {
                if (this.manyFilter === 'supplier' && ! this.lastRates[String(p.id)] && ! this.manyTyped(p.id)) return false;
                if (this.manyFilter === 'typed' && ! this.manyTyped(p.id)) return false;
                if (t === '') return true;

                return p.name.toLowerCase().includes(t)
                    || (p.name_en || '').toLowerCase().includes(t)
                    || (p.name_bn || '').toLowerCase().includes(t)
                    || String(p.code || '').toLowerCase().includes(t)
                    || String(p.barcode || '').toLowerCase().includes(t);
            });
        },

        /** উপরের যোগফল — যা লেখা হয়েছে তার উপর, যা দেখা যাচ্ছে তার উপর নয় (খুঁজলে বা ছাঁকলে যোগফল নড়ে না) */
        get manyTotals() {
            let items = 0;
            let qty = 0;
            let free = 0;
            let amount = 0;

            for (const [id, row] of Object.entries(this.manyRows)) {
                if (! this.manyTyped(id)) continue;
                items++;
                qty += Number(row.qty) || 0;
                free += Number(row.free_qty) || 0;
                amount += this.manyAmount(id);
            }

            return { items, qty, free, amount: Math.round(amount * 100) / 100 };
        },

        /**
         * ⭐ কার্টে দিন — প্রতিটা লেখা সারি উপরের বাক্সে বসে [[addToCart()]] দিয়ে ওঠে, ঠিক হাতে যোগ করার মতো।
         * ⚠️ কোনো সারি আটকালে (দর ০, বিক্রয়দর নেই) সেখানেই থামে: আগের সারিগুলো কার্টে, আটকানোটা আর পরেরগুলো শীটেই থাকে,
         * আর বার্তায় পণ্যের নাম — নাহলে মানুষ জানতেন না কোনটা উঠল কোনটা উঠল না।
         */
        applyMany() {
            this.manyError = '';
            const ids = Object.keys(this.manyRows).filter(id => this.manyTyped(id));

            for (const id of ids) {
                const product = this.catalogue.find(p => String(p.id) === String(id));
                if (! product) continue;

                const row = this.manyRows[id];

                // ⛔ কেবল ফ্রি, পরিমাণ নেই — ক্রয়ের সারি পরিমাণ চায়; নীরবে বাদ নয়, থেমে বলা
                if (! (Number(row.qty) > 0)) {
                    this.manyError = (texts.manyStopped || ':name').replace(':name', product.name) + ' ' + (texts.manyNeedQty || '');

                    return false;
                }

                this.pick(product);
                this.entry.qty = String(row.qty);
                this.entry.free_qty = row.free_qty || '';
                this.entry.rate = row.rate || '';
                this.entry.sales_price = row.sales_price || '';
                this.entry.anchor = '';
                this.entry.discount = row.discount || '';
                this.entry.discount_mode = 'amount';

                if (product.track_batch) {
                    this.entry.batch_no = row.batch_no || '';
                    this.entry.expiry_date = row.expiry_date || '';
                }

                if (! this.addToCart()) {
                    this.manyError = (texts.manyStopped || ':name').replace(':name', product.name) + ' ' + (this.entryError || '');
                    this.entryError = '';
                    this.clearEntry();

                    return false;
                }

                delete this.manyRows[id];
            }

            this.manyOpen = false;

            return true;
        },


        pickFirst() {
            const first = this.visible[0];
            if (first) this.pick(first);
        },

        /** তিনটা ঘরের একটায় লেখা হল — বাকিগুলো নতুন করে বসে। */
        priced(edited) {
            Object.assign(this.entry, window.abos.reprice(this.entry, edited));
        },

        /** ⭐ the wholesale price's three boxes - the same maths ([[pricing.js]] wreprice; owner, 20 Dec 2026) */
        wpriced(edited) {
            Object.assign(this.entry, wreprice(this.entry, edited));
        },

        /*
         * A new rate: the wholesale price stays as written and its markup and margin follow (never a silent price change -
         *   the sale price asks first for the same reason).
         */
        wholesaleFollowsRate() {
            if (this.entry.wholesale_price === '') return;
            const shown = wreprice({ ...this.entry, wanchor: 'wholesale_price' }, 'rate');

            if (shown.wmarkup !== undefined) this.entry.wmarkup = shown.wmarkup;
            if (shown.wmargin !== undefined) this.entry.wmargin = shown.wmargin;
        },

        /** the cart's small wholesale line under the sale price */
        wholesaleText(line) {
            return line.wholesale_price ? (texts.wholesaleShort || 'W') + ' ' + this.money(line.wholesale_price) : '';
        },

        /*
         * দাম বলা হয়েছে অথচ দর বলা হয়নি — ১৮ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ markup মাপা হয় ক্রয়দরের উপর, তাই দর খালি থাকলে
         * ঘর দুইটা খালিই থাকে। ⚠️ কারণটা পর্দায় লেখা না
         * থাকলে সেটা ভাঙা বলে মনে হয় — মালিক নিজেই তাই ভেবেছিলেন।
         */
        get needsRate() {
            const e = this.entry || {};

            return (parseFloat(e.rate) || 0) <= 0
                && !! (e.sales_price || e.markup || e.margin);
        },

        /*
         * ── ক্রয়দর বদলাল — **জিজ্ঞেস করে**, নিজে নয় ──────────
         *
         * মালিকের শর্ত, ৬ সেপ্টেম্বর ২০২৬: *"যদি ক্রয়মূল্য কমে বা
         * বাড়ে মানে পরিবর্তন হলেই warning ও বিক্রয়মূল্য পরিবর্তন
         * হবে।"* আর কীভাবে, সেটাও তাঁর: **"জিজ্ঞেস করে বদলাবে।"**
         *
         * ⛔ নিজে বদলে দিলে কাউন্টারে কেউ খেয়াল না করে বিক্রি করে
         * ফেলতেন — দামটা বদলে গেছে, অথচ কেউ বলেনি। ⚠️ আর এই পর্দার
         * সংখ্যাগুলো সরাসরি কাগজে যায়, তাই নীরব বদল মানে **ভুল
         * দামে ছাপা চালান**।
         *
         * ⓘ তাই এখানে কেবল প্রস্তাবটা তৈরি হয় — পুরনো দর, নতুন দর,
         * আর নীতিটা মানলে দাম কত হত। বসানোর কাজটা মানুষের এক
         * চাপে (`takeSuggestedPrice`)।
         *
         * ⚠️ শর্ত তিনটাই লাগে: নীতি আছে · দর সত্যিই বদলেছে ·
         * নতুন দামটা আগেরটার চেয়ে আলাদা। ⓘ শেষেরটা ছাড়া
         * গোল করার ফলে "৳১০ → ৳১০" প্রস্তাবও দেখাত।
         */
        /*
         * ── ক্রয়দরের ঘরে লেখা হল ────────────────────────────
         *
         * ⛔ আগে এখানে সরাসরি `priced('rate')` ডাকা হত, আর নোঙর
         * markup/margin হলে সে **নিজেই দামটা বদলে দিত**। ⚠️ মেপে
         * দেখা গেছে: দর ১০০ → ১২০ করতেই দাম ১৬৬.৬৭ → ২০০ হয়ে
         * যেত, কেউ কিছু না বলতেই।
         *
         * ⓘ মালিকের সিদ্ধান্ত তার উল্টো — **"জিজ্ঞেস করে বদলাবে।"**
         *
         * ⭐ তাই দুইটা পথ, আর পার্থক্যটা **নোঙরে**:
         *
         *     নোঙর markup/margin  → নীতি আছে, দাম বদলানোর কথা
         *                            → প্রস্তাব তৈরি হয়, বসে না
         *     নোঙর দাম / নেই       → দামটাই সিদ্ধান্ত, সে টেকে
         *                            → markup ও margin নতুন করে বসে
         *
         * ⚠️ দ্বিতীয় পথে কিছু জিজ্ঞেস করা হয় না, আর সেটাই ঠিক:
         * ওখানে দাম বদলাচ্ছেই না, কেবল শতাংশ দুইটা নতুন দর ধরে
         * নিজেদের মিলিয়ে নিচ্ছে।
         */
        rateEdited() {
            this.wholesaleFollowsRate();
            const anchor = this.entry.anchor;

            if (anchor === 'markup' || anchor === 'margin') {
                this.rateChanged();

                return;
            }

            this.priced('rate');
        },

        rateChanged() {
            this.priceAsk = null;

            const anchor = this.entry.anchor;

            if (anchor !== 'markup' && anchor !== 'margin') return;

            const was = parseFloat(this.lastKnownRate);
            const now = parseFloat(this.entry.rate);

            if (! Number.isFinite(was) || ! Number.isFinite(now) || was === now) return;

            const patch = window.abos.reprice(
                { ...this.entry, rate: this.entry.rate },
                anchor,
            );

            if (! patch.sales_price || patch.sales_price === this.entry.sales_price) return;

            this.priceAsk = {
                was: this.lastKnownRate,
                now: this.entry.rate,
                from: this.entry.sales_price,
                to: patch.sales_price,
                patch,
            };
        },

        /** প্রস্তাবটা মানুষ মেনে নিলেন। */
        takeSuggestedPrice() {
            if (! this.priceAsk) return;

            Object.assign(this.entry, this.priceAsk.patch);
            this.lastKnownRate = this.entry.rate;
            this.priceAsk = null;
        },

        /** প্রস্তাবটা মানুষ ফিরিয়ে দিলেন — দাম যেমন ছিল তেমনই। */
        keepOldPrice() {
            this.lastKnownRate = this.entry.rate;
            this.priceAsk = null;
        },

        // ── চলতি লাইনের অঙ্ক ────────────────────────────────

        /** এই পণ্যের প্যাকের তালিকা — না থাকলে খালি। */
        get unitOptions() {
            return this.packs[this.picked?.id] ?? [];
        },

        /**
         * যেকোনো পণ্যের প্যাকের তালিকা — উপহারের সারির জন্য।
         *
         * ⚠️ উপরের `unitOptions` কেবল **চলতি** পণ্যের, কিন্তু উপহার
         * অন্য পণ্যও হতে পারে (সাবান কিনে তেল উপহার)। ⓘ তাই
         * আইডি ধরে আলাদা করে জিজ্ঞেস করতে হয়।
         */
        unitsFor(productId) {
            return this.packs[productId] ?? [];
        },

        /** এই পণ্যে কাউন্টারের ডিফল্ট প্যাক — না বাছা থাকলে খালি। */
        defaultUnit(productId) {
            const chosen = this.packDefaults[productId];

            return chosen === undefined ? '' : String(chosen);
        },

        /**
         * খালি বিকল্পের লেখা — ঐ পণ্যের নিজের একক।
         *
         * ⓘ ড্যাশ নয়: খালি মানে "একক বাছা হয়নি" নয়, খালি মানে
         * **পণ্যের নিজের একক** — আর সেটাই লেখা থাকা উচিত।
         */
        unitLabelFor(productId) {
            const p = this.catalogue.find(x => String(x.id) === String(productId));

            return p?.unit || '—';
        },

        get entryBase() {
            return (Number(this.entry.qty) || 0) * (Number(this.entry.rate) || 0);
        },

        /**
         * ছাড় — সবসময় টাকায়।
         *
         * ── কেন শতাংশটা এখানেই টাকা হয়ে যায় ─────────────────
         * `pur_bill_lines.discount` একটা টাকার কলাম, আর সার্ভার
         * সরাসরি বিয়োগ করে ([[CalculatesLineTotals::lineFigures]])।
         * ⛔ একই কলামে কখনো টাকা কখনো শতাংশ বসলে একদিন কেউ ৫
         * লিখতেন আর ৫ টাকা বাদ যেত, যেখানে তিনি ৫% বুঝিয়েছিলেন —
         * আর কোনো ত্রুটি হত না, কেবল সংখ্যাটা ভুল হত।
         *
         * ⭐ শতাংশটা হারায় না, রূপান্তরিত হয় — আর পর্দায় টাকার
         * অঙ্কটা পাশেই দেখা যায়, অর্থাৎ **যা দেখা যাচ্ছে সেটাই
         * সেভ হয়**।
         */
        get entryDiscount() {
            const typed = Number(this.entry.discount) || 0;

            if (this.entry.discount_mode !== 'percent') return typed;

            return this.entryBase * typed / 100;
        },

        get discountOverLine() {
            return this.entryDiscount > this.entryBase;
        },

        /**
         * ভ্যাট — তিনটা ধরনের যেটা বাছা হয়েছে।
         *
         * ⚠️ অঙ্কটা সার্ভারের সূত্রেরই নকল ([[Tax::amountOn]]):
         * ছাড়ের **পরের** টাকার উপর, আর দামের ভিতরের ভ্যাটে
         * উল্টো হিসাব। ⓘ দুই জায়গায় দুই সূত্র হলে পর্দা এক
         * সংখ্যা দেখাত আর খতিয়ানে আরেকটা বসত।
         */
        taxOn(net, mode, typed, product) {
            if (! this.vatEnabled) return 0;
            if (mode === 'none') return 0;
            if (mode === 'amount') return Number(typed) || 0;

            const rate = Number(product?.tax_rate) || 0;

            if (rate <= 0) return 0;

            /* দামের ভিতরে থাকলে মোট বাড়ে না — ১১৫-তে ১৫% মানে
               ১১৫ − (১১৫ ÷ ১.১৫) = ১৫, ১১৫ × ০.১৫ নয়। */
            return product?.tax_inclusive
                ? net - (net / (1 + rate / 100))
                : net * rate / 100;
        },

        get entryTax() {
            return this.taxOn(
                this.entryBase - this.entryDiscount,
                this.entry.vat_mode,
                this.entry.tax,
                this.picked,
            );
        },

        get entryNet() {
            const net = this.entryBase - this.entryDiscount;

            /* ভিতরের ভ্যাটে মোট বাড়ে না; দরেই ওটা আছে। */
            return this.picked?.tax_inclusive && this.entry.vat_mode === 'product'
                ? net
                : net + this.entryTax;
        },

        get entryTotalQty() {
            return (Number(this.entry.qty) || 0) + (Number(this.entry.free_qty) || 0);
        },

        // 🎨 v2 টাইলের লেখা (নমুনা ২৭ নভেম্বর) — CSP Alpine-এ গ্লোবাল (Number…) চলে না, তাই getter
        get tileFree() {
            return this.qty(Number(this.entry.free_qty) || 0);
        },

        // ⭐ কোম্পানির স্কিম — এই সরবরাহকারীর কাছ থেকে গতবার কত কিনে কত ফ্রি ("20 + 1"); ফ্রি না এলে খালি (মালিক, ২৯ নভেম্বর ২০২৬)
        get tileScheme() {
            const row = this.picked ? this.lastRates[this.picked.id] : null;
            const free = row ? Number(row.free) || 0 : 0;
            const paid = row ? Number(row.qty) || 0 : 0;
            // ⓘ নিয়মটা দেখায়, বিলের যোগফল নয়: ১২০০ + ১০০ → "12 + 1"
            return free > 0 && paid > 0 ? String(Math.round((paid / free) * 100) / 100) + ' + 1' : '';
        },

        get tileKeepsLot() {
            return this.picked && this.picked.track_batch ? String(texts.yesMark ?? '✓') : String(texts.noWord ?? '—');
        },

        get tileLastRate() {
            const r = Number(this.picked && this.picked.last_rate) || 0;
            return r > 0 ? '৳' + this.money(r) : '—';
        },

        get tileSalePrice() {
            const r = Number(this.picked && this.picked.sales_price) || 0;
            return r > 0 ? '৳' + this.money(r) : '—';
        },

        // 📦 মালের আসল খরচ (IAS 2 ধাঁচে, কেবল দেখানো): বিলের দাম + আমাদের দেওয়া পরিবহন ভাড়া + আমাদের আনলোডিং
        get transportOurs() {
            return Number(this.transportCost) > 0 ? this.paisa(Number(this.transportCost)) : 0;
        },

        get landedCost() {
            return this.paisa(this.netPayable + this.transportOurs + this.unloadTotal);
        },

        get landedNote() {
            return String(texts.landedNote ?? '').replace(':price', this.money(this.netPayable));
        },

        // ✓ শেষবার পাকা করার পপআপ (মালিক, ২৮ নভেম্বর; [[final-confirm.js]])
        get finalTotalText() {
            return '৳' + this.money(this.netPayable);
        },

        get finalPaidText() {
            return '৳' + this.money(this.paidTotal);
        },

        get finalDueText() {
            return '৳' + this.money(this.invoiceDue > 0 ? this.invoiceDue : 0);
        },

        // ✓/⚠ "মাল বুঝে নিন"-এর উপরের লাইন
        get readyProblem() {
            if (! this.supplierId) return String(texts.ready?.needSupplier ?? '');
            if (this.lines.length === 0) return String(texts.ready?.needLines ?? '');
            if (this.transportNeedsWho) return String(texts.ready?.needCarrier ?? '');
            return '';
        },

        get readyLine() {
            return this.readyProblem || String(texts.ready?.ok ?? '');
        },

        toggleDiscountMode() {
            this.entry.discount_mode =
                this.entry.discount_mode === 'percent' ? 'amount' : 'percent';
        },

        /**
         * ⓘ সত্য/মিথ্যা ফেরায় — [[editLine()]]-কে জানতে হয় হাতের সারিটা সত্যিই উঠল কি না।
         */
        addToCart() {
            if (! this.picked) return false;

            /*
             * ⛔ দর ০ বা বিক্রয়দর ছাড়া কার্টে নয় — মালিক, ৩ অক্টোবর ২০২৬: *"ক্রয়দর, markup %, margin %,
             * বিক্রয়দর eigulo na dile cart e add hobe na, 0 price e add hobe na"*।
             * ⓘ markup বা margin দিলে বিক্রয়দর নিজেই বসে (`priced()`), তাই যাচাই বিক্রয়দরের ঘরেই।
             * ⓘ সার্ভারও একই কথা বলে ([[DirectPurchaseService::assertPriced()]]); উপহারের সারি আলাদা পথে, এখানে নয়।
             */
            this.entryError = '';

            if (! (Number(this.entry.rate) > 0)) {
                this.entryError = texts.needRate || '';
                this.focusRef('entryRate');

                return false;
            }

            if (! (Number(this.entry.sales_price) > 0)) {
                this.entryError = texts.needSalesPrice || '';
                this.focusRef('entrySalesPrice');

                return false;
            }

            /*
             * ⭐ সম্পাদনা — সারিটা **জায়গাতেই** বদলায়, নতুন সারি নয়। ⓘ চাবি, লট আর উপহার যেমন ছিল
             * তেমনই: লট কার্টের সারিতেই লেখা হয়, আর উপহার ঐ সারির সাথে বাঁধা।
             */
            const at = this.editingKey === null ? -1 : this.lines.findIndex(l => l.key === this.editingKey);

            if (at >= 0) {
                Object.assign(this.lines[at], this.entryFigures(), this.lotPart(this.entryLot(this.picked)));
                this.clearEntry();
                this.$nextTick(() => this.$refs.search?.focus());

                return true;
            }

            const lot = this.entryLot(this.picked);

            this.lines.push({
                key: this.nextKey++,
                id: this.picked.id,
                name: this.picked.name,

                /* ⭐ লটের তিনটা ঘর — আগে থেকে বসানো (`lotSeed`)।
                   ⓘ লট না-ধরা পণ্যে তিনটাই খালি, আর পর্দায় ঘরগুলো
                   আঁকাই হয় না — তাই সার্ভারে কিছু যায় না। */
                batch_no: lot.batch_no,
                expiry_date: lot.expiry_date,
                mrp: lot.mrp,
                lot_from: lot.from,

                ...this.entryFigures(),

                /* উপহারের তালিকা সারির সাথেই জন্মায়, চাহিদামতো
                   নয় — `line.gifts` না থাকলে Alpine-এর x-for
                   undefined-এ হোঁচট খেত, আর হ্যান্ডলারটা মাঝপথে
                   থেমে যেত। */
                gifts: [],
            });


            this.clearEntry();

            /* ⭐ লট ধরা সারিতে কার্সর সোজা লট-ঘরে — বসানো মানটা
               ঠিক থাকলে Enter, Enter, Enter, আর পরের পণ্য খোঁজা। */
            /* ⓘ লট এখন উপরের হলুদ বাক্সে (নমুনা v9) — কার্টে ঘর নেই, তাই কার্সর সোজা পরের পণ্য খোঁজায় */

            /* ?. — একটা ঘর খুঁজে না পাওয়া কখনো পুরো পর্দা
               থামানোর কারণ হওয়া উচিত নয়। এখানে ঠিক তা-ই
               হয়েছিল: focus() এররে Alpine থেমে যেত, কার্টের
               ঘরগুলোর name বাঁধা হত না, আর সাবমিটে সার্ভার
               কোনো লাইনই পেত না। ⓘ ফোকাসে তালিকা খোলে না (`browsing` বন্ধ) —
               কার্সর ঘরে অপেক্ষা করে, লিখলে তবে তালিকা (মালিক, ৩ অক্টোবর ২০২৬)। */
            this.$nextTick(() => this.$refs.search?.focus());

            return true;
        },

        /** উপরের বাক্সের সংখ্যাগুলো — নতুন সারি আর হালনাগাদ, দুই পথে একই */
        entryFigures() {
            return {
                qty: this.entry.qty || '1',
                free_qty: this.entry.free_qty || '',
                rate: this.entry.rate || '0',

                /* ⭐ ছাড়টা **টাকায়** বসে, শতাংশে নয় — যা পর্দায়
                   দেখা যাচ্ছিল ঠিক সেটাই। ⓘ শতাংশটা এন্ট্রির
                   ভঙ্গি ছিল, সারির তথ্য নয়। */
                discount: this.entryDiscount ? String(this.entryDiscount.toFixed(4)) : '',

                /* ভ্যাটের ধরনটা সারির সাথে যায়: সারিটা কার্টে
                   বসার পরেও পর্দা জানে ঘরটা দেখাতে হবে নাকি
                   সার্ভারকে কষতে দিতে হবে। */
                vat_mode: this.entry.vat_mode,
                tax: this.entry.tax || '',

                /* প্যাকের দুইটা ঘর — না বসালে সারিটা কার্টে
                   গিয়ে একক হারাত, আর "১ বাক্স" পিস হয়ে যেত। */
                unit_id: this.entry.unit_id || '',
                free_unit_id: this.entry.free_unit_id || '',
                unit: this.picked.unit || '',
                tax_rate: this.picked.tax_rate || 0,
                tax_inclusive: this.picked.tax_inclusive || false,

                sales_price: this.entry.sales_price || '',
                wholesale_price: this.entry.wholesale_price || '',

                /*
                 * দামের নীতি — কোন ঘরটা মানুষ নিজে লিখেছিলেন।
                 *
                 * ⓘ সার্ভার এটা লাইনে লেখে, আর বিল নিশ্চিত হলে
                 * পণ্যেও বসিয়ে দেয়। ⭐ পরের বার ঐ পণ্য বাছলে
                 * নীতিটা ফিরে আসে, আর ক্রয়দর বদলালে পর্দা
                 * জানে নতুন দাম কত হওয়া উচিত।
                 *
                 * ⚠️ নোঙর `sales_price` হলে শতাংশ পাঠানো হয় না:
                 * সেখানে নীতিটা *"দামটাই ঠিক"*, কোনো শতাংশ নয়।
                 */
                pricing_anchor: this.entry.anchor || '',
                pricing_pct: this.entry.anchor === 'markup'
                    ? (this.entry.markup || '')
                    : (this.entry.anchor === 'margin' ? (this.entry.margin || '') : ''),
            };
        },

        /**
         * ⭐ কার্টের সারিটা উপরের বাক্সে — মালিক, ৩ অক্টোবর ২০২৬: কার্টে লেখার ঘর নেই, সম্পাদনা (✎) চাপলে
         * পণ্য, পরিমাণ, ফ্রি, দর, markup, margin আর বিক্রয়দর উপরে বসে; "হালনাগাদ করুন" সারিটা জায়গাতেই বদলায়।
         *
         * ⓘ উপরে বসলে উপরের সব পাহারা আবার খাটে — দর ০ বা বিক্রয়দর ছাড়া হালনাগাদও হয় না ([[addToCart()]])।
         * ⚠️ হাতে অর্ধেক লেখা নতুন সারি থাকলে আগে সেটা কার্টে ওঠে; না উঠলে (দর নেই) সম্পাদনা খোলে না —
         * নাহলে ঐ লেখাটা নীরবে হারাত।
         */
        editLine(index) {
            const line = this.lines[index];

            if (! line) return;

            if (this.picked && this.editingKey !== line.key && ! this.addToCart()) return;

            const anchor = line.pricing_anchor || '';
            const entry = {
                ...this.blankEntry(),
                qty: line.qty || '',
                free_qty: line.free_qty || '',
                rate: line.rate || '',
                discount: line.discount || '',
                discount_mode: 'amount',
                tax: line.tax || '',
                vat_mode: line.vat_mode || 'amount',
                unit_id: line.unit_id || '',
                free_unit_id: line.free_unit_id || '',
                sales_price: line.sales_price || '',
                wholesale_price: line.wholesale_price || '',
                wanchor: line.wholesale_price ? 'wholesale_price' : '',
                markup: anchor === 'markup' ? (line.pricing_pct || '') : '',
                margin: anchor === 'margin' ? (line.pricing_pct || '') : '',
                anchor,
                batch_no: line.batch_no || '',
                expiry_date: line.expiry_date || '',
                mrp: line.mrp || '',
            };

            /* ⓘ নোঙরহীন বা দাম-নোঙরের সারিতেও markup ও margin দেখা যায় — দামটা ছুঁয়ে নয়, কেবল দুই শতাংশ
               ⚠️ নোঙরটা বদলায় না: হালনাগাদে সারির নীতি যেমন ছিল তেমনই যায় */
            const shown = reprice({ ...entry, anchor: anchor || 'sales_price' }, anchor || 'sales_price');

            if (entry.markup === '' && shown.markup !== undefined) entry.markup = shown.markup;
            if (entry.margin === '' && shown.margin !== undefined) entry.margin = shown.margin;
            Object.assign(entry, wreprice(entry, 'rate'));

            this.picked = this.productOf(line) || {
                id: line.id, name: line.name, unit: line.unit,
                tax_rate: line.tax_rate, tax_inclusive: line.tax_inclusive,
            };
            this.entry = entry;
            this.editingKey = line.key;
            this.lastKnownRate = String(line.rate || '');
            this.priceAsk = null;
            this.entryError = '';
            this.browsing = false;
            this.term = '';
            this.focusRef('entryQty');
        },

        clearEntry() {
            this.picked = null;
            this.entry = this.blankEntry();
            this.term = '';
            this.editingKey = null;
        },

        clearAll() {
            this.lines = [];
            this.paidNow = '';

            /* ⚠️ জমাগুলোও — নাহলে নতুন বিলে আগের বিলের টাকা
               বসে থাকত, আর কেউ সেটা খেয়াল না করে নিশ্চিত করে
               ফেলতেন। */
            this.deposits = [];
            this.depositDraft = {
                methodId: '', accountId: '', amount: '', reference: '', refDate: '', narration: '', chargeAmount: '',
            };

            this.carrierId = '';
            this.carrierName = '';
            this.transportCost = '';
            this.billDiscount = '';
            this.billDiscountMode = 'amount';
            this.billDiscountText = '';
            this.vehicleNo = '';
            this.driverName = '';

            /* ⚠️ তিনটা প্যানেলও বন্ধ হয় — খোলা রেখে দিলে নতুন
               ক্রয়ের পর্দায় আগের সরবরাহকারীর দরের তালিকা খুলে
               বসে থাকত, আর কেউ ওই দর ধরে দরাদরি করতেন। */
            this.chartOpen = false;
            this.depositOpen = false;
            this.transportOpen = false;
            this.noteOpen = false;
            this.shipmentOpen = false;

            /* ⓘ আনলোডিংও নতুন করে — আগের লরির বাছাই নতুন বিলে বসে থাকত */
            this.unloadOpen = false;
            this.unloadMode = '';
            this.unloadSplit = 'whole';
            this.unloadAmount = '';
            this.unloadAccountId = '';
            this.unloadContractorId = '';
            this.unloadReason = '';
            this.unloadPayee = '';
            this.unloadSame = '';
            this.unloadProblem = '';

            this.clearEntry();
        },

        /* ══ বিলের ছাড় — এক ঘর ══════════════════════════════════════════════════ */

        /** "2%" → শতাংশ ২; "500" → টাকা ৫০০ — সার্ভারের দুই ঘরে ভেঙে। ⓘ কমা বাদ, খালি = ছাড় নেই */
        readBillDiscount() {
            const raw = String(this.billDiscountText || '').replace(/,/g, '').trim();
            const percent = raw.endsWith('%');
            const value = (percent ? raw.slice(0, -1) : raw).trim();

            this.billDiscountMode = percent ? 'percent' : 'amount';
            this.billDiscount = value;
        },

        discountTextOf(value, mode) {
            const v = String(value ?? '').trim();

            return v === '' ? '' : (mode === 'percent' ? v + '%' : v);
        },

        /* ══ আনলোডিং বিল ═════════════════════════════════════════════════════════ */

        openUnloading() {
            this.unloadProblem = '';
            this.unloadOpen = true;
        },

        /** পণ্যের এক এককে মূল এককের কতটা — প্যাক না থাকলে ১ */
        packFactor(productId, unitId) {
            if (unitId === '' || unitId === null || unitId === undefined) return 1;

            const found = (this.packs[productId] ?? []).find((u) => String(u.id) === String(unitId));

            return found ? (Number(found.factor) || 1) : 1;
        },

        /** সারির কার্টন — (কেনা + ফ্রি, মূল এককে) ÷ কার্টনের মাপ; সার্ভারের [[UnloadingSplit::rows()]]-এর হুবহু */
        lineCartons(line) {
            const base = (Number(line.qty) || 0) * this.packFactor(line.id, line.unit_id)
                + (Number(line.free_qty) || 0) * this.packFactor(line.id, line.free_unit_id);
            const carton = Number(this.productOf(line)?.carton) || 1;

            return base / (carton > 0 ? carton : 1);
        },

        get unloadCartons() {
            return this.lines.reduce((s, l) => s + this.lineCartons(l), 0);
        },

        /** পণ্যের নিজের কার্টনপ্রতি দর, নইলে নিয়ন্ত্রণ প্যানেলের দর — সার্ভারের [[ChargesUnloading]]-এর ক্রম */
        defaultUnloadRateOf(line) {
            const own = this.productOf(line)?.unload_rate;

            /* ⓘ কেবল পণ্যের নিজের দর — নিয়ন্ত্রণ প্যানেলের সাধারণ দর আর প্রস্তাব হিসেবে বসে না (মালিক, ২৬ নভেম্বর ২০২৬) */
            return own === null || own === undefined || own === '' ? null : (Number(own) || 0);
        },

        unloadLineAmount(line) {
            return this.paisa(this.lineCartons(line) * (Number(line.unload_rate) || 0));
        },

        get unloadProductTotal() {
            return this.paisa(this.lines.reduce((s, l) => s + this.unloadLineAmount(l), 0));
        },

        /** প্রস্তাবিত — সারির নিজের দর, নইলে সাধারণ দর; সার্ভারের [[UnloadingSplit::expected()]] */
        get unloadSuggested() {
            return this.paisa(this.lines.reduce((s, l) => s + this.lineCartons(l) * (this.defaultUnloadRateOf(l) ?? 0), 0));
        },

        get unloadCostsUs() {
            return this.unloadMode === 'cash' || this.unloadMode === 'due';
        },

        get unloadTotal() {
            if (! this.unloadCostsUs) return 0;

            /* ⓘ খালি অঙ্কে আর প্রস্তাব বসে না — যা দেওয়া হলো, সেটাই লিখতে হয় */
            return this.unloadSplit === 'product'
                ? this.unloadProductTotal
                : (Number(this.unloadAmount) > 0 ? this.paisa(Number(this.unloadAmount)) : 0);
        },

        /** সার্ভারে যায় — পণ্য ধরে হলে হারগুলোর যোগফল; পুরো চালানে লেখা অঙ্ক (খালি = সার্ভার প্রস্তাব বসায়) */
        get unloadAmountSent() {
            if (! this.unloadCostsUs) return '';

            return this.unloadSplit === 'product' ? this.unloadProductTotal.toFixed(2) : String(this.unloadAmount || '');
        },

        /** সারির হাতের দর — কেবল "পণ্য ধরে"-তে; নইলে খালি (সার্ভার পণ্যের দর বা সমান ভাগ ধরে) */
        unloadRateOf(line) {
            return this.unloadSplit === 'product' && this.unloadCostsUs ? String(line.unload_rate ?? '') : '';
        },

        setUnloadSplit(kind) {
            this.unloadSplit = kind === 'product' ? 'product' : 'whole';

            if (this.unloadSplit !== 'product') return;

            /* ⓘ খালি হারে পণ্যের নিজের দর বসে — মানুষ কেবল আলাদাগুলো বদলান */
            this.lines.forEach((line) => {
                const own = this.defaultUnloadRateOf(line);

                if (own !== null && (line.unload_rate === undefined || line.unload_rate === null || String(line.unload_rate) === '')) {
                    line.unload_rate = Number(own).toFixed(2);
                }
            });
        },

        applySameRate() {
            const rate = String(this.unloadSame ?? '').trim();

            if (rate === '' || ! (Number(rate) >= 0)) return;

            this.lines.forEach((line) => { line.unload_rate = rate; });
        },

        /** ডানের ঘরের এক লাইন — "হাম্মালি ঠিকাদারের কাছে বাকি · 531.50" */
        get unloadSummary() {
            const modes = texts.unloadModes || {};

            if (this.unloadMode === '') return texts.unloadNotChosen || '';

            const name = modes[this.unloadMode] || '';

            /* ⓘ খরচ হলে কেবল অঙ্ক (কে পাবে তা পপআপে); নইলে পথের নাম — সারিটা এক লাইনে থাকে */
            return this.unloadCostsUs ? this.money(this.unloadTotal) : name;
        },

        /** "ঠিক আছে — বিলে বসান" — সার্ভারের নিয়ম আগেই দেখে, তারপর বন্ধ ([[LabourCost::read()]]) */
        saveUnloading() {
            this.unloadProblem = this.unloadMissing();

            if (this.unloadProblem === '') this.unloadOpen = false;
        },

        unloadMissing() {
            const t = texts.unload || {};

            if (this.unloadMode === '') return t.pick || '';
            if (this.unloadMode === 'cash' && String(this.unloadContractorId || '') === '' && String(this.unloadPayee || '').trim() === '') return t.payee || '';
            if (this.unloadMode === 'cash' && String(this.unloadAccountId || '') === '') return t.till || '';
            if (this.unloadMode === 'due' && String(this.unloadContractorId || '') === '') return t.contractor || '';
            if (this.unloadMode === 'none' && String(this.unloadReason || '').trim().length < 3) return t.reason || '';
            if (this.unloadCostsUs && ! (this.unloadTotal > 0)) return t.amount || '';

            return '';
        },

        // ── কার্টের অঙ্ক ────────────────────────────────────

        /* ⚠️ সারির ভ্যাটটা আর সরাসরি `line.tax` নয়।

           সারিটা নিজের ধরন মনে রাখে, তাই "পণ্য অনুযায়ী" হলে
           অঙ্কটা পণ্যের হার থেকে কষতে হয় — ঠিক যেভাবে সার্ভার
           কষবে। ⛔ আগের মতো `line.tax` পড়লে ওই সারিগুলোর ভ্যাট
           পর্দায় ০ দেখাত, অথচ খতিয়ানে বসত পুরো অঙ্ক, আর
           "মোট দেয়" দুই জায়গায় দুই রকম হত। */
        lineTax(line) {
            return this.taxOn(this.lineGoods(line) - this.billShareOf(line), line.vat_mode, line.tax, line);
        },

        lineNet(line) {
            const net = this.lineGoods(line) - this.billShareOf(line);

            /* দামের ভিতরের ভ্যাটে মোট বাড়ে না; দরেই ওটা আছে। */
            return line.tax_inclusive && line.vat_mode === 'product'
                ? net
                : net + this.lineTax(line);
        },

        /** ছবির `Total Qty` — কেনা আর ফ্রি একসাথে। */
        lineTotalQty(line) {
            return (Number(line.qty) || 0) + (Number(line.free_qty) || 0);
        },

        get subTotal() {
            return this.lines.reduce((s, l) => s + this.lineGoods(l), 0);
        },

        /** সারির মাল — দর × পরিমাণ − সারির নিজের ছাড়; বিলের ছাড়ের আগে। */
        lineGoods(line) {
            return (Number(line.qty) || 0) * (Number(line.rate) || 0) - (Number(line.discount) || 0);
        },

        /* ⓘ পয়সা পর্যন্ত, অর্ধেক উপরে — সার্ভারের `Money::round()`।
           ⚠️ EPSILON ছাড়া ১.০০৫ ভাসমান বিন্দুতে ১.০০৪৯… হয়ে নিচে নামত। */
        paisa(value) {
            return Math.sign(value) * Math.round((Math.abs(value) + Number.EPSILON) * 100) / 100;
        },

        /** গোটা বিলের ছাড়, টাকায় — শতাংশ হলে মালের মোট থেকে কষা। */
        get billDiscountAmount() {
            const given = Number(this.billDiscount) || 0;

            if (given <= 0) return 0;

            return this.paisa(this.billDiscountMode === 'percent' ? this.subTotal * given / 100 : given);
        },

        /* ⛔ মোটের চেয়ে বড় ছাড় — সার্ভার থামায়, পর্দা আগেই বলে। */
        get billDiscountTooBig() {
            return this.billDiscountAmount > this.paisa(this.subTotal) + 0.001;
        },

        /*
         * ⭐ প্রতিটা সারির ভাগ — সারির মালের অনুপাতে, পয়সায় গোল, আর
         * শেষ যে সারির মাল শূন্যের বেশি সে বাকিটা নেয়। ⚠️ নিয়মটা
         * সার্ভারের হুবহু; না মিললে সারির ভ্যাট পর্দায় এক আর খাতায়
         * আরেক হত।
         */
        get billShares() {
            const amount = this.billDiscountAmount;
            const goods = this.lines.map(l => this.lineGoods(l));
            const total = goods.reduce((s, g) => s + g, 0);

            if (amount <= 0 || total <= 0 || this.billDiscountTooBig) return goods.map(() => 0);

            const last = goods.reduce((at, g, i) => (g > 0 ? i : at), -1);
            let left = amount;

            return goods.map((g, i) => {
                if (g <= 0) return 0;

                const share = i === last ? this.paisa(left) : this.paisa(amount * g / total);
                left -= share;

                return share;
            });
        },

        billShareOf(line) {
            const i = this.lines.indexOf(line);

            return i < 0 ? 0 : (this.billShares[i] || 0);
        },

        get taxTotal() {
            if (! this.vatEnabled) return 0;

            return this.lines.reduce((s, l) => s + this.lineTax(l), 0);
        },

        /**
         * মন্তব্যের ঘরটা খুলে কার্সর ভিতরে।
         *
         * ⚠️ `$nextTick` ছাড়া `focus()` কিছুই করত না: ওই মুহূর্তে
         * ঘরটা এখনো `x-show`-এর নিচে লুকানো, আর লুকানো ঘরে
         * কার্সর বসে না। ⓘ বোতামটা তখন খুলত ঠিকই, কিন্তু
         * লিখতে আরেকটা ক্লিক লাগত।
         */
        openNote() {
            this.noteOpen = ! this.noteOpen;

            if (this.noteOpen) this.$nextTick(() => this.$refs.note?.focus());
        },

        /** ছবির `Total Purchase Qnty` — কেবল কেনা, ফ্রি ছাড়া। */
        get boughtQty() {
            return this.lines.reduce((s, l) => s + (Number(l.qty) || 0), 0);
        },

        /** রসিদের ছকের "ফ্রি পাওয়া গেল" — কেবল পরিমাণ, টাকা নয়। */
        get freeTotal() {
            return this.lines.reduce((s, l) => s + (Number(l.free_qty) || 0), 0);
        },

        /* ⭐ তালিকার নিচের "সর্বমোট" সারি (নমুনা ২৭ নভেম্বর, বিক্রয়ের মতো) — প্রতিটা অঙ্ক নিজের কলামের নিচে; কেবল যোগফল, নতুন হিসাব নয় */
        get footDiscount() {
            return this.lines.reduce((s, l) => s + (Number(l.discount) || 0), 0);
        },

        get footAmount() {
            return this.lines.reduce((s, l) => s + this.lineNet(l), 0);
        },

        get footUnload() {
            return this.lines.reduce((s, l) => s + this.unloadShareOf(l), 0);
        },

        get footLabel() {
            return String(texts.grandTotal ?? '') + ' · ' + this.lines.length + ' ' + String(texts.items ?? '');
        },

        /* ⏳ খরচ ও রাউন্ডিং এখানে যোগ হবে — কিন্তু সেবা ও
           ডাটাবেসের ঘর বসার পরেই, একসাথে। কারণটা কার্ডের
           কমেন্টে লেখা: পর্দায় যোগ করে খতিয়ানে না বসালে
           সংখ্যাটা নীরবে মিথ্যা হয়। */
        get netPayable() {
            return this.subTotal - (this.billDiscountTooBig ? 0 : this.billDiscountAmount) + this.taxTotal;
        },

        /* এই বিলে কত বাকি — আগে এটার নাম ছিল `balanceDue`।
           ⓘ নামটা বদলেছে কারণ পর্দায় এখন **দুইটা** বকেয়া:
           এই বিলেরটা, আর সরবরাহকারীকে মোট। এক নামে দুই অর্থ
           থাকলে দুইজন মানুষ দুইটা উত্তর পান। */
        get invoiceDue() {
            return this.balanceDue;
        },

        /*
         * ⭐ সরবরাহকারীকে মোট কত — ছবির `DUE`।
         *
         * `DUE = এই বিলে বাকি + আগের বকেয়া`
         *
         * ⚠️ আগের বকেয়া ঋণাত্মক হতে পারে — অগ্রিম দেওয়া
         * থাকলে। ⓘ তখন যোগফলটা এমনিতেই কমে, আর সেটাই ঠিক:
         * অগ্রিম টাকাটা এই বিলের দায় মেটায়।
         */
        get totalDue() {
            return this.invoiceDue + this.previousDue;
        },


        /* ⚠️ দুইটাই বাদ যায় — জমার সারিগুলো **আর** পুরনো একক
           ঘরটা। ⓘ পর্দায় আজ কেবল সারিগুলোই ভরা হয়, কিন্তু
           `paidNow` এখনো কোডে আছে (API ও ইমপোর্টের জন্য), আর
           যোগফল থেকে বাদ না দিলে কোনো একদিন বকেয়া ভুল দেখাত। */
        get balanceDue() {
            const paid = this.paidTotal + (Number(this.paidNow) || 0);
            const due = this.netPayable - paid;

            return due > 0 ? due : 0;
        },

        get totalQty() {
            return this.lines.reduce(
                (s, l) => s + (Number(l.qty) || 0) + (Number(l.free_qty) || 0), 0,
            );
        },

        /*
         * পাঠানোর আগে দুইটা প্রশ্ন।
         *
         * বেশি টাকা দেওয়া মানে সরবরাহকারীর কাছে অগ্রিম জমা —
         * সেটা বৈধ, কিন্তু বেশিরভাগ সময় ওটা টাইপো। আর দুইবার
         * পাঠানো মানে দুইটা চালান, দুইবার মাল।
         */
        /* ভাড়া আছে অথচ কে আনল বলা নেই — সার্ভারও এটাই আটকায়,
           কিন্তু পর্দায় আগে বলাটাই ভদ্রতা: সাবমিটের পর ভুল
           দেখানো মানে বিশ লাইন টাইপ করার পর জানা। */
        get transportNeedsWho() {
            return Number(this.transportCost) > 0
                && ! this.carrierId
                && this.carrierName.trim() === '';
        },

        /** ধরনটার প্রথম অংশ — `credit:7` থেকে `credit`। */
        get termKind() {
            return String(this.termChoice || '').split(':')[0];
        },

        /** কোম্পানির ছকে দেখানোর জন্য — `2026-09-20` → `20-09-2026`। */
        get dueOnShown() {
            const parts = String(this.dueOn || '').split('-');

            return parts.length === 3 ? `${parts[2]}-${parts[1]}-${parts[0]}` : '';
        },

        /**
         * শর্তটাকে একটা তারিখে অনুবাদ করা।
         *
         * ⚠️ গোনাটা **বিলের তারিখ থেকে**, আজ থেকে নয় — পুরনো
         * তারিখের বিল তোলা হলে পরিশোধের তারিখও পিছিয়ে বসে।
         *
         * ⓘ `a fixed date`-এ কিছু গোনা হয় না: তারিখটা মানুষটা
         * নিজে বাছেন, আর নিচের লাইনটাই তখন লেখার ঘর।
         */
        termPicked() {
            const [kind, days] = String(this.termChoice || '').split(':');

            if (kind === 'fixed') {
                /* ⚠️ আগের হিসাব করা তারিখটা মুছে দেওয়া হয়,
                   নাহলে মানুষটা তারিখের ঘরে একটা **আগের
                   হিসাবের** তারিখ বসা দেখতেন আর ভাবতেন
                   তিনিই বসিয়েছেন। */
                this.dueOn = '';

                return;
            }

            const from = new Date(this.boxValue('trx_date') || Date.now());

            if (Number.isNaN(from.getTime())) {
                this.dueOn = '';

                return;
            }

            if (kind === 'month_end') {
                /*
                 * ⭐ বিলের **মাসের** শেষ দিন — মালিকের
                 * `Cr. Upto Closing date`।
                 *
                 * ⚠️ `new Date(y, m + 1, 0)` মানে "পরের মাসের
                 * শূন্যতম দিন", অর্থাৎ চলতি মাসের শেষ দিন।
                 * ⛔ `addDays(30)` দিয়ে গুনলে ফেব্রুয়ারিতে
                 * মার্চে গিয়ে পড়ত, আর লিপ ইয়ারে আরও একদিন।
                 *
                 * ⓘ মাসটা **বিলের তারিখের** মাস, আজকের নয় —
                 * পুরনো তারিখের বিল বসালে ঐ মাসের শেষ।
                 */
                this.dueOn = this.isoDate(
                    new Date(from.getFullYear(), from.getMonth() + 1, 0)
                );

                return;
            }

            if (kind === 'cash') {
                this.dueOn = this.isoDate(from);

                return;
            }

            from.setDate(from.getDate() + (Number(days) || 0));
            this.dueOn = this.isoDate(from);
        },

        /**
         * তারিখটা `YYYY-MM-DD` হয়ে।
         *
         * ⚠️ `toISOString()` নয় — ওটা UTC-তে নামায়, আর
         * বাংলাদেশে সন্ধ্যার পর তারিখটা একদিন পিছিয়ে যেত।
         */
        isoDate(d) {
            return [
                d.getFullYear(),
                String(d.getMonth() + 1).padStart(2, '0'),
                String(d.getDate()).padStart(2, '0'),
            ].join('-');
        },

        /** বাছা উপায়টার সারি — id ধরে। */
        get depositMethod() {
            return this.depositMethods.find(
                m => String(m.id) === String(this.depositDraft.methodId)
            ) || null;
        },

        get depositNeedsReference() {
            return !! this.depositMethod?.needsReference;
        },

        /* ── কোন উপায়ে কোন খাত ─────────────────────────────

           ⚠️ ক্রয়ের চেক বিক্রয়ের চেকের উল্টো, আর নকল করলে ভুল
           হত। বিক্রয়ে চেক **পাওয়া** যায়, তাই ওদিকে ১১০৪ (হাতে
           আসা চেক) — ব্যাংক নয়, কারণ পাওয়া চেক এখনো টাকা নয়।
           ক্রয়ে চেক **দেওয়া** হয়, আর তখন ব্যাংকের খাতাই কমে।

           ⛔ হিসাবের দিক থেকে ইস্যু করা চেকের আসল ঘর `2115`
           (ইস্যু করা চেক, একটা দায়) — পাশ হওয়া পর্যন্ত ব্যাংক
           কমার কথা নয়। ⓘ কিন্তু আজকের [[PaymentService::confirm]]
           যে খাত বাছা হয় সেটাই কমায়, `instrument` যা-ই হোক —
           অর্থাৎ ফাঁকটা এই প্যানেলের আগেও ছিল, আর চেক-রেজিস্টার
           ([[ChequeService]]) ক্রয়ের পরিশোধে যুক্ত হলে তবেই
           সারবে। **এখানে লিখে রাখা হলো, যাতে দিনটা এলে জায়গাটা
           খুঁজতে না হয়।**

           ⚠️ উপায় না বাছা পর্যন্ত **একটাও খাত নয়** — খালি
           তালিকা আর "সব খাত" দুইটা আলাদা অবস্থা। সব দেখালে কেউ
           নগদের খাতে চেকের টাকা বসিয়ে দিতেন। */
        depositKindParents: {
            ...accountCodes,
        },

        get depositAccounts() {
            if (! this.depositDraft.methodId) return [];

            const parent = this.depositKindParents[this.depositMethod?.kind];

            /* ⓘ উপায়ের `kind` অচেনা হলে ছাঁকনিটা চুপ করে থাকে,
               সব খাত দেখায় — ভুল কনফিগে পর্দাটা অচল হওয়ার চেয়ে
               সেটা ভালো। */
            if (! parent) return this.moneyAccounts;

            return this.moneyAccounts.filter(a => a.parent === parent);
        },

        /** উপায় বাছার সাথে সাথে তার নিজের খাতটা বসে যায়। */
        methodPicked() {
            this.depositDraft.accountId = this.depositMethod?.accountId || '';
        },

        /* ⭐ চার্জের ঘর — কেবল ব্যাংক ও মোবাইল ব্যাংকিংয়ে (২৭ সেপ্টেম্বর ২০২৬)।
           ⛔ নগদে চার্জ হয় না, আর চেকের টাকা আজ যায় না — দুইটাতেই সার্ভার থামাত। */
        get depositIsBank() {
            return this.depositMethod?.kind === 'bank';
        },

        get depositHasCharge() {
            return this.depositIsBank || this.depositMethod?.kind === 'mfs';
        },

        /* ⓘ সারির চার্জ — সারির **নিজের** উপায় দেখে, খসড়া থেকে নয়।
           ⚠️ কেউ বিকাশ বেছে চার্জ লিখে পরে নগদে বদলালে মানটা রয়ে যায় —
           ধরন না দেখলে নগদের সারির সাথে চার্জ সার্ভারে চলে যেত। */
        chargeOf(row) {
            const kind = this.depositMethods.find(m => String(m.id) === String(row?.methodId))?.kind;

            if (kind !== 'bank' && kind !== 'mfs') return '';

            const charge = String(row?.chargeAmount ?? '').trim();

            return Number(charge) > 0 ? charge : '';
        },

        get depositReady() {
            const charge = this.depositHasCharge ? Number(this.depositDraft.chargeAmount || 0) : 0;

            return this.depositDraft.methodId !== ''
                && this.depositDraft.accountId !== ''
                && Number(this.depositDraft.amount) > 0
                /* ⛔ চার্জ অঙ্কের সমান বা বেশি নয় — সার্ভারও ফেরায় (lt:deposits.*.amount) */
                && charge >= 0
                && charge < Number(this.depositDraft.amount);
        },

        addDeposit() {
            if (! this.depositReady) return;

            this.deposits.push({ ...this.depositDraft });

            this.depositDraft = {
                methodId: '', accountId: '', amount: '', reference: '', refDate: '', narration: '', chargeAmount: '',
            };
        },

        dropDeposit(index) {
            this.deposits.splice(index, 1);
        },

        /** তালিকায় নাম দেখানোর জন্য — id নয়। */
        methodName(id) {
            return this.depositMethods.find(
                m => String(m.id) === String(id)
            )?.label || '';
        },

        /* ⓘ সার্ভারও এই যোগটা নিজে করে — পর্দার সংখ্যা বিশ্বাস
           করে খাতায় কিছু বসানো হয় না। */
        get paidTotal() {
            return this.deposits.reduce(
                (sum, row) => sum + (Number(row.amount) || 0), 0
            );
        },

        guard(event) {
            /* ⭐ প্রতিবার নতুন করে — আগের অভিযোগটা ঠিক করার পরেও পর্দায়
               থেকে গেলে মানুষ ভাবতেন কাজ হয়নি */
            this.stopped = '';

            /* ⓘ `busy` ভুল নয়, ওটা দুইবার পাঠানোর পাহারা — তাই চুপচাপ */
            if (this.busy) {
                event.preventDefault();

                return;
            }

            if (this.lines.length === 0) {
                event.preventDefault();
                this.stopped = texts.needALine || '';
                this.focusRef('search');

                return;
            }

            /* ⛔ কার্টে বসার পরে কেউ সারির দর ০ করলে বা বিক্রয়দর মুছলে — পাঠানো নয় (মালিক, ৩ অক্টোবর ২০২৬) */
            if (this.lines.some((line) => ! (Number(line.rate) > 0) || ! (Number(line.sales_price) > 0))) {
                event.preventDefault();
                this.stopped = texts.needPricedLines || '';

                return;
            }

            /* ⓘ খালি লট আর থামায় না — ৫ অক্টোবর ২০২৬ থেকে সংরক্ষণে নিজে বসে (`PurchaseLots`) */

            /* ⛔ আনলোডিং বিল না বসালে পাঠানো নয় — সার্ভারও থামায় ([[LabourCost::assertComplete()]]); পর্দা আগেই পপআপ খোলে */
            if (this.unloadRequired && this.unloadMissing() !== '') {
                event.preventDefault();
                this.stopped = this.unloadMissing();
                this.unloadProblem = this.stopped;
                this.unloadOpen = true;

                return;
            }

            const paid = this.paidTotal + (Number(this.paidNow) || 0);

            if (paid > this.netPayable
                && ! window.confirm(texts.paidMoreConfirm)) {
                event.preventDefault();

                return;
            }

            /* ⚠️ ভাড়া লিখে কে আনল না বললে সার্ভার ফিরিয়ে দেবে।
               এখানে আগেই থামানো হয়, নাহলে পুরো ফর্মটা গিয়ে
               ভুলসহ ফিরত — আর সেটা কাউন্টারে এক মিনিটের ক্ষতি। */
            if (this.transportNeedsWho) {
                event.preventDefault();
                this.stopped = texts.needACarrier || '';

                /*
                 * ⛔ প্যানেলটা আগে খোলা — নাহলে বার্তাটা মিথ্যা বলত।
                 *
                 * ⚠️ পরিবহনের ঘরগুলো গুটানো থাকে, আর গুটানো অবস্থায়
                 * ব্রাউজার ওখানে ফোকাসও নেয় না। ⓘ তখন পর্দা বলত
                 * *"বাহক বাছুন"*, অথচ বাছার ঘরটাই দেখা যেত না — আর
                 * এটা ধরা পড়েছে কেবল পাতাটা সত্যিই খুলে দেখে, কারণ
                 * নকল `$refs` নিয়ে পরীক্ষায় ফোকাস "নড়েছিল"।
                 */
                this.transportOpen = true;

                /*
                 * ⛔ যেটা সত্যিই ব্যবহার করা যায়, কার্সর তার কাছেই।
                 *
                 * ⚠️ বাহকের তালিকাটা `x-show="carriers.length > 0"` —
                 * আর এই ফাইলের পাশের মন্তব্যেই লেখা আছে যে কোনো
                 * সরবরাহকারী TRANSPORT ধরনে না থাকায় **প্রথম দিন থেকেই**
                 * তালিকাটা খালি। ⓘ তখন হাতে-নাম লেখার ঘরটাই একমাত্র পথ।
                 *
                 * ⛔ লুকানো ঘরে ফোকাস দিলে ব্রাউজার কিছুই করে না, আর
                 * কার্সর বোতামেই পড়ে থাকত — অর্থাৎ বার্তাটা "বাহক বাছুন"
                 * বলত, আর বাছার কিছু পর্দায় থাকত না।
                 */
                this.focusRef(this.carriers.length > 0 ? 'carrier' : 'carrierName');

                return;
            }

            /* ⚠️ মোছা নয়, সরিয়ে রাখা — সার্ভার ফিরিয়ে দিলে
               পাতাটা যেন খালি হয়ে না ফেরে। */
            this.parkDraft();

            this.busy = true;
        },

        /**
         * কার্সরটা ঐ ঘরে নিয়ে যাওয়া যেখানে কাজটা বাকি।
         *
         * ⚠️ `$refs` না থাকলে চুপচাপ ফিরে যায় — পরীক্ষায় আর মাউন্ট হওয়ার
         * আগে ওটা থাকে না, আর একটা বার্তা দেখানোর চেষ্টায় পর্দা ভাঙা
         * সবচেয়ে বাজে বদল।
         */
        focusRef(name) {
            this.$nextTick(() => this.$refs?.[name]?.focus());
        },

        // ── লট ─────────────────────────────────────────────────

        /** এই সারির পণ্য — তালিকা থেকে, সারির নিজের কপি নয়। */
        productOf(line) {
            return this.catalogue.find(p => String(p.id) === String(line.id)) || null;
        },

        /**
         * সারিটা লট চায় কি না।
         *
         * ⚠️ তালিকা থেকে পড়া, সারিতে রাখা চিহ্ন থেকে নয় — পুরনো খসড়ার
         * সারিতে ঐ চিহ্ন নেই, আর তখন লট ধরা পণ্য লট ছাড়াই পাঠানো যেত।
         */
        tracksLot(line) {
            return !! this.productOf(line)?.track_batch;
        },

        /**
         * নতুন সারির লট কোথা থেকে বসবে।
         *
         * ১ · কার্টে এই পণ্যের আগের সারি — একই গাড়ির একই পণ্য সাধারণত
         *     একই লট (আলাদা হলে মানুষটা বদলে দেন)
         * ২ · নইলে খালি — সংরক্ষণে কাগজের লট নম্বর নিজে বসে
         *     (`051026/01-LOT`, [[PurchaseLots]])
         *
         * ⛔ ৫ অক্টোবর ২০২৬ পর্যন্ত দ্বিতীয় ধাপ ছিল "গতবারের লট"
         * ([[LastLotFor]]); মালিকের আদেশে তার জায়গায় নতুন নম্বর —
         * পুরনো লট বসালে নতুন মাল পুরনো লটে, পুরনো মেয়াদে মিশত।
         */
        /** উপরের হলুদ বাক্সে লেখা লট — কিছু লেখা থাকলে সেটাই, নইলে কার্টের আগের সারি বা খালি ([[lotSeed()]]) */
        entryLot(product) {
            const typed = ['batch_no', 'expiry_date', 'mrp'].some((k) => String(this.entry[k] ?? '').trim() !== '');

            if (! product || ! product.track_batch) return { batch_no: '', expiry_date: '', mrp: '', from: '' };

            return typed
                ? { batch_no: this.entry.batch_no || '', expiry_date: this.entry.expiry_date || '', mrp: this.entry.mrp || '', from: 'typed' }
                : this.lotSeed(product);
        },

        lotPart(lot) {
            return { batch_no: lot.batch_no, expiry_date: lot.expiry_date, mrp: lot.mrp, lot_from: lot.from };
        },

        /** সারির আনলোডিংয়ের ভাগ — পণ্য ধরে হলে নিজের হার; পুরো চালানে হলে কার্টন ধরে ভাগ (সার্ভারের [[UnloadingSplit::split()]]-এর মতো, দেখানোর জন্য) */
        unloadShareOf(line) {
            if (! this.unloadCostsUs) return 0;
            if (this.unloadSplit === 'product') return this.unloadLineAmount(line);

            const cartons = this.unloadCartons;

            return cartons > 0 ? this.paisa(this.unloadTotal * this.lineCartons(line) / cartons) : 0;
        },

        lotSeed(product) {
            const blank = { batch_no: '', expiry_date: '', mrp: '', from: '' };

            if (! product || ! product.track_batch) return blank;

            for (let i = this.lines.length - 1; i >= 0; i--) {
                const earlier = this.lines[i];

                if (String(earlier.id) === String(product.id) && String(earlier.batch_no || '').trim() !== '') {
                    return {
                        batch_no: earlier.batch_no,
                        expiry_date: earlier.expiry_date || '',
                        mrp: earlier.mrp || '',
                        from: 'line',
                    };
                }
            }

            return blank;
        },

        /**
         * সারির নিচের বার্তা — খালি মানে কিছু বলার নেই।
         *
         * ⓘ কেবল সার্ভারের বার্তা — খালি লট পর্দা আর আটকায় না (৫ অক্টোবর
         * ২০২৬ থেকে সংরক্ষণে নিজে বসে)। ⭐ লট লিখলেই সরে যায়।
         */
        /* ⭐ "খালি রাখলে নিজে বসবে" ইশারা — লট ধরা সারি, লট খালি, আর কোনো বার্তা নেই।
           ⓘ x-data-র নিজের মেথড, কারণ CSP-র Alpine `String(...)`-এর মতো গ্লোবাল ডাক চালায় না (NoAlpineBindingCallsAGlobal). */
        lotAutoHint(line, index) {
            return this.tracksLot(line)
                && String(line.batch_no || '').trim() === ''
                && ! this.lotProblem(line, index);
        },

        lotProblem(line, index) {
            if (! this.tracksLot(line)) return '';
            if (String(line.batch_no || '').trim() !== '') return '';

            return this.lotErrors[index] ?? this.lotErrors[String(index)] ?? '';
        },

        /**
         * সারি মোছা — আর সার্ভারের সারি-ধরা বার্তাগুলোও।
         *
         * ⚠️ বার্তাগুলো সারির **ক্রম** ধরে বাঁধা; উপরের একটা সারি মুছলে
         * নিচেরগুলো এক ধাপ ওঠে, আর পুরনো বার্তা ভুল সারির নিচে বসত।
         */
        dropLine(index) {
            /* ⓘ উপরে খোলা সারিটাই মুছলে বাক্সও খালি — নাহলে "হালনাগাদ" এমন সারি খুঁজত যা আর নেই */
            if (this.lines[index]?.key === this.editingKey) this.clearEntry();

            this.lines.splice(index, 1);
            this.lotErrors = {};
        },

        focusLot(index) {
            const box = this.$root.querySelector('[name="lines[' + index + '][batch_no]"]');

            if (box) {
                box.focus();
                box.select?.();
            }
        },

        /**
         * Enter — লটের পরের ঘরে; শেষ ঘরের পর পরের পণ্য খোঁজা।
         *
         * ⚠️ `prevent` ব্লেডেই: ফর্মের ভিতরে Enter মানে ফর্ম জমা, আর
         * অর্ধেক লেখা কার্ট সার্ভারে চলে যেত।
         */
        lotNext(event) {
            const group = event?.target?.closest?.('[data-lot-fields]');
            const boxes = group ? Array.from(group.querySelectorAll('[data-lot-field]')) : [];
            const at = boxes.indexOf(event?.target);

            if (at >= 0 && at < boxes.length - 1) {
                boxes[at + 1].focus();

                return;
            }

            this.$root.querySelector('input[x-ref="search"]')?.focus();
        },

        money(v) {
            return taka(v);
        },

        qty(v) {
            return String(Number(v || 0));
        },

        /*
         * ⓘ নিচের দুইটা আগে ব্লেডে `a; b` আকারে ছিল — CSP-Alpine একটার
         * বেশি বাক্য পড়ে না (১৯ সেপ্টেম্বর ২০২৬, নিরীক্ষার ধাপ ৩.১)।
         */

        /** খোঁজার চিহ্ন — পুরো তালিকা খোলে/বন্ধ করে, আর ঘরে ফোকাস রাখে */
        toggleBrowsing() {
            this.browsing = ! this.browsing;
            this.$refs.search.focus();
        },

        /**
         * পুরো তালিকা খোলা — ঘরে ক্লিক বা নিচের তীর। ⛔ ফোকাসে নয় — মালিক, ৩ অক্টোবর ২০২৬: *"ekta product add
         * er por ro add er jonno list bose auto, eta biroktikor"*। ⓘ লিখলে তালিকা এমনিতেই আসে (`visible`)।
         */
        openBrowsing() {
            this.browsing = true;
        },

        /** তালিকা থেকে বাছা — তালিকাটা বন্ধ হয় */
        pickFromList(product) {
            this.browsing = false;
            this.pick(product);
        },
    };
}
