// ⛔ প্রথমে, Alpine-এর আগে — নইলে Alpine `window.fence` পড়ে Chrome-এর সতর্কতা তোলে (quiet-fence.js)
import './quiet-fence.js'
import { watchGoSelects } from './components/go-select.js'
import { accentPicker } from './accent-ramp.js'
import Alpine from '@alpinejs/csp'
import morph from '@alpinejs/morph'
import { wireActions } from './components/actions.js'
import { wireRoleScreen } from './components/role-screen.js'
import { reprice, wreprice } from './pricing.js'
import { abosDate } from './date.js'
import { followTheDevice } from './theme.js'
import { listKeys } from './list-keys.js'
import { approvalKeys } from './approval-keys.js'
import { dayPopupKeys } from './day-popup.js'
import { barStays } from './abos-bar-stays.js'
import { inboxBoard } from './inbox-board.js'
import { posOpen } from './pos-open.js'
import { customerDisplay, wireCustomerDisplayPush } from './customer-display.js'
import { searchAsYouType, searched } from './search-as-you-type.js'
import { listSwap } from './list-swap.js'
import { guardOneSubmit } from './one-submit.js'
import { keepFormDrafts } from './form-draft.js'
import { wireShopVisit } from './shop-visit.js'
import { wireOrderTiles } from './order-tiles.js'
import { watchMatchTotals } from './match-total.js'
import { bootLiveLogos } from './live-logo.js'
import { guardConfirmOverview } from './confirm-overview.js'
import { guardFinalConfirm } from './final-confirm.js'
import { stockPlacement } from './placement.js'
import { labelPicker } from './label-picker.js'
import { brandBook } from './brand-book.js'
import { barNameSettings, watchBarName } from './bar-name.js'
import { scannerStore } from './scanner.js'
import partyVoucher from './party-voucher.js'
import partySearch from './party-search.js'
import glassControls from './glass-controls.js'
import materialColors from './material-colors.js'
import { bootWatermarks, bootSigninGlass, fitSignature, bootManagioFavicon } from './signin-watermarks.js'
import { signinPassword, signinDigits, signinCountdown, signinNewPassword, signinCodes } from './signin-card.js'
import { signinPasskey, passkeyAdd } from './signin-passkey.js'
import { signinQr } from './signin-qr.js'
import { copyField } from './copy-field.js'
import directSale from './counter/direct-sale.js'
import directPurchase from './counter/direct-purchase.js'
import purchaseCounter from './counter/purchase-counter.js'
import openingCart from './counter/opening-cart.js'
import { initPenDrive } from './pen-drive-backup.js'
import { initSubmitOnChange } from './submit-on-change.js'
import { initCatalogPick } from './catalog-pick.js'
import priceChange from './counter/price-change.js'
import siEntry from './sales-intel/entry.js'
import { registerComponents } from './components/index.js'
import { installFieldNames } from './name-bare-fields.js'
import { foldRowActs } from './fold-row-acts.js'
import { installSelectSearch } from './select-search.js'
import { cardsUnderHead, compactPageHead, foldPageNotes, mergeMoneyHead } from './abos-list-head.js'
import { infoTap } from './info-tap.js'
import { pdfPeek } from './pdf-peek.js'
import { wireDialogs } from './dialog-open.js'
import { keepMenusOnScreen } from './keep-on-screen.js'
import { foldMenuGroups } from './menu-fold.js'
import { reportFinder, reportPanel } from './report-finder.js'
import { bulkBars, pickColumns } from './bulk-bar.js'
import { arrangeBoards, watchScrollingBoxes } from './board-arrange.js'
import { fitVizBoards } from './viz-fit.js'
import { sidebarStore } from './sidebar-state.js'
import { bottomNav } from './bottom-nav.js'
import documentScan from './document-scan.js'
import cardScan from './card-scan.js'
import { listenForColumnChoice, listenForColumnSave } from './columns.js'
import { listenForFreshData } from './live.js'
import { watchIdle } from './idle-watch.js'
import { guardAllBranchesView } from './all-branches-view.js'
import { pageSkeleton } from './page-skeleton.js'
import { initClearFixedError } from './clear-fixed-error.js'
import { focusFirstField } from './first-field.js'
import { showRowErrors } from './row-errors.js'
import { initRowEnter } from './row-enter.js'
import { installCounterMode } from './counter-mode.js'
import { handPrintToFrame, listenForPrintForms, listenForPrintLinks } from './print-frame.js'

