/**
 * কাউন্টারে সরাসরি বিক্রয় — পর্দার পুরো যুক্তি।
 *
 * ── ⭐ কেন ফাইলে, ব্লেডের ভিতরে নয় — ১৮ সেপ্টেম্বর ২০২৬ ───────────────
 * নিরীক্ষার ধাপ ৪.১: *"ইনলাইন `<script>`-এর যুক্তি `resources/js/counter/`
 * ফোল্ডারে মডিউল হিসেবে সরান"*। এই ফাইলটা ব্লেডের ভিতরে **১,৪৫৩ লাইন**
 * ছিল, আর ব্লেড ফাইলটা মোট ৪,৪১৩।
 *
 * ── ⛔ ইনলাইন থাকার তিনটা দাম ────────────────────────────────────────
 * ⓵ কোনো পরীক্ষা লেখা যেত না। ⚠️ দরের হিসাব, ছাড়, খসড়া সংরক্ষণ —
 *   প্রতিটাই টাকার অঙ্ক, আর একটাও মাপা হত না।
 *
 * ⓶ অনুবাদে একটা অ্যাপস্ট্রফি থাকলেই স্ট্রিং শেষ হয়ে যেত, আর Blade
 *   মন্তব্যের ভিতরের `{{ }}`-ও পার্স হত ([[party-voucher.js]]-এ একই
 *   কারণ লেখা আছে — এই ফাঁদে আগে পড়া হয়েছে)।
 *
 * ⓷ ক্রয়ের কাউন্টারে প্রায় একই যুক্তি আলাদা করে লেখা, আর নিরীক্ষায়
 *   দেখা গেছে **একই বাগ চার জায়গায়** পাওয়া গেছে (কমিট 9197153)।
 *   ⓘ এটাই নকলের সরাসরি দাম।
 *
 * ── ⚠️ সই বদলেছে: অবস্থান নয়, নামধারী ঘর ─────────────────────────────
 * আগে `directSale(catalogue, customers, walkinId, vatEnabled, packs)` —
 * আর বাকি আটটা মান ব্লেড থেকে **ফাংশনের ভিতরে** `@js(...)` দিয়ে ঢুকত।
 * ⛔ অর্থাৎ ফাংশনটা তার নিজের ইনপুট কোথা থেকে আসছে তা জানত না।
 *
 * ⭐ এখন সবগুলোই একটা অবজেক্টে, তাই ফাংশনটা বিশুদ্ধ — যা লাগে তা সে
 * চায়, আর ব্লেড কেবল দেয়।
 */

import { taka } from '../components/money.js'
import { freeFromStock, lineMargin, marginLabel } from './margin.js'
import { applyPrices, fetchPrices } from './customer-prices.js'
import { searchWords } from '../party-search.js'

/*
 * ⓘ জমার খালি খসড়া — তিন জায়গায় লাগে (শুরু, "যোগ করুন"-এর পরে, "সব
 * মুছুন")। ⛔ তিনটা আলাদা হাতে লেখা ছিল, আর নতুন ঘর যোগ হলে একটায় বাদ
 * পড়ত — তখন আগের জমার ব্যাংকের তথ্য পরের জমায় নীরবে চলে যেত।
 *
 * ⚠️ `noteCounts` প্রতিবার **নতুন** বস্তু — [[addDeposit()]]-এর মন্তব্য।
 * ⓘ `chargeBorneBy` ডিফল্ট `us`, আদায় ভাউচারের মতোই ([[charge-bearer]])।
 */
const blankDeposit = () => ({
    methodId: '', accountId: '', amount: '',
    reference: '', refDate: '', narration: '',
    movedAt: '', carriedBy: '', noteCounts: {},

    // ব্যাংক
    transferModeId: '', fromBank: '', fromBranch: '',
    fromAccountName: '', fromAccountNo: '', depositSlipNo: '', landsOn: '',

    // মোবাইল ব্যাংকিং
    wallet: '', walletMedium: '', counterpartyPhone: '',

    // দুইটাতেই
    chargeAmount: '', chargeBorneBy: 'us',
})

/*
 * ⓘ পর্দার নাম → সার্ভারের নাম, ধরন অনুযায়ী। ⚠️ সার্ভারের তালিকা
 * [[DirectSaleService::BANK_DETAIL_FIELDS]]; এখানে কেবল কোন ধরনে কোনটা যায়।
 */
const DEPOSIT_DETAIL_FIELDS = {
    bank: {
        transfer_mode_id: 'transferModeId', from_bank: 'fromBank', from_branch: 'fromBranch',
        from_account_name: 'fromAccountName', from_account_no: 'fromAccountNo',
        deposit_slip_no: 'depositSlipNo', lands_on: 'landsOn',
        charge_amount: 'chargeAmount', charge_borne_by: 'chargeBorneBy',
    },
    mfs: {
        wallet: 'wallet', wallet_medium: 'walletMedium', counterparty_phone: 'counterpartyPhone',
        charge_amount: 'chargeAmount', charge_borne_by: 'chargeBorneBy',
    },
}

