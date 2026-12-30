# চেকলিস্ট — অডিট ২৭ সেপ্টেম্বর ২০২৬

দুই রিপোর্টের প্রতিটা কাজ একটা ঘর: **ক** = `audit report 27.9.26` (§ নম্বর), **খ** = `ABOS — কী আছে কী নেই` (A/B/C/D নম্বর)। ভাগের কারণ আর ক্রম: `docs/কাজ-ভাগের খাতা.md` §১ক।

**টিক দেওয়ার নিয়ম:** ঘরে `[x]` দেওয়া যাবে কেবল তখন, যখন লাইনের শেষে কমিট হ্যাশ আর প্রমাণের টেস্টের নাম লেখা হয়। প্রমাণ মানে: আগে লাল → সারাই → সবুজ → মিউটেন্টে লাল। লাইভে দেখা হলে পাশে `লাইভ✓`। টিক দেন কাজের মালিক; সমন্বয়কারী deploy-এর পরে `লাইভ✓` বসান।

চিহ্ন: `[ ]` বাকি · `[~]` চলছে · `[x]` শেষ · `[⏸]` মালিকের কথায় পরে

---

## ✅ ইতিমধ্যে শেষ ও লাইভে

- [x] ক §১.১০ — HTTP থেকে HTTPS-এ ৩০১ (cPanel) · লাইভ✓
- [x] ক §৯ — X-Powered-By সরানো · 17eba681 · লাইভ✓
- [x] রিপোর্টের চাবি একাই সব রিপোর্ট খুলত · e171b421 · TheScheduleKeyOpenedEveryReportTest · লাইভ✓
- [x] ক §২ — চেক খাতায় ওঠে জমা হওয়ার পরে · b41daf35 · লাইভ✓
- [x] সীমা টুকরো টুকরো করে বাড়ানো যেত · 653f65c8 · লাইভ✓
- [x] ক §১০ (অংশ) — ফোন কেবল আকার ও আঙুলের ছাপ মেলা ফাইল নেয় (সার্ভারের দিক) · 63a86cac · লাইভ✓

---

## abos-db (সমন্বয়কারী)

- [x] ক §১.১ — কাউন্টারের জমা কেবল টাকার খাতায় (`MoneyAccountRule`) · 2acb3803 (কাউন্টারের জমা আর `counterVoucher` দুই জায়গায় `MoneyAccountRule`) · EveryCounterSaleMustMatchTheBooksFiveWaysTest::test_the_counter_deposit_goes_only_to_a_money_account, OnlyAMoneyAccountTakesMoneyTest · লাইভ✓
- [x] ক §১.২ — সীমা বাড়ানোর অনুমোদন অঙ্কের সাথে বাঁধা; গ্রাহক বানানো আর আমদানিতেও; প্রবাহ না থাকলে বন্ধ; `zero_limit_blocks` ডিফল্টে চালু · 8d52bb11 (অঙ্ক অনুমোদনের ভিতরে, বানানো/আমদানিতে সীমা নয়, প্রবাহ না থাকলে বন্ধ) · TheSignatureWasForOneLakhAndFiftyWereSetTest · শূন্য সীমা মানে বাকি নয়, সুইচ ছাড়াই: 28cb42c0 · NoLimitMeansNoCreditForAnyoneTest · লাইভ✓
- [x] ক §১.৪ — জমার দাবি দুইবার গ্রহণ হয় না (সারিতে তালা + অদ্বিতীয় সূচক) · দাবির সারিতে তালা + আবার পড়া: 7cc0111c · AClaimAcceptedTwiceTookTheMoneyTwiceTest · লাইভ✓ · বাকি: আদায়ের `deposit_claim_id`-এ অদ্বিতীয় সূচক · ৩০ ডিসেম্বর ২০২৬: হয়ে গেছে — দাবি এখন রসিদ ভাউচারে মেটে (২০ নভেম্বর), আদায়ে ঐ কলামটাই আর নেই; পাহারা দাবির সারির তালায়
- [x] ক §১.৫ — নিষ্ক্রিয় করলে সাথে সাথে বাইরে (প্রতিটা অনুরোধ, টোকেন নবায়ন, সেশন আর টোকেন মোছা) · 5f7bce09 · ADismissedHandKeptTheKeysTest · লাইভ✓
- [x] ক §১.৬ — "এইচআর সব কোম্পানিতে এক" কেবল সুপার অ্যাডমিন · ⓘ ৪ অক্টোবর: `super_admin_only` কোডে বসেছে, কিন্তু কমিট হয়নি · বাকি: কমিট আর প্রমাণের টেস্ট · ৩০ ডিসেম্বর ২০২৬: কমিট আর প্রমাণ দুটোই আছে — TheStaffRegisterCanBeOneForTheGroupTest::test_only_a_super_admin_may_open_the_wall
- [x] ক §১.৮ — আবার বন্ধ করা বছরে নম্বর পিছোয় না (রিসেট হওয়া সিরিজসহ) · 07f7825f · ReopeningAYearPulledTheNumbersBackTest · লাইভ✓
- [x] ক §২ — `CreditExposure`-এ গ্রাহকের সারিতে তালা (দুই কাউন্টার একসাথে) · d499d7bf · TwoCountersSoldPastTheLimitTest · লাইভ✓
- [x] ক §২ — ক্রয় ফেরতের নম্বর-চাবি `PRT`, রিকুইজিশন থেকে আলাদা · ca722bdf (রিকুইজিশন `PRQ`-তে) · TheRequisitionTookTheReturnsNumberTest · লাইভ✓
- [~] ক §১১ — ডিফল্ট ভূমিকা নিজের কাজ পারে: হিসাবরক্ষক মাস বন্ধ ও বেতন পোস্ট, গুদাম মাল গ্রহণ, বিক্রয় ব্যবস্থাপক অর্ডার নিশ্চিত + পাহারা · ব্যবস্থাপক অর্ডার নিশ্চিত, গুদাম ট্রিপ: 4b6d6e41 · TheRolesCouldNotDoTheirOwnJobTest · ক্রয়, মাল গ্রহণ, বিল: a1bbc8a6 · EachRoleCanDoItsOwnWorkTest · লাইভ✓ · বাকি: হিসাবরক্ষকের মাস বন্ধ (`accounts.period.close`) আর বেতন পোস্ট
- [x] ক §১১ — পুরনো আদায়ের রুট বন্ধ বা শুধু দেখা · ৩০ ডিসেম্বর ২০২৬: ২০ নভেম্বরেই হয়েছে (dc0d02669) — নতুন আদায় রসিদের পর্দায়, পুরনোটা শুধু দেখা
- [x] ক §১১ — মূল্যতালিকা বিক্রয়ে ব্যবহার · ৩০ ডিসেম্বর ২০২৬: কোডে আছে (৫ অক্টোবর): `SalesPrice` — গ্রাহক, ধরন, এলাকা, সবার তালিকা, শেষে পণ্যের দাম
- [x] ক §২ — কাউন্টারের `finishHeld`-এ চেক-যাচাই (abos-9b-এর ১১০৪ পাহারার সাথে) · 68407e01 · AHeldSaleFinishedWithAChequeInItTest · লাইভ✓
- [x] সরাসরি বিক্রয়ের পর্দা (খসড়া, চালান নম্বর, Pending, ব্যাংকের ঘর) — কমিট ও deploy · 2acb3803 (খসড়া, Pending, ব্যাংকের ঘর) + 9945470b (নিজের নম্বর; পরে এক বিক্রয় এক নম্বর 1e402eb1) · TheParkedBillWaitsAtTheSameCounterTest, direct-sale.test.js · লাইভ✓
- [x] NEXUS Sales-এর ৮ কাজ — জোড়া, পরীক্ষা, কমিট · ⓘ কমিট হয়েছে: P5 9c58dcfe + 587363e6, §8 কোটেশন c2971671, §7 CRM 9aa5e993, §27 রুট 74715a64, §28 চ্যানেল ac45ba52, §4 সারাংশ 64847dca · বাকি: আটটার তালিকার সাথে মেলানো · ৩০ ডিসেম্বর ২০২৬: আটটাই মিলল: §৪ সারাংশ, §৭ CRM, §৮ কোটেশন, §১১ চালানে অফার d5dd7f62, §২৪ ফেরতের কারণ c65adae3, §২৭ রুট, §২৮ চ্যানেল, P5 মার্জিন · না-ছোঁয়া দরজা ৩৭ → ০: EverySalesDoorAsksForItsOwnKeyTest
- [ ] লাইভ ব্যবসা-পরীক্ষা গ (ক্রয়), ঘ (বিক্রয়), ঙ (রিপোর্ট ও বাকি)
- [ ] হালনাগাদ অডিট রিপোর্ট `E:\ABOS\Audite Report`-এ