/*
 * Alpine শুধু ছোট UI ইন্টারঅ্যাকশনে — ড্রপডাউন, পাসওয়ার্ড দেখানো, ট্যাব
 * (প্ল্যান সেকশন ২)। পুরো পেজের লজিক Livewire-এ, নাহলে দুই জায়গায় দুই
 * state তৈরি হয় আর সেটাই বাগের উৎস।
 *
 * সেকশন ২০.৭: JS দিয়ে লেআউট বদলানো হয় না। CSS যা পারে তার জন্য JS নয়।
 */
/*
 * বিক্রয়মূল্যের অঙ্কটা এখান থেকে Blade-এ পৌঁছায়।
 *
 * ইনলাইন লিখলে ওটার কোনো পরীক্ষা লেখা যেত না, আর ওই অঙ্কই একটা গোটা
 * ডিপোর প্রতিটা পণ্যের দাম ঠিক করে। এখন বিশুদ্ধ ফাংশন, পরীক্ষা আছে
 * (`npm test`), আর Blade শুধু ডাকে।
 */
window.abos = { reprice, wreprice }

/*
 * সাইডবার খোলা না গুটানো — একটাই জায়গায়।
 *
 * ── কেন store, প্রতিটা কম্পোনেন্টের নিজের x-data নয় ──────────────────
 * সুইচটা টপবারে (☰), আর যেটা নড়ে সেটা সাইডবার — দুইটা আলাদা DOM
 * শাখা। প্রতিটা নিজের x-data রাখলে দুইজনের দুই রকম উত্তর থাকত, আর
 * বোতাম চেপে কিছুই হত না।
 *
 * ── কেন সুইচটা টপবারে ────────────────────────────────────────────────
 * আগে গুটানোর বোতামটা সাইডবারের ভেতরেই ছিল (`«`)। কিন্তু সে যা গুটায়
 * তার ভেতরেই বসে, তাই গুটিয়ে ফেললে সে নিজেই উধাও — আর খোলার কোনো
 * পথ থাকত না। টপবারের ☰ দুই অবস্থাতেই একই জায়গায় থাকে, আর সেটাই
 * একমাত্র রূপ যেটা মানুষ শিখতে পারে।
 *
 * পছন্দটা localStorage-এ: এটা এই ব্রাউজারের দেখার পছন্দ, কোম্পানির
 * সেটিং নয়। সার্ভারে রাখলে প্রতিটা ক্লিকে একটা রিকোয়েস্ট যেত।
 */
