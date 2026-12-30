# Checklist — রিপোর্ট সেন্টার

> ⭐ মালিকের নির্দেশ, ১ অক্টোবর ২০২৬: *"plan onuzayi sob live e rakho r proyojonio gulo sudu kore dibe baki gulo pore finising tuch e korbo"*।
> মালিক সব মডিউলের রিপোর্টের তালিকা দিয়েছেন (বিক্রয়, ক্রয়, মজুদ, হিসাব-অর্থ, আর বাকি ২১টা)। এখন শুধু "এখনই" ভাগ; বাকিটা পরে।
> ⛔ নীতি: শত শত আলাদা পাতা নয় — প্রতিটা মডিউলে কয়েকটা ইঞ্জিন, একই ছাঁকনি, একই এক্সপোর্ট। প্রতিটা রিপোর্ট শাখার দেয়াল আর অনুমতি মানে। কোনো বাইরের AI নয় — "পূর্বাভাস" মানে নিজের হিসাব (গড়, মৌসুম, অস্বাভাবিকতা)।
> ⛔ মেনুতে "শীঘ্রই আসছে" জাতীয় খালি সারি নয় — যা তৈরি, কেবল সেটাই দেখায়।

## ০. পূর্বশর্ত
- [ ] শাখার দেয়াল — কোডে প্রতিটা রিপোর্টে বসানো · EveryReportStandsBehindTheBranchWallTest; বাকি কেবল লাইভ-হাঁটা (০ ফাঁস)

## ১. এখনই (প্রয়োজনীয়)

### ধাপ ১ — ইঞ্জিনের ভিত
- [x] সব রিপোর্টে একই ছাঁকনি: তারিখ, শাখা, গুদাম, পক্ষ, পণ্য, ব্র্যান্ড, ক্যাটাগরি, বিক্রয়কর্মী, এরিয়া/রুট, অবস্থা — যে রিপোর্টের সারিতে যেটা আছে · ADrawnFilterBoxThatChangesNothingTest, TheReportsNarrowByWhoAndWhatTheyShowTest
- [x] ছাঁকনি সংরক্ষণ / প্রিয় · ASavedViewBringsTheFiltersBackTest
- [x] রিপোর্ট সেন্টারের কাঠামো — মডিউল ধরে ভাগ, কেবল তৈরি রিপোর্ট · TheReportCenterShowsOnlyWhatOpensTest
- [x] মানচিত্রের ইঞ্জিন (মালিক, ১ অক্টোবর: "ফিন্যান্স মানচিত্রের মতো সব জায়গায়") — একটাই ইঞ্জিন; তৈরি হলে নিজে থেকে লিংক, নইলে "বাকি" (কেবল মালিক/অ্যাডমিন দেখেন); প্রথম মানচিত্র রিপোর্ট সেন্টার, তারপর ফিন্যান্স ইঞ্জিনে, বাকি মডিউল পরে · OneMapEngineDrawsEveryMapTest

### ধাপ ২ — মালিকের পাতা
- [x] নির্বাহী পাতা: শাখা পাশাপাশি — বিক্রি, লাভ, টাকা, পাওনা, দেনা, মজুদের মূল্য ("সব শাখা"-তে) · BranchesSideBySideReport (TheBranchesSideBySideSalesAreNetTest)
- [x] শাখাভিত্তিক লাভ-ক্ষতি · একই রিপোর্ট