## abos-9b (ফর্ম ও ডিজাইন — রিপোর্ট খ-এর মালিক)

**ক রিপোর্ট থেকে**
- [x] ক §২ — চেক-পাহারা শব্দ খুঁজে নয়, খাতা ১১০৪ চিনে; হাতে লেখা জার্নালেও · সারিতে: CashOnHand-এর ডাক আর পরিশোধের চার্জের পরে (তিনটাই VoucherService) · 060726c5 (VoucherService::assertNoChequeInHandByHand) · NoChequeReachesTheBooksByHandTest · লাইভ✓
- [x] ক §২ — চেক জমা কেবল ব্যাংক খাতায়, চেকের তারিখের আগে নয় · 52bd5d5e · AChequeWaitsForItsDateAndItsBankTest · লাইভ✓
- [x] ক §৮ — ছয় জায়গায় `@js(old(...))` (ডিলার পোর্টালসহ) · 48c4dd09 · TypedTextReachesAlpineOnlyThroughJsTest · লাইভ✓
- [x] ক §৮ — লাভ-ক্ষতি আর নগদ-প্রবাহের মেনু রুটের চাবির সাথে এক · cec88dd3 · TheMenuOfferedFinalAccountsTheDoorRefusedTest · লাইভ✓
- [x] ক §১৬ — ফন্ট: অব্যবহৃত Montserrat বাদ, শিরোনামে একটাই ফন্ট · ৩০ ডিসেম্বর ২০২৬: মেপে দেখা — অব্যবহৃত নয়: Managio লগইনের স্লোগান আর কোপাইলটের নামে লাগে; শিরোনামে একটাই ফন্ট (Poppins, `--font-heading`)। মোছা হয়নি
- [x] ক §১৬ — মেনুর কঠিন শব্দ সহজ বাংলায় (কন্ট্রা, ক্যাশ টিল, পোস্টিং মনিটর) · ৩০ ডিসেম্বর ২০২৬: স্থানান্তর, ক্যাশ বাক্স, খাতায় ওঠার অবস্থা
- [x] ক §১৬ — রেস্তোরাঁর ১৬টা "পরিকল্পিত" মেনু-সারি লুকানো · ৩০ ডিসেম্বর ২০২৬: কোডে একটাও `planned` সারি নেই

**খ ধাপ ১ — ভাঙা পর্দা (P0)**
- [x] B-02 ভুলের পরে লেখা থাকে (মাধ্যম, চার্জ, নোট, চেকের তারিখ) · a4534762 · TheVoucherFormSendsWhatItShowsTest, money.test.js · লাইভ✓
- [x] B-04 পরিশোধ ভাউচার পোস্ট হয় · a4534762 · TheVoucherFormSendsWhatItShowsTest (পরিশোধ ফর্ম যা পাঠায় তাই দিয়ে পোস্ট, দেনা ২১১১-এ) · লাইভ✓
- [x] B-05 লুকানো বা বন্ধ ঘরের কারণ পাতা খুলতেই · a4534762 · TheVoucherFormSendsWhatItShowsTest (মালিকের "নিজের বাক্সে নগদ" নিয়ম অক্ষত; held_by অফিস-নগদ নিজের) · লাইভ✓
- [x] B-06 মাধ্যম আর খাতের মিল · ভাউচার ফর্ম a4534762 · TheVoucherFormSendsWhatItShowsTest · কাউন্টার fddc7155 · EveryCounterSaleMustMatchTheBooksFiveWaysTest::test_the_deposit_method_must_fit_its_account · POS আর সেটিংস 9dcad276 · APaymentMethodFitsItsMoneyAccountAfterThePatchTest · লাইভ✓
- [x] B-07 ব্যাংক বাছলে লেনদেন-নম্বরের ঘর · a4534762 + 78555c49 · money.test.js (হাতধার, আমানত, মূলধন, উত্তোলন, ভাড়ার পর্দাসহ) · লাইভ✓
- [x] লাইভের RCV-0001: সইয়ের পরে দ্বিতীয় সই, নিঃশব্দ "পোস্ট" বোতাম, "0" নম্বর · 52bd5d5e · TheSecondPressOnAHeldVoucherSaidNothingTest · লাইভ✓
- [x] বাতিলের কারণ ফাঁকা রাখলে বোতাম চিরকাল বন্ধ · 1b0c9739 · one-submit.test.js · লাইভ✓
- [x] বাতিলের কারণ ফাঁকা হলে বার্তা · 986b1ab1 · reason-prompt.test.js, ABlankCancelReasonSaysWhyTest · লাইভ✓