document.addEventListener('alpine:init', () => {
    /*
     * তারিখের ঘর — দিন-মাস-বছর, সব কম্পিউটারে এক।
     *
     * ব্রাউজারের নিজের `type="date"` তার লোকেল ধরে আঁকে, আর সেটা বদলানোর
     * কোনো API নেই। এই কম্পিউটারে ১৯ আগস্ট দেখাত `08/19/2026`। `05/06`
     * পড়া যায় দুইভাবে — আর দুইটাই বৈধ তারিখ, তাই ভুলটা খাতা থেকে ধরাই
     * যায় না। অঙ্কটা `date.js`-এ, তাই তার পরীক্ষা আছে।
     */
    Alpine.data('abosDate', abosDate)

    /*
     * মাল কোথায় রাখা হলো — গুদাম ▸ ব্লক ▸ র‍্যাক ▸ শেলফ।
     *
     * ছাঁকাছাঁকিটা `placement.js`-এ, ঠিক `date.js`-এর কারণেই: ইনলাইন
     * `x-data` লিখলে ঐ নিয়মগুলোর কোনো পরীক্ষা লেখা যেত না, আর ভুল
     * শেলফে বসানো কার্টন খুঁজে না পাওয়া পর্যন্ত কেউ টের পেত না।
     */
    Alpine.data('stockPlacement', stockPlacement)

    /*
     * লেবেল ছাপা — খোঁজা, গ্রুপ ধরে বাছা, "শুধু বাছাগুলো", কয়টা লেবেল (মালিক, MRG, ২০ ডিসেম্বর ২০২৬)।
     * অঙ্কটা `label-picker.js`-এ, যাতে খুঁজলে বাছাই না হারানো আর লুকানো সারি গোনায় থাকার পরীক্ষা থাকে।
     */
    Alpine.data('labelPicker', labelPicker)
    // Inventory dashboard: stock by brand, the whole book (search, sort, treemap Top-N; owner, 20 Dec 2026)
    Alpine.data('brandBook', brandBook)
    // ⭐ টপ বারে কোম্পানির নাম — কোম্পানির প্রোফাইলের ফন্ট আর রং (মালিক, ২০ ডিসেম্বর ২০২৬)
    Alpine.data('barNameSettings', barNameSettings)
    // ⭐ চেহারার "নিজের রং" ([[accent-ramp.js]])
    Alpine.data('accentPicker', accentPicker)

    /*
     * রসিদ ও পরিশোধের পর্দা — পক্ষ, বকেয়া, আর বিলের ভাগ।
     *
     * ⓘ যুক্তিটা ফাইলে, ব্লেডের অ্যাট্রিবিউটে নয়: ওখানে অনুবাদের
     * অ্যাপস্ট্রফি আর Blade-এর পার্সিং দুইবার ভেঙেছে।
     */
    Alpine.data('partyVoucher', partyVoucher)

    /*
     * ⭐ খোঁজা যায় এমন পক্ষের তালিকা — ৩ অক্টোবর ২০২৬, মালিক: *"ডেবিট নোট
     * পার্টি সার্চ দেয়ার অপশন নাই"*। ⓘ ব্লেডের দিক [[x-ui.party-search]]।
     */
    Alpine.data('partySearch', partySearch)
    Alpine.data('glassControls', glassControls)
    // ⭐ লগইনের নতুন কার্ড — চোখ-তালা, ছয় ঘর, উল্টো-গণনা, শক্তি-মাপক (মালিকের নমুনা, ৭ ডিসেম্বর ২০২৬; [[signin-card.js]])
    Alpine.data('signinPassword', signinPassword)
    Alpine.data('signinDigits', signinDigits)
    Alpine.data('signinCountdown', signinCountdown)
    Alpine.data('signinNewPassword', signinNewPassword)
    Alpine.data('signinCodes', signinCodes)
    Alpine.data('signinPasskey', signinPasskey)
    Alpine.data('signinQr', signinQr)
    Alpine.data('passkeyAdd', passkeyAdd)
    // ⭐ আমন্ত্রণের লিংক কপি (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ১খ; [[copy-field.js]])
    Alpine.data('copyField', copyField)
    Alpine.data('materialColors', materialColors)
    // ⭐ ক্রেতার দিকের ডিসপ্লে (নমুনা "ওকে", ১২ ডিসেম্বর ২০২৬; [[customer-display.js]])
    Alpine.data('customerDisplay', customerDisplay)

    /*
     * ⭐ কাউন্টারের বিক্রয় — ১৮ সেপ্টেম্বর ২০২৬, নিরীক্ষার ধাপ ৪.১।
     *
     * ⛔ যুক্তিটা ব্লেডের ভিতরে ১,৪৫৩ লাইন ছিল, আর তাতে একটাও পরীক্ষা
     * লেখা যেত না — অথচ ওখানেই দর, ছাড় ও খসড়ার হিসাব।
     */
    Alpine.data('directSale', directSale)
    Alpine.data('directPurchase', directPurchase)
    Alpine.data('purchaseCounter', purchaseCounter)
    // ⭐ খোলা মজুদের কার্ট — সার্চ, ফ্রি, দাম, Enter = পরের ঘর (মালিক, ৬ অক্টোবর ২০২৬)
    Alpine.data('openingCart', openingCart)
    Alpine.data('priceChange', priceChange)
    // ⭐ সেলস ইন্টেলিজেন্সের এন্ট্রি — কার্টন + পিস, পণ্য ধরে / মোট টাকায় (মালিক "ok", ১ ডিসেম্বর ২০২৬)
    Alpine.data('siEntry', siEntry)

    /*
     * ⭐ ডকুমেন্টের স্ক্যান ও OCR — ব্রাউজারে, নিজের সার্ভারের ফাইলে (ডকুমেন্ট পরিকল্পনা §৭; ৯ অক্টোবর ২০২৬)।
     * ⓘ কারণ আর পথের পাহারা `document-scan.js`-এ।
     */
    Alpine.data('documentScan', documentScan)
    Alpine.data('cardScan', cardScan)
    // ⓘ ফোনের নিচের বার — স্ক্রলে সরে যাওয়া, আবার চাপ, লম্বা চাপের মেনু ([[shell.bottom-nav]])
    Alpine.data('bottomNav', () => bottomNav())

    /*
     * ⭐ শেল, টাকার ঘর ও বাকি পর্দার ছোট কম্পোনেন্ট — ১৯ সেপ্টেম্বর ২০২৬।
     * ⓘ ব্লেডের অ্যাট্রিবিউটে লেখা যুক্তি CSP-Alpine পড়তে পারে না; তাই
     * প্রতিটা এখন একটা নাম, আর যুক্তিটা `components/`-এ।
     */
    registerComponents(Alpine)

    /*
     * ছবি তোলার পর্দা — চার কোণ টেনে কাগজ সোজা করা।
     *
     * ── কেন store, `Alpine.data` নয় ─────────────────────────────────
     * ছবির ঘর চারটা (সংযুক্তি, প্রোফাইল, পণ্য, লোগো) কিন্তু পর্দাটা
     * একটাই — শেলে বসানো। ⓘ ইনপুট আর পর্দা দুইটা আলাদা DOM শাখায়, তাই
     * সাইডবারের মতোই এখানে একটা ভাগ করা অবস্থা লাগে।
     *
     * ⚠️ অঙ্কটা এখানে নেই: perspective warp আর কোণ খোঁজা `scan.js`-এ,
     * আর তার পরীক্ষা `scan.test.js`-এ (`npm test`)। এখানে কেবল হাতের
     * কাজ — টানা, আঁকা, ফর্মে ফেরত দেওয়া।
     */
    Alpine.store('scanner', scannerStore())

    // ⓘ গুটানো/খোলা মানুষের বাছাই; দুই-কলামের টাকার ফর্মে ১৫৩৬-এর নিচে রেল বা ভাসমান ([[sidebar-state.js]])
    Alpine.store('sidebar', sidebarStore())
    window.addEventListener('resize', () => Alpine.store('sidebar').resized(window.innerWidth))
})