### ধাপ ৩ — বিশ্লেষণ ইঞ্জিন (একই ধাঁচে)
- [x] বিক্রয় বিশ্লেষণ: কাস্টমার/পণ্য/ব্র্যান্ড/ক্যাটাগরি/বিক্রয়কর্মী/এরিয়া/রুট/শাখা × দিন/সপ্তাহ/মাস/বছর × পরিমাণ/টাকা/ছাড়/ফেরত/লাভ; বৃদ্ধি %; সেরা/দুর্বল ১০ · SalesAnalysisReport (TheSalesAnalysisAddsUpByWhatYouAskTest)
- [x] ক্রয় বিশ্লেষণ: সরবরাহকারী/পণ্য/ব্র্যান্ড/ক্যাটাগরি/গুদাম/শাখা × সময়; দামের বিশ্লেষণ (শেষ/গড়/কম/বেশি দাম, বৃদ্ধি) · 78793cf4 · ThePurchaseAnalysisAddsUpByWhatYouAskTest
- [x] মজুদের অবস্থা: গুদাম/পণ্য/ক্যাটাগরি/ব্র্যান্ড/লট — হাতে, আটকানো, বসানো বাকি, বেচা যাবে, মূল্য · 21f273da · TheStockPositionAndMovementAddUpTest
- [x] মালের চলাচল: ঢোকা/বেরোনো/স্থানান্তর/সমন্বয় · 21f273da · TheStockPositionAndMovementAddUpTest

### ধাপ ৪ — নিয়ন্ত্রণ
- [x] পাওনার বয়স (০–৩০/৩১–৬০/৬১–৯০/৯০+), আজ/সপ্তাহ/মাসের পাওনা, বাকির সীমার ব্যবহার · TheAgeingChartIsTheAgeingReportTest, TheCollectionsDueSayWhoToVisitTest, TheCreditReportsTellWhoOwesWhatTest
- [x] দেনার বয়স, আজ/সপ্তাহ/মাসের দেনা · TheSupplierAgeingSaysItsOwnTotalTest, ThePaymentsDueSayWhomToPayTest
- [x] টাকার অবস্থা: ক্যাশ/ব্যাংক, চেকের খাতা, আগামী তারিখের চেক, ফেরত চেক · টাকা কার হাতে (accounts.custody) আর চেকের খাতা (TheChequeRegisterSaysWhatIsDueTest)
- [x] মজুদের সতর্কতা: সীমার নিচে, শূন্য/মাইনাস, বেশি জমা · 39ef48d6 · TheStockAlertsNameWhatNeedsAttentionTest
- [x] লট ও মেয়াদ: মেয়াদ শেষ / শেষের পথে, লটের গতিপথ · TheExpiryListSpeaksBengaliTest, TheReportFiltersOnlyTheWebCouldAskTest
- [x] ধীর ও অচল মাল, বছরে কতবার ঘোরে · 39ef48d6 · TheIdleStockIsNamedSlowOrDeadTest
- [x] অনুমোদনের বাকি: কত দিন, কার কাছে আটকে, কে কত দ্রুত · TheApprovalReportsSayWhoIsWaitingTest
- [x] খরচের বিশ্লেষণ: খাত/শাখা/মাস, অস্বাভাবিক বড় খরচ · TheExpenseThatJumpedIsNamedTest

### ধাপ ৫ — মানুষ ও নিরাপত্তা
- [x] হাজিরা (দৈনিক/মাসিক/দেরি/অনুপস্থিত), ছুটির জের · TheHrReportsCountWhatTheHrScreensCountTest
- [x] বেতনের খাতা, কাটা/বোনাস, শাখা ধরে বেতনের খরচ · TheHrReportsCountWhatTheHrScreensCountTest
- [x] নিরাপত্তা: ঢোকা, ব্যর্থ চেষ্টা, অনুমতি/ভূমিকা বদল, মোছা/বদলানো · ঢোকার খাতা আর নিরীক্ষার "বদল ও বাতিল" (ALogWithNoCompanyWasEveryonesTest, TheAuditRegisterNamesWhoChangedWhatTest)
- [x] ব্যাকআপ: সফল/ব্যর্থ, শেষ কবে Drive/ম্যাক মিনিতে, ফেরত-পরীক্ষা · ব্যাকআপের পাতা (AnOldWipeCopyReadAsTheNewestBackupTest)
- [x] কাস্টমার/সরবরাহকারী: নতুন, সক্রিয়/নিষ্ক্রিয়, এরিয়া/রুট ধরে, অনেকদিন কেনেননি · TheSalesAnalysisReportsAgreeWithEachOtherTest, ATileOpensTheRowsItCountedTest