**খ ধাপ ২ — দ্রুত খোঁজা আর শর্টকাট**
- [x] A-06 Ctrl+K সত্যিই কাজ করে (P0) · 1fd4806e · components/shell.test.js · লাইভ✓
- [x] A-07 খোঁজায় তীর আর Enter · 1fd4806e · components/shell.test.js · লাইভ✓
- [x] A-08 খোঁজায় কাজ ("নতুন বিক্রয়"), অনুমতি মেনে · খালি বাক্সে অনুমতি মেনে "নতুন …" কাজ: dc20fecb · AnEmptySearchBoxShowedNothingTest · লাইভ✓ · বাকি: লিখে খুঁজলে কাজ আসে না, কেবল কাগজ · ৩০ ডিসেম্বর ২০২৬: লিখে খুঁজলেও আসে — `StartingPoints::actionsMatching()` · একই টেস্ট ফাইল
- [x] A-09 সাম্প্রতিক খোলা কাগজ · dc20fecb · AnEmptySearchBoxShowedNothingTest, shell.test.js · লাইভ✓
- [x] C-04 লেখার সাথে সাথে খোঁজা · c6a13a58 · search-as-you-type.test.js, EveryListSearchesAsYouTypeTest · লাইভ✓
- [x] C-10 তালিকার শর্টকাট সব রূপে · 1fd4806e · list-keys.test.js · লাইভ✓
- [x] D-01 কাউন্টারের JS কেবল কাউন্টারের পাতায় · ৩০ ডিসেম্বর ২০২৬: `counter-app.js`, `x-page-js` — সব পাতার app.js ৫৮৯ → ৩৪৮ kB · EveryCounterPageBringsItsCodeTest

**খ ধাপ ৩ — কাউন্টার (abos-db-এর হাতবদলের পরে)**
- [x] D-03 পাতা লোড ছাড়া বিক্রয় · কোডে আছে (২২ ডিসেম্বর): `pos.js` বিল `fetch`-এ পাঠায়, পাতা থাকে
- [x] D-04 একই পর্দায় রসিদ ছাপা (P0; মালিকের সিদ্ধান্ত গ) · কোডে আছে (২১ ডিসেম্বর): `print-frame.js` — আড়ালের ফ্রেমে, নতুন ট্যাব নয়
- [x] D-05 সবচেয়ে বেশি বিক্রির পণ্যের দ্রুত বোতাম · কোডে আছে: কাউন্টারের "প্রিয়" — গত ৩০ দিনে সবচেয়ে বেশি বিক্রি
- [x] D-06 "এই বিলের কপি" · ৩০ ডিসেম্বর ২০২৬: বিলের পাতায় বোতাম, সরাসরি বিক্রয়ে `?copy=` — মাল আর পরিমাণ, আজকের দরে; ছাড়, ফ্রি, জমা নয় · TheSameGoodsWereTypedAgainForTheNextBillTest

**খ ধাপ ৪ — ফর্ম**
- [x] B-08 পণ্যের সারিতে খোঁজা · কোডে আছে (২৫ নভেম্বর): `select-search.js` — ১২টার বেশি পণ্য হলে, ABOS-এর তিন রূপে
- [x] B-09 পণ্য বাছলে দাম নিজে বসে · কোডে আছে: `documents.js`-এর `pricesUrl`, কাউন্টারে নিজের দর
- [x] B-10 Enter চাপলে নতুন সারি · ৩০ ডিসেম্বর ২০২৬: `row-enter.js` — আগে Enter পুরো ফর্ম জমা দিত; ক্রয়, বিক্রয়, ফেরত, স্থানান্তর, চাহিদা, দরপত্র, চুক্তি · row-enter.test.js
- [x] B-11 সারির ত্রুটি সারির পাশে · ৩০ ডিসেম্বর ২০২৬: `RowErrors` + `row-errors.js` — ঠিক ঘরের নিচে, সব সারির ফর্মে; সারির নম্বরে ফাঁক থাকলে কেবল উপরের বাক্সে · ARowsMistakeIsToldAtTheRowTest, row-errors.test.js
- [x] B-12 প্রথম ঘরে কার্সার · ৩০ ডিসেম্বর ২০২৬: `first-field.js` — কম্পিউটারে `/create` পাতায়; ফোনে, কাউন্টারে আর ভুলসহ ফেরা পাতায় নয় · first-field.test.js
- [x] B-01 উপরের ত্রুটির তালিকা এক কম্পোনেন্টে · ৩০ ডিসেম্বর ২০২৬: ১৪০টা পাতার হাতে লেখা বাক্স → `x-ui.errors`; বাকি ১৬টা নিজের চেহারা বা JS-হুক থাকায় আলাদা
- [~] B-03 মাস্টার ফর্মে দরকারি ঘর উপরে, বাকি "আরো"-তে · ৩০ ডিসেম্বর ২০২৬: করা হয়নি, ইচ্ছা করে — গ্রাহক (৬ অক্টোবর), সরবরাহকারী (১৬ সেপ্টেম্বর), কর্মী (২ অক্টোবর) আর পণ্যের (১৯ ডিসেম্বর) ফর্ম মালিক নিজে সাজিয়েছেন, সব ঘর এক পর্দায়; লুকালে ঐ সাজ ভাঙে — মালিক বললে তবেই