/*
 * তালিকার কীবোর্ড — কেবল যে রূপ চায়।
 *
 * ⓘ ফাইলটা নিজেই দেখে নেয় খোলস `data-look-hints` এঁকেছে কি না; না
 * আঁকলে একটা শ্রোতাও বসে না। ⚠️ তাই অন্য ন'টা রূপে এটা যোগ করা আর না
 * করা এক — আর সেটা মেপে দেখা যায়, বিশ্বাস করতে হয় না।
 */
listKeys()

// ⭐ অনুমোদনের ← → A S R আর পপ-আপের ফোকাস — দফা ২০ ([[approval-keys.js]])
approvalKeys()
dayPopupKeys()

// ⭐ the approval inbox board — rose, navy, blue only; no board on the page = nothing wired ([[inbox-board.js]])
inboxBoard()

// তালিকার খোঁজ — টাইপ করতেই, Enter ছাড়া; নিয়ম `search-as-you-type.js`-এ
searchAsYouType()

// ⭐ তালিকার খোঁজা, সাজানো, পাতা বদল — কেবল তালিকার অংশ বদলায়, পুরো পাতা নয় (মালিক, ২৩ নভেম্বর ২০২৬; [[list-swap.js]])।
// ⓘ নতুন টেবিলে "ABOS"-এর বাছাইয়ের ঘর আবার বসে ([[pickColumns]])
listSwap(document, { searched, after: () => { pickColumns(); bulkBars() } })