export default function directSale({
    catalogue, customers, vatEnabled, packs,
    paymentTermDefault, carriers, drivers, depositMethods, moneyAccounts,
    draftKey, hasErrors, texts, freeAllowedUrl, schemeUrl = '', warehouseId, creditRules, lots,
    pendingDrafts, resume, pendingUrl, transferModes, approvalNotice,
    margin = { costs: {}, floor: 0, words: {} },
    pricesUrl = '',
    lastRatesUrl = '',
}) {
    /*
     * ⓘ লটের তালিকা — পণ্যের আইডি ধরে, মেয়াদের ক্রমে সাজানো।
     *
     * ⚠️ ডিফল্ট `{}`, কারণ গুদাম বাছা না থাকলে সার্ভার কিছুই পাঠায় না।
     * ⛔ `undefined` রেখে দিলে প্রতিটা লট-খোঁজা একটা ত্রুটি হত, আর
     * পর্দাটা মাঝপথে জমে যেত।
     */
    const lotBook = lots ?? {};
    /*
     * ⚠️ ডিফল্টটা **সব বন্ধ**, আর সেটা ইচ্ছাকৃত।
     *
     * ⛔ পর্দাটা পুরনো খসড়া বা অন্য কোনো পথ থেকে নিয়ম ছাড়া বসলে
     * সে নিজে থেকে আটকাবে না — আটকানোর দায়িত্ব সেবার, আর সে ঠিকই
     * ধরবে। ⓘ উল্টোটা হলে (ডিফল্টে আটকানো) পর্দা এমন বিক্রি বন্ধ
     * করত যা সেবা দিব্যি মেনে নিত, আর কারণটা কেউ খুঁজে পেত না।
     */
    /*
     * ⛔ ২৬ সেপ্টেম্বর ২০২৬: `blocks` আর `canOverride` উঠে গেছে — সীমা চালু
     * থাকলে সে আটকায়ই, আর কারও চাবি তাকে পার করায় না ([[CreditExposure]])।
     */
    const credit = creditRules ?? { enabled: false, zeroBlocks: false };
    return {
        catalogue,

        /*
         * ফ্রি-র সীমা জানার ঠিকানা আর গুদামটা।
         *
         * ⓘ গুদাম ছাড়া অনুপাতের প্রশ্নেরই উত্তর নেই — ফ্রি কোন গুদামের
         * কোন লটে এসেছিল, সেটাই তো হিসাব।
         */
        freeAllowedUrl,
        schemeUrl,
        warehouseId,

        /*
         * ⚠️ সীমা ছাড়ানোর বার্তা — এন্ট্রির ঘরের নিচেই, উপরে নয়।
         *
         * ⓘ পর্দার উপরে দেখালে মানুষ যেখানে টাইপ করছেন সেখান থেকে চোখ
         * সরাতে হত। ⛔ আর সারিটা কার্টে যায়নি বলে নিচে কিছুই বদলায় না,
         * তাই বার্তাটাই একমাত্র চিহ্ন।
         */
        freeWarning: '',

        /* ⓘ বাকির সীমা ছাড়ানোর বার্তা — `freeWarning`-এর পাশেই বসে,
             আর একই জায়গায় দেখানো হয়। */
        creditWarning: '',

        /*
         * ⛔ সীমা পার করা বিল নিশ্চিত করতে চাইলে — বড় পপ-আপ, মালিকের নির্দেশ।
         *
         * ⓘ *"limit over confarm korte caile boro kore pop up notice & sound
         * dite hobe ze eta kono vabei somvob na"*। ⚠️ কেবল একটা বোতাম —
         * "বুঝেছি"। কোনো "তবুও চালাও" নেই, কারণ কারও জন্য সেই পথ নেই।
         */
        creditBlocked: false,

        /*
         * ⭐ সীমা ছাড়ানোর সতর্কতা — পপ-আপ, মালিকের ছবি, ২৭ সেপ্টেম্বর ২০২৬
         * (সন্ধ্যা)। ⓘ কেবল জানায়: সারিটা কার্টে ঠিকই যায় ([[creditFitsTheLimit()]])।
         * ⚠️ আগে বোতামের নিচে একটা লেখা ছিল — মালিক ওটা পপ-আপে চেয়েছেন।
         */
        creditWarningOpen: false,

        /*
         * ⭐ অনুমোদনের বার্তা — পপ-আপ, মালিকের ছবি, ২৭ সেপ্টেম্বর ২০২৬ (সন্ধ্যা):
         * *"অনুমোদনের জন্য পাঠানো হয়েছে — ডেলিভারি চালান · ৳… যিনি সই দেবেন…"*
         * পাতার মাথায় বা বোতামের নিচে নয়। ⓘ সার্ভার বার্তাটা পাঠায়
         * (`approval_notice`, [[DirectSaleController::store()]]), পর্দা খুলেই দেখায়।
         */
        approvalNotice: typeof approvalNotice === 'string' ? approvalNotice : '',

        /* ⓘ লট বাছা হয়নি, বা ঐ লট কার্টে আগে থেকেই আছে। */
        lotWarning: '',

        /*
         * ⓘ *"আর ৪ নিলে ১ ফ্রি"* — ⚠️ এটা **সতর্কবার্তা নয়**, তাই
         * `freeWarning`-এর সাথে এক ঘরে বসে না। ⛔ একই ঘরে দিলে লাল
         * রঙে একটা সুখবর দেখাত, আর বিক্রেতা ভাবতেন কিছু ভুল হয়েছে।
         */
        freeHint: '',
        /* ⭐ লটের ফ্রি অনুপাত — সবুজ বাক্সে (মালিক, ২৮ সেপ্টেম্বর ২০২৬) — [[freeRatioText()]] */
        freeRatio: '',
        /* ⭐ কোম্পানির স্কিম — পণ্যটা শেষবার কত কিনে কত ফ্রি এসেছিল ("20 + 1"), পণ্য বাছলেই (মালিক, ২৯ নভেম্বর ২০২৬) — [[fetchScheme()]] */
        scheme: '',
        customers,
        vatEnabled,
        term: '',
        pickerOpen: false,

        /* ⓘ ঘর খোলা থাকলেও পুরো তালিকা কেবল চিহ্ন, ক্লিক বা নিচের তীরে — লিখলে এমনিতেই ছাঁকা তালিকা।
           ⛔ মালিক, ৩ অক্টোবর ২০২৬: *"ekta product add er por ro add er jonno list bose auto, eta biroktikor"* */
        listShown: false,

        /* ⭐ কার্টের যে সারিটা উপরে খোলা — `null` মানে নতুন সারি; নইলে সারির `key` ([[editLine()]]) */
        editingKey: null,
        deleteArmed: false,
        deleteArmTimer: null,
        picked: null,
        showCosting: false,
        /*
         * ⚠️ `gifts` এন্ট্রির **ভেতরে**, আলাদা তালিকা নয়।
         *
         * ── কেন (৩ সেপ্টেম্বর ২০২৬) ──────────────────────────
         * আগে উপহারগুলো একটা আলাদা `gifts: []` তালিকায় থাকত,
         * আর প্রতিটা উপহারে একটা "কোন পণ্যের জন্য" ড্রপডাউন
         * ছিল — অর্থাৎ **উপহার আর পণ্যের সম্পর্কটা ছিল একটা
         * বাছাই, যেটা মানুষ ভুল করতে পারত বা খালি রেখে দিত।**
         *
         * আর কোডে ওটা আগে থেকে বসানোর চেষ্টাও ছিল
         * (`againstProductId: this.picked?.id`), কিন্তু সেটা
         * **কোনোদিন কাজ করত না**: কার্টে যোগ করার আগে চাপলে
         * পণ্যটা তালিকায় নেই, আর পরে চাপলে `picked` তখন null।
         *
         * এখন উপহারটা লাইনের ভেতরেই থাকে। **সম্পর্কটা আর
         * বাছাই নয়, অবস্থান** — লাইন মুছলে উপহারও যায়, আর
         * ভুল লাইনে বসার কোনো পথই নেই।
         */
        /* ⓘ `batchId` — লট ধরা পণ্যে বাধ্যতামূলক, বাকিতে অব্যবহৃত */
        entry: { qty: '', freeQty: '', rate: '', discountInput: '', unitId: '', gifts: [], batchId: '' },

        // পণ্যপ্রতি প্যাকের তালিকা — সার্ভার থেকে একবারেই
        packs,
        lines: [],

        // একবারে একটাই উপহারের ঘর খোলা থাকে
        giftDraft: null,

        /*
         * F1-এর সাহায্যের পর্দা।
         *
         * ⚠️ শর্টকাট আছে অথচ কোথাও লেখা নেই — এটাই সবচেয়ে
         * অকেজো ধরনের সুবিধা: যিনি জানেন কেবল তিনিই পান।
         * POS-এ F1 এই তালিকাটা খোলে, তাই এখানেও।
         */
        helping: false,
        /*
         * শুরুতে কে বাছা থাকে।
         *
         * ── কেন এই লাইনটা লাগল (২ সেপ্টেম্বর ২০২৬) ──────────
         * আগে এটা ছিল একটা `<select>`, আর ব্রাউজার নিজে থেকেই
         * প্রথম option-টা বেছে রাখত — অর্থাৎ ক্রেতা কখনো
         * "কেউ না" হত না, যদিও কোডে কোথাও তা লেখা ছিল না।
         *
         * `<select>`-টা চিহ্ন হয়ে যাওয়ায় ওই নীরব ডিফল্টটাও
         * চলে গেছে। যে কোম্পানিতে `sales.walkin_customer_id`
         * বসানো নেই, সেখানে `customerId` খালি থেকে যেত আর
         * চালান যেত ক্রেতা ছাড়াই। ব্রাউজারে ক্লিক করে দেখতে
         * গিয়ে ধরা পড়েছে, কোড পড়ে নয়।
         *
         * তাই ক্রমটা স্পষ্ট করে লেখা: **নগদ ক্রেতা, নাহলে
         * তালিকার প্রথমজন, নাহলে সত্যিই কেউ না** — শেষেরটা
         * তখনই, যখন কোম্পানিতে একটাও ক্রেতা নেই।
         */
        /*
         * ⚠️ কেউ আগে থেকে বাছা থাকে না — ইচ্ছাকৃতভাবে।
         *
         * ── মালিকের নির্দেশ (৩ সেপ্টেম্বর ২০২৬) ──────────────
         * *"Walk-in Customer default bose thakte parbe na …
         * eta POS na, eta depot/wholesale counter. Obosoi
         * dekhe nishchit hoye party select korte hobe."*
         *
         * আগে এখানে `walkinId` বসত, নাহলে **তালিকার প্রথম
         * গ্রাহকটাই** — অর্থাৎ পর্দা খুললেই একজনের নাম বসানো
         * থাকত, আর সেটা কার নাম তা কেউ বেছে দেয়নি।
         *
         * ⚠️ ফাঁকা রাখা মানে "নিশ্চিত করুন" বোতামও বন্ধ থাকে
         * ([[canConfirm]]), আর সার্ভারেও ঘরটা এখন
         * `required` — **তিন জায়গাতেই**, কারণ একটাতে ফাঁক
         * থাকলে বাকি দুইটা অর্থহীন।
         */
        customerId: '',
        customerPickerOpen: false,
        customerTerm: '',
        /* ⓘ ডিফল্ট নগদ — কাউন্টারের স্বাভাবিক অবস্থা, আর
           বাকি দেওয়াটা ব্যতিক্রম। ⚠️ ব্যতিক্রমটা সিস্টেম নিজেই
           জানে: ক্রেতা বাছলে তাঁর নিজের মেয়াদ বসে যায়। */
        creditTerm: paymentTermDefault,
        dueOn: '',
        discountInput: '',
        // ⭐ বিলের ছাড়ের কারণ — 📝 চাপলে খোলে, কাগজে ছাপা হয় (নতুন কাউন্টার, ২৮ নভেম্বর ২০২৬)
        discountReason: '',
        reasonOpen: false,
        // ⭐ এই ক্রেতার শেষ দর — পণ্য ধরে ([[loadLastRates]])
        lastRates: {},

        // পুরো কাগজের ভ্যাট-বদল — খালি মানে পণ্য অনুযায়ী
        vatMode: '',
        vatRate: '',
        expenseInput: '',
        roundingInput: '',
        roundingSign: '+',
        /*
         * ── জমা — এখন একটা নয়, একটা তালিকা ─────────────────
         *
         * মালিকের নির্দেশ (৩ সেপ্টেম্বর ২০২৬): *"Add deposit-এ
         * Ref Date, Payment Method, into, Amount, Narration,
         * Add to Cart … একাধিক payment add করতে পারবে"*।
         *
         * ⚠️ `deposit` আর একটা ঘর নয়, **যোগফল** — নিচে getter।
         * ঘর রাখলে দুই জায়গায় একই সংখ্যা থাকত (তালিকা আর ঘর),
         * আর একটায় লিখলে অন্যটা জানত না।
         */
        deposits: [],

        /*
         * ⭐ আদায় ভাউচারের তিনটা ঘর — মালিকের নির্দেশ, ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ `movedAt` (কখন) · `carriedBy` (কার মাধ্যমে) · `noteCounts`
         * (নোটের হিসাব)। ⚠️ ঘর তিনটা `vouchers` টেবিলে আগে থেকেই ছিল,
         * কেবল কাউন্টারের পথটা ওগুলো বহন করত না।
         *
         * ⛔ `noteCounts` একটা বস্তু, আর সেটা প্রতিবার **নতুন করে**
         * বানাতে হয়: একটাই বস্তু বারবার ব্যবহার করলে দ্বিতীয় জমার
         * গোনাগুলো প্রথমটার ভিতরেও বদলে যেত, কারণ দুইটা সারি একই
         * বস্তুর দিকে তাকাত।
         */
        depositDraft: blankDeposit(),

        /* ⓘ ব্যাংক ট্রান্সফারের মোড — মাস্টার ডাটার সারি `{id, label}` */
        transferModes: transferModes ?? [],
        panel: '',
        carriers,
        carrierId: '',

        /* ⓘ "এই ক্রেতার খসড়া খোলা আছে" পপ-আপ — [[chooseCustomer()]] */
        openDraftPopup: false,

        /*
         * ── চালক — নাম লিখলে বা বাছলে নম্বর নিজে বসে ─────────────────
         * মালিকের ছবি, ২৭ সেপ্টেম্বর ২০২৬ (রাত)। ⓘ তালিকা সার্ভারের —
         * এই কোম্পানির আগের চালান আর গাড়ির মাস্টার ([[driverSuggestions()]])।
         */
        drivers: drivers ?? [],
        transportCost: '',
        /* ⭐ লোডিং খরচ — নিজের টাইলে, ভাড়া থেকে আলাদা (মালিক, ২৮ নভেম্বর ২০২৬ সন্ধ্যা); ঘরটা পপআপের ভাঁজে, এখানে কেবল পড়া */
        loadingAmount: 0,
        loadingMode: '',

        /* ⭐ নমুনা ৩-এর পপ-আপের মান (মালিক, ৪ অক্টোবর ২০২৬) — সার্ভারের নাম af-এর সাথে মেলানো */
        deliveryMode: '',
        vehicleOwner: '',
        farePaidBy: '',
        // ⓘ "রাখুন" চাপা হয়েছে অথচ ভাড়া বাকি — তখন লাল লেখা জ্বলে ([[fareMissing]])
        fareTried: false,
        // ⓘ ভাড়া কখন আর কোন খাত থেকে — প্যানেলের লুকানো ঘর থেকে বসে ([[seedDriver()]]); আগে প্যানেলের নিজের x-data-তে ছিল
        fareWhen: '',
        fareAccount: '',
        vehicleNo: '',
        noteText: '',
        priceTerm: '',
        priceProduct: null,
        reprintNo: '',
        voidReason: '',
        freeBeyondNote: '',
        transportAdded: false,
        driverName: '',
        driverPhone: '',
        depositMethods,
        moneyAccounts,

        nextKey: 1,

        /*
         * ══ অসমাপ্ত চালান — রিফ্রেশ বা বিদ্যুৎ গেলেও থাকে ══════
         *
         * ── কোন প্রশ্ন থেকে এটা এলো (৩ সেপ্টেম্বর ২০২৬) ─────────
         * মালিক: *"ধরো আমি একটা সেল করছি, এই মুহূর্তে হঠাৎ
         * ভুলেই রিফ্রেশ চাপ পড়ে গেছে — অর্ধেক অর্ডার নেওয়ার পরে।
         * তাহলে তো পুরা কাজই শেষ।"*
         *
         * ⚠️ **তিনি ঠিক**: এতদিন সবকিছু কেবল ব্রাউজারের স্মৃতিতে
         * ছিল। ভুল করে F5, বিদ্যুৎ চলে যাওয়া, ট্যাব বন্ধ — বিশটা
         * লাইন এক মুহূর্তে শেষ, আর ক্রেতা সামনে দাঁড়িয়ে।
         *
         * ── কেন সার্ভারে নয়, ব্রাউজারে ────────────────────────
         * অসমাপ্ত চালান কোনো **নথি নয়** — ওটার নম্বর নেই, খাতায়
         * কিছু বসে না, আর কেউ ওটা রিপোর্টে খুঁজবে না। সার্ভারে
         * রাখলে একটা টেবিল, একটা নম্বর-সিরিজ আর "এই খসড়াগুলো
         * কে মুছবে" — একটা আস্ত নতুন প্রশ্ন তৈরি হত।
         *
         * ⓘ আর ব্রাউজারে রাখাটা **তাৎক্ষণিক**: প্রতিটা কীস্ট্রোকে
         * সার্ভারে গেলে কাউন্টারে দেরি হত, আর ইন্টারনেট গেলে
         * সুরক্ষাটাই কাজ করত না — অথচ ঠিক তখনই ওটা সবচেয়ে দরকার।
         *
         * ⚠️ **চাবিতে কোম্পানি আর ব্যবহারকারী দুইটাই** — এক
         * ব্রাউজারে দুইজন কর্মী পালা করে বসেন, আর একজনের অসমাপ্ত
         * চালান অন্যজনের পর্দায় ফিরে এলে **ভুল পার্টির নামে বিল**
         * হয়ে যেত।
         */
        /*
         * ⚠️ খোলা খসড়ার পর্দা আলাদা চাবিতে লেখে (`.resume`)। ⛔ একই চাবি
         * হলে পেন্ডিং থেকে একটা খসড়া খোলামাত্র `x-effect` বিক্রেতার
         * **অসমাপ্ত নতুন বিলটা** মুছে তার জায়গায় খসড়াটা লিখে দিত।
         */
        draftKey: resume ? draftKey + '.resume' : draftKey,

        /*
         * ══ রাখা খসড়া — পেন্ডিং থেকে একই পর্দায় ফিরে আসা ═══════════════
         *
         * মালিকের নকশা, ২৬ সেপ্টেম্বর ২০২৬: "খসড়া রাখুন" বিলটা রাখে, আর
         * পাকা করতে এই পর্দাতেই ফিরতে হয় — পেন্ডিং থেকে খসড়াটা বাছলে
         * **পুরো পর্দা হুবহু** ফেরে, দরকারে বদলে "নিশ্চিত করুন"।
         *
         * ⓘ `pendingDrafts` — `{ক্রেতার আইডি: [{id, no, total, date}]}`;
         * `resume` — `?draft=ID` দিয়ে খোলা হলে সেই খসড়া, নাহলে `null`।
         * ⚠️ সার্ভার খালি তালিকা `[]` পাঠাতে পারে, তাই খোঁজা হয় কেবল
         * স্ট্রিং চাবিতে (নিচে [[pendingForCustomer]])।
         */
        pendingDrafts: pendingDrafts ?? {},
        resumeId: resume ? String(resume.invoiceId ?? '') : '',

        /*
         * ⭐ সইয়ের অপেক্ষার বিক্রি — কেবল দেখা (মালিকের অনুমোদিত নকশা, ২৮ সেপ্টেম্বর ২০২৬)।
         * ⓘ দুই বোতাম বন্ধ ([[canConfirm]]), কার্টে সারি ওঠে না, আর ছবিটা হাতের খসড়ায়
         * লেখা হয় না। ⛔ আসল পাহারা সার্ভারে — এটা কেবল ভুল চাপ ঠেকায়।
         */
        viewOnly: Boolean(resume?.viewOnly),

        /*
         * ⛔ এই পর্দা তার কার্ট সার্ভারে পাঠিয়ে দিয়েছে — মালিকের নির্দেশ, ৫ অক্টোবর ২০২৬: *"একবার কনফার্ম হওয়ার পরে যাতে
         * লিস্ট খালি হয়ে যায়"* (লাইভ: INV-0006 নিশ্চিত, দেড় মিনিট পরে হুবহু একই কার্ট DRF-0012)।
         *
         * ── কেন কার্টটা টিকে থাকত ─────────────────────────────────────────
         * নিশ্চিত হলে পাতা ছাপায় চলে যায়, কিন্তু **পাঠানো পাতাটা ব্রাউজারে মরে না**: "পেছনে" চাপলে ব্রাউজার ঐ পাতাটাই
         * স্মৃতি থেকে হুবহু ফেরায় (back-forward cache) — ভরা কার্ট, আর `x-effect`-এর খসড়া-লেখা তখনো চালু। কিছু ছুঁলেই
         * পাঠানো কার্টটা আবার ব্রাউজারের খসড়ায় লেখা হত, আর পরের বার পাতা খুললে "আগের খসড়া ফেরাবেন?" — একই বিল আবার।
         *
         * ⭐ এখন: পাঠানোর মুহূর্তে ([[guardSubmit()]]) পতাকা ওঠে — এই পাতা আর খসড়া লেখে না ([[saveDraft()]]), আর স্মৃতি
         * থেকে ফিরলে ([[onPageShow()]]) কার্ট মুছে পাতাটা নতুন করে খোলে। ⓘ আসল দেয়াল সার্ভারে
         * ([[DirectSaleService::refuseARepeatBill()]]); এটা বিক্রেতার সামনে থেকে পুরনো কার্টটা সরায়।
         */
        sent: false,

        /** ফিরিয়ে আনার প্রস্তাব — খসড়া পাওয়া গেলে উপরে বার দেখায়। */
        draftFound: false,
        draftAt: '',

        /*
         * খসড়া লেখা — যা যা টাইপ করা হয়েছে, সব।
         *
         * ⚠️ **কার্ট খালি হলে খসড়া মুছে যায়**, রাখা হয় না। খালি
         * খসড়া ফিরিয়ে আনার প্রস্তাব দেওয়া মানে প্রতিদিন সকালে
         * একটা অর্থহীন প্রশ্ন করা।
         */
        saveDraft() {
            /*
             * ⚠️ প্রস্তাব পর্দায় থাকা অবস্থায় কিছু লেখা বা মোছা নয়।
             *
             * এই লাইনটা ছাড়া বাগটা নীরব ও মারাত্মক হত: পাতা খোলার
             * সাথে সাথেই `x-effect` একবার চলে, আর তখন কার্ট খালি —
             * অর্থাৎ **খসড়াটা মুছে যেত ঠিক সেই মুহূর্তে যখন
             * ব্যবহারকারীকে ফেরানোর প্রস্তাব দেখানো হচ্ছে**।
             * বোতামটা থাকত, চাপলে কিছুই ফিরত না।
             */
            /* ⛔ পাঠানো কার্ট আর লেখা নয় — [[sent]]; নইলে পাঠানো (হয়তো পাকা) বিলটাই আবার "খসড়া" হয়ে ফিরত */
            if (this.draftFound || this.viewOnly || this.sent) return;

            try {
                if (this.lines.length === 0) {
                    localStorage.removeItem(this.draftKey);

                    return;
                }

                localStorage.setItem(this.draftKey, this.screenSnapshot);
            } catch {
                /*
                 * ⚠️ চুপ করে থাকা ইচ্ছাকৃত।
                 *
                 * localStorage বন্ধ থাকতে পারে (ব্যক্তিগত উইন্ডো,
                 * সাইট-ডেটা বন্ধ করা ব্রাউজার), আর তখন লেখা
                 * ব্যতিক্রম ছোঁড়ে। **কিন্তু ওটা বিক্রি থামানোর
                 * কারণ নয়** — সুরক্ষাটা না পেলেও কাউন্টার চলবে।
                 */
            }
        },

        /*
         * ⭐ পর্দার ছবি — যা ব্রাউজারে লেখা হয় আর "খসড়া রাখুন"-এ বিলের
         * সাথে সার্ভারে যায় (`screen_state`)।
         *
         * ⚠️ দুই জায়গায় **একই** getter: ⛔ আলাদা করে লিখলে একদিন একটায়
         * নতুন ঘর যোগ হত আর অন্যটায় না — আর পেন্ডিং থেকে ফেরা খসড়ায় সেই
         * ঘরটা নীরবে খালি আসত।
         */
        get screenSnapshot() {
            return JSON.stringify({
                at: new Date().toISOString(),
                customerId: this.customerId,
                creditTerm: this.creditTerm,
                dueOn: this.dueOn,
                lines: this.lines,
                discountInput: this.discountInput,
                discountReason: this.discountReason,
                vatMode: this.vatMode,
                vatRate: this.vatRate,
                expenseInput: this.expenseInput,
                roundingInput: this.roundingInput,
                roundingSign: this.roundingSign,
                deposits: this.deposits,
                nextKey: this.nextKey,
            });
        },

        /*
         * ⭐ পাতা খোলার মুহূর্ত (`x-init`)।
         *
         * ⓘ সাধারণ অবস্থায় আগের মতোই ব্রাউজারের খসড়া খোঁজা হয়। ⚠️ পেন্ডিং
         * থেকে খোলা হলে সেই প্রস্তাব **দেখানো হয় না** — বিক্রেতা নিজেই একটা
         * নির্দিষ্ট খসড়া বেছে এসেছেন, আর তার উপরে "আগেরটা ফেরাব?" প্রশ্ন
         * তুললে দুইটা বিল গুলিয়ে যেত।
         *
         * ⚠️ সার্ভার ভুল ধরে ফিরিয়ে দিলে (`hasErrors`) বিলের পুরনো ছবি নয়,
         * বিক্রেতার **শেষ পাঠানো** অবস্থা ফেরে — ⛔ নাহলে খসড়া খুলে যা যা
         * বদলেছিলেন, একটা ভুলবার্তায় সব হারাত।
         */
        start() {
            /*
             * ⓘ অনুমোদনের পপ-আপ — সীমার দেয়ালের একই চেহারা ও একই ধ্বনি।
             * ⚠️ লেখাটা সার্ভার পপ-আপের ঘরেই একবার বসায়; এখান থেকে পড়া হয়, যাতে
             * পাতায় বাক্যটা দ্বিতীয়বার (x-data-র ভিতরে) না থাকে।
             */
            // ⓘ `$refs` নয় — মূলের x-init চলার সময় সন্তানের x-ref তখনো বসেনি
            const noticeBox = this.$el?.querySelector?.('[x-ref="approvalNoticeText"]');

            if (this.approvalNotice === '' && noticeBox) {
                this.approvalNotice = String(noticeBox.textContent ?? '').trim();
            }

            if (this.approvalNotice !== '') this.soundTheAlarm();

            if (! resume) {
                this.lookForDraft();

                return;
            }

            let parked = null;

            try {
                parked = localStorage.getItem(this.draftKey + '.pending');
                localStorage.removeItem(this.draftKey + '.pending');
            } catch {
                // localStorage বন্ধ — তখন বিলের রাখা ছবিটাই
            }

            const sameBill = (raw) => {
                try {
                    return String(JSON.parse(raw)?.customerId ?? '') === String(resume.customerId);
                } catch {
                    return false;
                }
            };

            this.applyDraft(hasErrors && parked && sameBill(parked)
                ? parked
                : JSON.stringify(resume.screen ?? {}));

            /* ⚠️ ক্রেতা বিলেরটাই — ছবির ভিতরেরটা নয়; সার্ভার অন্য ক্রেতায়
                 পাকা করতে দেয় না, তাই পর্দাও অন্য কাউকে দেখাবে না। ⓘ শর্ত
                 আর মেয়াদ ছবি থেকেই — [[chooseCustomer()]] ডাকা হয় না, কারণ
                 সে ক্রেতার নিজের মেয়াদ বসিয়ে রাখা শর্তটা মুছে দিত। */
            this.customerId = String(resume.customerId ?? '');

            /* ⓘ পরিবহনকারীর ঘরটা `x-model`, তাই সার্ভারের বসানো মান
                 Alpine মুছে দেয় — এখানে হাতে বসাতে হয়। */
            this.carrierId = String(resume.fields?.carrier_id ?? '');
            this.driverName = String(resume.fields?.driver_name ?? '');
            this.driverPhone = String(resume.fields?.driver_phone ?? '');
            this.draftFound = false;

            /* ⭐ খসড়া রাখার পরে লটের মাল বদলাতে পারে — খোলামাত্র জানানো (মালিক, ৪ অক্টোবর ২০২৬, DRF-0014) */
            if (! this.viewOnly) this.checkLotsAfterResume();
        },

        /** এই ক্রেতার রাখা খসড়াগুলো — পেন্ডিং ড্রপডাউনের তালিকা। */
        get pendingForCustomer() {
            /* ⓘ "ডেলিভারির অপেক্ষায়" পাকা বিক্রি — খসড়া নয়, তাই নতুন বিল আটকায় না */
            return (this.pendingDrafts[String(this.customerId)] ?? []).filter(d => d.group !== 'delivery');
        },

        /*
         * Pending ড্রপডাউনের তালিকা — মালিকের নির্দেশ, ২৮ সেপ্টেম্বর ২০২৬:
         * *"পেন্ডিং list drop dawne ekhantekei asar kotha"*।
         *
         * ⓘ ক্রেতা বাছা থাকলে কেবল তার খসড়া; না থাকলে **সবার**, নতুনটা আগে —
         * খালি কাউন্টার থেকেই যেকোনো খসড়া খোলা যায়। ⚠️ "খোলা খসড়া থাকলে নতুন
         * বিল নয়" নিয়মটা ([[customerHasOpenDraft]]) এখনো কেবল বাছা ক্রেতার তালিকা দেখে।
         */
        get pendingShown() {
            if (String(this.customerId ?? '') !== '') return this.pendingDrafts[String(this.customerId)] ?? [];

            return Object.values(this.pendingDrafts ?? {})
                .flat()
                .sort((a, b) => Number(b.id) - Number(a.id));
        },

        /** Pending-এর দুই ভাগ — খসড়া আর অনুমোদনের অপেক্ষায়; ভাগটা সার্ভার বলে (`group`)। */
        get pendingShownDrafts() {
            return this.pendingShown.filter(d => d.group !== 'approval' && d.group !== 'delivery');
        },

        /** তৃতীয় ভাগ — পাকা বিক্রি, মাল এখনো পৌঁছায়নি; কাউন্টারে কেবল দেখা। */
        get pendingShownDelivery() {
            return this.pendingShown.filter(d => d.group === 'delivery');
        },

        get pendingShownHeld() {
            return this.pendingShown.filter(d => d.group === 'approval');
        },

        /** ড্রপডাউনের একটা সারির লেখা — ক্রেতা না বাছা থাকলে নামসহ। */
        pendingLabel(d) {
            const who = String(this.customerId ?? '') === '' && d.customer ? d.customer + ' · ' : '';
            // ⓘ ভাগের নাম optgroup-এ — সারিতে আবার লিখলে দুইবার পড়তে হত
            return who + d.no + ' · ৳' + this.money(d.total) + ' · ' + d.date;
        },

        /*
         * ⛔ খোলা খসড়া থাকলে নতুন বিল নয় — মালিকের নির্দেশ, ২৬ সেপ্টেম্বর
         * ২০২৬: আগে খসড়াটা নিশ্চিত, বাতিল বা সম্পাদনা।
         *
         * ⓘ যে খসড়াটা এখন খোলা (`resumeId`), সে নিজেকে আটকায় না। ⚠️ খোলা
         * খসড়াটা এই ক্রেতার তালিকায় না থাকলে (ক্রেতা বদলানো হয়েছে) আটকায় —
         * নতুন ক্রেতার নিজের খসড়া থাকলে তার বেলাতেও নিয়ম একই।
         */
        get customerHasOpenDraft() {
            const list = this.pendingForCustomer;

            return list.length > 0 && ! list.some(d => String(d.id) === this.resumeId);
        },

        /*
         * ✓/⚠ "নিশ্চিত করুন"-এর ঠিক উপরের লাইন (v2 A5–A6, নমুনার .ok)।
         * ⓘ canConfirm-এর প্রতিটা শর্তের নিজের কথা — বোতাম ধূসর থাকলে কেন, সেটা চোখের সামনে।
         * ⚠️ সীমা পার বোতাম আটকায় না (সার্ভার আটকায়, CreditExposure) — তাই শেষ সারিতে কেবল সতর্কতা।
         */
        get confirmProblem() {
            if (this.viewOnly) return String(texts.confirm?.viewOnly ?? '');
            if (this.allBranchesLocked) return this.allBranchesHint;
            if (this.customerId === '') return String(texts.confirm?.needCustomer ?? '');
            if (this.lines.length === 0) return String(texts.confirm?.needLines ?? '');
            if (this.customerHasOpenDraft) return this.openDraftText;
            if (this.fareMissing) return String(texts.confirm?.needFare ?? '');
            if (this.hasCreditLimit && this.termUsesCredit && this.creditOver > 0) {
                return String(texts.confirm?.creditOver ?? '').replace(':amount', '৳' + this.money(this.creditOver));
            }
            return '';
        },

        /* ✓ শেষবার পাকা করার পপআপ (মালিক, ২৮ নভেম্বর; [[final-confirm.js]]) — CSP Alpine-এ একটা করে getter */
        get finalTotalText() {
            return '৳' + this.money(this.netPayable);
        },

        get finalPaidText() {
            return '৳' + this.money(Number(this.deposit) || 0);
        },

        get finalDueText() {
            return '৳' + this.money(this.invoiceDue);
        },

        get finalItemsText() {
            return this.lines.length + ' ' + String(texts.itemsWord ?? '');
        },

        get finalPoint() {
            return String((this.customer && this.customer.point) || '');
        },

        /*
         * ⭐ খরচের কার্ড (মালিক, ২৮ নভেম্বর ২০২৬ সন্ধ্যা): ভাড়া আর লোডিং আলাদা আলাদা — "কোনটার কস্টিং কত"।
         *   বাঁয়ে বড় টাইল = শুধু গাড়ি ভাড়া। ডানের ছোট টাইল বদলায়: লোডিং খরচ বসলে "লোডিং খরচ ৳…",
         *   না থাকলে "ডেলিভারি — এখনই/পরে নেবেন"; তখন ডেলিভারি কখন, সেটা নিচের ডেলিভারি (F7) বোতামে থাকে।
         */
        get fareTileSub() {
            return this.vehicleText || String(texts.cardNothing ?? '');
        },

        get fareText() {
            const fare = Number(this.transportCost) || 0;

            return fare > 0 ? '৳' + this.money(fare) : '—';
        },

        get showLoadingTile() {
            return this.loadingAmount > 0;
        },

        get showDeliveryTile() {
            return this.loadingAmount <= 0;
        },

        get loadingText() {
            return '৳' + this.money(this.loadingAmount);
        },

        get loadingTileSub() {
            return String((this.loadingMode === 'due' ? texts.loadingByDue : texts.loadingByCash) ?? '');
        },

        /** ⓘ লোডিংয়ের ঘর অফিসের চালানের ভাগ করা অংশ (নিজের x-data) — বদলালে এখানে পড়ে নেওয়া; "বাছা নেই" হলে ০ */
        noteLoading() {
            this.$nextTick(() => {
                const mode = this.$root.querySelector('input[name="loading_mode"]');
                const amount = this.$root.querySelector('input[name="loading_amount"]');
                const on = mode !== null && ['cash', 'due'].includes(String(mode.value));
                this.loadingAmount = on && amount !== null ? Math.max(0, Number(amount.value) || 0) : 0;
                this.loadingMode = on ? String(mode.value) : '';
            });
        },

        get noteTileText() {
            return this.noteText || String(texts.cardNothing ?? '');
        },

        get confirmLine() {
            return this.confirmProblem || String(texts.confirm?.ready ?? '');
        },

        get openDraftText() {
            if (! this.customerHasOpenDraft) return '';

            return String(texts.openDraftBlocks ?? '').replace(':no', this.pendingForCustomer[0].no);
        },

        /*
         * পেন্ডিং থেকে একটা খসড়া বাছা — পাতাটা `?draft=ID` নিয়ে আবার খোলে।
         *
         * ⓘ পাতা নতুন করে খোলা হয় ইচ্ছে করে: খসড়ার নম্বর, চালান, সাধারণ
         * ঘরগুলো (DO, গাড়ি, মন্তব্য) সার্ভারই বসায়, আর এক পথেই সব ফেরে।
         * ⚠️ `window` এখানে, ব্লেডে নয় — CSP-Alpine এক্সপ্রেশনে গ্লোবাল পড়ে না।
         */
        openPending(event) {
            const id = String(event?.target?.value ?? '');

            if (id === '') return;

            // ⓘ সার্ভারের দেওয়া ঠিকানা — কাউন্টারের খসড়া কাউন্টারে, বাকিগুলো বিলের পাতায়
            const draft = this.pendingShown.find(d => String(d.id) === id);

            if (draft?.url) {
                window.location.assign(draft.url);
            } else if (pendingUrl) {
                window.location.assign(pendingUrl + '?draft=' + encodeURIComponent(id));
            }
        },

        /** পাতা খোলার সময় — আছে কিনা দেখা, নিজে থেকে ফেরানো নয়। */
        lookForDraft() {
            try {
                const parked = localStorage.getItem(this.draftKey + '.pending');

                if (parked) {
                    localStorage.removeItem(this.draftKey + '.pending');

                    /*
                     * ⚠️ সার্ভার ফিরিয়ে দিয়েছে — তাই প্রশ্ন নয়,
                     * সরাসরি ফিরিয়ে আনা। ব্যবহারকারী "নতুন
                     * চালান" চাননি, তিনি **এইটাই** পাঠিয়েছিলেন।
                     */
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

        /*
         * ⚠️ ফিরিয়ে আনা **কেবল চাপ দিলে** — নিজে থেকে নয়।
         *
         * নিজে থেকে ফিরিয়ে আনলে সবচেয়ে বিপজ্জনক জিনিসটা ঘটত:
         * কেউ নতুন বিক্রি শুরু করতে এসে **আগের অসমাপ্ত চালানটা
         * পেয়ে যেতেন, না বুঝে** — আর তার উপরেই নতুন লাইন যোগ
         * করে নিশ্চিত করে ফেলতেন। **ভুল ক্রেতার নামে ভুল মাল।**
         */
        restoreDraft() {
            this.applyDraft(localStorage.getItem(this.draftKey));
            this.draftFound = false;
        },

        /**
         * খসড়াটা পর্দায় বসানো — কোথা থেকে এল তা জানার দরকার নেই।
         */
        applyDraft(raw) {
            try {
                const d = JSON.parse(raw || '{}');

                this.customerId = d.customerId ?? '';
                this.creditTerm = d.creditTerm ?? paymentTermDefault;
                this.dueOn = d.dueOn ?? '';
                this.lines = d.lines ?? [];
                this.discountInput = d.discountInput ?? '';
                this.discountReason = d.discountReason ?? '';
                this.reasonOpen = this.discountReason !== '';
                this.vatMode = d.vatMode ?? '';
                this.vatRate = d.vatRate ?? '';
                this.expenseInput = d.expenseInput ?? d.expenseAmount ?? '';
                this.roundingInput = d.roundingInput ?? '';
                this.roundingSign = d.roundingSign ?? '+';
                this.deposits = Array.isArray(d.deposits) ? d.deposits : [];
                this.nextKey = d.nextKey ?? (this.lines.length + 1);
            } catch {
                // ভাঙা খসড়া — ফেরানোর চেয়ে বাদ দেওয়াই নিরাপদ
            }
        },

        /*
         * ── সাবমিটের সময় খসড়া মোছা হয় না, সরিয়ে রাখা হয় ────
         *
         * ⚠️ মালিকের কথা (৪ সেপ্টেম্বর ২০২৬): *"এই warning-এ
         * আমার সব entry হারিয়ে গেল, এটা তো বক্সে বসার কথা"*।
         *
         * ── যা ঘটত ──────────────────────────────────────────
         * `@submit` খসড়াটা **মুছে দিত**, আর তার পরেই সার্ভার
         * চালানটা ফিরিয়ে দিলে (মজুদ কম, নম্বর নেওয়া, যা-ই হোক)
         * পাতাটা খালি হয়ে ফিরত — **বিশ লাইনের কার্ট, ক্রেতা,
         * জমা, সব শেষ**। ভুলটা এক লাইনের, দামটা এক ঘণ্টার কাজ।
         *
         * ── এখন ────────────────────────────────────────────
         * খসড়াটা `.pending`-এ সরে যায়। পাতাটা আবার **ভুলের
         * বার্তাসহ** খুললে ওটা নিজে থেকেই ফিরে আসে — প্রশ্ন
         * ছাড়াই, কারণ ব্যবহারকারী কিছু হারাতে চাননি।
         *
         * ⓘ চালানটা পাকা হলে পাতাটা আর ফেরে না (ছাপায় চলে
         * যায়), তাই পরেরবার এখানে এলে `.pending` চুপচাপ মুছে
         * যায় — পুরনো একটা বিক্রি ফিরিয়ে আনার প্রশ্নই ওঠে না।
         */
        parkDraft() {
            try {
                const raw = localStorage.getItem(this.draftKey);

                if (raw) localStorage.setItem(this.draftKey + '.pending', raw);

                localStorage.removeItem(this.draftKey);
            } catch {
                // localStorage বন্ধ — তখন আগের মতোই আচরণ
            }

            this.draftFound = false;
        },

        /** প্রস্তাব ফিরিয়ে দেওয়া — খসড়াটাও সাথে যায়। */
        dropDraft() {
            try {
                localStorage.removeItem(this.draftKey);
            } catch {
                // উপরের একই কারণ
            }

            this.draftFound = false;
        },

        /*
         * খোলা মাত্রই তালিকা — ক্রেতার চিহ্নের মতোই।
         *
         * ── মালিকের নির্দেশ (৩ সেপ্টেম্বর ২০২৬) ──────────────
         * *"customer icon e click korle zemon search button
         * open hoy, products search icon-eও zate emon hoy"*।
         *
         * ── পার্থক্যটা কোথায় ছিল ──────────────────────────────
         * দুইটাই চিহ্নে চাপলে খুলত, কিন্তু:
         *
         *     ক্রেতা  খোলা মাত্রই তালিকা — না লিখেও বাছা যায়
         *     পণ্য    টাইপ না করা পর্যন্ত **কিছুই নেই**
         *
         * ⚠️ ফলে পণ্যের চিহ্নটা চেপে মনে হত কিছুই হয়নি — ঘরটা
         * এসেছে ঠিকই, কিন্তু **নিচে শূন্য**। যিনি পণ্যের নাম
         * জানেন না, তাঁর পক্ষে শুরু করারই উপায় ছিল না।
         *
         * ⓘ ৩০-এর সীমাটা দুই জায়গাতেই এক। পুরো তালিকা আঁকলে দুই
         * হাজার পণ্যের গুদামে প্রতিটা কীস্ট্রোকে পাতা কাঁপত।
         */
        /** তালিকাটা পর্দায় — ঘর খোলা, আর হয় কিছু লেখা নয় তালিকা চাওয়া হয়েছে */
        get listVisible() {
            return this.pickerOpen && (this.listShown || this.term.trim() !== '');
        },

        get visible() {
            if (! this.listVisible) return [];

            /*
             * ── ⛔ পক্ষ আগে, পণ্য পরে — মালিকের নিয়ম, ৬ সেপ্টেম্বর ২০২৬ ──
             *
             * *"ক্রেতা আগে সিলেক্ট করলে পরে প্রোডাক্ট সার্চ হবে,
             * ক্রেতা না দিলে প্রোডাক্ট শো করবে না।"*
             *
             * ── কেন এটা কেবল ক্রম নয় ─────────────────────────
             * ⚠️ **দর ক্রেতাভেদে আলাদা** — একজনের দর তালিকা আরেকজনের চেয়ে আলাদা, আর বকেয়ার সীমাও। পণ্য আগে বাছলে
             * পর্দা এমন একটা দর বসাত যেটা এখনো জানা যায়নি কার
             * জন্য, আর ক্রেতা বাছার পর সেটা **নীরবে ভুল** হয়ে থাকত।
             *
             * ⓘ কার্টে লাইন বসানোর পর ক্রেতা বদলালে ঐ দরগুলো আর
             * নিজে থেকে ঠিক হয় না — অর্থাৎ ভুলটা কাগজ পর্যন্ত যেত।
             *
             * ⭐ তাই তালিকাটা খালি থাকে, আর নিচের বার্তাটা বলে দেয়
             * **কী করতে হবে** — শুধু "পারবেন না" নয় (নিয়ম ১)।
             */
            if (! this.customerId) return [];


            const t = this.term.trim().toLowerCase();

            if (t === '') return this.catalogue.slice(0, 30);

            // ⓘ দুইটা নামই — গ্রাহকের ঘরের একই কারণে (৭ সেপ্টেম্বর ২০২৬)
            return this.catalogue.filter(p =>
                p.name.toLowerCase().includes(t)
                || (p.name_en || '').toLowerCase().includes(t)
                || (p.name_bn || '').toLowerCase().includes(t)
                || p.code.toLowerCase().includes(t)
                || (p.barcode || '').toLowerCase().includes(t)
            ).slice(0, 30);
        },

        get customer() {
            return this.customers[this.customerId]
                || { limit: 0, due: 0, days: 0, name: '', phone: '', address: '', location: '' };
        },

        /*
         * চালান নিশ্চিত করা যাবে কখন।
         *
         * ── কেন দুইটা শর্ত, একটা নয় ─────────────────────────
         * আগে কেবল **কার্ট খালি কিনা** দেখা হত, কারণ ক্রেতা
         * সবসময় আগে থেকেই বসানো থাকত। ডিফল্ট তুলে দেওয়ায়
         * শর্তটা অসম্পূর্ণ হয়ে গেছে: **মাল আছে অথচ কার নামে
         * তা কেউ বলেনি** — এমন চালান আর সম্ভব নয়।
         *
         * ⚠️ সার্ভারও `required` দেখে, আর সেটাই আসল পাহারা।
         * এই লাইনটা কেবল **বোতামটা মিথ্যা না বলার জন্য** —
         * চাপা যায় অথচ কিছু হয় না, ওটাই সবচেয়ে বিরক্তিকর।
         */
        /*
         * বাছা পণ্যটার প্যাকগুলো।
         *
         * ⚠️ খালি অ্যারে মানে দুইটা আলাদা কথা, আর দুইটাতেই ঘরটা
         * পড়ার-জন্য থাকে — তাই আলাদা করার দরকার নেই:
         *     • কন্ট্রোল প্যানেলের সুইচ বন্ধ
         *     • পণ্যটার একটাই একক
         */
        get entryUnits() {
            if (! this.picked) return [];

            return this.packs[this.picked.id] ?? [];
        },

        /*
         * কাজের প্যানেল খোলা ও বন্ধ — একবারে একটাই।
         *
         * ── কেন খোলার সাথে পর্দা নামে (৩ সেপ্টেম্বর ২০২৬) ─────
         * বোতামগুলো **ডান পাশে**, আর প্যানেলটা খোলে **কার্টের
         * নিচে** — অর্থাৎ চাপ এক জায়গায়, ফল আরেক জায়গায়।
         *
         * ⚠️ বিশ লাইনের কার্টে ওটা পর্দার বাইরে পড়ত, আর চেপে
         * মনে হত **কিছুই হয়নি** — তারপর আবার চাপলে প্যানেলটা
         * বন্ধ হয়ে যেত। ঠিক এই ফাঁদেই আজ Action মেনুটা পড়েছিল।
         *
         * ⓘ `block: 'nearest'` — ইতিমধ্যেই দেখা যাচ্ছে এমন হলে
         * পর্দা নড়ে না। অকারণ লাফানো নিজেই একটা বিরক্তি।
         */
        openPanel(name) {
            this.panel = this.panel === name ? '' : name;

            /* ⓘ এখন পপ-আপ — পাতা সরাতে হয় না; দাম দেখায় কার্সর সরাসরি খোঁজার ঘরে */
            if (this.panel === 'price') {
                this.priceProduct = null;
                this.$nextTick(() => this.$refs.priceSearch?.focus?.());
            }
        },

        closePanel() {
            this.panel = '';
        },

        /* ⓘ CSP-এর Alpine ভিতরে `encodeURIComponent`, `.includes()` চেনে না — তাই হিসাবগুলো এখানে */
        get reprintUrl() {
            return String(texts.invoiceIndex ?? '') + '?q=' + encodeURIComponent(String(this.reprintNo ?? ''));
        },

        get panelHasFooter() {
            return this.panel !== 'transport' && this.panel !== 'cancel';
        },

        /** ⓘ পুরনো "পরিবহন লাগবে না" — গাড়ি ক্রেতার নিজের বা নেই হলে '1' (af) */
        get ownTransport() {
            return this.vehicleOwner === 'customer' || this.vehicleOwner === 'none' ? '1' : '0';
        },

        /** ⭐ "আমরা দিয়ে বিলে যোগ" হলে ভাড়া বিলে ওঠে — ছাড়ের পরে, ছাড় তাতে খাটে না (af-এর `freight_charge`) */
        get freightOnBill() {
            return this.farePaidBy === 'us_add_to_bill' ? (Number(this.transportCost) || 0) : 0;
        },

        /*
         * ⭐ গাড়ি ভাড়া — মালিক, ৭ নভেম্বর ২০২৬ (নমুনা "ok"): আমাদের বা ভাড়ার গাড়ি আর ভাড়া আমরা দিলে অঙ্ক বাধ্যতামূলক, অঙ্ক ছাড়া
         * বিল নিশ্চিত হয় না ([[FarePayment::owesAnAmount()]]-এর একই শর্ত)। ক্রেতার গাড়ি, গাড়ি নেই, ক্রেতা দেবেন বা ভাড়া নেই —
         * ভাড়ার কোনো ঘরই আসে না ("egulote zegor gulo lagena segulo zate na ase")।
         */
        get carriesGoods() {
            return this.vehicleOwner !== 'customer' && this.vehicleOwner !== 'none';
        },

        /** ভাড়ার বাক্স খোলে কি না — গাড়ি নিয়ে যায়, আর ভাড়া আমাদের (বা বিলে যোগ) */
        get fareIsOurs() {
            return this.carriesGoods && this.farePaidBy !== 'customer' && this.farePaidBy !== 'none';
        },

        /** অঙ্ক বাকি — কেবল আমাদের বা ভাড়ার গাড়িতে (গাড়ি বাছা না হলে আগের মতো, কিছু চাওয়া হয় না) */
        get fareMissing() {
            return (this.vehicleOwner === 'own' || this.vehicleOwner === 'hired')
                && this.fareIsOurs
                && ! ((Number(this.transportCost) || 0) > 0);
        },

        /** অঙ্ক বসানো — সবুজ কেবল তখন (গাড়ি বাছা না হলে বাক্স নিরপেক্ষ, "বসানো হয়েছে" মিথ্যা হত) */
        get fareSet() {
            return (Number(this.transportCost) || 0) > 0;
        },

        /** ভাড়ার ঘর না লাগলে এক লাইনের কারণ */
        get noFareLine() {
            if (this.vehicleOwner === 'customer') return String(texts.noFare?.customer ?? '');
            if (this.vehicleOwner === 'none') return String(texts.noFare?.none ?? '');
            if (this.farePaidBy === 'customer') return String(texts.noFare?.customerPays ?? '');
            if (this.farePaidBy === 'none') return String(texts.noFare?.nothing ?? '');

            return '';
        },

        /**
         * ⭐ ভাড়া কে দেবে আর কখন — এক চাপে (মালিক, ২৬ নভেম্বর ২০২৬): "আমরা এখনই দেব", "আমরা পরে দেব", "বিলে যোগ"
         * (আমরা এখনই দিয়ে), "ক্রেতা চালককে", "ভাড়া নেই"। ⛔ CSP-Alpine-এ এক হ্যান্ডলারে দুই কাজ চলে না, তাই মেথড।
         */
        fareChoose(k) {
            const map = { us_now: ['us', 'now'], us_later: ['us', 'later'], add: ['us_add_to_bill', 'now'], customer: ['customer', ''], none: ['none', ''] };
            const m = map[k];

            if (! m) return;

            this.farePaidBy = m[0];
            if (m[1]) this.fareWhen = m[1];
        },

        fareIs(k) {
            const later = this.fareWhen === 'later';

            if (k === 'us_now') return this.farePaidBy === 'us' && ! later;
            if (k === 'us_later') return this.farePaidBy === 'us' && later;
            if (k === 'add') return this.farePaidBy === 'us_add_to_bill';

            return this.farePaidBy === k;
        },

        /* ⭐ ক্রয়মূল্যের পপআপ (মালিক, ২৬ নভেম্বর ২০২৬) — চাপলে সার্ভার থেকে শেষ ক্রয়ের হিসাব আনে */
        costOpen: false,
        costLoading: false,
        costNone: false,
        costRows: [],
        costSource: '',
        costNotes: [],

        async openCost(e) {
            if (! this.picked) return;

            const base = String((e && e.currentTarget && e.currentTarget.dataset.costUrl) || '');

            if (base === '') return;

            this.costOpen = true;
            this.costLoading = true;
            this.costNone = false;
            this.costRows = [];
            this.costSource = '';
            this.costNotes = [];

            try {
                const answer = await fetch(base.replace(/\/0$/, '/' + encodeURIComponent(this.picked.id)), { headers: { Accept: 'application/json' } });
                const d = answer.ok ? await answer.json() : null;
                const w = texts.costWords ?? {};
                const unit = d && d.unit ? ' / ' + d.unit : '';
                const tk = v => '৳' + this.money(Number(v || 0));

                if (! d || ! d.found) {
                    this.costNone = true;
                    if (d) this.costRows = [{ k: 'book', label: String(w.book ?? ''), value: tk(d.book) + unit, soft: true }];
                } else {
                    const rows = [{ k: 'rate', label: String(w.rate ?? ''), value: tk(d.rate) + unit }];
                    if (Number(d.discount) > 0) rows.push({ k: 'disc', label: String(w.discount ?? ''), value: '− ' + tk(d.discount) });
                    rows.push({ k: 'unload', label: String(w.unload ?? ''), value: tk(d.unload) });
                    rows.push({ k: 'total', label: String(w.total ?? ''), value: tk(d.total) + unit, strong: true });
                    if (d.withFree !== null && d.withFree !== undefined) rows.push({ k: 'free', label: String(w.withFree ?? ''), value: tk(d.withFree) + unit });
                    rows.push({ k: 'book', label: String(w.book ?? ''), value: tk(d.book) + unit, soft: true });
                    this.costRows = rows;
                    this.costSource = [String(w.from ?? ''), d.billNo, d.supplierBillNo, d.date, d.supplier].filter(Boolean).join(' · ');
                    this.costNotes = Array.isArray(d.notes) ? d.notes : [];
                }
            } catch {
                this.costNone = true;
            }

            this.costLoading = false;
        },

        closeCost() {
            this.costOpen = false;
        },

        /** ⭐ তালিকার নিচে সর্বমোট — বিক্রয় · ফ্রি · মোট পরিমাণ (সারির, উপহার বাদে) আর সারির ছাড়ের যোগ */
        get foot() {
            const sales = this.lines.reduce((s, l) => s + (Number(l.qty) || 0), 0);
            const free = this.lines.reduce((s, l) => s + (Number(l.freeQty) || 0), 0);
            const discount = this.lines.reduce((s, l) => s + (this.lineBase(l) - this.lineAfterDiscount(l)), 0);

            return { sales: this.qty(sales), free: this.qty(free), total: this.qty(sales + free), discount };
        },

        /** ⭐ গাড়ি ও ভাড়া, আলাদা লাইনে — গাড়ি (কার · নম্বর), চালক (নাম · মোবাইল), পরিবহন, ভাড়া, কে দেবে */
        get vehicleText() {
            const owner = this.vehicleOwner ? String((texts.owners ?? {})[this.vehicleOwner] ?? '') : '';

            return [owner, this.vehicleNo].filter(Boolean).join(' · ');
        },

        get driverText() {
            return [this.driverName, this.driverPhone].filter(Boolean).join(' · ');
        },

        get carrierText() {
            const c = this.carriers.find(x => String(x.id) === String(this.carrierId));

            return c ? String(c.label ?? '') : '';
        },

        /** ⭐ "পরে দেব" — কার নামে পাওনা থাকবে: পরিবহন, না থাকলে চালক */
        get farePayee() {
            return this.carrierText || this.driverName || '';
        },

        get fareText() {
            const fare = Number(this.transportCost) || 0;

            return fare > 0 ? '৳' + this.money(fare) : '—';
        },

        get farePayText() {
            if (this.farePaidBy === 'us') return String((texts.fareWhen ?? {})[this.fareWhen === 'later' ? 'later' : 'now'] ?? '');

            return this.farePaidBy ? String((texts.fares ?? {})[this.farePaidBy] ?? '') : '';
        },

        /** ⭐ নেওয়া টাকা কোন পথে কত — "Cash ৳2,000.00 · bKash ৳1,000.00" (মালিক, ২৬ নভেম্বর ২০২৬) */
        get depositBreakdown() {
            return this.deposits
                .filter(d => Number(d.amount || 0) > 0)
                .map(d => this.depositMethodName(d.methodId) + ' ৳' + this.money(d.amount))
                .join(' · ');
        },

        /** ⭐ মজুদ বড় এককে — "= 8 ctn 4 pcs"; বড় প্যাক না থাকলে খালি */
        packText(n) {
            const total = Number(n || 0);
            const units = this.entryUnits.filter(u => Number(u.factor || 0) > 1);

            if (total <= 0 || units.length === 0) return '';

            const big = units.reduce((a, u) => (Number(u.factor) > Number(a.factor) ? u : a));
            const f = Number(big.factor);
            const whole = Math.floor(total / f);
            const rest = Math.round((total - whole * f) * 100) / 100;

            return '= ' + whole + ' ' + (big.label || big.name) + (rest > 0 ? ' ' + rest + ' ' + ((this.picked && this.picked.unit) || '') : '');
        },

        /** ⭐ পরিমাণের সারিতে Enter = কার্টে দিন — কেবল ঘর থেকে, বোতাম থেকে নয় (মালিক, ২৬ নভেম্বর ২০২৬) */
        /**
         * ⛔ Enter কখনো ফর্ম জমা দেয় না (২৮ নভেম্বর ২০২৬)। ফর্মের প্রথম জমা-বোতাম "খসড়া রাখুন", তাই সাধারণ ঘরে Enter
         * চাপলে ব্রাউজার নিজে ঐ বোতাম চাপত — কার্টে পণ্য থাকলে প্রশ্ন ছাড়াই খসড়া সেভ হত (Mac-এর পরীক্ষার কপিতে ধরা)।
         * ⓘ কেবল ব্রাউজারের নিজের জমা থামে; ঘরের নিজের Enter-কাজ (বাছাই, কার্টে যোগ) আগেই চলে গেছে, ঘটনা থামে না।
         * নিশ্চিত = বোতাম চাপা বা F10; খসড়া = নিজের বোতাম। বোতাম, চেকবক্স আর মন্তব্যের লম্বা ঘর ছোঁয়া হয় না।
         */
        stopEnterSubmit(e) {
            const t = e && e.target;
            if (! t) return;
            const type = String(t.type || '').toLowerCase();
            const plainInput = t.tagName === 'INPUT' && ! ['submit', 'button', 'checkbox', 'radio', 'reset', 'image'].includes(type);
            if (plainInput || t.tagName === 'SELECT') e.preventDefault();
        },

        enterAdds(e) {
            const t = e.target;

            if (! t || (t.tagName !== 'INPUT' && t.tagName !== 'SELECT') || e.isComposing) return;

            e.preventDefault();
            this.addToCart();
        },

        get deliveryModeLabel() {
            return String((texts.modes ?? {})[this.deliveryMode || 'take_now'] ?? '');
        },

        /** ⭐ গাড়ি ও ভাড়ার এক লাইন — নিচের কার্ডে (মালিকের ছবি): কার গাড়ি · নম্বর · চালক · ভাড়া — কে দেবে */
        get transportLine() {
            if (! this.vehicleOwner && ! this.transportAdded) return '';

            const parts = [];

            if (this.vehicleOwner) parts.push(String((texts.owners ?? {})[this.vehicleOwner] ?? ''));
            if (this.vehicleNo) parts.push(this.vehicleNo);
            if (this.driverName) parts.push(this.driverName);

            const fare = Number(this.transportCost) || 0;
            let line = parts.filter(Boolean).join(' · ');

            if (fare > 0) line += (line ? ' · ' : '') + '৳' + this.money(fare);
            if (this.farePaidBy) line += ' — ' + String((texts.fares ?? {})[this.farePaidBy] ?? '');

            return line;
        },

        /** দাম দেখুন — নাম বা কোডে, ছয়টা পর্যন্ত */
        get priceMatches() {
            const t = String(this.priceTerm ?? '').trim().toLowerCase();

            if (t === '') return [];

            return this.catalogue
                .filter(p => String(p.name ?? '').toLowerCase().includes(t) || String(p.code ?? '').toLowerCase().includes(t))
                .slice(0, 6);
        },

        get priceLots() {
            return this.priceProduct ? (lotBook[String(this.priceProduct.id)] ?? []) : [];
        },

        pricePick(p) {
            this.priceProduct = p;
        },

        /** "বিলে তুলুন" — পপ-আপ বন্ধ, পণ্যটা হাতে (লট, তারপর পরিমাণ — আগের মতোই) */
        priceToBill() {
            const p = this.priceProduct;

            if (! p) return;

            this.panel = '';
            this.priceProduct = null;
            this.pick(p);
        },

        openDraftItem(d) {
            window.location.assign(d.url || (pendingUrl + '?draft=' + encodeURIComponent(String(d.id))));
        },

        /** Ctrl+X — লেখার ঘরে থাকলে আসল "কাটা" চলে, বাইরে থাকলে বিল বাতিলের পপ-আপ */
        cancelKey(event) {
            const tag = String(event?.target?.tagName ?? '');

            if (['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)) return;

            event?.preventDefault?.();
            this.openPanel('cancel');
        },

        /**
         * ⭐ বিল বাতিল — কারণ লাগবেই (মালিক, নমুনা ৩)। ⓘ সার্ভারের পথ থাকলে (af-এর `sales.direct.void`) সেখানে যায়,
         * অডিটে কারণসহ; রাখা খসড়া হলে সেটাই বাতিল। পথ না থাকলে পর্দা খালি।
         */
        voidBill() {
            if (this.voidReason === '') return;

            const form = typeof document !== 'undefined' ? document.getElementById('ds-void-form') : null;

            if (! form) {
                this.clearAll();
                this.voidReason = '';
                this.panel = '';

                return;
            }

            form.elements.reason.value = this.voidReason;
            form.elements.customer_id.value = this.customerId || '';
            form.elements.resume_invoice_id.value = this.resumeId || '';
            form.elements.lines.value = String(this.lines.length);
            form.elements.total.value = String(this.netPayable);
            form.submit();
        },

        /*
         * ⛔ "সব শাখা" = কেবল দেখা ([[AllBranchesView]], [[all-branches-view.js]]) — খোলস `<html data-all-branches-view>` আঁকে।
         *
         * ── কী ঘটেছিল (লাইভ S-0570, ১২ ডিসেম্বর ২০২৬) ─────────────────────
         * "সব শাখা"-তে খোলসের তালা বোতাম দুটো ধূসর করে ক্লিক গিলে নিল, অথচ বোতামের উপরের লাইন লিখল "Ready to confirm —
         * every field is in order"। বিক্রেতা, মালিক, সবাই ভাবলেন বিল আটকে গেছে। ⭐ এখন লাইন কারণটাই বলে, আর বোতামও সত্যি বন্ধ।
         */
        get allBranchesLocked() {
            return typeof document !== 'undefined' && document.documentElement.hasAttribute('data-all-branches-view');
        },

        get allBranchesHint() {
            return typeof document === 'undefined' ? '' : String(document.documentElement.getAttribute('data-all-branches-hint') ?? '');
        },

        get canConfirm() {
            /* ⛔ সইয়ের অপেক্ষার বিক্রি কেবল দেখা — আগে খসড়ায় ফেরাতে হয় ([[viewOnly]]) */
            if (this.viewOnly) return false;
            if (this.allBranchesLocked) return false;

            /* ⛔ খোলা খসড়া থাকলে দুইটা বোতামই বন্ধ ([[customerHasOpenDraft]]); ⛔ ভাড়া বাকি থাকলেও ([[fareMissing]]) */
            return this.lines.length > 0 && this.customerId !== '' && ! this.customerHasOpenDraft && ! this.fareMissing;
        },

        /*
         * ক্রেতা খোঁজা — নাম, কোড আর ফোন, তিনটাতেই।
         *
         * ফোনটা ইচ্ছাকৃত: কাউন্টারে অনেক সময় দোকানের নাম
         * মনে থাকে না, নম্বরটা থাকে — ফোনেই তো অর্ডারটা
         * এসেছিল।
         *
         * ⚠️ খালি লেখায় **পুরো তালিকা** দেখানো হয়, প্রথম
         * ত্রিশটা। চিহ্নে চাপ দিয়ে কেউ যদি কিছু না লেখেন,
         * একটা ফাঁকা প্যানেল দেখে তিনি ভাববেন কোনো গ্রাহকই
         * নেই — অথচ তিনি কেবল এখনো কিছু টাইপ করেননি।
         */
        get customerMatches() {
            const t = this.customerTerm.trim().toLowerCase();

            const rows = Object.entries(this.customers)
                .map(([id, c]) => ({ id, ...c }));

            /*
             * ⓘ দুইটা নামই দেখা হয় — ৭ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ শুধু `name` (চলতি ভাষার নাম) দেখলে ইংরেজিতে
             * টাইপ করা ক্যাশিয়ার নিজের গ্রাহককেই খুঁজে পেতেন
             * না, আর পর্দা বলত "ওই নামে কোনো গ্রাহক নেই"।
             */
            /*
             * ⭐ মালিক, ২৩ নভেম্বর ২০২৬: *পয়েন্টের নাম লিখে সরাসরি বিক্রয়ে কিছুই আসে না*। ⓘ এখন ঠিকানা, পয়েন্ট আর তার
             * উপরের দুই ধাপও (`find`, সার্ভার গড়ে — [[Customer::searchText()]]), আর প্রতিটা শব্দ কোনো ঘরে মিলতে হয়; সংখ্যার
             * লেখা এক টুকরো, তাই মোবাইলের শেষ চার অঙ্কেও আসে ([[searchWords]], পক্ষ-পিকারের একই নিয়ম)।
             */
            const words = searchWords(t);

            return (words.length === 0 ? rows : rows.filter(c => {
                const haystack = [c.name, c.name_en, c.name_bn, c.code, c.phone, c.address, c.location, c.find]
                    .filter(Boolean).join(' ').toLowerCase();

                return words.every(w => haystack.includes(w));
            })).slice(0, 30);
        },

        /*
         * শর্ত বদলালে তারিখের ঘরটা মেলানো।
         *
         * "নির্দিষ্ট তারিখ" ছাড়া বাকি সব বিকল্পে তারিখটা দিন
         * থেকে গোনা হয়, আর সার্ভারেও তাই — তাই ঘরটা খালি করে
         * দেওয়া হয়, নাহলে আগের বাছাইয়ের একটা বাসি তারিখ
         * ফর্মের সাথে চলে যেত।
         *
         * ⚠️ গোনা শুরু হয় **বিলের তারিখ থেকে**, আজ থেকে নয় —
         * ব্যাক-ডেটেড বিলে দুইটা আলাদা, আর আজ থেকে গুনলে
         * মেয়াদটা ভুল দিনে পড়ত।
         */
        /* ⓘ ঘরটার একটাই মান: `cash` · `cod` · `credit:30` ·
           `month_end` · `fixed`। ⚠️ কোলনের পরের সংখ্যাটা কেবল
           `credit`-এ, আর সার্ভারে যায় কোলনের **আগের** অংশটা
           ধরন হিসেবে, পরেরটা দিনসংখ্যা হিসেবে। */
        get termKind() {
            return String(this.creditTerm || '').split(':')[0];
        },

        get termDays() {
            return String(this.creditTerm || '').split(':')[1] || '';
        },

        termChanged() {
            if (this.termKind === 'fixed') {
                /* ⚠️ আগের হিসাব করা তারিখটা মুছে দেওয়া হয়,
                   নাহলে মানুষটা তারিখের ঘরে একটা **আগের
                   হিসাবের** তারিখ বসা দেখতেন আর ভাবতেন
                   তিনিই বসিয়েছেন। */
                this.dueOn = '';
                this.pushDueDate();

                return;
            }

            const el = this.$root.querySelector('input[name=trx_date]');
            const from = el && el.value
                ? new Date(el.value + 'T00:00:00')
                : new Date();

            if (Number.isNaN(from.getTime())) {
                this.dueOn = '';
                this.pushDueDate();

                return;
            }

            if (this.termKind === 'month_end') {
                /*
                 * ⭐ চালানের **মাসের** শেষ দিন।
                 *
                 * ⚠️ `new Date(y, m + 1, 0)` মানে "পরের মাসের
                 * শূন্যতম দিন", অর্থাৎ চলতি মাসের শেষ দিন।
                 * ⛔ `+30 দিন` গুনলে ফেব্রুয়ারিতে মার্চে গিয়ে
                 * পড়ত, আর লিপ ইয়ারে আরও একদিন।
                 */
                this.dueOn = this.isoDay(
                    new Date(from.getFullYear(), from.getMonth() + 1, 0)
                );
                this.pushDueDate();

                return;
            }

            /*
             * ⭐ নগদ আর COD — দুইটার তারিখই চালানের দিন।
             *
             * ⚠️ তবু দুইটা এক নয়, আর পার্থক্যটা টাকার ঘরে:
             * নগদে টাকা ড্রয়ারে ঢুকেছে, COD-তে মাল ভ্যানে
             * গেছে আর টাকা ফিরবে ডেলিভারিম্যানের সাথে।
             * ⓘ তাই ধরনটা আলাদা করে সার্ভারে যায়।
             */
            const days = this.termKind === 'credit'
                ? Number(this.termDays || 0)
                : 0;

            from.setDate(from.getDate() + days);
            this.dueOn = this.isoDay(from);
            this.pushDueDate();
        },

        /**
         * তারিখটা `YYYY-MM-DD` হয়ে।
         *
         * ⚠️ `toISOString()` নয় — ওটা UTC-তে নামায়, আর
         * বাংলাদেশে সন্ধ্যার পর তারিখটা একদিন পিছিয়ে যেত।
         * ⓘ পুরনো কোডে ঠিক ওটাই ছিল।
         */
        isoDay(d) {
            return [
                d.getFullYear(),
                String(d.getMonth() + 1).padStart(2, '0'),
                String(d.getDate()).padStart(2, '0'),
            ].join('-');
        },

        /*
         * তারিখটা কম্পোনেন্টের ভেতরে বসানো।
         *
         * ── কেন সরাসরি `x-model` নয় ─────────────────────────
         * ঘরটা আর ব্রাউজারের নিজের তারিখের ঘর নয় — সে
         * ওটার লেখা নিজের লোকেলে আঁকত, আর `05/06` তখন ৫ জুন
         * না ৬ মে বলার উপায় থাকত না (`x-ui.date` ঠিক এই
         * কারণেই আছে)। কম্পোনেন্টটার নিজের Alpine স্কোপ আছে,
         * তাই বাইরের `x-model` ওখানে পৌঁছায় না।
         *
         * ⓘ `$refs.dueDate` লেখার ঘরটাকে ধরে, আর সেটা
         * কম্পোনেন্টের স্কোপের **ভিতরে** — তাই `Alpine.$data()`
         * ওই স্কোপটাই ফেরত দেয়। দুইটা ঘর বসাতে হয়: `iso`
         * সার্ভারের জন্য, `text` চোখের জন্য।
         */
        pushDueDate() {
            const el = this.dateBox('due_on');

            if (! el || ! window.Alpine) return;

            const box = window.Alpine.$data(el);

            box.iso = this.dueOn;
            box.text = this.dueOn
                ? this.dueOn.split('-').reverse().join('-')
                : '';
        },

        chooseCustomer(id) {
            this.customerId = String(id);

            /* ⭐ গ্রাহকের দর তালিকা — তালিকা আর কার্টের আপনা-আপনি দর এই গ্রাহকের দরে (দর তালিকা, ৫ অক্টোবর ২০২৬; [[customer-prices.js]]) */
            this.repriceFor(this.customerId);
            this.loadLastRates(this.customerId);

            /*
             * ক্রেতার নিজের মেয়াদ থাকলে সেটাই বসে।
             *
             * ডিফল্ট "আজ" কাউন্টারের স্বাভাবিক অবস্থা, কিন্তু
             * যে দোকানের সাথে ৩০ দিনের কথা আছে তাঁর বেলায় ওটা
             * ব্যতিক্রম — আর ব্যতিক্রমটা সিস্টেম নিজেই জানে।
             * প্রতিবার হাতে বাছতে দেওয়া মানে একদিন কেউ ভুলে
             * যাবেন, আর নগদ বলে বসে থাকা একটা বাকি বিল
             * কাউকে তাগাদা দেওয়া হবে না।
             *
             * তালিকায় ওই দিনসংখ্যা না থাকলে বদলানো হয় না —
             * নাহলে ড্রপডাউনটা এমন একটা মান দেখাত যা তার
             * নিজের বিকল্পে নেই, আর ঘরটা ফাঁকা দেখাত।
             */
            /*
             * ⚠️ মানটা এখন `credit:30`, শুধু `30` নয় — ৫
             * সেপ্টেম্বর ২০২৬ থেকে ঘরটা ধরন বোঝে।
             *
             * ⛔ পুরনো লেখাটা রয়ে গেলে ড্রপডাউনে এমন একটা মান
             * বসত যা তার নিজের কোনো বিকল্পে নেই, আর ঘরটা
             * **ফাঁকা** দেখাত — ক্রেতা বাছার ঠিক পরমুহূর্তে।
             */
            const days = Number(this.customers[this.customerId]?.days || 0);
            const want = 'credit:' + days;
            const has = [...this.$root.querySelectorAll('select option')]
                .some(o => o.value === want);

            if (days > 0 && has) {
                this.creditTerm = want;
                this.dueOn = '';
                this.termChanged();
            }
            this.customerTerm = '';
            this.customerPickerOpen = false;

            /* ⭐ দ্রুত কাউন্টার — ক্রেতা বাছলেই পণ্যের তালিকা খোলে (মালিক, ৪ অক্টোবর ২০২৬)।
                 ⓘ খোলা খসড়ার পপ-আপ থাকলে নয় — তখন আগে ঐ প্রশ্নের উত্তর। */
            if (! this.customerHasOpenDraft && ! this.viewOnly) this.openPicker();

            /*
             * ⭐ এক ক্রেতার একটাই খসড়া — মালিকের নির্দেশ, ২৮ সেপ্টেম্বর ২০২৬: *"2ND BAR
             * customer entry dile pop up warning dibe zate khosora theke ene edite kore
             * conform kore"*। ⓘ দেয়ালটা সার্ভারেরই ([[assertNoOtherOpenDraft]]); এখানে
             * কেবল বাছার মুহূর্তেই পপ-আপ, আর খসড়াটা খোলার বোতাম।
             */
            if (this.customerHasOpenDraft) {
                this.openDraftPopup = true;
                this.soundTheAlarm();
            }
        },

        /**
         * ⭐ এই গ্রাহকের দর সার্ভার থেকে, তারপর বসানো — হাতে লেখা দর ছোঁয়া হয় না। ⓘ মাঝে গ্রাহক বদলালে পুরনো উত্তরটা ফেলে দেওয়া হয়।
         */
        async repriceFor(customerId) {
            const prices = await fetchPrices(pricesUrl, customerId);

            if (! prices || String(this.customerId) !== String(customerId)) return;

            applyPrices(this.catalogue, this.lines, this.entry, this.picked, prices);
        },

        /**
         * ⭐ এই ক্রেতার শেষ দর — নীল বাক্স (নতুন কাউন্টার, ২৮ নভেম্বর ২০২৬; [[LastSaleRates]])। ⓘ ক্রেতা বদলালে পুরনো উত্তর ফেলা হয়;
         *   ⛔ না এলে বাক্সে "—", কাজ থামে না।
         */
        async loadLastRates(customerId) {
            this.lastRates = {};
            if (! lastRatesUrl || ! customerId) return;

            try {
                const r = await fetch(lastRatesUrl + '?customer_id=' + encodeURIComponent(customerId), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const j = r.ok ? await r.json() : null;
                if (j && String(this.customerId) === String(customerId)) this.lastRates = j.rates || {};
            } catch (e) { this.lastRates = {}; }
        },

        get pickedLastRate() {
            return (this.picked && this.lastRates[String(this.picked.id)]) || null;
        },

        // ⓘ তথ্যের বাক্সের লেখা — CSP Alpine-এ লম্বা expression নয়, getter
        get lastRateText() {
            const r = this.pickedLastRate;
            return r ? '৳' + this.money(r.rate) : '—';
        },

        get lastRateTitle() {
            const r = this.pickedLastRate;
            return r ? String(texts.lastRateFull ?? '') + ' — ' + r.invoiceNo + ' · ' + r.onDate : String(texts.lastRateNone ?? '');
        },

        get lotBoxText() {
            if (this.chosenLot) return String(this.chosenLot.no ?? '');
            return this.entryLots.length ? this.entryLots.length + ' ' + String(texts.lotsShort ?? '') : '—';
        },

        get lotExpiryText() {
            const e = this.chosenLot && this.chosenLot.expiry;
            return e ? String(e).split('-').reverse().join('/') : '—';
        },

        /* ⭐ অবস্থান বাক্স — গুদাম বড় করে, নিচে জায়গা (Block ▸ Rack ▸ Shelf) আর আরও কয় জায়গায় (মালিক, ২৮ নভেম্বর ২০২৬) */
        get whereGodown() {
            const w = this.picked && this.picked.where;
            return (w && w.godown) || '—';
        },

        get wherePlace() {
            const w = this.picked && this.picked.where;
            if (! w) return '';
            const more = Number(w.more) > 0 ? String(texts.whereMore ?? '').replace(':n', String(w.more)) : '';

            return [w.place, more].filter(Boolean).join(' · ');
        },

        get whereTitle() {
            return [this.whereGodown, this.wherePlace].filter((s) => s && s !== '—').join(' — ');
        },

        /** খোলা খসড়াটা এই পর্দাতেই খোলা — সম্পাদনা করে পাকা করার জন্য। */
        openTheOpenDraft() {
            const draft = this.pendingForCustomer[0];

            this.openDraftPopup = false;

            if (! draft) return;

            window.location.assign(draft.url || (pendingUrl + '?draft=' + encodeURIComponent(String(draft.id))));
        },

        /** পরিবহনের তথ্য নেওয়া — প্যানেল বন্ধ, বোতামে ছোট সারাংশ। */
        addTransport() {
            // ⛔ ভাড়া বাকি থাকলে প্যানেল খোলা থাকে — লাল বাক্সটাই কারণ বলে ([[fareMissing]])
            if (this.fareMissing) {
                this.fareTried = true;

                return;
            }

            this.transportAdded = true;
            this.panel = '';
        },

        get transportSummary() {
            const fare = Number(this.transportCost) || 0;

            return fare > 0 ? '✓ ৳' + this.money(fare) : '✓';
        },

        closeOpenDraftPopup() {
            this.openDraftPopup = false;
        },

        pickFirstCustomer() {
            const first = this.customerMatches[0];
            if (first) this.chooseCustomer(first.id);
        },

        /*
         * চিহ্নে চাপলে ঘরটা খোলে, আর সাথে সাথেই ফোকাস।
         *
         * `$nextTick` ছাড়া চলত না: `x-show` ঘরটাকে ওই মুহূর্তে
         * এখনো `display:none`-এ রাখে, আর লুকানো ঘরে ফোকাস দিলে
         * ব্রাউজার নীরবে কিছুই করে না — বোতামে চাপ দিয়ে মানুষ
         * টাইপ শুরু করতেন আর কোথাও কিছু বসত না।
         */
        openPicker() {
            this.pickerOpen = true;
            this.listShown = true;
            this.term = '';
            this.$nextTick(() => this.$refs.search?.focus());
        },

        /*
         * ── মজুদ নেই এমন পণ্য বাছা যায় না ────────────────────
         *
         * মালিকের নির্দেশ (৩ সেপ্টেম্বর ২০২৬): *"kono product
         * stock na thakle poriborton hobe na, ekta warning sound
         * dibe, color lal hobe, screen-er majkhane boro kore
         * notice dibe"*।
         *
         * ── কেন থামানোই ঠিক, সতর্ক করে এগোনো নয় ─────────────
         * পণ্যটা বসতে দিলে কাউন্টারের লোক পরিমাণ-দর টাইপ করে
         * কার্টে ফেলতেন, আর ভুলটা ধরা পড়ত **সবার শেষে, নিশ্চিত
         * করার সময়** — তখন লাইনটা মুছে আবার শুরু।
         *
         * ⚠️ আর ওই মুহূর্তে ক্রেতা সামনে দাঁড়িয়ে। **যত আগে "না"
         * বলা যায়, তত কম কাজ নষ্ট হয়।**
         */
        outOfStock: null,

        pick(product) {
            if (! (Number(product.available) > 0)) {
                this.refuse(product);

                return;
            }

            this.picked = product;
            this.fetchScheme();
            this.entry.rate = product.rate;
            /* ⭐ পরিমাণ ফাঁকা (০) থেকে শুরু — মালিক, ৪ অক্টোবর ২০২৬: ⛔ আগে নিজে ১ বসত, তাই ভুল ক্লিকেও সারি উঠত */
            this.entry.qty = this.entry.qty || '';

            /* ⭐ পণ্যের পরে লট — একটাই থাকলে নিজে বসে, একাধিক হলে বিক্রেতা বাছেন (মালিক, ৪ অক্টোবর ২০২৬)।
                 ⚠️ আগের পণ্যের লট এই পণ্যে বৈধ নয়, তাই তালিকায় না থাকলে মুছে যায়। */
            if (this.needsLot) {
                const lots = this.entryLots;

                if (! lots.some(l => String(l.id) === String(this.entry.batchId))) {
                    this.entry.batchId = lots.length === 1 ? String(lots[0].id) : '';
                }
            }

            this.term = '';

            /* ⭐ পরের ঘরে কার্সর — লট বাছতে হলে লটে, নাহলে সরাসরি পরিমাণে (মালিক, ৪ অক্টোবর ২০২৬) */
            this.$nextTick(() => (this.needsLot && this.entry.batchId === '' ? this.$refs.lot : this.$refs.qty)?.focus?.());

            // বাছা হয়ে গেছে — তালিকাটা আর কিছু বলার নেই
            this.pickerOpen = false;
            this.listShown = false;
        },

        /** ঘরে ক্লিক বা নিচের তীর — পুরো তালিকা */
        showList() {
            this.listShown = true;
        },

        refuse(product) {
            this.outOfStock = product;
            this.beep();
        },

        /*
         * সতর্কতার শব্দ — কোনো ফাইল নয়, ব্রাউজারই বাজায়।
         *
         * ── কেন Web Audio, কেন mp3 নয় ───────────────────────
         * একটা শব্দের ফাইল মানে একটা সম্পদ: লাইসেন্স, আকার, আর
         * ডিপ্লয়ে ওটা সত্যিই গেল কিনা তার একটা নতুন প্রশ্ন।
         * ⭐ **মালিকের নিয়ম — কোনো paid tool নয়** — আর এখানে
         * ফাইলই লাগে না: ব্রাউজার নিজেই সুর বানাতে পারে।
         *
         * ⚠️ ব্রাউজার ব্যবহারকারীর প্রথম ক্লিকের আগে শব্দ বাজাতে
         * দেয় না। কাউন্টারে পণ্য বাছতে গেলে ক্লিক হয়েই যায়, তাই
         * বাস্তবে সমস্যা নেই — তবু `try` দিয়ে ঘেরা, কারণ **শব্দ
         * না বাজলেও বিক্রি থামা চলবে না।**
         */
        beep() {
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
                // শব্দ বাজেনি — লাল বাক্স আর নোটিশ তবু আছে
            }
        },

        pickFirst() {
            const first = this.visible[0];
            if (first) this.pick(first);
        },

        // ── চলতি লাইনের অঙ্ক ────────────────────────────────
        get entryBase() {
            return (Number(this.entry.qty) || 0) * (Number(this.entry.rate) || 0);
        },

        get entryAfterDiscount() {
            return this.entryBase
                - this.entryDiscount;
        },

        /*
         * লাইনের ছাড় — টাকায় বা শতাংশে, একটাই ঘর।
         *
         * ── কেন একটাই (৩ সেপ্টেম্বর ২০২৬) ────────────────────
         * আগে ছাড়ের ঘরটা বাঁয়ের ফর্মে ছিল ("ছাড় %"), আর অঙ্কটা
         * দেখা যেত না। মালিক ঘরগুলো এক সারিতে নামিয়ে বাকিগুলো
         * তুলে দিতে বললেন — *"this line e egulo ache, dubar
         * dorkar nai"* — তাই ছাড়টা এখন কেবল "এই লাইন" প্যানেলে,
         * আর **লেখা ও ফল পাশাপাশি**।
         *
         * শেষে `%` থাকলে শতাংশ, নাহলে সোজা টাকা।
         *
         * ⚠️ ছাড় লাইনের মোটের চেয়ে বড় হতে দেওয়া হয় না — দিলে
         * লাইনটা ঋণাত্মক হত, আর তখন **বিক্রির কাগজে একটা সারি
         * গ্রাহককে টাকা ফেরত দিত**।
         */
        get entryDiscount() {
            const raw = String(this.entry.discountInput || '').trim();

            if (raw === '') return 0;

            const isPercent = raw.endsWith('%');
            const n = Number(raw.replace('%', '').trim());

            if (! isFinite(n) || n <= 0) return 0;

            const value = isPercent ? this.entryBase * n / 100 : n;

            return Math.min(value, this.entryBase);
        },

        /*
         * সার্ভার লাইনের ছাড় **শতাংশে** নেয়, তাই টাকায় লেখা হলে
         * এখানে ফিরিয়ে দেওয়া হয়।
         *
         * ⚠️ ভিত্তি শূন্য হলে শতাংশ বের করা যায় না (কোনো দর বা
         * পরিমাণ বসানো হয়নি) — তখন ০, কারণ ছাড় বলে কিছু নেই।
         */
        get entryDiscountPercent() {
            if (this.entryBase <= 0) return '';

            return String(this.entryDiscount * 100 / this.entryBase);
        },

        get entryVat() {
            if (! this.vatEnabled || ! this.picked) return 0;
            return this.vatOn(this.entryAfterDiscount, this.picked);
        },

        get entryNet() {
            return this.isInclusive(this.picked)
                ? this.entryAfterDiscount
                : this.entryAfterDiscount + this.entryVat;
        },

        /* বিক্রয় + ফ্রি — গুদাম থেকে মোট যতটা বেরোবে।
           নমুনায় ঘরটা নিজে থেকেই ভরে, হাতে লেখা যায় না। */
        get entryTotalQty() {
            return (Number(this.entry.qty) || 0) + (Number(this.entry.freeQty) || 0);
        },

        /*
         * শিট থেকে আসা সারিগুলো কার্টে।
         *
         * ── কেন ইভেন্ট, সরাসরি ডাকা নয় ────────────────────
         * শিটটা জানে না কে শুনছে — তাই একই শিট চালানে,
         * সরাসরি বিক্রয়ে আর ক্রয়েও বসে। তিনটা কপি থাকলে
         * একদিন একটার অঙ্ক বদলাত, বাকি দুইটা থাকত।
         *
         * ── একই পণ্য দুইবার এলে সারি বাড়ে না ──────────────
         * পরিমাণ বাড়ে। নাহলে এক পণ্যে দুই সারি, আর কাগজে
         * একই নাম দুইবার।
         */
        absorbBulk(rows) {
            (rows || []).forEach(row => {
                const p = this.catalogue.find(c => String(c.id) === String(row.product_id));
                if (! p) { return; }

                const already = this.lines.find(l => l.id === p.id);

                if (already) {
                    already.qty = String((parseFloat(already.qty) || 0)
                        + (parseFloat(row.qty) || 0));
                    already.freeQty = String((parseFloat(already.freeQty) || 0)
                        + (parseFloat(row.free_qty) || 0)) || '';

                    return;
                }

                this.lines.push({
                    key: this.nextKey++,
                    id: p.id,
                    name: p.name,
                    unit: p.unit,
                    vatRate: p.vatRate || 0,
                    vatInclusive: !! p.vatInclusive,
                    qty: String(row.qty || '0'),
                    freeQty: row.free_qty || '',
                    rate: String(row.rate || p.rate || 0),
                    discountPercent: '',
                    gifts: [],
                });
            });

            this.panel = '';
        },

        /*
         * সারিটা কার্টে যাওয়ার আগে ফ্রি-র হিসাব মিলিয়ে নেওয়া।
         *
         * ── ⭐ মালিকের নির্দেশ, ২৪ সেপ্টেম্বর ২০২৬ ────────────────────
         * *"অনুপাতের বেশি ফ্রি দিলে বিল প্রডাক্ট এন্টিতেই আটকে যাবে,
         * কার্টে যোগ হবে না আর ওয়ার্নিং দিবে ফ্রি এতটা দেওয়া যাবে"*।
         *
         * ── ⚠️ কেন বিল শেষ হওয়ার পর নয় ─────────────────────────────
         * ⓘ আগে ভুলটা ধরা পড়ত সেভ করার সময়, অর্থাৎ ত্রিশটা সারি তোলার
         * পরে। ⛔ তখন কোন সারিটা দোষী তা খুঁজতে হত, আর সংখ্যাটা কত
         * হলে চলত সেটা কেউ বলত না।
         *
         * ── ⛔ এটা দেয়াল নয়, দেয়ালটা কোথায় তা আগে বলা ────────────────
         * ⚠️ আসল দেয়াল সেবায় ([[DirectSaleService]])। ⓘ শুধু পর্দায়
         * আটকালে অন্য পথে আসা বিল — কাউন্টার, আদেশ, কালকের নতুন পর্দা —
         * প্রতিটাই একটা করে ফাঁক হত।
         */
        /**
         * ⓘ সত্য/মিথ্যা ফেরায় — ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ আগে কিছুই ফেরাত না। ⛔ [[editLine()]]-কে জানতে হয় হাতের
         * সারিটা সত্যিই কার্টে উঠল কি না; না উঠলে (ফ্রি সীমা ছাড়িয়েছে)
         * সে কার্টের সারিটা তুলে আনলে **দুইটা সারিই হারাত**।
         */
        async addToCart() {
            if (! this.picked || this.viewOnly) return false;

            /* ⛔ পরিমাণ ০ হলে কিছু ওঠে না — কার্সর পরিমাণের ঘরে যায় (মালিক, ৪ অক্টোবর ২০২৬) */
            if (! (this.$num(this.entry.qty || '0') > 0)) {
                /* ⭐ বার্তা আর শব্দও — মালিক, ৪ অক্টোবর ২০২৬ (63-এর মাধ্যমে): "পরিমাণ লিখুন"। ⓘ Enter আর বোতাম দুই পথই এখানে আসে। */
                this.lotWarning = String(texts.qtyFirst ?? '');
                this.beep();
                this.$refs?.qty?.focus?.();

                return false;
            }

            /* ⛔ খোলা খসড়া থাকলে নতুন বিলের সারিই ওঠে না — মালিকের নির্দেশ,
                 ২৬ সেপ্টেম্বর ২০২৬। ⓘ বার্তাটা লটের ঘরেই, যেখানে চোখ থাকে। */
            if (this.customerHasOpenDraft) {
                this.lotWarning = this.openDraftText;

                return false;
            }

            if (! this.lotIsChosenAndFree()) return false;

            if (! this.creditFitsTheLimit()) return false;

            if (! await this.freeFitsTheRatio()) return false;

            /* ⭐ সম্পাদনা — সারিটা জায়গাতেই বদলায়, চাবি একই, ক্রম একই (মালিক, ৩ অক্টোবর ২০২৬) */
            const at = this.editingKey === null ? -1 : this.lines.findIndex(l => l.key === this.editingKey);
            const row = {
                key: at >= 0 ? this.lines[at].key : this.nextKey++,
                id: this.picked.id,
                name: this.picked.name,
                unit: this.picked.unit,
                vatRate: this.picked.vatRate || 0,
                vatInclusive: !! this.picked.vatInclusive,
                qty: this.entry.qty,
                freeQty: this.entry.freeQty || '',
                rate: this.entry.rate || '0',
                discountPercent: this.entryDiscountPercent,
                unitId: this.entry.unitId || '',
                gifts: this.entry.gifts,

                /*
                 * ⓘ লট ধরা পণ্যে আইডি, বাকিতে খালি। ⚠️ লটের নম্বরটাও
                 * সাথে রাখা হয় — ⛔ কার্টে কেবল আইডি থাকলে সারিটা পড়ে
                 * বোঝা যেত না কোন লট গেল, আর বিক্রেতাকে আইডি মেলাতে হত।
                 */
                batchId: this.entry.batchId || '',
                batchNo: this.entryLots.find(l => String(l.id) === String(this.entry.batchId))?.no || '',
            };

            if (at >= 0) {
                this.lines.splice(at, 1, row);
            } else {
                this.lines.push(row);
            }

            this.clearEntry();
            this.readyForNext();

            return true;
        },

        /**
         * ⭐ পরের পণ্যের জন্য তৈরি — কার্সর পণ্যের ঘরে, তালিকা বন্ধ (মালিক, ৩ অক্টোবর ২০২৬)।
         * ⓘ ঘরটা খোলা থাকে যাতে সরাসরি লেখা যায়; তালিকা আসে লিখলে, ক্লিকে বা নিচের তীরে।
         */
        readyForNext() {
            this.pickerOpen = true;
            this.listShown = false;
            this.$nextTick(() => this.$refs.search?.focus());
        },

        /**
         * ⭐ এই সারিটা তুললে বাকির সীমা ছাড়ায় কি না — মালিকের নির্দেশ,
         * ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ কেন এখানে, সংরক্ষণে নয় ──────────────────────────────
         * ⓘ সেবা ঠিকই আটকায়, কিন্তু সে কথা বলে **সব শেষে**। ⚠️ তখন
         * ত্রিশটা সারি তোলা হয়ে গেছে, আর বার্তাটা বলে না কোনটা বাদ
         * দিলে চলবে। ⭐ এখানে সংখ্যাটা বলা হয়: *"আর এতটুকু বাকি
         * দেওয়া যাবে"* — তাই মানুষটা তখনই ঠিক করতে পারেন।
         *
         * ── ⚠️ এটা দেয়াল নয়, দেয়ালটা কোথায় তা আগে বলা ─────────────
         * ⛔ অন্য পথে আসা বিল — অর্ডার, পোর্টাল, API — এখান দিয়ে যায়
         * না। ⓘ আসল দেয়াল সেবায়, আর সে-ই শেষ কথা বলে।
         *
         * @return {boolean} সারিটা তোলা যাবে কি না
         */
        /**
         * ⭐ লট বাছা হয়েছে, আর ঐ লট কার্টে আগে থেকে নেই।
         *
         * ⚠️ দুইটা আলাদা কারণে সারিটা থামে, আর বার্তা দুইটাই আলাদা —
         * ⛔ একটাই বার্তা দিলে বিক্রেতা বুঝতেন না লট **বাছতে** হবে না
         * **বদলাতে** হবে।
         *
         * ⓘ পণ্য লট ধরা না হলে প্রশ্নটাই ওঠে না, আর `batchId` খালিই
         * যায় — ডিপোর চাল-ডাল-সাবানের আচরণ এক চুলও বদলায় না।
         *
         * @return {boolean} সারিটা তোলা যাবে কি না
         */
        lotIsChosenAndFree() {
            this.lotWarning = '';

            /*
             * ⛔ একই পণ্য দুই সারিতে নয় — মালিকের নির্দেশ, ২৬ সেপ্টেম্বর ২০২৬:
             * *"ekoi products ekbareer odik entry nibe na"*। ⓘ লট ধরা পণ্যে
             * নিয়মটা "প্রতি লটে এক সারি" — এক লটে যথেষ্ট না থাকলে আলাদা লট
             * বেছে আলাদা সারি ঠিকই চলে (নিচের পরীক্ষা)।
             *
             * ⚠️ সারি বদলানোর সময় ([[editLine()]]) সারিটা কার্টেই থাকে, তাই খোলা সারিটা
             * (`editingKey`) গোনায় নেই — নাহলে নিজের সঙ্গে নিজের ধাক্কা লাগত।
             */
            if (! this.needsLot) {
                if (this.lines.some(l => l.key !== this.editingKey && String(l.id) === String(this.picked?.id))) {
                    this.lotWarning = texts.itemAlreadyInCart;

                    return false;
                }

                return true;
            }

            if (this.entry.batchId === '') {
                this.lotWarning = texts.lotIsRequired;

                return false;
            }

            if (this.lotAlreadyInCart(this.entry.batchId)) {
                this.lotWarning = texts.lotAlreadyInCart;

                return false;
            }

            /*
             * ⛔ এক সারিতে লটের মালের বেশি নয় — মালিক, ৪ অক্টোবর ২০২৬ (বিকল্প "ক"): পর্দা নিজে লট ভাগ করে না;
             * বাকিটার জন্য মানুষ আরেকটা লট বেছে নতুন সারি দেন। ⓘ কার্টনে লিখলে পিসে গুনে মেলানো (`factor`),
             * কারণ লটের মাল মূল এককে। ⚠️ দেয়াল নয় — সেবা নিজেও থামায় ([[StockService::issue()]])।
             */
            const lot = this.entryLots.find(l => String(l.id) === String(this.entry.batchId));

            if (lot) {
                const unit = this.entryUnits.find(u => String(u.id) === String(this.entry.unitId));
                const factor = unit ? (this.$num(unit.factor ?? '1') || 1) : 1;
                const want = Math.round(this.$num(this.entry.qty || '0') * factor * 10000) / 10000;
                const have = Math.round(this.$num(lot.qty) * 10000) / 10000;

                if (want > have) {
                    /* ⭐ শব্দও বাজে — মালিক, ৪ অক্টোবর ২০২৬: লটের বেশি দিলে চোখের সাথে কানেও ধরা পড়ে */
                    this.beep();
                    this.lotWarning = String(texts.lotHoldsLess ?? '')
                        .replace(':lot', lot.no)
                        .replace(':have', this.qty(String(have)))
                        .replace(':rest', this.qty(String(Math.round((want - have) * 10000) / 10000)));

                    return false;
                }
            }

            return true;
        },

        /*
         * ⚠️ এখন কেবল **জানায়**, আটকায় না — মালিকের নির্দেশ, ২৬ সেপ্টেম্বর
         * ২০২৬: *"jast warning but atkabena"*। ⓘ তাই সবসময় `true` ফেরে;
         * দেয়াল "নিশ্চিত করুন"-এ ([[guardSubmit()]]) আর সেবায়।
         */
        creditFitsTheLimit() {
            this.creditWarning = '';

            if (! this.creditIsWatched) return true;

            if (this.creditLeftAfterEntry >= 0) return true;

            /*
             * ⓘ বার্তাটা **যতটুকু খোলা আছে** বলে, "সীমা পেরিয়ে গেছে" নয়।
             *
             * ⛔ কেবল "পেরিয়ে গেছে" বললে মানুষ কমাতে কমাতে চেষ্টা করতেন,
             * আর প্রতিবার আবার বাধা পেতেন। ⚠️ ঋণাত্মক হলে শূন্য দেখানো
             * হয় — "-৫০০ টাকা বাকি দেওয়া যাবে" একটা অর্থহীন বাক্য।
             */
            const left = this.creditLeft > 0 ? this.creditLeft : 0;

            this.creditWarning = texts.creditBeyondLimit.replace(':left', this.money(left));

            /* ⭐ পপ-আপ আর ধ্বনি — কিন্তু সারি আটকায় না (`true`)। মালিক: সারিটা
                 কার্টে যাবে, খসড়া রাখা যাবে; দেয়াল কেবল "নিশ্চিত করুন"-এ। */
            this.creditWarningOpen = true;
            this.soundTheAlarm();

            return true;
        },

        /**
         * এই সারির ফ্রি-টা অনুপাতে ধরে কি না।
         *
         * ⓘ ফ্রি না দিলে প্রশ্নটাই ওঠে না — তখন সার্ভারকে ডাকা হয় না,
         * আর রোজকার বিক্রিতে একটাও বাড়তি অনুরোধ যায় না।
         *
         * ⚠️ উত্তর না পেলে সারিটা **আটকানো হয় না**। ⓘ নেটওয়ার্ক পড়ে
         * গেলে কাউন্টার বন্ধ হয়ে যাওয়ার চেয়ে সারিটা যাওয়া ভালো —
         * ⛔ আসল দেয়াল সেবায়, আর সে ঠিকই ধরবে।
         */
        /**
         * ⭐ ফ্রি-র ঘরটা অনুপাত ধরে আপনা থেকে ভরে — মালিকের নির্দেশ,
         * ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ── ⓘ তাঁর কথা ─────────────────────────────────────────────
         * *"free ze ponnote ache ta auto retio onuzayi bosbe — ২৪ ctn e
         * ১ ctn hole kew zodi ২০ purches kore take warning masses dibe
         * but atkabe na, kintu ২৪ ctn e free hole ২০ free zabe na"*।
         *
         * ── ⚠️ তিনটা সিদ্ধান্ত, তিনটাই মালিকের সম্মতিতে ──────────────
         * ⓘ ১ · বসানোর পর বিক্রেতা **কমাতে পারেন, বাড়াতে পারেন না** —
         *        বাড়ানো আগের মতোই আটকায়।
         * ⓘ ২ · অনুপাত না থাকা লটে ঘরটা ০, আর **কোনো বার্তা নয়** —
         *        ⛔ নাহলে ডিপোর প্রতিটা সারিতে একটা অর্থহীন বার্তা বসত।
         * ⓘ ৩ · বার্তাটা সবসময় বলে **আর কত নিলে পরের ফ্রি** — ⭐ ঐ
         *        সংখ্যাটা দিয়েই বিক্রেতা গ্রাহককে রাজি করাতে পারেন।
         *
         * ── ⛔ কেন হাতে লেখা মান মুছে দেওয়া হয় না ───────────────────
         * ⚠️ বিক্রেতা ইচ্ছে করে কমালে পরের কি-স্ট্রোকেই সেটা আবার বেড়ে
         * যেত, আর তিনি বুঝতেন না কে বদলাচ্ছে। ⓘ তাই কেবল **পরিমাণ বা
         * লট বদলালে** ভরা হয়, ফ্রি-র ঘর ছোঁয়ার পর নয়।
         */
        /** ⭐ লট বাছা হলো — অনুপাত ধরে ফ্রি, আর কার্সর পরিমাণের ঘরে (মালিক, ৪ অক্টোবর ২০২৬: "lot bachlei qty bosbe")। */
        lotChosen() {
            this.fillFreeFromTheRatio();
            this.$nextTick(() => this.$refs.qty?.focus?.());
        },

        /** ⭐ কোম্পানির স্কিম — "20 + 1"; শেষবার ফ্রি না এলে খালি। ⓘ কেবল দেখানো, কিছু বসায় না; নেটওয়ার্ক পড়লে চুপ। */
        /** "কত কিনলে ১ ফ্রি" — পুরো বিলের যোগফল নয়, নিয়মটা: ১২০০ + ১০০ → "12 + 1", ১৪৪ + ৬ → "24 + 1" (দুই ঘর পর্যন্ত) */
        schemeText(paid, free) {
            return String(Math.round((paid / free) * 100) / 100) + ' + 1';
        },

        async fetchScheme() {
            this.scheme = '';
            if (! this.picked || ! this.schemeUrl) return;
            const id = this.picked.id;
            try {
                const url = new URL(this.schemeUrl, window.location.origin);
                url.searchParams.set('product_id', id);
                const answer = await fetch(url, { headers: { Accept: 'application/json' } });
                if (! answer.ok) return;
                const { data } = await answer.json();
                const paid = this.$num((data && data.paid) || '0');
                const free = this.$num((data && data.free) || '0');
                if (this.picked && this.picked.id === id && paid > 0 && free > 0) this.scheme = this.schemeText(paid, free);
            } catch {
                /* ⓘ না পেলে বাক্সে স্কিমের লাইন থাকে না */
            }
        },

        async fillFreeFromTheRatio() {
            this.freeHint = '';
            this.freeRatio = '';

            if (! this.picked || ! this.needsLot || this.entry.batchId === '') {
                return;
            }

            const qty = this.$num(this.entry.qty || '0');

            if (! (qty > 0)) return;

            try {
                const url = new URL(this.freeAllowedUrl, window.location.origin);
                url.searchParams.set('product_id', this.picked.id);
                url.searchParams.set('qty', qty);
                url.searchParams.set('batch_id', this.entry.batchId);

                if (this.warehouseId) url.searchParams.set('warehouse_id', this.warehouseId);

                const answer = await fetch(url, { headers: { Accept: 'application/json' } });

                if (! answer.ok) return;

                const { data } = await answer.json();

                if (! data || ! data.known) return;

                this.entry.freeQty = this.$num(data.allowed) > 0 ? String(data.allowed) : '';
                this.freeRatio = this.freeRatioText(data.paid, data.free);

                /*
                 * ⓘ বার্তাটা কেবল তখন, যখন **আর কিছু নিলে সত্যিই কিছু
                 * পাওয়া যায়**। ⚠️ অনুপাতহীন লটে `short` শূন্য আসে, আর
                 * তখন চুপ থাকাই ঠিক।
                 */
                const short = this.$num(data.short);

                /* ⭐ কেবল অনুপাত না মিললে — মালিক, ৪ অক্টোবর ২০২৬: ২৪:১ লটে ২০ বা ৩০ নিলে বার্তা, ঠিক ২৪/৪৮/৭২-এ নয়।
                     ⓘ ঠিক গুণিতকে পরের ফ্রি পুরো এক ধাপ দূরে (short = ২৪), তাই শর্তটা short < ধাপ। */
                const step = this.$num(data.free ?? '0') > 0 ? this.$num(data.paid ?? '0') / this.$num(data.free) : 0;

                if (short > 0 && short < step - 0.0001) {
                    this.freeHint = texts.freeNextAt.replace(':more', this.qty(data.short));
                }
            } catch {
                /* ⓘ নেটওয়ার্ক পড়ে গেলে ঘরটা যেমন ছিল তেমনই — ⛔ শূন্য
                     বসিয়ে দিলে প্রাপ্য ফ্রি নীরবে হারাত। */
            }
        },

        /*
         * লটের অনুপাত — "প্রতি ৬-এ ১ ফ্রি (এসেছিল ১৪৪ + ২৪ ফ্রি)"।
         * ⓘ লটে ফ্রি না এলে খালি — তখন বাক্সই নেই, ⛔ "০ ফ্রি" দেখালে মনে হত ভুল।
         * ⓘ ভাগফল দুই ঘর পর্যন্ত, শেষের শূন্য ছাড়া (২৪, ৬.৫)।
         */
        freeRatioText(paid, free) {
            const p = this.$num(paid ?? '0');
            const f = this.$num(free ?? '0');

            if (! (p > 0) || ! (f > 0)) return '';

            const per = String(Math.round((p / f) * 100) / 100);

            return String(texts.freeRatio ?? '')
                .replace(':per', per)
                .replace(':paid', this.qty(String(p)))
                .replace(':free', this.qty(String(f)));
        },

        async freeFitsTheRatio() {
            this.freeWarning = '';
            this.freeBeyondNote = '';

            const free = this.$num(this.entry.freeQty);
            const qty = this.$num(this.entry.qty || '1');

            if (! (free > 0) || ! (qty > 0)) return true;

            try {
                const url = new URL(this.freeAllowedUrl, window.location.origin);
                url.searchParams.set('product_id', this.picked.id);
                url.searchParams.set('qty', qty);

                if (this.warehouseId) url.searchParams.set('warehouse_id', this.warehouseId);

                /* ⓘ লট বাছা থাকলে **তারই** অনুপাত — মাল ঐ লট থেকেই বেরোয়। */
                if (this.entry.batchId) url.searchParams.set('batch_id', this.entry.batchId);

                const answer = await fetch(url, { headers: { Accept: 'application/json' } });

                if (! answer.ok) return true;

                const { data } = await answer.json();

                if (! data || ! data.known) return true;

                /*
                 * ⭐ ফ্রি-ভাণ্ডারের বাইরে যেতে দেওয়া — কোম্পানি সুইচ `sales.free_beyond_pool` (মালিক, ৪ অক্টোবর ২০২৬; সার্ভার af)।
                 * ⓘ সার্ভার তখন `beyond_pool` আর এই লটের ভাণ্ডার `pool` পাঠায়; থামানো নয়, হলুদ সতর্কতা — ভাণ্ডারে N, বাকি M
                 * নিজের মাল থেকে, প্রচারের খরচে। সুইচ বন্ধে ঘর দুইটা আসে না, তাই নিচের দেয়াল আগের মতোই।
                 */
                if (data.beyond_pool) {
                    const pool = this.$num(data.pool ?? '0');
                    const rest = Math.max(0, Math.round((free - pool) * 10000) / 10000);

                    if (rest > 0) {
                        this.freeBeyondNote = String(texts.freeBeyondPool ?? '')
                            .replace(':pool', this.qty(String(pool)))
                            .replace(':rest', this.qty(String(rest)));
                    }

                    return true;
                }

                const allowed = this.$num(data.allowed);

                if (free <= allowed) return true;

                /*
                 * ⓘ বার্তাটা সংখ্যাটাই বলে — "বেশি হয়ে গেছে" নয়।
                 *
                 * ⛔ সীমাটা না বললে মানুষ কমাতে কমাতে চেষ্টা করতেন, আর
                 * প্রতিবার একটা করে অনুরোধ যেত।
                 */
                this.freeWarning = texts.freeBeyondRatio.replace(':allowed', this.qty(allowed));

                return false;
            } catch {
                return true;
            }
        },

        /**
         * ⭐ কার্টের একটা সারি এন্ট্রির বাক্সে ফিরিয়ে আনা — মালিকের নির্দেশ,
         * ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ কেন এটা লাগল ─────────────────────────────────────────────
         * কার্টের ঘরগুলো লেখার ছিল, তাই সারিটা কার্টে ওঠার **পরে** দর বা
         * পরিমাণ বদলানো যেত — আর তখন এন্ট্রির **একটা নিয়মও চলত না**:
         * নির্ধারিত দামের নিচে বিক্রি, ফ্রি-র অনুপাত, মজুদ — কিছুই না।
         *
         * ⓘ মালিকের কথা: *"upore za atkay ta niche edite atkay na"*।
         * ⚠️ একই তথ্যের দুইটা দরজা, একটায় পাহারা — আর ঢিলা দরজাটাই
         * ব্যবহার হয়।
         *
         * ── ⭐ কেন তুলে আনা, জায়গায় বদলানো নয় ──────────────────────────
         * এন্ট্রির বাক্সে নিয়মগুলো **আগে থেকেই** বসানো, আর সেগুলো
         * `picked` ও `entry` ধরে কাজ করে। ⓘ সারিটা ওখানে ফিরিয়ে আনলে
         * নতুন কোনো পাহারা লিখতে হয় না — পুরনোগুলোই আবার খাটে।
         *
         * ⚠️ সারিটা কার্ট থেকে **সরিয়ে** আনা হয়, কপি করা হয় না: ⛔ কপি
         * করলে "কার্টে যোগ করুন" চাপার পর একই পণ্য দুইবার বসত, আর
         * ব্যবহারকারী ভাবতেন তিনি কেবল বদলেছেন।
         *
         * ⓘ হাতে কিছু লেখা থাকলে সেটা আগে কার্টে তোলা হয়, নাহলে ওটা
         * নীরবে হারাত — আর হারানো এন্ট্রি সবচেয়ে বিরক্তিকর ভুল।
         */
        async editLine(index) {
            const line = this.lines[index];

            if (! line) return;

            if (this.picked && this.editingKey !== line.key && ! await this.addToCart()) return;

            /*
             * ⭐ সারিটা কার্টেই থাকে, উপরে কেবল তার কপি — মালিক, ৩ অক্টোবর ২০২৬: বোতাম হয় "হালনাগাদ
             * করুন", আর চাপলে সারিটা জায়গাতেই বদলায় ([[addToCart()]])। ⓘ আগে সারিটা কার্ট থেকে উঠে আসত,
             * আর মাঝপথে ছেড়ে দিলে সারিটাই হারাত।
             */
            this.editingKey = line.key;

            this.picked = this.catalogue.find(p => p.id === line.id) || null;

            this.entry = {
                qty: line.qty || '',
                freeQty: line.freeQty || '',
                rate: line.rate || '',

                /* ⓘ ছাড় শতাংশেই ফেরে — কার্টে ওটাই রাখা হয়। */
                discountInput: line.discountPercent ? String(line.discountPercent) + '%' : '',
                unitId: line.unitId || '',
                gifts: line.gifts || [],

                /* ⓘ লটটাও ফেরে — ⚠️ নাহলে সারিটা উপরে এনে আবার নামানোর
                     সময় বিক্রেতাকে লট **আবার** বাছতে হত, আর তাড়াহুড়োয়
                     অন্য লট বসে যেত। */
                batchId: line.batchId || '',
            };

            this.freeWarning = '';
            this.lotWarning = '';
            this.pickerOpen = false;
            this.listShown = false;
            this.$nextTick(() => this.$refs.qty?.focus());
        },

        clearEntry() {
            this.scheme = '';
            this.editingKey = null;
            this.deleteArmed = false;
            this.picked = null;
            this.entry = { qty: '', freeQty: '', rate: '', discountInput: '', unitId: '', gifts: [], batchId: '' };
            this.giftDraft = null;
            this.term = '';
            this.showCosting = false;
        },

        // ⭐ ছাড়ের কারণের ঘর খোলা/বন্ধ (📝) — CSP Alpine-এ এক কাজ এক পদ্ধতিতে
        toggleReason() {
            this.reasonOpen = ! this.reasonOpen;
        },

        clearAll() {
            this.lines = [];
            this.discountInput = '';
            this.discountReason = '';
            this.reasonOpen = false;
            this.expenseInput = '';
            this.roundingInput = '';
            this.deposits = [];
            this.depositDraft = blankDeposit();
            this.clearEntry();

            /*
             * ⚠️ সংরক্ষিত খসড়াও যায় — মালিকের নির্দেশ:
             * *"এরপর না লাগলে ক্লিয়ার ডাটা দিলে যেন মুছে যায়"*।
             *
             * না মুছলে "সব মুছুন" একটা মিথ্যা হয়ে যেত: পর্দা
             * খালি দেখাত, অথচ পরের বার পাতা খুললেই **মুছে ফেলা
             * চালানটা ফিরে আসার প্রস্তাব** আসত।
             */
            this.dropDraft();

            /*
             * ── ⛔ ক্রেতা আর কাগজের ঘরগুলোও যায় ─────────────────
             *
             * মালিক, ৬ সেপ্টেম্বর ২০২৬: *"ei buton gulo duti ache,
             * ekto kaj kore na"*।
             *
             * ⚠️ চালিয়ে দেখা গেল দুইটাই চলে — কিন্তু "সব মুছুন"
             * চাপার পর **ক্রেতা রয়ে যেত**, আর সাথে শর্ত ও DO।
             * ⓘ পর্দাটা তখনো ভরা দেখাত, তাই বোতামটা "কাজ করেনি"
             * মনে হত — আর মালিকের পাঠটাই সঠিক পাঠ: বোতামের নাম
             * "সব মুছুন", তাই সব মুছতে হবে।
             *
             * ⛔ আর ক্ষতিটা কেবল চোখের নয়: পরের ক্রেতার মাল
             * আগের ক্রেতার নামে বসে যেত, কারণ কেউ খেয়াল করতেন
             * না যে নামটা বদলায়নি।
             *
             * ⓘ তারিখ আর বিল নম্বর **থাকে** — ওদুটো কাগজের
             * পরিচয়, চালানের বিষয়বস্তু নয়। ⚠️ নম্বরটা মুছলে
             * সিরিজ থেকে আরেকটা তুলতে হত, আর সেটা ফাঁক তৈরি করত।
             */
            this.customerId = '';
            this.customerTerm = '';
            this.customerPickerOpen = false;
            this.creditTerm = paymentTermDefault;
            this.dueOn = '';
            this.termChanged();

            const doNo = this.$root.querySelector('[name=do_no]');
            if (doNo) doNo.value = '';

            /*
             * ⚠️ খোলা খসড়াও ছাড়া হয় — "সব মুছুন" মানে নতুন বিল। ⛔ তখন
             * খসড়ার নম্বর দুইটা ঘরে রয়ে গেলে নতুন বিলটা খসড়ার নম্বর নিয়েই
             * যেত, আর সার্ভার "নম্বর আগেই আছে" বলে ফেরাত। ⓘ খালি ঘরে
             * সংরক্ষণের সময় সিরিজের পরের নম্বর বসে।
             */
            if (this.resumeId !== '') {
                ['invoice_no', 'challan_no'].forEach((name) => {
                    const el = this.$root.querySelector(`[name=${name}]`);
                    if (el) el.value = '';
                });
            }

            this.resumeId = '';
        },

        /*
         * ── উপহার — যে পণ্যটা এখন হাতে, তার সাথেই ─────────────
         *
         * বোতামটা পণ্য না বাছা পর্যন্ত নিষ্ক্রিয়। কারণ উপহার
         * সবসময় **কোনো একটা পণ্যের সাথে** যায়, আর কোনটার সাথে
         * সেটা এখানে জিজ্ঞেস করা হয় না — যেটা হাতে আছে, সেটাই।
         */
        openGift() {
            if (! this.picked) return;

            this.giftDraft = this.giftDraft
                ? null
                : { productId: '', qty: '1', remarks: texts.notForSales };
        },

        commitGift() {
            const g = this.giftDraft;

            if (! g || ! g.productId || ! (Number(g.qty) > 0)) return;

            this.entry.gifts.push({ key: this.nextKey++, ...g });
            this.giftDraft = null;
        },

        /** সারি মোছা — উপরে খোলা সারিটাই মুছলে বাক্সও খালি, নাহলে "হালনাগাদ" এমন সারি খুঁজত যা আর নেই */
        dropLine(index) {
            if (this.lines[index]?.key === this.editingKey) this.clearEntry();

            this.lines.splice(index, 1);
        },

        removeGift(lineIndex, giftIndex) {
            this.lines[lineIndex].gifts.splice(giftIndex, 1);
        },

        /*
         * সব লাইনের উপহার একসাথে — গোনার জন্য।
         *
         * ⚠️ এন্ট্রির উপহারগুলো এখানে নেই, ইচ্ছে করে: ওগুলো
         * এখনো কার্টে যায়নি, তাই যোগফলেও যাওয়ার কথা নয়।
         */
        get allGifts() {
            return this.lines.flatMap((line) => line.gifts || []);
        },

        /*
         * সার্ভারে যা যায়।
         *
         * ⭐ `against_product_id` কোনো ড্রপডাউন থেকে আসে না —
         * **উপহারটা যে লাইনের ভেতরে বসে আছে, সেই লাইনের পণ্য**।
         * তাই ওটা খালি থাকতে পারে না, আর ভুলও হতে পারে না।
         */
        get payloadGifts() {
            return this.lines.flatMap((line) =>
                (line.gifts || [])
                    .filter((g) => g.productId && Number(g.qty) > 0)
                    .map((g) => ({
                        productId: g.productId,
                        againstProductId: line.id,
                        qty: g.qty,
                        remarks: g.remarks,
                    })),
            );
        },

        // ── কার্টের অঙ্ক ────────────────────────────────────
        lineBase(line) {
            return (Number(line.qty) || 0) * (Number(line.rate) || 0);
        },

        lineAfterDiscount(line) {
            return this.lineBase(line)
                - this.lineBase(line) * (Number(line.discountPercent) || 0) / 100;
        },

        /*
         * ভ্যাট — সার্ভারের নিয়মেই, দুই রকম।
         *
         * বাইরের ভ্যাট দরের উপরে বসে; ভেতরের ভ্যাট দরের ভেতরেই
         * আছে, তাই ওটা মোট বাড়ায় না — কেবল কতটুকু কর তা আলাদা
         * করে দেখায়। আগে দুইটাই যোগ করা হত, আর ভেতরের বেলায়
         * পর্দার সংখ্যা বিলের চেয়ে বেশি দেখাত।
         *
         * অঙ্কটা এখানে কেবল **দেখানোর** জন্য; খাতায় যেটা বসে
         * সেটা সার্ভার নিজে গোনে (CalculatesSalesLines)।
         */
        vatOn(net, item) {
            if (! this.vatEnabled || ! item) return 0;

            /*
             * পুরো কাগজের জন্য বদল — থাকলে পণ্যের নিজের হার ও
             * ধরন দুইটাই এটাই ঢেকে দেয় (৩ সেপ্টেম্বর ২০২৬)।
             *
             * ⚠️ **ধরনটাও বদলায়, শুধু হার নয়।** কেউ "ভ্যাট সহ"
             * বাছলে দরটা এখন ভ্যাট-সহ ধরা হবে — পণ্যটা নিজে
             * "ভ্যাট বাদে" বলা থাকলেও। ওটাই তো বদলের মানে।
             */
            if (this.vatMode === 'exempt') return 0;

            const override = this.vatMode === 'exclusive' || this.vatMode === 'inclusive';
            const rate = (override ? Number(this.vatRate || 0) : Number(item.vatRate || 0)) / 100;

            if (! rate) return 0;

            const inclusive = override ? this.vatMode === 'inclusive' : !! item.vatInclusive;

            return inclusive
                ? net - (net / (1 + rate))
                : net * rate;
        },

        /*
         * দরটা ভ্যাট-সহ কিনা — লাইনের মোট গুনতে লাগে।
         *
         * ⚠️ আগে সরাসরি `line.vatInclusive` পড়া হত। পুরো কাগজের
         * বদল এলে সেটা মিথ্যা বলত: ভ্যাট গোনা হত নতুন নিয়মে,
         * আর মোট গোনা হত পুরনো নিয়মে — **দুইটা সংখ্যা মিলত না**।
         */
        isInclusive(item) {
            if (this.vatMode === 'exempt') return false;

            if (this.vatMode === 'exclusive') return false;
            if (this.vatMode === 'inclusive') return true;

            return !! (item && item.vatInclusive);
        },

        lineVat(line) {
            return this.vatOn(this.lineAfterDiscount(line), line);
        },

        lineNet(line) {
            return this.isInclusive(line)
                ? this.lineAfterDiscount(line)
                : this.lineAfterDiscount(line) + this.lineVat(line);
        },

        /* ⭐ সারির মার্জিন — NEXUS §৩২, আনুমানিক ([[margin.js]]); আসল দেয়াল সার্ভারে।
           ⓘ নিট = ছাড়ের পরে, দামের ভিতরের ভ্যাট বাদে — [[MarginGuard]] ঠিক এটাই মাপে।
           ⛔ খরচের চাবি না থাকলে `margin.costs` খালি — কিছুই দেখানো হয় না। */
        marginOf(line) {
            const net = this.lineAfterDiscount(line) - (this.isInclusive(line) ? this.lineVat(line) : 0);

            const extra = freeFromStock(line.freeQty, line.batchId, (margin.pools || {})[line.id], !! margin.beyond);

            return lineMargin({ qty: line.qty, unitId: line.unitId, batchId: line.batchId, freeFromStock: extra, net }, (margin.costs || {})[line.id], margin.floor);
        },

        marginShown(line) {
            return this.marginOf(line) !== null;
        },

        marginBelow(line) {
            const m = this.marginOf(line);

            return !! (m && ! m.unknown && m.below);
        },

        marginText(line) {
            return marginLabel(this.marginOf(line), margin.words || {});
        },

        get subTotal() {
            return this.lines.reduce((s, l) => s + this.lineAfterDiscount(l), 0);
        },

        get vatTotal() {
            return this.lines.reduce((s, l) => s + this.lineVat(l), 0);
        },

        /*
         * সারির নিট যোগ করা, subTotal + vatTotal নয়।
         *
         * ভেতরের ভ্যাটে দ্বিতীয় হিসাবটা দুইবার কর যোগ করত।
         * সারি ধরে গুনলে দুই ধরনের ভ্যাট একসাথে থাকা বিলেও
         * সংখ্যাটা ঠিক থাকে।
         */
        get grossTotal() {
            return this.lines.reduce((s, l) => s + this.lineNet(l), 0);
        },

        /*
         * ছাড় — টাকা, নাকি শতাংশ?
         *
         * ── নিয়ম ────────────────────────────────────────────
         * শেষে `%` থাকলে শতাংশ, নাহলে সোজা টাকা। **এই একটাই
         * getter সবখানে** — পর্দার সংখ্যা, দিতে হবে, আর
         * সার্ভারে যাওয়া লুকানো ঘর, তিনটাই এখান থেকে।
         *
         * ⚠️ শতাংশটা **মোট বিলের উপরে** বসে, কোনো একটা লাইনের
         * উপরে নয় — লাইনের নিজের ছাড় আলাদা ঘরে, কার্টে।
         *
         * ⚠️ ছাড় বিলের চেয়ে বড় হতে দেওয়া হয় না। দিলে "দিতে
         * হবে" ঋণাত্মক হত, আর তখন চালানটা **গ্রাহককে টাকা
         * ফেরত দেওয়ার কাগজ** হয়ে যেত — যেটা সম্পূর্ণ আলাদা
         * জিনিস (বিক্রয় ফেরত), আর তার নিজের পর্দা আছে।
         */
        get discountValue() {
            const raw = String(this.discountInput || '').trim();

            if (raw === '') return 0;

            const isPercent = raw.endsWith('%');
            const n = Number(raw.replace('%', '').trim());

            if (! isFinite(n) || n <= 0) return 0;

            // ⭐ ছাড় দামে খাটে, ভ্যাটে নয় — শতাংশ আর সীমা দুটোই ভ্যাটের আগের দামে (মালিক, ১০ অক্টোবর ২০২৬)
            const value = isPercent ? this.subTotal * n / 100 : n;

            return Math.min(value, this.subTotal);
        },

        /*
         * ⭐ ভ্যাট বিলের ছাড়ের পরে — ছাড় বাদ দিয়ে যে দাম, তার উপর ভ্যাট (মালিক, ১০ অক্টোবর ২০২৬)।
         * ⓘ সার্ভারের নিয়মেই ([[SalesInvoiceService::vatAfterBillDiscount()]]): ভ্যাট ছাড়ের অনুপাতে কমে;
         * দামের বাইরের অংশ কমলে দিতে-হবেও কমে, ভেতরের অংশ দামেই ছিল।
         */
        vatShareOff(vat) {
            return this.subTotal > 0 ? vat * this.discountValue / this.subTotal : 0;
        },

        get vatAfterDiscount() {
            return this.vatTotal - this.vatShareOff(this.vatTotal);
        },

        /*
         * খরচ — টাকা, নাকি চালানের শতাংশ।
         *
         * ছাড়ের সাথে হুবহু এক নিয়ম, ইচ্ছে করেই: পাশাপাশি বসা
         * দুইটা ঘর আলাদা নিয়মে চললে **সেটাই পরের ভুলের কারণ**।
         *
         * ⚠️ একটা জায়গায় ছাড়ের সাথে মেলে না — খরচে উপরের
         * সীমা নেই। ছাড় বিলের চেয়ে বড় হলে কাগজটা উল্টে যায়
         * (ফেরতের কাগজ), কিন্তু খরচ বড় হওয়া অস্বাভাবিক হলেও
         * **অসম্ভব নয়** — সামান্য মালের দূরের ডেলিভারিতে ভাড়াই
         * বেশি পড়তে পারে, আর ওটা সত্যি ঘটনা, ভুল নয়।
         */
        get expenseValue() {
            const raw = String(this.expenseInput || '').trim();

            if (raw === '') return 0;

            const isPercent = raw.endsWith('%');
            const n = Number(raw.replace('%', '').trim());

            if (! isFinite(n) || n <= 0) return 0;

            return isPercent ? this.grossTotal * n / 100 : n;
        },

        /*
         * রাউন্ডিং — চিহ্নসহ একটাই সংখ্যা।
         *
         * ⚠️ অঙ্কটা সবসময় ধনাত্মক টাইপ হয়, দিকটা আলাদা বাছাই —
         * তাই ভুল করে `-৪৩০০` বসে যাওয়ার পথ নেই।
         *
         * ⓘ সার্ভারে এই সংখ্যাটাই যায়, আর সেখানে রাউন্ডিং
         * ঋণাত্মক হতে দেওয়া হয়েছে (কেবল রাউন্ডিং, ছাড় বা
         * খরচ নয় — ওদের ঋণাত্মক হওয়ার কোনো মানে নেই)।
         */
        get roundingValue() {
            const n = Number(this.roundingInput);

            if (! isFinite(n) || n <= 0) return 0;

            return this.roundingSign === '-' ? -n : n;
        },

        get netPayable() {
            return this.grossTotal
                - this.discountValue
                - this.vatShareOff(this.grossTotal - this.subTotal)
                + this.expenseValue
                + this.freightOnBill
                + this.roundingValue;
        },

        /*
         * সব জমার যোগফল।
         *
         * ⓘ সার্ভারও ঠিক এই যোগটাই আবার করে (`depositTotal()`)
         * — পর্দার সংখ্যা বিশ্বাস করে খাতায় বসানো হয় না।
         */
        get deposit() {
            return this.deposits.reduce(
                (sum, row) => sum + (Number(row.amount) || 0), 0
            );
        },

        /*
         * ── কোন খাতগুলো বাছা যাবে ────────────────────────────
         *
         * মালিকের নির্দেশ (৪ সেপ্টেম্বর ২০২৬): *"Method Cash হলে
         * Received into-তে cash account গুলো, Bank হলে bank
         * account, MFS হলে Mobile bank — আর method না select
         * করলে Received into-তে কিছু দেখাবে না"*।
         *
         * ⚠️ **তিনটা আলাদা অবস্থা, তিনটাই আলাদা উত্তর:**
         *
         *   উপায় বাছা হয়নি      →  একটাও খাত নয়
         *   উপায় বাছা, ধরন জানা  →  কেবল ওই মায়ের সন্তানরা
         *   উপায় বাছা, ধরন নেই   →  সব টাকার খাত
         *
         * ⭐ প্রথমটা কেন খালি: খাত বাছার আগে **টাকাটা কীভাবে
         * এল** সেটা জানা দরকার, নইলে বিকাশের টাকা নগদ ড্রয়ারে
         * বসে যেত — আজ সকালে ঠিক ওই ভুলটাই সারানো হয়েছে।
         *
         * ⓘ তৃতীয়টা নিরাপদ ছাড়: কোনো কোম্পানি যদি নিজের একটা
         * উপায় বানিয়ে ধরন না দেন, তাঁর কাজ আটকে যাবে না।
         */
        /*
         * ⚠️ চেক ব্যাংক নয় — ১১০৪ "হাতে চেক"।
         *
         * ── কেন, আর ভুলটা কত সহজ ─────────────────────────────
         * আমি প্রথমে চেককে ব্যাংকের ঘরে ফেলেছিলাম, কারণ চেকের
         * টাকা তো ব্যাংকেই যায়। ⚠️ **কিন্তু আজ যায় না** — হাতে
         * পাওয়া চেক এখনো টাকা নয়, ওটা পাশ হতে পারে, ফেরতও
         * আসতে পারে।
         *
         * ⭐ রিপোতে এই ভুলটা একবার হয়েছিল আর সারানোও হয়েছে —
         * চেকের মাইগ্রেশনের নামটাই সেটা: *"হাতে চেক ইতিমধ্যেই
         * ব্যাংকের টাকা ছিল"*। `ChequeService` চেক নিলে
         * **Dr ১১০৪** করে, ব্যাংক নয়; পাশ হলে তবে ব্যাংকে যায়।
         *
         * ⓘ তাই কাউন্টারে চেক বাছলে খাতের তালিকায় ব্যাংক হিসাব
         * দেখানো **ভুল হত** — আর ওটা নীরব ভুল, কারণ সংখ্যাটা
         * ঠিকই বসত, কেবল ভুল খাতে, আর ব্যাংকের ব্যালেন্স
         * বাস্তবের চেয়ে বেশি দেখাত।
         */
        depositKindParents: { cash: '1101', bank: '1102', mfs: '1105', cheque: '1104' },

        get depositAccounts() {
            const method = this.depositMethodRow;

            if (! method) return [];

            const parent = this.depositKindParents[method.kind];

            if (! parent) return this.moneyAccounts;

            return this.moneyAccounts.filter(a => a.parent === parent);
        },

        /** বাছা উপায়ের সারিটা — কোড, খাত, নম্বর লাগবে কিনা। */
        get depositMethodRow() {
            return this.depositMethods.find(
                m => String(m.id) === String(this.depositDraft.methodId)
            ) || null;
        },

        /*
         * ⚠️ নম্বরের ঘরটা কেবল যে উপায়ে দরকার।
         *
         * নগদে TrxID নেই, তাই ঘরটা সবসময় দেখালে প্রতিটা নগদ
         * জমায় একটা খালি ঘর পার হতে হত — আর যেদিন সত্যিই
         * দরকার সেদিনও চোখে পড়ত না।
         */
        get depositNeedsReference() {
            return this.depositMethodRow?.needsReference === true;
        },

        /*
         * নোটের ঘরগুলো দেখানো হবে কি — ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ শর্তটা `kind === 'cash'` **নয়**, আর সেটাই আসল কথা: উপায়ের
         * সারি না থাকলেও নগদ জমা নেওয়া যায় (তখন `methodId` খালি, আর
         * সার্ভার প্রধান টিলের নগদ ধরে নেয়)।
         *
         * ⛔ `kind === 'cash'` লিখলে ঠিক ঐ ক্ষেত্রে ঘরগুলো **উধাও** হত —
         * অর্থাৎ যে কোম্পানি উপায়ের সারি বসায়নি, তাদের নগদ গোনার ঘরটাই
         * থাকত না, আর কেউ বলতে পারত না কেন।
         */
        /*
         * ⭐ ২৭ সেপ্টেম্বর ২০২৬ (সন্ধ্যা) — মালিকের প্রশ্ন: *উপায় বাছার আগেই
         * নোটের ঘর কেন?* ⓘ এখন নিয়ম: উপায়ের তালিকা থাকলে **বাছার পরেই** —
         * নগদ বাছলে নোট, MFS-এ MFS-এর ঘর, ব্যাংকে ব্যাংকের; কিছু না বাছলে কিছুই না।
         * ⚠️ তালিকাটাই না থাকলে (নতুন কোম্পানি) উপরের যুক্তি অটুট — তখন জমা
         * নগদই, তাই নোটের ঘর থাকে।
         */
        get depositIsCash() {
            if (this.depositMethods.length === 0) return true;

            if (String(this.depositDraft.methodId ?? '') === '') return false;

            const kind = this.depositMethodRow?.kind;

            return kind === undefined || kind === null || kind === '' || kind === 'cash';
        },

        /*
         * ⭐ ব্যাংক আর মোবাইল ব্যাংকিংয়ের ঘর — মালিকের নির্দেশ, ২৭ সেপ্টেম্বর
         * ২০২৬: *"counter e bank e taka nile ei porda asena tik koro"*।
         *
         * ⓘ আদায় ভাউচারে "ব্যাংক অনলাইন" বাছলে যে ঘরগুলো আসে
         * ([[money-movement]]), কাউন্টারের জমাতেও ঠিক সেগুলো — ট্রান্সফার
         * মোড, প্রেরকের ব্যাংক-শাখা-হিসাব, স্লিপ, চার্জ, কবে পৌঁছাবে।
         * ⛔ না থাকলে কাউন্টারে নেওয়া ব্যাংকের টাকা ব্যাংকের কাগজের সাথে
         * মেলানো যেত না — কে পাঠাল, কোন হিসাব থেকে, চার্জ কে দিল, কিছুই জানা নেই।
         */
        get depositKind() {
            return String(this.depositMethodRow?.kind ?? '');
        },

        get depositIsBank() {
            return this.depositKind === 'bank';
        },

        get depositIsMfs() {
            return this.depositKind === 'mfs';
        },

        /* ⓘ চার্জ আর লেনদেনের আইডি — ব্যাংক ও মোবাইল ব্যাংকিং দুইটাতেই */
        get depositHasCharge() {
            return this.depositIsBank || this.depositIsMfs;
        },

        /*
         * ⭐ একটা জমার ব্যাংক/মোবাইলের তথ্য — সার্ভারের নামে, কেবল ভরা ঘর।
         *
         * ⚠️ ধরনটা **সারির উপায় থেকে** নেওয়া হয়, খসড়া থেকে নয়: ⛔ কেউ ব্যাংক
         * বেছে ঘর ভরে পরে নগদে বদলালে ঘরগুলোর মান রয়ে যায় — ধরন না দেখলে
         * নগদের জমার সাথে একটা ব্যাংকের স্লিপ নম্বর সার্ভারে চলে যেত।
         * ⓘ `x-for`-এ তালিকা, কারণ CSP-Alpine এক্সপ্রেশনে `Object` ডাকা যায় না
         * ([[notesOf()]]-এর একই কারণ)।
         *
         * @return {Array<{key: string, value: string}>}
         */
        depositDetailsOf(row) {
            const kind = this.depositMethods.find(m => String(m.id) === String(row?.methodId))?.kind;
            const map = DEPOSIT_DETAIL_FIELDS[kind] ?? {};

            return Object.entries(map)
                .map(([key, prop]) => ({ key, value: String(row?.[prop] ?? '').trim() }))
                .filter(d => d.value !== '');
        },

        /* ⓘ তালিকার সারিতে — ট্রান্সফার মোড আর লেনদেনের আইডি, সংক্ষেপে */
        depositRefText(row) {
            const modeId = this.depositDetailsOf(row).find(d => d.key === 'transfer_mode_id')?.value;
            const mode = modeId
                ? (this.transferModes.find(m => String(m.id) === modeId)?.label || '')
                : '';
            const parts = [mode, String(row?.reference || '')].filter(p => p !== '');

            return parts.length > 0 ? parts.join(' · ') : '—';
        },

        /**
         * ⭐ নোটের সারিগুলো **তালিকা** হিসেবে — ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ কেন এটা লাগল ─────────────────────────────────────────
         * ব্লেডে লেখা ছিল
         * `x-for="[face, count] in Object.entries(row.noteCounts || {})"`।
         * ⚠️ `@alpinejs/csp`-এ **বাইরের নাম ডাকা যায় না** (`Object` নেই),
         * আর বিন্যাস ভেঙে নেওয়াও (destructuring) সে পড়ে না।
         *
         * ⛔ ফলটা নিখুঁতভাবে নীরব: Alpine বাঁধাইটা চুপচাপ ছেড়ে দিত, তাই
         * লুকানো ঘরগুলো **কখনো আঁকা হত না** — আর সার্ভারে নোটের হিসাব
         * কোনোদিন পৌঁছাত না। কোনো ত্রুটি নয়, কনসোলে একটা লাইনও নয়।
         *
         * ⓘ ধরা পড়েছে [[csp-expressions.test.js]]-এ, বান্ডিল বাঁধার
         * ঠিক আগে। ⭐ `Object.entries` কম্পোনেন্টের ভিতরে দিব্যি চলে —
         * নিষেধটা কেবল পর্দার এক্সপ্রেশনে।
         *
         * @return {Array<{face: string, count: number}>}
         */
        notesOf(row) {
            return Object.entries(row?.noteCounts || {})
                .map(([face, count]) => ({ face, count }));
        },

        /* গোনা টাকা — নোট × সংখ্যা, সবগুলোর যোগ। */
        get depositCounted() {
            return Object.entries(this.depositDraft.noteCounts || {})
                .reduce((sum, [face, count]) => sum + (Number(face) * Number(count || 0)), 0);
        },

        /*
         * গোনা আর লেখা মেলে কি।
         *
         * ⓘ তুলনাটা পয়সার ঘর ধরে: নোট সবসময় পূর্ণ টাকা, কিন্তু লেখা
         * অঙ্কে পয়সা থাকতে পারে (১৫০০.৫০)। ⚠️ `===` দিলে ঐ ক্ষেত্রে
         * কোনোদিন মিলত না, আর সতর্কবার্তাটা চিরকাল লাল থাকত।
         */
        get depositCountMatches() {
            return Math.abs(this.depositCounted - Number(this.depositDraft.amount || 0)) < 0.005;
        },

        /*
         * ⚠️ শর্তটা **খাত**, উপায় নয় — আর কারণটা মাপা।
         *
         * খাতা যেটা সত্যিই দেখে সেটা খাত; উপায় কেবল বলে
         * টাকাটা কীভাবে এসেছিল। তাছাড়া `mdm_payment_methods`
         * একটা **সেটিংসের তালিকা**, আর নতুন কোম্পানিতে ওটা
         * আজ **খালি** (মেপে দেখা, ৩ সেপ্টেম্বর ২০২৬)।
         *
         * উপায় বাধ্যতামূলক করলে যে ব্যবসা তালিকাটা এখনো
         * সাজায়নি, **তাদের কাউন্টারে জমাই নেওয়া যেত না** —
         * একটা সেটআপের ফাঁক দাঁড়িয়ে যেত রোজকার কাজের পথে।
         */
        get depositReady() {
            return Number(this.depositDraft.amount) > 0
                && this.depositDraft.accountId !== ''
                && (! this.depositNeedsReference
                    || String(this.depositDraft.reference || '').trim() !== '');
        },

        /*
         * উপায় বাছলে খাতটা নিজে থেকে বসে — কিন্তু বদলানো যায়।
         *
         * ⚠️ এক উপায়ের একাধিক খাত থাকতে পারে ("ব্যাংক" উপায়ে
         * তিনটা ব্যাংক হিসাব), তাই ঘরটা তালাবদ্ধ নয়।
         */
        /** বাছা বাহকের নম্বর — পক্ষের খাতা থেকে; তালিকার বাইরের বাহকে খালি। */
        get carrierPhone() {
            const c = this.carriers.find(x => String(x.id) === String(this.carrierId));

            return c ? String(c.phone ?? '') : '';
        },

        /*
         * চালকের নাম মিললে নম্বর বসানো।
         *
         * ⚠️ কেবল ঘরটা খালি থাকলে, বা আগের বসানো নম্বরটাই থাকলে — কেউ হাতে
         * নতুন নম্বর লিখে থাকলে সেটা মোছা হয় না।
         */
        /*
         * ⓘ ঘরের `value` (সার্ভারের old() বা খসড়া) `x-model` মুছে দেয় — তাই শুরুতে
         * একবার তুলে রাখা; অবস্থায় আগে থেকে মান থাকলে সেটাই জেতে।
         */
        seedDriver(el, key) {
            if (String(this[key] ?? '') === '') this[key] = el.defaultValue || '';
        },

        /*
         * ⭐ ভাড়ার খাত ব্যাংক বা MFS কি না — তাহলে TrxID আর "কে দিলেন" লাগে ([[FarePayment::moneyFrom()]])।
         *
         * ⛔ আগে এটা প্যানেলের নিজের x-data-তে `get fareByBank() {…}` হয়ে লেখা ছিল (ভাড়া অংশ ২, df714ebc) — আর আমাদের
         * Alpine হলো `@alpinejs/csp`, যার পার্সার বস্তুর ভেতরে getter পড়তে পারে না। ফলে গোটা ভাড়ার অংশটার x-data-ই চলত
         * না: "পরে দেব" বাছা যেত না, ব্যাংকের TrxID-র ঘর দেখাত না (csp-expressions.test.js ধরে ফেলল, ১০ অক্টোবর ২০২৬)।
         * ⓘ এখন অবস্থাটা কাউন্টারের নিজের (`fareWhen`, `fareAccount`), আর হিসাবটা এখানে — যেখানে `moneyAccounts` আছেই।
         */
        get fareByBank() {
            const a = this.moneyAccounts.find(x => String(x.id) === String(this.fareAccount));

            return a !== undefined && a.parent !== '1101';
        },

        pickDriver() {
            const name = String(this.driverName ?? '').trim().toLowerCase();
            const hit = this.drivers.find(d => String(d.name).trim().toLowerCase() === name);

            if (! hit || ! hit.phone) return;

            const known = this.drivers.some(d => d.phone && d.phone === this.driverPhone);

            if (this.driverPhone === '' || known) {
                this.driverPhone = hit.phone;
            }
        },

        pickDepositMethod() {
            this.depositDraft.accountId = this.depositMethodRow?.accountId || '';

            /*
             * ⚠️ উপায় বদলালে আগের খাতটা আর মানানসই না-ও হতে পারে।
             *
             * নগদ বেছে নগদের খাত বসানোর পর কেউ ব্যাংক বাছলে ঘরটা
             * **নগদের খাত ধরে বসে থাকত**, অথচ তালিকায় ওটা আর নেই।
             * পর্দায় দেখাত খালি, কিন্তু সার্ভারে যেত পুরনো মানটাই —
             * নীরবে, আর টাকা ভুল খাতে।
             */
            if (! this.depositAccounts.some(a => a.id === this.depositDraft.accountId)) {
                this.depositDraft.accountId = '';
            }

            if (! this.depositNeedsReference) {
                this.depositDraft.reference = '';
            }

            /*
             * ⛔ অন্য উপায়ের ঘরগুলো মুছে ফেলা — ২৭ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ ব্যাংক বেছে স্লিপ নম্বর বা MFS বেছে TrxID লিখে পরে নগদে বদলালে
             * মানগুলো খসড়ায় রয়ে যেত। ⓘ সার্ভারে পাঠানোর সময় ধরন দেখে ছাঁকা
             * হয় ([[depositDetailsOf()]]), তবু পর্দার খসড়াতেও পুরনো মান রাখা
             * নয় — ফিরে এলে ভুল ঘর ভরা দেখাত, আর নোটের হিসাব ব্যাংকের জমায় যেত।
             */
            const fresh = blankDeposit();
            if (! this.depositIsBank) {
                for (const k of ['transferModeId', 'fromBank', 'fromBranch', 'fromAccountName', 'fromAccountNo', 'depositSlipNo', 'landsOn']) {
                    this.depositDraft[k] = fresh[k];
                }
            }

            if (! this.depositIsMfs) {
                for (const k of ['wallet', 'walletMedium', 'counterpartyPhone']) {
                    this.depositDraft[k] = fresh[k];
                }
            }

            if (! this.depositHasCharge) {
                this.depositDraft.chargeAmount = fresh.chargeAmount;
                this.depositDraft.chargeBorneBy = fresh.chargeBorneBy;

                // ⓘ TrxID-ও — নগদে লেনদেনের আইডি নেই
                if (! this.depositNeedsReference) this.depositDraft.reference = '';
            }

            if (! this.depositIsCash) {
                this.depositDraft.noteCounts = {};
            }
        },

        /*
         * ⚠️ `$refs` এখানে কাজ করে না, আর কারণটা সহজে মিস হয়।
         *
         * `x-ref` যে স্কোপে **থাকে** সেখানেই নিবন্ধিত হয়, আর
         * ঘরটা `x-ui.date` কম্পোনেন্টের নিজের `x-data="abosDate(...)"`
         * এর ভিতরে। তাই ফর্মের স্কোপ থেকে `$refs.depositDate`
         * **সবসময় undefined** — আর নীরবে: তারিখটা খালি যেত,
         * কোনো ত্রুটি ছাড়াই। মালিক তালিকায় ফাঁকা "Ref. Date"
         * দেখে ধরেছেন (৪ সেপ্টেম্বর ২০২৬)।
         *
         * ⓘ লুকানো ঘরটার `name` আছে, তাই ওটাই ধরার হাতল —
         * আর সেটাও কম্পোনেন্টের স্কোপের ভিতরে, তাই
         * `Alpine.$data()` ওই স্কোপটাই ফেরত দেয়।
         */
        dateBox(name) {
            return this.$root.querySelector(`input[name="${name}"]`);
        },

        get depositRefDate() {
            const el = this.dateBox('deposit_ref_date');

            return el && window.Alpine ? (window.Alpine.$data(el).iso || '') : '';
        },

        clearDepositDate() {
            const el = this.dateBox('deposit_ref_date');

            if (! el || ! window.Alpine) return;

            const box = window.Alpine.$data(el);

            box.iso = '';
            box.text = '';
        },

        addDeposit() {
            if (! this.depositReady) return;

            this.deposits.push({
                ...this.depositDraft,
                refDate: this.depositRefDate,
            });

            /*
             * ⚠️ `noteCounts: {}` — প্রতিবার **নতুন** বস্তু।
             *
             * ⛔ পুরনোটা মুছে আবার ব্যবহার করলে (`for (k in) delete`)
             * ঠেলে দেওয়া সারিটা একই বস্তুর দিকে তাকাত, আর পরের জমার
             * গোনাগুলো আগের সারিতেও বদলে যেত — নীরবে।
             */
            this.depositDraft = blankDeposit();

            this.clearDepositDate();
        },

        dropDeposit(index) {
            this.deposits.splice(index, 1);
        },

        /** তালিকায় দেখানোর জন্য নাম — id নয়। */
        depositMethodName(id) {
            return this.depositMethods.find(
                m => String(m.id) === String(id)
            )?.label || '—';
        },

        depositAccountName(id) {
            return this.moneyAccounts.find(
                a => String(a.id) === String(id)
            )?.label || '—';
        },

        get invoiceDue() {
            const due = this.netPayable - (Number(this.deposit) || 0);
            return due > 0 ? due : 0;
        },

        /*
         * বিলের চেয়ে বেশি জমা — যেটুকু বেশি, সেটুকু অগ্রিম।
         *
         * ⚠️ মালিক ধরেছেন (৩ সেপ্টেম্বর ২০২৬): ৬০,৫৬৫ টাকার
         * বিলে ৫৬ লাখ জমা লিখলে পর্দা বলত **"বকেয়া ০"**, আর
         * বাকি টাকাটা নিয়ে **একটা শব্দও বলত না**। ক্যাশিয়ার
         * হাতে টাকা নিয়েছেন, অথচ পর্দা ভুলে গেছে।
         */
        get depositExcess() {
            const extra = this.deposit - this.netPayable;

            return extra > 0 ? extra : 0;
        },

        /*
         * ⭐ বাড়তি টাকা আগে আগের বকেয়া কাটে — মালিকের ছবি, ৩ অক্টোবর ২০২৬ (M/S Sarkar: বকেয়া ৩০,৬৪২.১৫, বাড়তি
         * ৭২২.৩৯ — পর্দা বলত "খাতায় জমা থাকল", অথচ টাকাটা আগের বকেয়ায় গেছে, বকেয়া নেমেছে ২৯,৯১৯.৭৬-এ)।
         * ⓘ যতটা আগের বকেয়ায় যায় সেটা আলাদা সারি; কেবল বকেয়া শোধের পরে যা থাকে, সেটাই "জমা থাকল"।
         */
        get excessToOldDue() {
            const due = Number(this.customer?.due) || 0;

            return due > 0 ? Math.min(this.depositExcess, due) : 0;
        },

        get excessKept() {
            return this.depositExcess - this.excessToOldDue;
        },

        /*
         * ⚠️ `invoiceDue` নয়, না-কাটা সংখ্যাটা।
         *
         * `invoiceDue` শূন্যে থেমে যায় (একটা বিলে ঋণাত্মক
         * বকেয়ার মানে নেই)। কিন্তু **পক্ষের** হিসাবে উদ্বৃত্তটা
         * সত্যি — ওটা তাঁর অগ্রিম, আর পরের চালানে কাটা হবে।
         * তাই এখানে বাদ দিলে নিচের লাল/সবুজ বড়িটা মিথ্যা বলত।
         */
        get outstanding() {
            return (Number(this.customer.due) || 0)
                + this.netPayable
                - this.deposit;
        },

        /*
         * আর কত বাকিতে দেওয়া যাবে।
         *
         * ── কেন সীমাটা একা যথেষ্ট নয় ────────────────────────
         * "বাকির সীমা ৭৫,০০০" একটা **চুক্তির** সংখ্যা, কাউন্টারের
         * নয়। ⚠️ যাঁর ৭০,০০০ আগেই বাকি, তাঁর জন্য খোলা আছে
         * মাত্র ৫,০০০ — অথচ পর্দায় ৭৫,০০০ দেখলে বিক্রেতা
         * নির্দ্বিধায় পুরো ট্রাক তুলে দেবেন।
         *
         * ⓘ `outstanding` ব্যবহার করা হলো, কেবল `customer.due`
         * নয় — কারণ **এই চালানটাও বাকির অংশ**। কার্টে মাল
         * ওঠার সাথে সাথে সংখ্যাটা কমে, আর সীমা ছোঁয়ার মুহূর্তটা
         * চালান নিশ্চিত করার *আগেই* চোখে পড়ে।
         *
         * ⚠️ সীমা ০ হলে এই সংখ্যাটা দেখানোই হয় না — শূন্য মানে
         * "মাল বন্ধ" নয়, "বাকি বন্ধ"; ওটা আলাদা কথা, আর সেটা
         * লেখাই থাকে।
         */
        get availableCredit() {
            return (Number(this.customer.limit) || 0) - this.outstanding;
        },

        /*
         * ⛔ পর্দার শর্তগুলো এখানে, ব্লেডে নয় — ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ── ⚠️ কেন সারিটা কোনোদিন আসেনি ─────────────────────────────
         * ব্লেডে লেখা ছিল `x-if="(Number(customer.limit) || 0) > 0"`।
         * ⓘ প্রকল্পটা **`@alpinejs/csp`** ব্যবহার করে, আর সেখানে
         * অভিব্যক্তির ভিতরে **বাইরের ফাংশন ডাকা যায় না** — `Number`
         * ঐ সীমিত পরিসরে নেই।
         *
         * ⛔ ফাঁদটা নিখুঁতভাবে নীরব: ব্লেড কম্পাইল হয়, পাতা ২০০ দেয়,
         * কোনো JS ত্রুটি নেই — Alpine চুপচাপ ঐ অংশটা আঁকা বাদ দেয়।
         * ⚠️ মালিক বারবার বলেছেন *"bose ni"*, আর আমি প্রতিবার ভুল
         * জায়গায় খুঁজেছি (সার্ভারের পেলোড, সেটিংস, ডিপ্লয়)।
         *
         * ⓘ মেপে দেখা: গোটা `views/`-এ যে `x-if`-গুলো কাজ করে
         * (`giftDraft`, `depositExcess > 0`, `entryUnits.length === 0`,
         * `vatMode === 'exclusive' || …`) — একটাও বাইরের ফাংশন ডাকে না।
         *
         * ⭐ তাই হিসাবটা এখানে, আর পর্দায় কেবল নাম — ঠিক `giftDraft`-এর
         * মতো। ⚠️ নতুন কোনো শর্ত ব্লেডে লিখলে এই ফাঁদে আবার পড়বেন।
         */
        get hasCustomer() {
            return this.customerId !== '';
        },

        get hasCreditLimit() {
            return this.hasCustomer && (Number(this.customer.limit) || 0) > 0;
        },

        /* ⓘ ক্রেতা বাছা, কিন্তু সীমা শূন্য — *"বাকি বন্ধ"*, আর সেটা
         * *"ক্রেতা বাছা হয়নি"* থেকে আলাদা কথা। */
        get creditIsClosed() {
            return this.hasCustomer && ! this.hasCreditLimit;
        },

        /*
         * ⭐ বাকির সীমা — পর্দার হিসাব, সেবার নিয়ম হুবহু।
         *
         * ── ⛔ কেন আয়নাটা হুবহু হতে হয় ─────────────────────────────
         * আসল দেয়াল [[SalesInvoiceService::assertWithinCreditLimit()]]-এ।
         * ⚠️ পর্দা যদি একটু কড়া হয়, সে এমন বিক্রি আটকাবে যা সেবা মেনে
         * নিত — আর বিক্রেতা কারণ খুঁজে পাবেন না। একটু ঢিলা হলে সে
         * "ঠিক আছে" বলে ত্রিশটা সারি তুলতে দেবে, আর সংরক্ষণে গিয়ে
         * সব ভেঙে পড়বে। ⓘ দুইটাই খারাপ, তাই শর্তগুলো সেবা থেকেই আসে।
         */

        /*
         * ⓘ নগদে সীমার প্রশ্নই ওঠে না — সেবাও `unpaid <= 0` দেখে ফিরে
         * যায়। ⚠️ কিন্তু কার্ট গড়ার সময় জমার ঘর এখনো খালি, তাই
         * টাকার অঙ্ক দেখে বিচার করলে **প্রতিটা নগদ বিক্রিই** মাঝপথে
         * আটকে যেত। ⛔ তাই শর্তটা দেখা হয়, অঙ্কটা নয়।
         */
        /*
         * ⭐ লট — মালিকের নির্দেশ, ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ── ⓘ মালিকের সিদ্ধান্ত: বাছা **বাধ্যতামূলক** ───────────────
         * তাঁকে বিকল্প দুইটা দেওয়া হয়েছিল — না বাছলে FEFO চলবে, নাকি
         * বাছা বাধ্যতামূলক। ⚠️ আমি প্রথমটার সুপারিশ করেছিলাম (পুরনো মাল
         * আপনা থেকে আগে যায়), আর তিনি দ্বিতীয়টা বেছেছেন।
         *
         * ⛔ তাঁর সিদ্ধান্তের যে ঝুঁকিটা আমি বলেছিলাম — তাড়াহুড়োয়
         * উপরেরটাই বাছা হবে — সেটা কমাতে তালিকাটা **মেয়াদের ক্রমে**
         * আসে, অর্থাৎ যারটা আগে ফুরাবে সে উপরে। ⓘ ক্রমটা সেবার
         * ([[BatchAllocator::candidates()]]) হুবহু একই।
         */

        /** এই পণ্যের বাছাইযোগ্য লটগুলো — না থাকলে খালি। */
        get entryLots() {
            return this.picked ? (lotBook[String(this.picked.id)] ?? []) : [];
        },

        /** ⓘ বাছা লটটা — না বাছা হলে null। */
        get chosenLot() {
            return this.entryLots.find(l => String(l.id) === String(this.entry.batchId)) ?? null;
        },

        /**
         * ⭐ লটের ঘরের মুখ — মেয়াদ · তাকে কত · ফ্রি অনুপাত (মালিকের ছবি, ৪ অক্টোবর ২০২৬)।
         * ⓘ নম্বরটা আলাদা, মোটা হরফে; এখানে বাকি টুকরাগুলো। না বাছা হলে কিছু নয়।
         */
        get lotFaceParts() {
            const lot = this.chosenLot;

            if (! lot) return [];

            const parts = [];

            if (lot.expiry) parts.push(String(texts.lotExpiry ?? '') + ' ' + String(lot.expiry).split('-').reverse().join('-'));

            parts.push(String(texts.lotOnShelf ?? '') + ' ' + this.qty(lot.qty) + ' ' + (this.picked?.unit ?? ''));

            const paid = this.$num(lot.paid ?? '0');
            const free = this.$num(lot.free ?? '0');

            if (paid > 0 && free > 0) {
                parts.push(String(texts.lotFree ?? '') + ' ' + String(Math.round((paid / free) * 100) / 100) + ':1');
            }

            return parts;
        },

        /** ⓘ পর্দায় ঘরটা দেখাবে কি না — চাল-ডাল-সাবানে আসেই না। */
        get needsLot() {
            return !! this.picked?.trackBatch;
        },

        /*
         * ⛔ **একই লট দুইবার নয়** — মালিকের নিয়ম।
         *
         * ⚠️ একই পণ্যের একই লট দুইটা সারিতে থাকলে কোনটা কতটা তা কাগজে
         * বোঝা যেত না, আর ফেরত বা রিকলের সময় সুতোটা ছিঁড়ে যেত।
         * ⓘ কিন্তু **আলাদা লট** হলে দুইটা সারি ঠিকই থাকে — সেটাই তো
         * "প্রতি লটে এক সারি"।
         */
        lotAlreadyInCart(batchId) {
            return this.lines.some(
                l => l.key !== this.editingKey
                    && String(l.id) === String(this.picked?.id) && String(l.batchId) === String(batchId),
            );
        },

        /**
         * ⭐ কার্টের সারি তার লটের এখনকার মালে কুলায় কি না — মালিক, ৪ অক্টোবর ২০২৬ (DRF-0014)।
         *
         * ⓘ খসড়া রাখার পরে অন্য বিল ঐ লট থেকে বেচে দিতে পারে; সেবা তখন পাকা করতে দেয় না
         * ("লট … আছে কেবল …"), কিন্তু কোন সারিটা দোষী তা পর্দা বলত না।
         *
         * ⚠️ লট মেলে **আইডি** ধরে, নম্বর ধরে নয় — একই নম্বর (OM-10513) কয়েকটা পণ্যে আছে।
         * ⓘ চাওয়া = পরিমাণ × প্যাকের গুণক + ফ্রি (ফ্রি মূল এককে, সেবার মতোই); লট তালিকায় না থাকলে
         * (খালি বা মেয়াদ গেছে) তাতে ০। ⛔ গুদাম না জানলে লটের তালিকাই আসে না — তখন কিছু বলা হয় না।
         * ⛔ মালিকের "ক": পর্দা নিজে কিছু বদলায় না, কেবল দেখায়।
         *
         * @return {{no: string, have: number, want: number}|null}
         */
        lotShortFor(line) {
            if (! line || String(line.batchId ?? '') === '' || ! this.warehouseId) return null;

            const lot = (lotBook[String(line.id)] ?? []).find(l => String(l.id) === String(line.batchId));
            const unit = ((this.packs ?? {})[line.id] ?? []).find(u => String(u.id) === String(line.unitId ?? ''));
            const factor = unit ? (Number(unit.factor ?? 1) || 1) : 1;
            const want = Math.round(((Number(line.qty) || 0) * factor + (Number(line.freeQty) || 0)) * 10000) / 10000;
            const have = lot ? Math.round((Number(lot.qty) || 0) * 10000) / 10000 : 0;

            return want > have ? { no: String(lot?.no ?? line.batchNo ?? ''), have, want } : null;
        },

        /** ⓘ সারির লাল চিহ্নের লেখা — কুলালে খালি। */
        lotShortText(line) {
            const short = this.lotShortFor(line);

            if (! short) return '';

            return String(texts.lotShortBadge ?? '')
                .replace(':lot', short.no)
                .replace(':have', this.qty(String(short.have)))
                .replace(':want', this.qty(String(short.want)));
        },

        /* ⭐ খোলা খসড়ার পপ-আপ — যে সারিগুলো লটে কুলায় না, সবগুলো একসাথে */
        lotChangedOpen: false,
        lotChangedLines: [],

        /**
         * ⭐ খসড়া খোলার মুহূর্তে প্রতিটা সারি লটের এখনকার মালের সাথে মেলানো।
         * ⓘ না কুলালে একটা পপ-আপ (সব সারির নাম, লট, আছে, চায়) আর শব্দ; সব ঠিক থাকলে কিছুই নয়।
         * ⛔ কার্ট ছোঁয়া হয় না — মালিকের "ক" (৪ অক্টোবর ২০২৬): বিক্রেতা নিজে সারি বদলান।
         */
        checkLotsAfterResume() {
            this.lotChangedLines = this.lines
                .map(line => ({ line, short: this.lotShortFor(line) }))
                .filter(x => x.short !== null)
                .map(x => String(texts.lotChangedLine ?? '')
                    .replace(':product', String(x.line.name ?? ''))
                    .replace(':lot', x.short.no)
                    .replace(':have', this.qty(String(x.short.have)))
                    .replace(':want', this.qty(String(x.short.want))));

            this.lotChangedOpen = this.lotChangedLines.length > 0;

            if (this.lotChangedOpen) this.soundTheAlarm();
        },

        closeLotChanged() {
            this.lotChangedOpen = false;
        },

        /* ⓘ তালিকায় দেখানোর লেখা — নম্বর, মেয়াদ, আর কতটা আছে। */
        lotLabel(lot) {
            const parts = [lot.no];

            if (lot.expiry) parts.push(lot.expiry);

            parts.push(this.qty(lot.qty));

            /* ⭐ ফ্রি অনুপাতও — "২৪:১" (মালিক, ৪ অক্টোবর ২০২৬); লটে ফ্রি না এলে কিছু নয় */
            const paid = this.$num(lot.paid ?? '0');
            const free = this.$num(lot.free ?? '0');

            if (paid > 0 && free > 0) parts.push(String(Math.round((paid / free) * 100) / 100) + ':1');

            return parts.join(' · ');
        },

        get termUsesCredit() {
            return this.termKind !== '' && this.termKind !== 'cash';
        },

        /* এই বিলে সীমাটা সত্যিই পাহারা দেবে কি না — পাঁচটা শর্তই লাগে। */
        get creditIsWatched() {
            return this.creditApplies && this.termUsesCredit;
        },

        /*
         * ⛔ সীমা এই ক্রেতায় খাটে কি না — শর্তের ধরন যা-ই হোক।
         *
         * ⓘ সেবা শর্ত দেখে না, দেখে কেবল `unpaid = total − জমা`
         * ([[CreditExposure::assertRoom()]])। ⚠️ তাই নিশ্চিত করার মুহূর্তের
         * পাহারা ([[guardSubmit()]]) এটাই দেখে — "নগদ" বেছে জমা কম দিলে
         * সেবা ঠিকই আটকাত, আর পর্দা চুপ থাকলে পপ-আপটা কখনো আসত না।
         *
         * ⓘ কার্টে সারি তোলার সময়ের সতর্কতা ([[creditIsWatched]]) তবু
         * শর্ত দেখে: নগদ বিক্রিতে জমা দেওয়ার আগেই প্রতিটা সারিতে সতর্কতা
         * এলে কাউন্টার অচল হত।
         */
        get creditApplies() {
            return credit.enabled
                && this.hasCustomer
                && (this.hasCreditLimit || credit.zeroBlocks);
        },

        /*
         * ⭐ খাতার বাইরে আটকে থাকা টাকা — বিল না হওয়া ডিও আর খসড়া বিল।
         * ⓘ সার্ভার গুনে পাঠায় ([[CreditExposure::pendingFor()]])।
         */
        get creditHeld() {
            return Number(this.customer.held) || 0;
        },

        /* ⛔ সীমা কত পার হচ্ছে — না হলে শূন্য। "সীমা পার — ৳…" সারির জন্য। */
        get creditOver() {
            return this.creditLeft < 0 ? -this.creditLeft : 0;
        },

        /* 📊 বাকির সীমার দাগ (v2 A5) — সীমার কত % খাটছে: (সীমা − অবশিষ্ট) ÷ সীমা, ০–১০০-তে আটকানো।
         * ⓘ অবশিষ্টটা creditLeft-ই — সেবার হিসাবের আয়না, তাই দাগ আর "অবশিষ্ট সীমা" সংখ্যা কখনো আলাদা কথা বলে না। */
        get creditUsedPct() {
            const limit = Number(this.customer.limit) || 0;
            if (limit <= 0) return 0;
            const raw = ((limit - this.creditLeft) / limit) * 100;
            // ⓘ ১০%-এর নিচে এক দশমিক — ০.৫% কে "১%" দেখালে সংখ্যাটা মিথ্যা বলে (abos-82-এর হাতে মেলানো, ২৮ নভেম্বর)
            const pct = raw < 10 ? Math.round(raw * 10) / 10 : Math.round(raw);
            return pct < 0 ? 0 : (pct > 100 ? 100 : pct);
        },

        get creditBarStyle() {
            return 'width: ' + this.creditUsedPct + '%';
        },

        get creditBarTone() {
            const p = this.creditUsedPct;
            return p >= 90 ? 'is-over' : (p >= 70 ? 'is-warn' : '');
        },

        get customerDueText() {
            return '৳' + this.money(Number(this.customer.due) || 0);
        },

        get creditLeftText() {
            return '৳' + this.money(this.creditLeft > 0 ? this.creditLeft : 0);
        },

        get creditLimitText() {
            return '৳' + this.money(Number(this.customer.limit) || 0);
        },

        /*
         * এই বিলের যতটুকু বাকি থেকে যাবে।
         *
         * ⓘ সেবার `unpaid = total − payingNow`-এর আয়না। ⚠️ ঋণাত্মক
         * হতে দেওয়া হয় না: বিলের চেয়ে বেশি জমা পড়লে উদ্বৃত্তটা
         * **আগের বকেয়া থেকে বিয়োগ হয়ে যেত**, আর তখন সীমা ছাড়ানো
         * একজন বাড়তি টাকা গুনে পুরনো বাকির সীমাও পার করাতে পারতেন।
         */
        get creditUnpaid() {
            const unpaid = this.netPayable - this.deposit;

            return unpaid > 0 ? unpaid : 0;
        },

        /*
         * আর কতটা বাকিতে দেওয়া যাবে — সীমা বসানো থাকলে।
         *
         * ⚠️ `availableCredit` নয়: ওটা `outstanding` ধরে চলে, আর
         * `outstanding` উদ্বৃত্ত জমাকে ঋণাত্মক হতে দেয় (পক্ষের হিসাবে
         * ওটা সত্যি)। ⓘ সীমার প্রশ্নে সেবা ছাঁকনিটা বসায়, তাই এখানেও।
         */
        /*
         * ⭐ বিক্রির **পরে** কতটা খোলা থাকে — মালিকের সিদ্ধান্ত, ৩ অক্টোবর ২০২৬: *"চলবে না — আগের বকেয়াও শোধ চাই"*।
         * ⓘ বাড়তি জমা আগের বকেয়া কমায় (খাতায় সেটাই ঘটে), তাই এখানে বাকি শূন্যে কাটা নয় — সেবার হুবহু
         * ([[CreditExposure::assertRoom()]]: বকেয়া + আটকে থাকা + বিল − জমা ≤ সীমা)। ডেমো S-0010: ০ − ১২,০০০ − ০ − (৩,৩১,৯৪৮ −
         * ৩,৫৬,০০০) = ১২,০৫২ → চলে; পুরনো বকেয়া রেখে কেবল বিলটুকু দিলে −১২,০০০ → থামে।
         */
        get creditLeft() {
            return (Number(this.customer.limit) || 0)
                - (Number(this.customer.due) || 0)
                - this.creditHeld
                - (this.netPayable - this.deposit);
        },

        /*
         * হাতের এন্ট্রিটা যোগ করলে সীমা ছাড়াবে কি না।
         *
         * ⭐ **পুরো ঝুড়ি ধরে, সারি ধরে নয়** — মালিকের নির্দেশ।
         * ⓘ `netPayable` গোটা কার্ট গোনে, আর তার সাথে এই লাইনটা যোগ
         * হয়। ⚠️ সারি ধরে দেখলে দশটা ছোট সারি মিলে সীমা পেরিয়ে যেত,
         * অথচ প্রতিটা আলাদাভাবে নিরীহ দেখাত।
         *
         * ── ⛔ ছাঁকনিটা **শেষে**, আগে নয় ─────────────────────────────
         * ⚠️ প্রথমে লেখা হয়েছিল `creditLeft - entryNet`, আর পরীক্ষাটা
         * ধরিয়ে দিল ওটা ভুল: `creditLeft` তার নিজের অঙ্কটা শূন্যে
         * ছেঁকে ফেলে, তাই **কার্ট খালি থাকা অবস্থায় জমার সুবিধাটা
         * হারিয়ে যেত** — ১,০০০ টাকা জমা দিয়েও সীমা এক পয়সাও খুলত না।
         *
         * ⓘ সেবা একটাই সংখ্যা ছাঁকে (`unpaid = total − payingNow`), তাই
         * এখানেও যোগ-বিয়োগ সব আগে, ছাঁকনি একবার, শেষে।
         */
        get creditUnpaidWithEntry() {
            /* ⓘ সম্পাদনায় পুরনো সারিটা কার্টে থেকে যায় — তার অঙ্ক বাদ, নইলে একই সারি দুইবার গোনা হত */
            const open = this.editingKey === null ? null : this.lines.find(l => l.key === this.editingKey);
            const unpaid = this.netPayable + this.entryNet - (open ? this.lineNet(open) : 0) - this.deposit;

            return unpaid > 0 ? unpaid : 0;
        },

        get creditLeftAfterEntry() {
            return (Number(this.customer.limit) || 0)
                - (Number(this.customer.due) || 0)
                - this.creditHeld
                - this.creditUnpaidWithEntry;
        },

        /*
         * ⛔ নিশ্চিত করার মুহূর্তের পাহারা — ফর্ম পাঠানোর ঠিক আগে।
         *
         * ⓘ সীমা পার হলে ফর্ম যায় না: বড় পপ-আপ আর সতর্ক-ধ্বনি। ⚠️ এটা
         * দেয়াল নয় — দেয়াল সেবায় ([[CreditExposure::assertRoom()]]), আর
         * সে-ই শেষ কথা বলে। এটা কেবল বিক্রেতাকে আগে থামায়, যাতে সার্ভার
         * পর্যন্ত গিয়ে কার্টটা হারাতে না হয়।
         *
         * ⓘ "খসড়া রাখুন" আটকায় না — মালিকের নির্দেশ, ২৬ সেপ্টেম্বর ২০২৬
         * (রাতে): *"bill atkanor kotha cilo conf/নিশ্চিত করুন e kintu খসড়া
         * hobe"*। ⭐ কোন বোতাম চাপা হয়েছে তা `event.submitter` বলে — খসড়ার
         * বোতামের `value` "1" ([[direct/partials/totals]])।
         */
        guardSubmit(event) {
            if (this.viewOnly) {
                event.preventDefault();

                return;
            }

            const asDraft = event?.submitter?.value === '1';

            if (! asDraft && this.creditApplies && this.creditLeft < 0) {
                event.preventDefault();
                this.creditBlocked = true;
                this.soundTheAlarm();

                return;
            }

            // ⛔ পাঠানো হলো — এই পাতা আর কার্ট লেখে না ([[sent]])
            this.sent = true;
            this.parkDraft();
        },

        /*
         * ⭐ পাতাটা ব্রাউজারের স্মৃতি থেকে ফিরল ("পেছনে", back-forward cache) — `@pageshow.window`।
         *
         * ⓘ পাঠানো পাতা ফিরলে ([[sent]]) কার্টটা পাঠানো কার্ট: বিল হয়ে থাকতে পারে। ⛔ তাই পর্দায় থাকে না — সারি, জমা,
         * অঙ্ক মুছে, পাঠানোর সময় সরিয়ে রাখা নকলটাও (`.pending`) মুছে, পাতা নতুন করে খোলে: নতুন পাতা সার্ভার থেকে, নতুন
         * এক-জমার চিহ্নসহ। ⚠️ ব্রাউজারের খসড়া (`draftKey`) ছোঁয়া হয় না — পাঠানোর পরে এই পাতা ওটা লেখেনি; থাকলে
         * সেটা পরের পাতার (সার্ভার ফেরালে কার্ট সেখানে ফেরে, আর বিক্রেতার সারানো কার্ট সেখানেই লেখা)।
         * ⓘ না-পাঠানো পাতা স্মৃতি থেকে ফিরলে কিছুই বদলায় না — অসমাপ্ত কার্ট যেমন ছিল।
         */
        onPageShow(event) {
            if (! event?.persisted || ! this.sent) return;

            try {
                localStorage.removeItem(this.draftKey + '.pending');
            } catch {
                // localStorage বন্ধ — পর্দা মোছা আর নতুন করে খোলা তবু চলে
            }

            this.lines = [];
            this.deposits = [];
            this.discountInput = '';
            this.discountReason = '';
            this.reasonOpen = false;
            this.expenseInput = '';
            this.roundingInput = '';
            this.customerId = '';

            window.location.reload();
        },

        /*
         * ⓘ সতর্কতাটা পর্দায় থাকবে কি না। ⚠️ বার্তাটা বসে সারি তোলার
         * মুহূর্তে, কিন্তু পরে কার্ট থেকে সারি মুছলে সীমায় আবার জায়গা হতে
         * পারে — ⛔ তখন পুরনো বার্তাটা মিথ্যা বলত, তাই হিসাবটা প্রতিবার
         * নতুন করে মেলানো হয়।
         */
        get creditWarningShown() {
            return this.creditWarning !== '' && this.creditIsWatched && this.creditLeftAfterEntry < 0;
        },

        closeCreditBlock() {
            this.creditBlocked = false;
        },

        closeCreditWarning() {
            this.creditWarningOpen = false;
        },

        get approvalNoticeShown() {
            return this.approvalNotice !== '';
        },

        closeApprovalNotice() {
            this.approvalNotice = '';
        },

        /* ⓘ পপ-আপের লেখা — কত খোলা আছে, আর কত বেশি। */
        get creditBlockText() {
            const left = this.creditLeft + this.creditUnpaid;

            return texts.creditWall
                .replace(':left', this.money(left > 0 ? left : 0))
                .replace(':short', this.money(this.creditOver));
        },

        /*
         * ⚠️ সতর্ক-ধ্বনি — কোনো শব্দের ফাইল ছাড়া, ব্রাউজারের নিজের যন্ত্রে।
         *
         * ⓘ তিনটা ছোট উঁচু-নিচু টোন। ⛔ কোনো ফাইল নয়: ফাইল লাগলে সেটা
         * বান্ডিলে বা সার্ভারে রাখতে হত, আর না পেলে ধ্বনিটা নীরবে হারাত।
         * ⚠️ ব্রাউজার শব্দ বন্ধ রাখলে বা যন্ত্রটা না থাকলে চুপচাপ ফিরে
         * যায় — পপ-আপটাই আসল বার্তা, ধ্বনি কেবল মনোযোগ টানে।
         */
        soundTheAlarm() {
            try {
                const Ctx = window.AudioContext || window.webkitAudioContext;

                if (! Ctx) return;

                const ctx = new Ctx();
                const start = ctx.currentTime;

                [880, 660, 880].forEach((freq, i) => {
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();

                    osc.type = 'square';
                    osc.frequency.value = freq;
                    gain.gain.value = 0.15;
                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start(start + i * 0.25);
                    osc.stop(start + i * 0.25 + 0.2);
                });

                setTimeout(() => ctx.close(), 1200);
            } catch {
                // শব্দ না বাজলেও পপ-আপ থাকে — সেটাই আসল বার্তা
            }
        },

        get counts() {
            const sales = this.lines.reduce((s, l) => s + (Number(l.qty) || 0), 0);
            const free = this.lines.reduce((s, l) => s + (Number(l.freeQty) || 0), 0)
                + this.allGifts.reduce((s, g) => s + (Number(g.qty) || 0), 0);

            return {
                totalItem: this.lines.length,
                totalSalesQty: this.qty(sales),
                totalFreeQty: this.qty(free),
                totalQty: this.qty(sales + free),
            };
        },

        /* যে বোতামের কাজটা এই পাতাতেই আছে, সেটা ওই ঘরে নিয়ে
           যায় — নতুন কোনো পপ-আপ নয়। খরচ বসাতে গিয়ে একটা জানালা
           খুলে আবার বন্ধ করা কাউন্টারে দুইটা বাড়তি চাপ। */
        /* $root, $el নয়: বোতাম থেকে ডাকা হলে $el হয় ওই
           বোতামটাই, আর বোতামের ভেতরে ঘরটা থাকে না — তখন
           কিছুই ফোকাস হত না, নীরবে। জাবেদা ও নগদ গণনার
           পর্দায় এই একই ভুল দুইটা ফিচার মেরে রেখেছিল। */
        focusField(name) {
            const el = this.$root.querySelector(`[name="${name}"]`);
            if (el) { el.focus(); el.select?.(); }
        },

        money(v) {
            return taka(v);
        },

        qty(v) {
            return String(Number(v || 0));
        },

        /*
         * ⓘ নিচের তিনটা আগে ব্লেডের অ্যাট্রিবিউটে লেখা ছিল। CSP-Alpine
         * `=>`, `?.` আর কমা-দিয়ে-জোড়া এক্সপ্রেশন পড়ে না, তাই এখানে
         * (১৯ সেপ্টেম্বর ২০২৬, নিরীক্ষার ধাপ ৩.১)।
         */

        /** আইডি থেকে পণ্যের নাম — উপহারের সারিতে */
        productName(id) {
            return (this.catalogue.find(p => String(p.id) === String(id)) || {}).name || '';
        },

        /*
         * Esc — সবচেয়ে ভিতরের জিনিসটা আগে বন্ধ: খোলা প্যানেল, তারপর
         * তালিকা, শেষে সাহায্যের পাতা।
         */
        escape() {
            if (this.panel) {
                this.panel = '';
            } else if (this.pickerOpen || this.customerPickerOpen) {
                this.pickerOpen = false;
                this.listShown = false;
                this.customerPickerOpen = false;
            } else if (this.editingKey !== null) {
                // ✎ মাঝের পপআপ — Esc মানে বাতিল, সারি যেমন ছিল তেমন থাকে
                this.clearEntry();
            } else {
                this.helping = false;
            }
        },

        /** ✎ পপআপের মাথা: কার্টের কত নম্বর সারি */
        get editingLineNo() {
            const at = this.editingKey === null ? -1 : this.lines.findIndex(l => l.key === this.editingKey);
            return at < 0 ? '' : String(at + 1);
        },

        /**
         * 🗑 দুই চাপে মোছা — প্রথম চাপে বোতাম লাল হয়ে "আবার চাপুন", ৩ সেকেন্ডে না চাপলে ফিরে যায়।
         * ⓘ ভুল আঙুলে একটা পুরো সারি না যায়; প্রশ্নের পপআপের চেয়ে দ্রুত।
         */
        deleteEditingLine() {
            const at = this.editingKey === null ? -1 : this.lines.findIndex(l => l.key === this.editingKey);
            if (at < 0) return;
            if (! this.deleteArmed) {
                this.deleteArmed = true;
                clearTimeout(this.deleteArmTimer);
                this.deleteArmTimer = setTimeout(() => { this.deleteArmed = false; }, 3000);
                return;
            }
            clearTimeout(this.deleteArmTimer);
            this.deleteArmed = false;
            this.dropLine(at);
        },

        /** F6 — হিসাবের খাত থেকে পণ্য বাছার বোতাম */
        openChartEntry() {
            this.$refs.chartEntry?.querySelector('button')?.click();
        },
    };
}