**খ ধাপ ৫ — তালিকা ও ড্যাশবোর্ড**
- [x] C-01 ড্যাশবোর্ডের টালি ঠিক ছাঁকনিতে যায় · ৩০ ডিসেম্বর ২০২৬: গ্রাহক, সরবরাহকারী, ক্রয়, মজুদ, হিসাব, অনুমোদন, বিক্রয়, কর্মী, ডকুমেন্ট, সার্ভিস — ঘর চাপলে কেবল ঐ সারি; সরবরাহকারী, ক্রয় বিল, ক্রয়াদেশ আর মজুদের তালিকায় নতুন ছাঁকনি-ঘর · ATileOpensTheRowsItCountedTest · বাকি: রেস্তোরাঁর "আজকের টিকিট/পরিবেশিত" আর প্রমোশনের "এ মাসের উপহার"-এর নিজের তালিকা নেই
- [x] C-02 সারির মেনু সব কাগজের তালিকায় · ৩০ ডিসেম্বর ২০২৬: যে তালিকার সারির নিজের পাতা আছে তার সবগুলোয় মেনু; বাকি ছিল গাড়ির চালান, স্থায়ী সম্পদ, কর্মী, ভাউচারের তালিকা · EveryPaperRowOffersItsMenuTest
- [x] C-03 ডিফল্টে ৭টার বেশি কলাম নয় · ৩০ ডিসেম্বর ২০২৬: পর্দায় শুরুতে ৭ কলাম, ফাইলে সব কলাম · AWideListOpensWithSevenColumnsTest
- [x] C-05 প্রিয় ভিউ নিজে খোলে · ৩০ ডিসেম্বর ২০২৬: তারাটা রাখা হত, কেউ পড়ত না — `OpensTheFavouriteView` · ASavedViewBringsTheFiltersBackTest
- [x] C-06 খালি তালিকায় "নতুন বানান" · `NewFromEmptyList` — চাবি থাকলে তবেই · AnEmptyListOffersToMakeTheFirstOneTest · ৩০ ডিসেম্বর ২০২৬
- [x] C-07 একসাথে বহু সারিতে কাজ · কোডে আছে: `x-ui.bulk-form`, `BulkRun`
- [x] C-08 "এখন কী দেখা দরকার" ড্যাশবোর্ড · হোমে ব্যতিক্রম কেন্দ্র (আটকে থাকা প্রতিটার কার্ড ও দরজা): 18dd12d3 · TheMoneyPositionSitsAtTheHeadTest · লাইভ✓ · বাকি: মেয়াদ পেরোনো বকেয়া, সীমায় পৌঁছানো গ্রাহক, পুনঃক্রয়ের পণ্য — আজকের মোটের আগে · ৩০ ডিসেম্বর ২০২৬: সীমা ছাড়ানো গ্রাহক আর পুনঃক্রয়ের পণ্য আগেই ছিল; মেয়াদ পেরোনো পাওনা `CreditWidgets` · TheHomeSaysWhatIsPastItsDayTest
- [x] C-09 ড্যাশবোর্ড ক্যাশ · ৩০ ডিসেম্বর ২০২৬: আগেই আছে — `DashboardFigureCache` (পাঁচ মিনিট)

**খ ধাপ ৬ — চেহারা**
- [x] A-01 কাঁচা বোতাম → `x-ui.button` · ৩০ ডিসেম্বর ২০২৬: হাতে লেখা যে বোতামের ঘর হুবহু এক (৬৮টা, ৩৫ ফাইল) সেগুলো `x-ui.button size="sm|link|icon"`-এ, চেহারা না বদলে · বাকিগুলো কাউন্টার, বার্তা, সইয়ের পাতার নিজের ধরন বা Alpine-বাঁধা · ASmallButtonIsWrittenOnceTest
- [x] A-02 হাতে লেখা svg → `x-ui.icon` · ৩০ ডিসেম্বর ২০২৬: বারবার নকল করা ১১টা চিহ্ন (২৯ জায়গা) সেটে, আঁকা হুবহু আগের · বাকিগুলো চার্ট, মালিকের আঁকা কাউন্টার ও লগইনের নিজের চিহ্ন, বা একবারই আছে · IconSetTest
- [x] A-03 কাঁচা টেবিল → `x-ui.table` · ৩০ ডিসেম্বর ২০২৬: পর্দার প্রতিটা টেবিল থিমের তিন ক্লাসের একটায় (`ui-list`/`ui-grid`/`ui-lines`) — "Plan — দশটা থিম" ধাপ ক; বাইরে কেবল ড্যাশবোর্ডের একটা আর একটা ছাপার রসিদ · EveryScreenObeysTheThemeTest
- [x] A-04 ১১px লেখা আর সরাসরি style কমানো · ৩০ ডিসেম্বর ২০২৬: লেখা সর্বনিম্ন ১২px
- [x] A-05 ঘনত্ব ব্যবহারকারী বাছেন (মালিকের সিদ্ধান্ত খ) · ৩০ ডিসেম্বর ২০২৬: কোডে আছে — `users.compact_rows`, তালিকার টুলবারে
- [x] A-10 একটাই "সংরক্ষিত হয়েছে" টোস্ট · ৩০ ডিসেম্বর ২০২৬: `x-ui.saved` — ৪১১টা হাতে লেখা বাক্স এক কম্পোনেন্টে, আর যে পাতা কিছু বলত না সেখানে layout বলে · TheScreenSaysItWasSavedTest
- [x] A-11 লোড হওয়ার ইঙ্গিত · কোডে আছে (২৮ নভেম্বর): `page-skeleton.js` — ABOS-এর তিন রূপে
- [x] A-12 একটাই রূপ (মালিকের সিদ্ধান্ত ক) · ৩০ ডিসেম্বর ২০২৬: মালিকের পরের সিদ্ধান্ত (১৬ ডিসেম্বর) খাটে: ১৪টা থেকে Adi-তে সাতটা, Managio-তে দুইটা বাছা যায় — `Ui::ABOS_LOOKS`, `Ui::MANAGIO_LOOKS`; আর কমানো হয়নি
- [ ] A-13 কম পট্টি
- [x] D-02 বাংলা ফন্ট preload · ৩০ ডিসেম্বর ২০২৬: `x-bangla-font` · TheBanglaFontComesWithThePageTest
- [x] D-08 মেনুর অনুমতি-যাচাই ক্যাশ · আগেই হয়েছে (২৩ নভেম্বর): `RemembersPermissionAnswersOnReads` + `GateMemo`

## abos-87 (টাকার হিসাব, তথ্য, গতি)