/*
 * Columns মেনু — টিক-না-দেওয়া কলামগুলো `?hide=`-এ।
 * ⓘ এটা না থাকায় মেনুটা কোনো তালিকাতেই কিছু লুকাত না; কারণ `columns.js`-এ।
 */
listenForColumnChoice()
listenForColumnSave()

// ⭐ রিয়েল-টাইম সিঙ্ক — অন্য কেউ কিছু লিখলে খোলা পাতার বদলানো অংশ নিজে বসে, ১০ সেকেন্ডে (মালিক, ১১ অক্টোবর ২০২৬)
Alpine.plugin(morph)
listenForFreshData(document, window.fetch.bind(window), (from, to, options) => Alpine.morph(from, to, options))

// ⭐ অনেকক্ষণ কিছু না করলে বেরিয়ে যাওয়া — "আছি" জানানো আর মিনিট পেরোলে পাতা আবার খোলা (লগইনের নমুনা, পর্দা ২৬; [[idle-watch.js]])
watchIdle()

/*
 * ⛔ ছাপা ও "বদলালেই জমা" — CSP ইনলাইন হ্যান্ডলার চালাতে দেয় না।
 * ⓘ কারণটা [[actions.js]]-এ; মালিকের "print buton kaj kore na"।
 */
wireActions()
// ⭐ রোল ও অনুমতির পাতা — ট্যাব, এক-খোলা ভাঁজ, বদলের গোনা আর কারণ ([[role-screen.js]]; মালিকের নমুনা, ২০ নভেম্বর ২০২৬)।
// ⚠️ একবার-জমার পাহারার আগে — থামানো জমা তখন "জমা হয়েছে" ধরা পড়ে না
wireRoleScreen()

/*
 * ⛔ একটা ফর্ম একবারই জমা — পাহারা আর তার পুরো ইতিহাস [[one-submit.js]]-এ।
 */