### ধাপ ৬ — খাতা ও নিরীক্ষা
- [x] কাগজের খাতা: বিক্রয় (ইনভয়েস/অর্ডার/সরাসরি/ফেরত), ক্রয় (আদেশ/গ্রহণ/বিল/ফেরত) — অবস্থা, বয়স, আদেশ→গ্রহণ→বিলের মিল · ক্রয়ের অর্ধেক 6206e8f9 (ThePurchaseRegisterShowsEachPaperAndHowFarItGotTest); বিক্রয়ের অর্ধেক — SalesRegisterReports (TheSalesRegisterShowsEachPaperAndHowFarItGotTest)
- [x] গণনা বনাম খাতা, কম-বেশি · 39ef48d6 · TheCountIsSetAgainstTheBookTest
- [x] নিরীক্ষা: কে কোন কাগজ/ভাউচার বদলাল-বাতিল করল, পেছনের তারিখ, মাস বন্ধ খোলা · AuditReports — বদল ও বাতিল, পেছনের তারিখ, মাস বন্ধ-খোলা (TheAuditRegisterNamesWhoChangedWhatTest)
- [x] পার্টির খাতা বনাম মূল খাতা, শাখা-শাখা দেনা-পাওনা · গ্রাহক ও সরবরাহকারীর LedgerCheckReports, BranchDuesReports (TheLedgersAgreeWithTheirControlAndBranchesSettleTest)

## ২. পরে (শেষ ছোঁয়া)
- [x] লক্ষ্য বনাম অর্জন (লক্ষ্য বসানোর পাতা আগে) · target-sales (EverySalesReportOpensPrintsAndChartsTest)
- [x] বাজেট (বাজেট বসানো আগে), পূর্বাভাস (নিজস্ব হিসাবে) · finance.budget.index, finance.forecast.cash, sales_intel.forecast (TheMonthsPlanNowMeetsTheBooksTest, TheForecastIsTwoPlainSumsBesideTheTargetTest)
- [x] প্রমোশন ও অফার (ট্রেড প্রমোশন চালু হলে) · PromotionReports (EveryReportStandsBehindTheBranchWallTest)
- [~] কাগজপত্র, সম্পদ, Governance, Integration/API, CRM-এর যোগাযোগ/অভিযোগ/লিড · ৩০ ডিসেম্বর মিলিয়ে দেখা: DocumentReports, সম্পদের ১০টা রিপোর্ট, AuditReports, CRM-এর পাতাগুলো আছে; Integration-এর পাঠানোর খাতা `platform/integrations`-এ, রিপোর্ট সেন্টারে নয়
- [x] RFQ/কোটেশন/চুক্তি, সরবরাহকারীর পারফরম্যান্স, ফেরতের হার — ⓘ ৩০ ডিসেম্বর: কোটেশনের তুলনা হলো (`purchase.quotation_compare`); চুক্তি বনাম কেনা (`purchase.contract_use`); ফেরতের হার বিক্রয়ে আগে থেকেই, ক্রয় বিশ্লেষণে "ফেরত %"; "কোন কোটেশন নেওয়া হলো" — `purchase.quotation_awards`
- [x] VAT সারাংশ · VatSummaryReport (TheVatSummaryAgreesWithTheBooksTest)

## ৩. অন্য ক্রেতাদের জন্য (চাহিদা এলে)
- উৎপাদন, সার্ভিস ও মেরামত, প্রজেক্ট, রেস্তোরাঁ, ফার্মেসি, ইলেকট্রনিক্স (IMEI/সিরিয়াল), RFID/QR, র‍্যাক/বিন
- ✕ বৈদেশিক মুদ্রা — বাদ (২৫ সেপ্টেম্বর)