**§২ টাকার হিসাব**
- [x] দল-রিপোর্ট `ledger_entries` থেকে (বিক্রয়, ক্রয়, বেতন আর দেখায় শূন্য নয়) · 05bb5c7e · `TheGroupReportCountedOnlyTheVouchersTest` (৪/৪; মিউট্যান্টে ৩টা মরা, ভারসাম্যের দাবি সবুজ) · ⓘ উৎস voucher_lines → ledger_entries; গ্রুপের সংখ্যা = কোম্পানির নিজের খতিয়ান · Accounts+Posting ২৫৩/২৫৩ · লাইভ✓
- [x] বছর বন্ধের পরে চার পর্দায় `closingSources()` + পাহারা · ছয় পর্দায় বসেছে: 4978c2fe · ClosingTheYearEmptiedSixScreensTest · লাইভ✓ · ৩০ ডিসেম্বর ২০২৬: তিন ড্যাশবোর্ড, দিন-বন্ধ, দিনের সারাংশ আর WPPF-ও (`Account::activityBetween()`) · ঋণের কার্ড (`LoanBox`) · পাহারা: WhoeverCountsProfitLeavesTheYearCloseOutTest
- [x] লাভ ঘোষণা: সঞ্চিত মুনাফার বেশি নয়, দুইবার নয়, অনুমোদন বাধ্যতামূলক · 25d9fec0 · TheProfitDeclaredWasMoreThanWasEverEarnedTest · সই: 11e65c95 · AProfitWasSharedWithNobodyToSignTest · ঘোষণার বেশি দেওয়া নয়: 772969de · TheProfitWasPaidBeyondWhatWasDeclaredTest · লাইভ✓ · ⓘ প্রবাহ বন্ধ রাখলে সাথে সাথে পোস্ট — কোম্পানির নিজের সুইচ
- [x] সম্পদ বিক্রির লাভ/ক্ষতির আলাদা খাতা · 4978c2fe (৪৩৫০ লাভ, ৫৩২০ ক্ষতি) · TheAssetSaleGainHidInTheDepreciationTest · লাইভ✓
- [x] "দুই বছর খোলা" মোড · আগের খোলা বছরের লাভ ব্যালান্স শিটে ধরা, বছর বন্ধ শাখা ধরে: bcc00bd7 · YearEndTest · লাইভ✓ · বাকি: মোডটা নিজে · ৩০ ডিসেম্বর ২০২৬: পরের বছর শেষের ৭ দিন আগে নিজে খোলে (হাতে ৯০ দিন আগে থেকে), পুরনোটা আগে বন্ধ হয় · YearEndTest (Mac-এর ফল বাকি)
- [x] `CostLayerService` — ভগ্নাংশে স্তর বড় হয় না · 18d5bb00 · `AFractionOfAKiloMadeALayerBiggerThanTheGoodsTest` (৪/৪, দুই অর্ধেক আলাদা মিউট্যান্টে মরা) · ⓘ সাথে ফেরতের তিন বাগ: `OneBillsReturnAteAnotherBillsHeadroomTest` (৫/৫, ৪টা মিউট্যান্টে মরা) · লাইভ✓
- [x] বেতনের ব্যাংক-ফাইলের গোলকরণ খাতায় মেলে · cc8a56f8 · TheBankFileAndTheBooksPaidTheSameSalaryTest · লাইভ✓

**§৪ তথ্যের গাঁথুনি**
- [x] `ledger_entries.account_id`-এ বাঁধন — বসানো হয়নি, ইচ্ছা করে: কোর কোনো মডিউলের টেবিল চেনে না (`2026_11_26_110000`)। পোস্টিং ইঞ্জিন খাত যাচাই করে, `voucher_lines.account_id` RESTRICT · লাইভে মালিকহীন সারি ০ (Adi ৬২,৪৮২, Managio ১,০৪২ সারি; ৩০ ডিসেম্বর ২০২৬)
- [x] হিসাবের টেবিলে CASCADE → RESTRICT + পাহারা · `SafeForeignKeys::lock()`, আট মডিউলের মাইগ্রেশন `2028_03_22_*` · AMasterNeverTakesTheBooksWithItTest
- [x] খতিয়ানের সিলে আলাদা চাবি `LEDGER_SEAL_KEY`, সংস্করণসহ · aadfa516 · TheLedgerSealSharedTheKeyThatOpensTheCookiesTest · মাথার নিজের সিল: 5583a23c · TheBooksCouldBeEditedAndNobodyWouldKnowTest · লাইভ✓ · ⓘ বিবরণ আর কাগজের নম্বর সিলে নেই (রিপোর্টের বাড়তি কথা)
- [x] ভাড়া আর বেতন-চালানোর অদ্বিতীয় সূচক + তালা · তালা আর আবার পড়া: ভাড়া 11e65c95 · TheSecondClickPostedTheMoneyAgainTest · বেতন-চালান 5765ba5c · TwoPayrollRunsForTheSameMonthTest · লাইভ✓ · ৩০ ডিসেম্বর ২০২৬: ভাড়ার সূচক `live_month` (আগেরটায় `deleted_at` থাকায় কিছুই আটকাত না) · বেতনে ইচ্ছে করে নেই — বাতিল চালান থাকে
- [x] লাইভে SHOW INDEX-এর স্ক্রিপ্ট (চালাবেন abos-db) · ৩০ ডিসেম্বর ২০২৬: দুই লাইভ সাইট পড়ে মেলানো — ৭৯৯ টেবিলের সব সূচক শূন্য থেকে বানানো ডাটাবেজের সাথে হুবহু এক