// ⛔ "সব শাখা" = কেবল দেখা — লেখার বোতাম ধূসর, চাপা আর জমা থামে; সবার আগে (capture), তাই সারাংশের পপ-আপও খোলে না
// (মালিক, ২০ নভেম্বর ২০২৬; [[all-branches-view.js]])। খোলস চিহ্ন না আঁকলে কিছুই বসে না
guardAllBranchesView()
// ⭐ কাউন্টার মোড — সরাসরি ক্রয়/বিক্রয় নতুন ট্যাবে, মেনু-বার ছাড়া (মালিক, ২৬ নভেম্বর ২০২৬)
installCounterMode()
// ⭐ নিশ্চিতের আগে সারাংশের পপ-আপ — একবার-জমার পাহারার আগে (capture), মালিক ৪ অক্টোবর ২০২৬ ([[confirm-overview.js]])
guardConfirmOverview()
// ⭐ খসড়ার আগে "খসড়া হিসেবে রাখবেন?" — কেবল data-final-confirm ফর্মে (কাউন্টার, ABOS-এর রূপে; মালিক, ২৮ নভেম্বর ২০২৬)
guardFinalConfirm()
guardOneSubmit()
// ⭐ খসড়া — টাইপ করা লেখা ব্রাউজারে; ৫০০/ডিপ্লয়/নেট গেলে ফিরে এসে "ফেরত আনুন", জমা হয়ে গেলে নিঃশব্দে মোছে (গভীর অডিট ২১ ডিসেম্বর ২০২৬; [[form-draft.js]])
keepFormDrafts()
// ⭐ দোকান যাচাই — অবস্থান আর আগের যাচাই ([[shop-visit.js]]); অন্য পাতায় কিছুই করে না
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => wireShopVisit())
else wireShopVisit()
// ⭐ রেস্তোরাঁর পদ যোগ পেছনে — পুরো পাতা নয় ([[order-tiles.js]])
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => wireOrderTiles())
else wireOrderTiles()
// ⭐ এক ব্যাংক-সারি, কয়েকটা কাগজ — টিকের চলতি মোট (মালিক, ২১ নভেম্বর ২০২৬; [[match-total.js]])
watchMatchTotals()
// ⭐ ছাপা নতুন ট্যাবে — কাউন্টার যেখানে ছিল সেখানেই (মালিক, ২৩ নভেম্বর ২০২৬; [[print-tab.js]]); একবার-জমার পাহারার পরে, তাই থামানো জমায় ট্যাব খোলে না
// ⭐ ২১ ডিসেম্বর ২০২৬: নতুন ট্যাব নয় — ছাপা এই পাতাতেই, আড়ালের ফ্রেমে (মালিক; [[print-frame.js]]); সব ছাপার লিংকও
handPrintToFrame()
listenForPrintLinks()
listenForPrintForms()

// ⭐ "ABOS" রূপে টাকার পাতার মাথা টুলবারের এক সারিতে — Alpine-এর আগে, তাই সরানো বোতামগুলো নতুন জায়গাতেই জাগে ([[abos-list-head.js]])
mergeMoneyHead()
compactPageHead()
cardsUnderHead()
foldRowActs()
installSelectSearch()
installFieldNames()

// ⭐ ছাঁকনির বার স্থির, দুই পাশের পাতায় যার যার স্ক্রল ([[abos-bar-stays.js]]) — মাথা সাজানোর পরে, শেষ মাপে
barStays()
foldPageNotes()
// ⭐ ⓘ ছুঁলে বা কীবোর্ডে খোলে — তিন ABOS রূপে (WCAG 2.1.1, 1.4.13; [[info-tap.js]]); ⓘ-গুলো তৈরি হওয়ার পরে
infoTap()
pdfPeek()
wireDialogs()
bulkBars()
pickColumns()
// ⭐ ড্যাশবোর্ডের প্রথম পর্দায় গ্রাফ, বাকি নিচে ([[board-arrange.js]])
arrangeBoards()
// ⓘ ভেতরে সরা বক্স কিবোর্ডেও সরে ([[board-arrange.js]] focusScrollingBoxes)
watchScrollingBoxes()
// ⭐ নিজের রূপের বোর্ড — প্রথম বারোটা চার্ট এক পর্দায় (মালিক, ৭ ডিসেম্বর ২০২৬; [[viz-fit.js]])
fitVizBoards()
// ⭐ রিপোর্টের পাতায় খোঁজা — লেখা মাত্র তালিকা ছোট (মালিক, ২৪ ডিসেম্বর ২০২৬; [[report-finder.js]])
reportFinder()
reportPanel()

window.Alpine = Alpine
// ⭐ ভাসমান তালিকা পর্দার ভেতরে — Dynamic-এর মডিউল-মেনু ([[keep-on-screen.js]])
keepMenusOnScreen()
// ⭐ বাঁয়ের মেনুর দল ভাঁজ করা — তিন ABOS রূপে (মালিক, ২০ নভেম্বর ২০২৬; [[menu-fold.js]])
foldMenuGroups()
Alpine.start()