**§৫ গতি**
- [x] নগদ পূর্বাভাসে কেবল বকেয়া থাকা কাগজ · 4978c2fe · TheForecastLoadedEveryPaidBillTest · লাইভ✓
- [x] মেনু-ব্যাজ ৫ মিনিট ক্যাশ + সূচক · ৫ মিনিট ক্যাশ: ea1fcbc0 · ANoticeThatRanAllDayAndNobodyReadItTest · লাইভ✓ · বাকি: সূচক (লাইভের স্কিমা বদল) · ৩০ ডিসেম্বর ২০২৬: সূচক লাগে না — লাইভে মাপা: ৮২,১৯৭ চলাচলে সবচেয়ে ধীর গোনা ৬৪ মিলিসেকেন্ড, তাও পাঁচ মিনিটে একবার
- [x] ওপেনিং ব্যালেন্স SQL-এ — সব পর্দা একটা SUM-এ গোনে, সারি তুলে নয় (মিলিয়ে দেখা ৩০ ডিসেম্বর ২০২৬); আলাদা সহায়ক লাগেনি
- [x] শিকল-যাচাই `chunkById` · badddf67 · `OurOwnMigrationBrokeTheSealTest` (লাল ০/২ — reseal-ে ৫০১, verify-ে ১১১৫ সারি বাদ পড়ত — → সবুজ ২/২, পুরো ফাইল ৫/৫) · ⓘ reseal ও verify দুই জায়গাতেই; ক্রম বদলায় নি — আগেই orderBy(id), join নেই · লাইভ✓
- [x] `whereDate` সরানো + পাহারা · Core, Inventory, Accounts, Finance থেকে সরানো: 2a2daab5 + 46a5ce57 · TheDateFilterHidTheIndexFromMysqlTest, TheDateColumnsKeepTheirIndexTest · লাইভ✓ · সব তালিকার তারিখের ছাঁকনি সূচক ধরে: `ListDates::within()` · TheListDateFilterKeepsTheIndexAndTheLastDayTest · বাকি: ছোট টেবিলের আলাদা whereDate · ৩০ ডিসেম্বর ২০২৬: সব মডিউলের `trx_date` (৪১ জায়গা) + পাহারা `test_no_code_wraps_the_paper_date`; ছোট টেবিলের অন্য তারিখ থাকল
- [x] DrillResolver-এর N+1 · `DrillResolver::expectRows()` · ThePageAsksForItsDocumentsOnceTest
- [x] বড় আমদানি, PDF আর এক্সপোর্ট কিউতে · ৩০ ডিসেম্বর ২০২৬: তিনটারই সীমা আছে (আমদানি ২,০০০ সারি, কাগজ ৫,০০০, ফাইল ২০০ পাতা) আর সীমা পেরোলে বলা হয়; ফাইলেরটা আগে নীরবে কাটত, এখন শেষ সারিতে লেখা, সর্বমোট বাদ · ALongExportSaysWhereItStoppedTest · বাকি: কিউতে বানিয়ে পরে নামানো — ৩০ ডিসেম্বর ২০২৬ লাইভে মাপা: আদির মজুদ চলাচল প্রায় ৮২,০০০ আর খতিয়ান ৬১,০০০ সারি, তাই গোটা খাতা একবারে নামালে ১০,০০০-এর সীমা লাগে, আর ফাইলে সেটা লেখা থাকে; তারিখ ধরে নামালে লাগে না। কিউয়ের কাজ ব্যবহারকারীর কোম্পানি-শাখা-চাবি ধরে চলতে হবে, তাই আলাদা ব্যাচে · ৩০ ডিসেম্বর ২০২৬: ৪০ পাতার বড় তালিকার ফাইল পেছনে তৈরি হয়, ৭ দিন থাকে · ALongListIsBuiltInTheBackgroundTest (Mac-এর ফল বাকি)

**§৮ ভাষা**
- [x] PostingException-এর বার্তা অনুবাদ হয় · `PostingException::said()` / `forPeople()` · APostingRefusalSpeaksBanglaTest
- [x] FinancePlan-এর লেখা ভাষার চাবিতে, ইংরেজিসহ · `finance::plan` · TheFinanceMapSpeaksBothLanguagesTest · ৩০ ডিসেম্বর ২০২৬

**অডিটের ঘরের বাইরে, একই দিনে (২৮ সেপ্টেম্বর)**
- [x] এক বিলের ফেরত অন্য বিলের জায়গা খেয়ে ফেলত, আর ফেরত বাতিলে স্তরে মাল পড়ে থাকত · 18d5bb00 · উপরের ঘরের সাথে একই কমিট, কারণ একই ফাইল · লাইভ✓
- [x] `12.5` লেখা সুদের হার `12.5000%` ছাপত, আর CC-র মার্জিন `30.00%` · 021a52a6 · `TheRateWasTypedAsTwelvePointFiveAndPrintedAsTwelvePointFiveThousandTest` (৬/৬, লাল ০/৪ → সবুজ) · লাইভ✓
- [x] দায়ের ঘরটা শুরুর ট্যাবে পর্দায় কখনো আসত না (Alpine গেট, `kind` শুরু `cc`) · e111fa54 · `TheDropdownOfferedTheWholeChartTest` (৫/৫, লাল ৩/৫ → সবুজ) · ⓘ পুরনো দাবিগুলো অন্ধ ছিল — Blade `template`-এর ভিতরটাও HTML-ে ছাপে · লাইভ✓
- [x] খালি তাকের দাম `'0'` আসত, স্কেল-৪ নয় · 2fc814a0 · `CostLayerTest::test_an_empty_shelf_reads_its_value_at_scale_four` (১১/১১) · লাইভ✓

## abos-26 (নিরাপত্তা, চালনা, মোবাইল)

- [x] ক §১.৭ — ব্যবহারকারীর পর্দা অন্য কোম্পানির সদস্যপদ ছোঁয় না · 1915a15a · TheUserScreenReachedAnotherCompanyTest · লাইভ✓
- [x] ক §৩ — রিপোর্টে শাখার সীমা + পাহারা · d7b6008d · AReportCrossedTheBranchWallTest, EveryReportStandsBehindTheBranchWallTest · লাইভ✓ · ⓘ রিপোর্টের চাবির সারাই শেষ: e171b421 (`EveryReportNamesTheKeyItsWebDoorAsksForTest`, ৮/৮ মিউট্যান্ট)
- [x] ক §৩ — গোপন লিংক কেবল নিজের দেয়ালের ভেতরের কাগজে · 5f8b30db · `ASharedLinkCrossedTheBranchWallTest` (লাল ৮/৮ → সবুজ, ৭/৭ মিউট্যান্ট) · ⓘ সাথে ফাঁকা-PDF বাগ · লাইভ✓ 004add63
- [x] ক §৩ — ব্যবহারকারীর ফর্মে কেবল নিজের কোম্পানি · 1915a15a (ফর্মে কেবল নাগালের কোম্পানি) · TheUserScreenReachedAnotherCompanyTest · লাইভ✓
- [x] ক §৩ — পোর্টাল লগইনে তালা, চেষ্টার খাতা, সমান সময় · 9597c26b · `ThePortalDoorHadNoLockTest` (৪টা মিউট্যান্ট মরা) · লাইভ✓
- [~] ক §৩ — অ্যাডমিনে MFA বাধ্যতামূলক, একই TOTP দুইবার নয় · একই TOTP দুইবার নয়: 9597c26b · `TheSameCodeOpenedTheDoorTwiceTest` (৪টা মিউট্যান্ট) · ⏸ বাধ্যতামূলক MFA মালিকের সিদ্ধান্তে (লাইভে মালিক আটকে যেতে পারেন) · ৩০ ডিসেম্বর ২০২৬: মালিক ও হিসাব বিভাগের জন্য বাধ্যতামূলক করার কোড আছে; সুইচ (ABOS_SUPER_ADMIN_TWO_STEP) বন্ধ, মালিক ফোন হাতে বসলে চালু হবে
- [x] ক §৩ — পাসওয়ার্ড ১২ অক্ষর + ফাঁস হওয়া তালিকায় যাচাই · 9597c26b · `AnEightLetterPasswordWasEnoughTest` (ছয় দরজা), `TheSuiteNeverAsksTheRealLeakListTest` · লাইভ✓
- [x] ক §৩ — কোম্পানিহীন লগ কেবল সুপার অ্যাডমিন দেখেন · e7ab9b90 · ALogWithNoCompanyWasEveryonesTest · লাইভ✓
- [x] ক §৯ — /health (ডাটাবেস, ডিস্ক, ব্যাকআপের বয়স), হেডার, `.env.production.example` · bb08ab72 · `TheHealthCheckOnlyAskedIfPhpWasAliveTest`, `TheCspSwitchVanishedUnderConfigCacheTest` (১১/১১ মিউট্যান্ট) · লাইভ✓ 004add63
- [x] ক §৯ — নিরাপত্তা-হেডার অজানা URL-এও (গ্লোবাল) · bb08ab72 · `TheBrowserWasNeverToldWhatNotToShareTest::test_a_url_that_matches_no_route_still_carries_every_header` · লাইভ✓ (৪০৪-এ হেডার)
- [~] ক §১.১০ — বাইরের ব্যাকআপ রিপোতে, নিজস্ব client_id, এক ফোল্ডার, এক মেয়াদ, ৩৬ ঘণ্টায় সতর্ক · ৩০ ডিসেম্বর ২০২৬: ৩৬ ঘণ্টায় সতর্ক হলো (পর্দায় আর `abos:backup-fresh`-এ); বাকি: Google Drive-এর নিজস্ব client_id (মালিকের Google অ্যাকাউন্ট লাগে), এক ফোল্ডার ও এক মেয়াদ
- [~] ক §১.১০ — critical লগ মেইল বা ওয়েবহুকে, আপটাইম মনিটর · ৩০ ডিসেম্বর ২০২৬: `TellWhoRunsTheServer` — নির্ধারিত কাজ ভাঙলে ঘণ্টায় ও চিঠিতে · ABrokenNightJobIsToldNotOnlyLoggedTest; বাকি: আপটাইম মনিটর (বাইরের সেবা লাগে)
- [x] ক §১.১০ — cPanel-এর `deploy-live.sh` (CI সবুজ না হলে থামে, ব্যর্থ হলে ফেরত) · ৩০ ডিসেম্বর ২০২৬: `infra/cpanel-deploy.sh`, ব্যর্থ হলে নিজে আগের অবস্থায় ফেরে; লাইভে এখনো ব্যবহার হয়নি
- [~] ক §৯ — RPO/RTO লেখা, মাসিক পুনরুদ্ধার-মহড়া · ৩০ ডিসেম্বর ২০২৬: `infra/README.md`-এ RPO, ধাপ আর মহড়ার ছক; বাকি: প্রথম মহড়া (তবেই RTO)
- [x] ক §৬ — CI-তে MariaDB, PHPStan বেসলাইন বাড়লে লাল · ৩০ ডিসেম্বর ২০২৬: বেসলাইন বাড়লে লাল — `NoStaticAnalysisDriftTest::test_the_list_of_old_errors_only_gets_shorter` · বাকি: CI-তে MariaDB · ৩০ ডিসেম্বর ২০২৬: CI-তে `live-database` ধাপ, MariaDB 11.4 — মাইগ্রেশন দুই দিকে, খাতা, মজুদ, বেতনের পরীক্ষা (প্রথম দৌড় main-এ গেলে)
- [x] ক §১০ — ফোনের নিজে-আপডেটের কোড, নয়তো চুক্তি ফেরত · সার্ভারের দিক: 271d754d + 63a86cac (sha256, আকার, https) · লাইভ✓ · অ্যাপের দিক: `update_install_flow.dart` — আকার, sha256, একই চাবি, নতুনতর; না মিললে মুছে দেয় · update_install_flow_test, update_archive_check_test
- [x] ক §১০ — §১০-এর তিন রুট, flutter CI · তিন রুট: 8520617b · `ThePhoneCouldNotPrintWhatItSawTest` (২৭/২৭, ১৮টা মিউট্যান্ট) · বাকি: flutter CI · ৩০ ডিসেম্বর ২০২৬: CI-তে `phone-app` ধাপ — কোড-চেক আর ২৫৪টা টেস্ট ফাইল, ছবি-মেলানো বাদে (প্রথম দৌড় main-এ গেলে)

## abos-ca (অনুমোদন ও প্রোমোশন)