// ⭐ লগইনের জলছাপ, ⋮ নিয়ন্ত্রণ আর স্বাক্ষরের মাপ — কেবল লগইনের পাতায় কাজ করে ([[signin-watermarks.js]]; মালিক, ২ ডিসেম্বর ২০২৬)
bootWatermarks()
bootSigninGlass()
bootManagioFavicon()
document.fonts?.ready.then(fitSignature)
addEventListener('load', fitSignature)
// ⓘ আদির লাইভে ১২০০px পেরোলে দেখা স্বাক্ষর বদলায় (কার্ড ↔ কোণ) — নতুনটা মাপা (মালিক, ১১ ডিসেম্বর ২০২৬)
matchMedia('(min-width: 1200px)').addEventListener?.('change', fitSignature)

// ⭐ জীবন্ত ABOS লোগো আর লোড হওয়ার পর্দা (মালিক, ১ নভেম্বর ২০২৬)
bootLiveLogos()

// ⭐ "ফোনের মতো" রং — বান্ডেল লোড হওয়ামাত্র ([[followTheDevice]])
followTheDevice()
// ⭐ স্কেলেটন লোডিং — পাতা বদলের সময় কাজের জায়গায় কাঠামো (মালিক, ২৮ নভেম্বর ২০২৬)
pageSkeleton()

// ⭐ বার্তা — টপবারের ব্যাজ, কল আসার পপআপ, কলের পর্দা, "বার্তায় পাঠান" (ওয়েব নমুনা M1UddRxK v7)। ⓘ খোলস আঁকলে তবেই নামে —
// কেবল তিন ABOS রূপে ([[MessengerChrome]]); livekit-client আরও পরে, কল শুরু হলে ([[messenger-call.js]])
if (document.querySelector('[data-msgr-root]')) {
    Promise.all([import('./messenger-call.js'), import('./messenger-share.js'), import('./messenger-meeting.js')])
        .then(([call, share, meeting]) => { meeting.bootMeetingInvite(); call.bootMessenger(); share.bootShare() })
}

// ⭐ POS কাউন্টার খোলা — গোনার যোগফল ([[pos-open.js]])
posOpen(document)
// ⓘ কাউন্টারের পাতায় `<meta name="pos-display-push">` থাকলেই কার্ট ক্রেতার ডিসপ্লেতে যায়; বাকি পাতায় কিছুই করে না
wireCustomerDisplayPush(window, document)

// ⭐ আমার ব্যাকআপ › পেনড্রাইভ (১৬ ডিসেম্বর ২০২৬)
// ⭐ ইউনিভার রূপে বারের কোম্পানির নাম — বারের উচ্চতায় যতটা বড় ধরে, লম্বা হলে নিজে ছোট ([[fitBarName()]])
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => watchBarName())
else watchBarName()
// ⭐ `select[data-go]` বদলালেই নিজের ফর্ম জমা ([[go-select.js]]) — পাতাজুড়ে একটাই শ্রোতা
watchGoSelects(document)

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => initPenDrive())
else initPenDrive()
initSubmitOnChange()
initClearFixedError()
// ⭐ সারির ঘরে Enter = নিচের সারি বা নতুন সারি, ফর্ম জমা নয় ([[row-enter.js]])
initRowEnter()
// ⭐ নতুন কিছু বানানোর পাতায় কার্সর প্রথম ঘরে — Alpine পাতা এঁকে শেষ করার পরের ফ্রেমে ([[first-field.js]])
addEventListener('load', () => requestAnimationFrame(() => focusFirstField()))
// ⭐ সারির ভুল ঠিক সেই ঘরের নিচে — সারিগুলো Alpine আঁকার পরে ([[row-errors.js]])
addEventListener('load', () => requestAnimationFrame(() => showRowErrors()))
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => initCatalogPick())
else initCatalogPick()