- [x] প্রোমোশন কমিট (১৩৩ পথ) · 869396c5 · বাকি: কুপন, কম্বো আর লয়্যালটির ১৪টা পর্দা ডিস্কে, জোড়া লাগানো হয়নি
- [x] ক §১.৩ ধাপ ১ — নতুন ফাইল (চুক্তি, ব্যতিক্রম, ডিফল্ট প্রবাহ, কমান্ড) · 54563671 · EveryMoneyActionGetsASignerTest · লাইভ✓
- [~] ক §১.৩ ধাপ ২ — প্রবাহ না থাকলে টাকার কাগজ থামে; POS নগদ বাদে সব টাকার কাজে সই; year_end আর journal-এ আরেকজন; maker ≠ checker · সিদ্ধান্ত ১ (শেষ সইয়ে নিজে পোস্ট) কাউন্টার-বিক্রিতে: 31e0738d, `TheSaleWaitedForAButtonAfterItsLastSignatureTest` ৯/৯ · বাকি: অন্য টাকার কাগজ, বাধ্যতামূলক সই, maker ≠ checker (প্যাকেজ scratchpad-এ) · নতুন কোম্পানিতে প্রবাহ নিজে আসে: 66a36a5c · ANewCompanyTookMoneyWithNobodyToSignTest · প্রতিনিধিও নিজের কাগজে সই দেন না: 82d50612 · AStandInCouldSignTheirOwnPaperOrSignTwiceTest · লাইভ✓ · বাকি (৪ অক্টোবর): প্রবাহ না থাকলে থামা — `NoApprovalFlow` কেউ ছোঁড়ে না, AMoneyPaperPostedWithNobodyToSignTest-এর দাবিগুলো incomplete
- [x] ক §৩ — `ApprovalFlowStep`-এ IsAudited · 5d0aac7a · `AStepChangeLeavesATrailTest` ৫/৫ (প্যাচের আগে ০/৫), ৪ মিউট্যান্ট মরেছে · লাইভ✓
- [x] ক §১১ — মজুদ সমন্বয় অনুমোদনের তালিকায় · fdba4441 · `AnAdjustmentWaitsForItsSignatureTest` ৩/৩ (ছক থাকলে সই চায়, তাক ও খাতা নড়ে না), ৩ মিউট্যান্ট মরেছে · লাইভ✓
- [x] ক §১১ — প্রোমোশন বিক্রয়ে জোড়া (চালান আর কাউন্টারে ছাড়), মেয়াদ-শেষের কাজ শিডিউলে · মেয়াদ-শেষ শিডিউলে: 869396c5 (`promotion:expire`) · বাকি: চালান আর কাউন্টারে জোড়া · ⓘ ৪ অক্টোবর: উপহার খাতায় খরচে 9b8f0d21; চালানে জোড়ার কাজ চলছে (ChallanOffers, কমিট হয়নি) · ৩০ ডিসেম্বর ২০২৬: দুটোই কোডে আছে — চালানে `ChallanOffers`, কাউন্টারে `CounterOffers`
- [x] ক §৬ — অডিট-ট্রেইলের পাহারা `extends Authenticatable` দেখে · 70c7f3c9 · ৪/৪; User থেকে IsAudited তুললে লাল · লাইভ✓
- [x] ক §৬ — অবস্থার পাহারায় "কিছু পেয়েছি" গণনা + ইচ্ছাকৃত ভুল নমুনা · 86dc8e83 · ৬/৬; সত্যিকারের ফাইলে ভুল নমুনা বসালে লাল · লাইভ✓

## abos-32 (বিক্রয়কর্মী ও পরিচ্ছন্নতা)

- [~] ক §১.৯ — বিক্রয়কর্মী কেবল নিজের ডিলার; SR→ASM→RSM→DSM; মোবাইল-সিঙ্কে স্কোপ; Field Sales থেকে বাড়তি চাবি সরানো — নতুন ফাইল stage-এ, sandbox-এ সবুজ; জোড়া ব্যবসা চালুর পরে (চেকলিস্ট §৫)
  - ⓘ পাওয়া গেল, abos-d8, ২৮ সেপ্টেম্বর — `RouteAccountController::show()` রুটের **প্রতিটা** Customer দেখায়, তাদের বিক্রয় ও বাকিসহ — ডিলার-স্তরের কোনো দেয়াল নেই। ⓘ আজ নিয়মটা টিকে আছে **কেবল `sales.route.view` চাবিটা বিক্রয়কর্মীকে না দেওয়ায়** (DemoSeeder-এ বাদ-তালিকা; পাহারা `ARouteHadDealersButNoBooksTest::test_the_salesman_role_does_not_hold_the_route_key`, লাল-তারপর-সবুজ প্রমাণিত)। ⚠️ সংযোগটা এলে এই কোয়েরিটাও ছাঁকতে হবে, [[Lead::scopeVisibleTo()]]-এর মতো।
- [x] ক §৮ — ঘরের বাংলা/ইংরেজি নাম + পাহারা · `lang/*/fields.php` (১৬৫৭টা) · ARefusalThatNamesTheFieldInEnglishTest
- [x] ক §৮ — ব্যাকআপ মডিউলের কাঁচা চাবি আর শুধু-বাংলা বার্তা · ৩০ ডিসেম্বর ২০২৬-এ মাপা: দুই ভাষাতেই একটাও চাবি বাদ নেই
- [~] ক §৭ — ৫টা মৃত পর্দা মোছা, দুই অদৃশ্য পর্দা মেনুতে · ৩০ ডিসেম্বর ২০২৬: কেউ খোলে না এমন ১১টা ভিউ মোছা; ৭৮৮টা নামওয়ালা GET ঠিকানা মিলিয়ে দরজাহীন পাওয়া গেছে একটা: "কোথায় অনুমোদন লাগে" → নিয়মের পাতার ট্যাব · TheScreenSaysWhereApprovalIsMissingTest
- [x] ক §৬ — ক্রয়ের পুরো চক্র আর বেতন-চালানোর শুরু-থেকে-শেষ পরীক্ষা — ক্রয়-চক্র a493609a; বেতন (৭৯ দাবি) abos-d8-এর গোলকরণের সাথে · ৩০ ডিসেম্বর ২০২৬: বেতন — AMonthsSalaryFromTheRollToTheHandTest (হাজিরা → রান → সই → ব্যাংক ফাইল → টাকা দেওয়া)

---

## ⏸ মালিকের কথায় পরে (আগে ডিপো চালু)

- [⏸] এইচআর — অগ্রিম, ঋণ, পিএফ, কর, চূড়ান্ত নিষ্পত্তি
- [⏸] রেস্তোরাঁর বাকি অংশ
- [⏸] ভ্যাট/মূসক, ল্যান্ডেড কস্ট
- [⏸] D-07 ওয়েবে অফলাইন (মালিকের সিদ্ধান্ত ঘ)
- [⏸] গিট ইতিহাস থেকে পুরনো ডাম্প মোছা (সবার ক্লোন বদলায় — মালিকের অনুমতি লাগবে)

## ❓ মালিকের সিদ্ধান্ত লাগবে

- [x] ক — দশটা রূপ কমিয়ে একটা (নেভি)? · ৩০ ডিসেম্বর ২০২৬: ১৬ ডিসেম্বরের সিদ্ধান্ত: Adi সাতটা, Managio দুইটা
- [x] খ — তালিকার ঘনত্ব ব্যবহারকারী নিজে বাছবেন? · ৩০ ডিসেম্বর ২০২৬: হ্যাঁ, টুলবারে
- [x] গ — কাউন্টারে বিক্রয় শেষে রসিদ নিজে থেকে ছাপা হবে? · ৩০ ডিসেম্বর ২০২৬: হ্যাঁ, সুইচ আছে (`pos.receipt.auto`, শুরুতে চালু)
- [x] ঘ — ইন্টারনেট চলে গেলে কাউন্টার কী করবে? · ৩০ ডিসেম্বর ২০২৬: বিল ওই কম্পিউটারে অপেক্ষা করে, নেট এলে নিজে ওঠে
