<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

/**
 * ছাড় কেবল কমে — আর কতগুলো আছে, সেটা একটা সংখ্যা হয়ে থাকে।
 *
 * ── ⭐ কেন এটা দরকার, ২২ সেপ্টেম্বর ২০২৬ ─────────────────────────────
 * স্থাপত্যের প্রতিটা পাহারার নিজের একটা ছাড়ের তালিকা আছে, আর প্রতিটা
 * সারি একটা করে **নিয়ম যা আর খাটে না**। ⓘ ওগুলো কেবল বাড়ে, কারণ যোগ
 * করা এক লাইনের কাজ আর সরানো আসল কাজ।
 *
 * ⚠️ একটা তালিকা ছয় কমিটে ১৪ থেকে ২৪ নামে বেড়েছে, আর সেটা কারো চোখে
 * পড়েনি — কারণ **প্রতিটা যোগ আলাদা করে যুক্তিসঙ্গত ছিল**। ⛔ মোট
 * সংখ্যাটা কেউ কোনোদিন দেখেনি, তাই বেড়ে যাওয়াটা কোথাও লাল হয়নি।
 *
 * ── ⓘ কেন গোনাটা হাতে শ্রেণিবদ্ধ, আর সেটাই ঠিক ──────────────────────
 * সব keyed ধ্রুবক ছাড় নয়। ⭐ কিছু **চাহিদা** — মালিক যে ঘরগুলো চেয়েছেন
 * ([[MoneyMovementHasEveryFieldTheOwnerAskedForTest]]), বা যে মডেলগুলো
 * ছাঁকতেই হবে। ⛔ সব একসাথে গুনলে কেউ একটা **চাহিদা যোগ করলে** পাহারাটা
 * লাল হত — অর্থাৎ ভালো কাজ শাস্তি পেত, আর সংখ্যাটা অর্থহীন হত।
 *
 * ⚠️ তাই প্রতিটা তালিকা নিচে নাম ধরে শ্রেণিবদ্ধ, আর **অশ্রেণিবদ্ধ নতুন
 * তালিকা মানেই লাল** — সিদ্ধান্তটা এড়ানো যায় না।
 */
final class EveryExcuseWeGrantedIsCountedTest extends TestCase
{
    /**
     * ছাড় — যে সারিগুলো একটা নিয়মকে পাশ কাটাতে দেয়।
     *
     * @var list<string>
     */
    private const EXCUSES = [
        // ⓘ দেখায়, কিন্তু ইচ্ছা করে গোটা কোম্পানি — শাখার নিয়ম পাশ কাটানো, তাই ছাড় (1847bb6c, গোনা শুরু ৫ অক্টোবর ২০২৬)
        'EveryLedgerReaderSaysWhetherItShowsOrChecksTest::WHOLE_BY_DECISION',
        // ⓘ নিয়মের বাইরে রাখা সারি — তালিকা নয় (1fd5e3ed), যোগ অর্থহীন (9d79fff7), শাখা না-মানা পক্ষের খোঁজ (42ec6cef); গোনা শুরু ৫ অক্টোবর ২০২৬
        'EveryListPageHasTheToolbarTest::NOT_A_LIST',
        // ⓘ যোগফলের পট্টি ছাড়া তালিকা — গ্রাহকের পোর্টাল (নিজের লেআউট), আর পাশের সেশনের অকমিটেড নতুন পাতা (৫ অক্টোবর ২০২৬)
        'EveryListCarriesItsTotalsBarTest::EXEMPT',
        // ⓘ EveryListCarriesItsTotalsBarTest::PENDING এখন খালি (দামের বইয়ের পাতায় পট্টি বসেছে, ৫ অক্টোবর) — খালি ধ্রুবক চাবিওয়ালা
        //   তালিকা হিসেবে চেনা যায় না, তাই এখানে নাম রাখলে "খুঁজে পাওয়া যাচ্ছে না" মিথ্যা লাল (ec, ৬ অক্টোবর ২০২৬)।
        //   আবার সারি বসলে নামটা ফেরান, CEILING-ও সেই মাপে বাড়ান।
        'EveryMoneyListShowsAGrandTotalTest::NOT_A_SUM',
        'EveryPartyListFollowsTheViewedBranchTest::EXCUSED',
        'ACodeMadeFromANameCanComeOutEmptyTest::HANDLED',
        'ASkippedTestReadsAsAPassingOneTest::STEPPING_ASIDE_FOR_NOW',
        // ⓘ AnAuditedModelMustSayWhoseBooksItBelongsToTest::EXEMPT is empty now (20 Dec 2026, -10): every paper line says whose
        //   books it is through BelongsToCompanyThroughParent - an empty constant is not found, so the name is gone
        'EveryAlpineHandlerIsActuallyWiredTest::NOT_WIRED_ON_PURPOSE',
        'EveryChangeableRowRemembersWhoChangedItTest::EXEMPT',
        'EveryListScreenPaginatesTest::STILL_BEING_DONE',
        'EveryMasterNamesItsDuplicateGuardTest::EXEMPT',
        'EveryPolicyRuleIsActuallyReachedTest::REACHED_WITHOUT_A_ROUTE',
        'EveryPortalScreenAsksTheNarrowPathTest::HANDLED',
        // ⓘ EveryExistsRuleNamesItsCompanyTest::NOT_YET এখন খালি (শেষ তিনটাও কোম্পানি ছাঁকে, ২৫ নভেম্বর ২০২৬) — খালি ধ্রুবক চেনা যায় না, তাই নাম নেই
        'EveryRawQueryNamesItsCompanyTest::DECLARED',
        // ⚠️ দেয়াল ছাড়া চলা রিপোর্ট — সারিগুলো কোনো শাখার নয় (অডিট ২৭ সেপ্টেম্বর, §৩)
        'EveryReportStandsBehindTheBranchWallTest::SAME_FOR_EVERYONE',
        'EveryRightWeHandOutStopsSomethingTest::NOT_YET_CHECKED',
        'EveryRouteIsGuardedTest::ANY_SIGNED_IN_USER',
        'EveryRouteIsGuardedTest::CUSTOMER_PORTAL',
        // ⭐ ১৯ ডিসেম্বর ২০২৬ (CO-র "ক-১"): নিজের চাবি মেলানো দরজা, দরজাপ্রতি এক সারি — OPEN_TO_THE_WORLD থেকে api.open.* ৪ আর api.scim.* ৭ উঠে এখানে ১ (−১০)
        //   কমার্স (ক-২, ক-৩): api.commerce.storefront.* ৪ আর ক্রেতার নিজের ১৮টা পথ OPEN_TO_THE_WORLD থেকে উঠে এখানে ২ (−২০)
        //   কমার্স (ক-৫, ক-৬): BuyerAddress, SavedCart, WishlistItem এখন অডিটে (EveryChangeableRowRemembersWhoChangedItTest::EXEMPT −৩);
        //   Storefront-এর ম্যাপ-লিংক আর Reviews-এর গড় তারা float ছাড়া (MoneyIsNeverAFloatTest::FLOAT_IS_DELIBERATE −২)
        //   টোকেন-লিংকের দরজা (CO-র "খ"): এখানে ১ সারি (TokenDoor); মডিউলের রুটগুলো যার যার শাখায় OPEN_TO_THE_WORLD থেকে উঠবে
        'EveryRouteIsGuardedTest::DOORS_THAT_CHECK_THEIR_OWN_KEY',
        'EveryRouteIsGuardedTest::GUARDED_INSIDE_THE_METHOD',
        'EveryRouteIsGuardedTest::OPEN_TO_THE_WORLD',
        'EveryRouteIsGuardedTest::TOKEN_SYNC',
        'EveryUserListAsksWhichCompanyTest::EXEMPT',

        /*
         * ⛔ এটা সত্যিই একটা ছাড়, আর গোনায় আসা উচিত — ২২ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ তিনটা কোয়েরি কোম্পানির ছাঁকনি ছাড়াই চলে, আর তিনটারই কারণ
         * লেখা (ইমেইলের অনন্যতা গোটা ব্যবস্থার, এককালীন টোকেন, আর
         * বাদ-দেওয়ার তালিকা)। ⚠️ কারণ থাকা মানেই ছাড়টা ছাড় নয় — এমন নয়।
         *
         * ⭐ উপরের `EXEMPT` ফাইল ধরে ছাড় দিত, তাই একটা ফাইল = এক সারি।
         * ⓘ এটা কোয়েরি ধরে, তাই তিন — আর সেটাই সৎ: তিনটা আলাদা
         * সিদ্ধান্ত, তিনটা আলাদা সারি, তিনবার গোনা।
         */
        'EveryUserListAsksWhichCompanyTest::EXEMPT_QUERY',
        'MoneyIsNeverAFloatTest::FLOAT_IS_DELIBERATE',
        'MoneyNeverLandsOnAGroupAccountTest::GROUPS_BELONG_HERE',
        'OnlyTheEngineWritesToTheLedgerTest::WRITES_ONLY_THE_SEAL',
        // ⓘ NoDatabaseDumpRidesAlongInACommitTest::FINE উঠে গেছে (৬ ডিসেম্বর ২০২৬) — একমাত্র সারিটা (schema ডাম্প) ২৫ সেপ্টেম্বর
        //   থেকে উপেক্ষায়, কারণটা আর খাটত না; ১টা ছাড় কমল, SI-র চারটা নতুন দরজা/তালিকা (৫ ডিসেম্বর) ছাদ ৫৮১-এর ভিতরে
        'NoIndexNameStandsAtTheEdgeTest::AT_THE_EDGE',
        'NoSensitiveFieldIsPrintedInTheOpenTest::OPEN_ON_PURPOSE',
        'TheBranchWallStandsOnEveryDocumentTest::NO_WALL_ON_PURPOSE',
        // ⓘ +১১ ডিলারের দেয়ালের ছাড় (⛔১৬): বাঁধনটা নিজে, লিড ও সুযোগ (নিজেরটা নিজে দেখা), প্রমোশনের চারটা
        //   যাচাইয়ের সারি, আর চালান-ধরা পাঁচটা লাইন/ঘটনা যা দেয়ালঘেরা কাগজের ভিতর দিয়েই পৌঁছায়
        'EveryDealerPaperStandsBehindTheDealerWallTest::EXCUSED',
        // ⓘ হাতে থাকা কাগজের তালা-দেওয়া আবার-পড়া শাখার দেয়াল দিয়ে — রেস্টুরেন্ট পরে (মালিক, ২১ অক্টোবরের পরে; ১৩ অক্টোবর ২০২৬)
        // ⓘ ARowInHandIsLockedAcrossBranchesTest::EXCUSED খালি হয়ে গেছে (রেস্টুরেন্টের উৎপাদন সারানো) — নাম তোলা, ১৯ ডিসেম্বর ২০২৬
        // ⓘ শাখার ছাপের পাহারার বাইরের প্যারামিটারহীন POST দরজা, প্রতিটা কারণসহ (RCV-0143; ec, ২০ অক্টোবর ২০২৬)
        'EveryNewPaperFormCarriesItsBranchTest::EXCLUDED',
        // ⓘ ACustomerNameAlwaysCarriesItsPlaceTest::NOT_YET এখন খালি (POS-এর গ্রাহক-পিকার nameWithPoint(), ২০ ডিসেম্বর ২০২৬) — খালি ধ্রুবক চেনা যায় না, তাই নাম নেই
        // ⓘ দেনা: ফোনের তালিকা আজও নিজে মোট যোগ করে — ListSummary-তে সরবে, তালিকা কেবল ছোট হয় (cb, ২৪ অক্টোবর ২০২৬)
        'EveryListSummaryAddsDecimalsTest::KNOWN',
        // ⓘ EveryVoucherWaitIsDecidedOnceTest::KNOWN এখন খালি (কাউন্টার আর ভাউচার লেখার পথ দুটোই VoucherApproval-এর উত্তর নেয়, ২০ ডিসেম্বর ২০২৬) — খালি ধ্রুবক চেনা যায় না, তাই নাম নেই
        // ⓘ নিজের কোম্পানি বাছা দরজা যা অতিথির পাতা নয় (কর্মী-লগইন, webhook, পোর্টাল-লগইন, সম্মতি) — প্রতিটা কারণসহ (CO, ba3, ১৯ ডিসেম্বর ২০২৬)
        'AGuestPageThatPicksItsCompanySaysSoTest::NOT_A_GUEST_PAGE',
        // ⓘ বিউটির ছাপা কাগজ (সার্টিফিকেট, কমিশন, রয়্যালটি…) নিজের inline style রাখে — প্রতিটা কারণসহ (CO, ba5, ১৯ ডিসেম্বর ২০২৬)
        'EveryBeautyFormAndPageFollowsTheHouseRulesTest::PAPERS',
        // ⓘ কমার্সের একই ছাঁচের ছাড় (fe/commerce-on-int, ১৯ ডিসেম্বর ২০২৬)
        'EveryCommerceFormAndPageFollowsTheHouseRulesTest::PAPERS',
        'EveryCrmFormAndPageFollowsTheHouseRulesTest::PAPERS',
        'EveryCrmListHasItsFilterBarAndActionMenuTest::PAPERS',
        // ⓘ সার্ভিসের ছাপা কাগজ আর গ্রাহকের পাতা — অ্যাপের ছাঁচের বাইরে (২২ ডিসেম্বর ২০২৬ গোনায় এল)
        'EveryServiceFormAndPageFollowsTheHouseRulesTest::PAPERS',
        'EveryServiceListHasItsFilterBarAndActionMenuTest::PAPERS',
        'EveryCommerceListHasItsFilterBarAndActionMenuTest::PAPERS',
        'EveryBeautyListHasItsFilterBarAndActionMenuTest::PAPERS',
        // ⓘ ARowInHandIsLockedAcrossBranchesTest::NOT_YET ছিল অস্থায়ী (২৪ সারি) — ১৩ অক্টোবর ২০২৬-এই খালি হয়ে উঠে গেছে, ছাদ ৩৯৩ → ৩৬৯
        // ⓘ ThePortalDoesNotCallThemDealersAgainTest::ALLOWED এখন খালি (পাহারা কেবল দেখা লেখা গোনে, ৬ অক্টোবর ২০২৬) —
        //   খালি ধ্রুবক চেনা যায় না, তাই নাম সরানো আর CEILING থেকে তার ৩টা সারি বাদ
    ];

    /**
     * চাহিদা ও তথ্য — এগুলো ছাড় নয়, তাই গোনায় নেই।
     *
     * ⓘ `NOT_REALLY_A_LIST`-এর ২৬টা সারি **গঠনগত**, অলসতা নয় — একটাই
     * POST-ওয়ালা ফর্ম, গাছ, দেয়ালে ঝোলানো বোর্ড, আর স্থির সংখ্যার
     * তালিকা (বারোটা মাস, দশটা নীতি)। ⚠️ পাতা ভাগ করলে ভরা ঘর হারাত।
     * ⛔ ২৭তম সারিটা (`finance.hand_loan.index`) সরিয়ে
     * `STILL_BEING_DONE`-এ নেওয়া হয়েছে: ওর সারি **ব্যবসার সাথে বাড়ে**,
     * আর যোগফলটা আলাদা কোয়েরিতে নিলেই পাতা ভাগ করা যায়।
     *
     * ⓘ `NO_COMPANY_COLUMN` একটা **তথ্য**: ঐ টেবিলগুলোয় কোম্পানির ঘর
     * সত্যিই নেই, আর সেটা কমানো যায় না। ⚠️ `AS_SHIPPED` একটা ভিত্তিরেখা,
     * আর বাকি দুইটা মালিকের চাওয়া — ওগুলো **বাড়াই উচিত**।
     *
     * @var list<string>
     */
    private const NOT_EXCUSES = [
        // ⓘ চাহিদা, ছাড় নয়: প্রতিটা দরজার স্ক্রিপ্টে `_branch` **থাকতেই হবে**, পাহারাটা সেটাই দেখে (২ জানুয়ারি ২০২৭)
        'AScriptThatPostsANewRecordSendsItsBranchTest::POSTED_BY',
        // ⓘ ছাড় নয়, পরীক্ষার ইনপুট: প্রতিটা ট্যাব এই ছাঁকনিগুলো বসিয়ে খোলা হয় — কোনো পাতা এখানে নাম লিখিয়ে বাদ পড়ে না (৩১ ডিসেম্বর ২০২৬)
        'EveryTabOfAListOpensWithAndWithoutFiltersTest::FILTERS',
        // ⓘ চাহিদা, ছাড় নয়: নিজের আঁকা ছাঁকনির ঘরটা পাতার GET ফর্মে **থাকতেই হবে**, পাহারাটা সেটাই দেখে (৩০ ডিসেম্বর ২০২৬)
        'EveryListPageHasTheFilterBarTest::DRAWS_ITS_OWN',
        // ⓘ গঠনগত, `NOT_REALLY_A_LIST`-এর মতো: ভরার ছক, সুইচ, সেটিং, গ্যালারি — খুঁজে দেখার তালিকা নয়
        'EveryListPageHasTheFilterBarTest::NOT_A_LIST',
        // ⓘ একই সীমা, পাতা-ভাগ ছাড়া ছকে: ভরার ফর্ম, সেটিংয়ের সুইচ, এক নজরের হিসাব — খুঁজে দেখার তালিকা নয় (৩১ ডিসেম্বর ২০২৬; যেগুলো
        //   সত্যিই তালিকা ছিল — দামের দুই ইতিহাস, গুদামের জায়গা, সই-অপেক্ষার নোটিশ — সেগুলোয় ছাঁকনি বসেছে)। বার বসলে নামটা নামাতেই হয়।
        'EveryListPageHasTheFilterBarTest::TABLE_NOT_A_LIST',
        // ⓘ নিয়মের সীমা, ছাড় নয়: মূল সারির নিজের সেটিংস (ঠিকানা, পছন্দ, দামের তালিকার সারি) সাথে যাওয়াই ঠিক আচরণ; টাকা, মজুদ বা
        //   অনুমোদনের টেবিল এখানে বসে না, আর তালিকার বাইরের প্রতিটা নতুন CASCADE লাল হয় (৩০ ডিসেম্বর ২০২৬)
        'AMasterNeverTakesTheBooksWithItTest::SETTINGS_ONLY',
        // ⓘ চাহিদা, ছাড় নয়: কে চেয়েছেন, কে অনুমোদন দিয়েছেন — এই চাবিগুলো **থাকতেই হবে**, আর মানুষের সারির সাথে মুছে যাওয়া চলবে না (৩০ ডিসেম্বর ২০২৬)
        'AMasterNeverTakesTheBooksWithItTest::WHO_DID_IT',
        // ⓘ চাহিদা, ছাড় নয়: এই তালিকাগুলোর সারিতে মেনু **থাকতেই হবে** (৩০ ডিসেম্বর ২০২৬)
        'EveryPaperRowOffersItsMenuTest::LISTS',
        // ⓘ চাহিদা, ছাড় নয়: কোম্পানি চেনার আগের api দরজা (লগইন, টোকেন নবায়ন, পাসকি, অ্যাপের সংস্করণ/ক্র্যাশ, কল-সার্ভারের খবর) — লগইনের
        //   আগে কোনো কোম্পানিই থাকে না, তাই এটা নিয়মের সীমা, পাশ কাটানো নয়; তালিকার বাইরের প্রতিটা অতিথি দরজায় পাহারা লাগে (২২ ডিসেম্বর ২০২৬)
        'EveryGuestApiDoorIsGuardedTest::NO_COMPANY',
        // ⓘ চাহিদা, ছাড় নয়: CSP-Alpine-এর পার্সার যা পড়তে পারে না তার তালিকা — নাম মানে **নিষেধ**, পাশ কাটানো নয় (১৩ ডিসেম্বর ২০২৬)
        'NoAlpineBindingReachesPastTheCspParserTest::KINDS',
        // ⓘ চাহিদা, ছাড় নয়: নকল রূপের নিজের CSS ফাইল → তার চাবি; এখানে নাম মানে ফাইলটার প্রতিটা নিয়ম কেবল সেই রূপে খাটার **পাহারা** (ABOS-এর
        //   তিন রূপের দেয়াল, ৩০ নভেম্বর ২০২৬)
        'TheThreeAbosLooksStayAsTheyAreTest::COPIED_CSS',
        // ⓘ নিজের ছাদ, পাহারার ভিতরেই (রিপোর্ট ১৩৪, কলাম ৪৫২; কেবল কমে) — পুরনো দেনার বিশাল তালিকা সাধারণ ছাদে নয় (fe, ২৪ অক্টোবর ২০২৬)
        'EveryReportFigureOpensItsSourceTest::KNOWN',
        // ⓘ উল্টো দিকের তালিকা: এখানে নাম মানে ডিলারের দেয়ালে আটকানো বিক্রয়কর্মীর কাছে রিপোর্টটা **বন্ধ** (⛔১৬, ৬ অক্টোবর ২০২৬)
        'EveryDealerPaperStandsBehindTheDealerWallTest::REFUSED_TO_THE_WALLED',
        // ⓘ তথ্য: গ্রাহকের নাম আছে, কিন্তু দেখানো নয় — ফর্মের ঘরের মান, স্ক্রিন-রিডারের বোতামের নাম, নিজের পাতা/পোর্টাল (১৯ অক্টোবর ২০২৬)
        'ACustomerNameAlwaysCarriesItsPlaceTest::NOT_A_DISPLAY',
        // ⓘ চাহিদা: অন্য কোম্পানিতে ঢোকার প্রতিটা দরজা তালিকায় থাকতে হবে, আর বেশিরভাগ নিজেই canInCompany() ডাকে (৫ অক্টোবর ২০২৬)
        'EveryDoorIntoAnotherCompanyAsksTheKeyThereTest::DOORS',
        // ⓘ চাহিদা: খাতা পড়া প্রতিটা ফাইল দেখায় নাকি যাচাই করে (শাখা-দেখা, ২৯ সেপ্টেম্বর ২০২৬)
        'EveryLedgerReaderSaysWhetherItShowsOrChecksTest::SHOWS',
        'EveryLedgerReaderSaysWhetherItShowsOrChecksTest::CHECKS',
        // ⓘ উল্টো দিকের তালিকা: এখানে নাম মানে শাখায় আটকানো মানুষের কাছে রিপোর্টটা **বন্ধ** (অডিট ২৭ সেপ্টেম্বর, §৩)
        'EveryReportStandsBehindTheBranchWallTest::REFUSED',
        // ⓘ চাহিদা: চালান পাকা করার প্রতিটা ডাক আর তার দরজা — ছাড় নয়, যা থাকতেই হবে (ধাপ ৫)
        'EveryChallanConfirmAsksHowTheGoodsTravelTest::KNOWN',
        'EveryListScreenPaginatesTest::NOT_REALLY_A_LIST',
        'EveryRawQueryNamesItsCompanyTest::NO_COMPANY_COLUMN',
        // ⓘ চাহিদা: মালিকের বাদ দেওয়া শব্দ — পর্দার লেখায় থাকতেই পারবে না; ছাড় নয়, নিষেধের তালিকা (web-terms, fe ২১ অক্টোবর ২০২৬)
        'TheOwnersWordsAreTheOnlyWordsTest::RETIRED',
        // ⓘ চাহিদা: অনুমোদন মডিউলের নিষেধের শব্দ (দফা ১৫) — ছাড় নয়
        'TheOwnersWordsAreTheOnlyWordsTest::APPROVAL_ONLY',
        'EveryUserListAsksWhichCompanyTest::MUST_ASK',
        'MoneyMovementHasEveryFieldTheOwnerAskedForTest::FIELDS',
        'TheOtherNineLooksWereNotTouchedTest::AS_SHIPPED',

        /*
         * ⭐ এটা ছাড় নয়, তার উল্টো — ২২ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ তালিকাটা বলে **কোন সহায়কগুলো ভাষা ধরে ঘর বদলায়**
         * (`productName()`, `warehouseName()` …), আর প্রতিটা নাম
         * পাহারাটাকে আরও একটা জায়গা দেখতে বলে।
         *
         * ⚠️ নাম মুছলে পাহারা **কম** দেখে, বেশি নয় — তাই ছাড়ের
         * ছাদে গোনা হলে সংখ্যাটা উল্টো কথা বলত: চোখ বাড়ানোকে
         * "আরেকটা অজুহাত" হিসেবে লিখত।
         *
         * ⓘ আর তালিকাটার নিজের পাহারা আছে — ঐ ফাইলের শেষ দাবিটা
         * গোনে সহায়কগুলো সত্যিই কোডে আছে কি না।
         */
        'EveryGroupedReportGroupsByWhatItSelectsTest::BILINGUAL',

        /*
         * ⭐ এটা ছাড় নয়, তার উল্টো — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ তালিকাটা বলে **কোন কাজগুলোতে টাকা নড়ে** (পরিশোধ,
         * উত্তোলন, আদায়, বছর বন্ধ …), আর প্রতিটা নাম
         * [[EveryModuleSaysWhereMoneyMovesTest]]-কে আরও একটা জায়গা
         * মিলিয়ে দেখতে বলে।
         *
         * ⚠️ নাম মুছলে পাহারা **কম** দেখে, বেশি নয় — তাই ছাড়ের
         * ছাদে গোনা হলে সংখ্যাটা উল্টো কথা বলত।
         *
         * ⓘ আর তালিকাটা হাতে লেখা ইচ্ছাকৃত: রেজিস্ট্রি থেকে
         * পড়লে দাবিটা নিজেকেই মেলাত ([[never-supply-the-name-yourself]])।
         */
        'EveryModuleSaysWhereMoneyMovesTest::MONEY',

        /*
         * ⭐ এটাও ছাড় নয় — ২২ সেপ্টেম্বর ২০২৬।
         *
         * [[OnlyTheEngineWritesToTheLedgerTest]] বলে খতিয়ানে লেখে
         * কেবল ইঞ্জিন। `THE_ENGINE` সেই ইঞ্জিনের **নাম**।
         *
         * ⛔ নামটা মুছলে পাহারা শক্ত হয় না — সে নিজের
         * নকশার বিরুদ্ধেই লাল হয়, আর কাউকে ফেরত বসাতে হয়।
         * ⓘ তার লেখাগুলো ওই পরীক্ষার **নিয়ন্ত্রণ সারি**ও।
         *
         * ⚠️ আসল ছাড়টা আলাদা তালিকায় — `WRITES_ONLY_THE_SEAL`,
         * আর সেটা উপরে গোনা হয়েছে।
         */
        'OnlyTheEngineWritesToTheLedgerTest::THE_ENGINE',
    ];

    /**
     * আজকের বাস্তবতা — ২২ সেপ্টেম্বর ২০২৬-এ মেপে বসানো।
     *
     * ⭐ মালিকের ratchet নিয়ম: **কেবল কমবে**। বাড়াতে হলে এই লাইনটা
     * বদলাতে হয়, আর সেটা একটা সিদ্ধান্ত যা কমিটে চোখে পড়ে।
     */
    /*
     * ── ⚠️ ২৪০ → ২৪৬, ২৯ সেপ্টেম্বর ২০২৬ ─────────────────────────────
     * ছয়টা সারি আগেই কমিট হয়ে গিয়েছিল, ছাদ না বদলে — তাই পাহারা লাল ছিল।
     * ⓘ মাপা, git ref ধরে প্রতিটা তালিকা (23faba74-এ ২৩৭ → HEAD-এ ২৪৬):
     *
     *   +২  EveryRouteIsGuardedTest::OPEN_TO_THE_WORLD
     *       `health` (bb08ab72) — বাইরের নজরদারি লগইন ছাড়াই ডাকে;
     *       `api.app.version` (271d754d) — ফোন লগইনের আগেই জানতে চায় সে পুরনো কি না।
     *       ব্যবসার ডেটা দেয় না কোনোটাই। সরানো যায় না।
     *   +৬  EveryRouteIsGuardedTest::TOKEN_SYNC
     *       `api.dashboard.today` (c83f34b3), `api.reports.index` (84e2fa6b) —
     *       প্রতিটা ঘর/সারি নিজের চাবি দেখে; এক দরজা-চাবি বসালে একটা ঘরের
     *       চাবিওয়ালাও আটকাতেন। সরানো যায় না।
     *       `api.reports.show` (84e2fa6b), `api.reports.export`,
     *       `api.documents.pdf`, `api.documents.papers` (8520617b) — পাহারা
     *       আছে, পদ্ধতির ভেতরে `abort_unless`-এ, গার্ডের চেনা আকারে নয়।
     *       ⏳ **চালুর পরে Gate/policy-তে সরানো হবে** (`authorize()`), তখন
     *       এই চারটা তালিকা থেকে ওঠে আর ছাদ ৪ কমে। ⓘ ফাঁক নেই, মাপা: চারটা
     *       দরজাতেই একই মানুষ চাবি ছাড়া ৪০৩, চাবিসহ ২০০
     *       (TheReportsNeverReachedThePhoneTest, ThePhoneCouldNotPrintWhatItSawTest),
     *       আর `abort_unless` লাইনটা সরালে চারটা দাবিই লাল।
     *   +১  EveryRawQueryNamesItsCompanyTest::DECLARED
     *       `InterCompanyService.php` (22b21c44) — কারণ ওখানেই লেখা।
     *   −৩  EveryChangeableRowRemembersWhoChangedItTest::EXEMPT
     *       (3179e390, 5d0aac7a, 70c7f3c9) — তিনটা মডেল নিরীক্ষায় ফিরেছে।
     *
     * ⚠️ নয়টা নতুন সারির আটটা abos-26/8f-এর নিজের, ঘোষণা ছাড়া বসানো —
     * ratchet ঠিক এটাই ধরতে বানানো।
     */
    /*
     * ── ⚠️ ২৩৭ → ২৪০, ২৮ সেপ্টেম্বর ২০২৬ ─────────────────────────────
     * তিনটা সারি: `EveryReportStandsBehindTheBranchWallTest::SAME_FOR_EVERYONE`
     * — অফারের তালিকা আর নোটিশের দুইটা রিপোর্ট, যাদের সারি কোনো শাখার নয়,
     * তাই শাখার দেয়াল ছাড়াই চলে (অডিট ২৭ সেপ্টেম্বর, §৩)।
     * ⓘ একই দিনের ২০টা **ফেরানো** রিপোর্ট (`REFUSED`) গোনায় নেই — ওগুলো
     * ছাড় নয়, বন্ধ দরজা।
     */
    /*
     * ── ⚠️ ২২৪ → ২৩৭, ২৪ সেপ্টেম্বর ২০২৬ ─────────────────────────────
     * চার সেশনের একদিনের কাজে তেরোটা সারি যোগ হয়েছে। ⛔ ratchet-টা
     * ঠিক এই মুহূর্তটার জন্যই আছে: বাড়াটা **একটা কমিটে চোখে পড়ে**,
     * আর সেটাই তার কাজ।
     *
     * ── ⓘ কোথা থেকে, মেপে দেখা ───────────────────────────────────────
     * `git diff 9eb168e7..HEAD` (যে কমিটে ২২৪ বসানো হয়েছিল):
     *
     *   +৬  EveryChangeableRowRemembersWhoChangedItTest::EXEMPT
     *       নোটিশের ছয়টা ঘটনার সারি — ওগুলো খাতা, বদলায় না
     *   +৬  EveryRouteIsGuardedTest::*
     *       নোটিশের ছয়টা API দরজা — ব্যবসার ডেটা দেয় না, নিজের নোটিশ দেয়
     *   −১  EveryListScreenPaginatesTest::STILL_BEING_DONE
     *       `system_admin.role.index` গঠনগত তালিকায় সরেছে, আর ঐ তালিকা
     *       গোনায় আসে না
     *
     * ⚠️ অর্থাৎ হিসাবে দাঁড়ায় ২৩৫, আর মেপে আসে **২৩৭** — দুইটার উৎস
     * ঐ diff-এ পাওয়া যায়নি। ⛔ তাই সংখ্যাটা **মাপা**, হিসাব করা নয়:
     * অনুমান করে ২৩৫ বসালে পাহারাটা কাল লাল হত এমন একটা কারণে যার সাথে
     * কারও নতুন কাজের সম্পর্ক নেই।
     *
     * ⭐ দুইটার উৎস খুঁজে বের করা পরের জনের কাজ, আর এই মন্তব্যটাই তার
     * শুরুর বিন্দু। ⓘ মাপার উপায়: `EXCUSES`-এর প্রতিটা তালিকার আকার
     * ছাপিয়ে আজকের সাথে মেলানো — আজকের সবচেয়ে বড় ছয়টা ছিল
     * `ANY_SIGNED_IN_USER` ৩৪ · `EXEMPT` ৩০ · `OPEN_TO_THE_WORLD` ১৬ ·
     * `EveryMasterNamesItsDuplicateGuard::EXEMPT` ১৫ ·
     * `FLOAT_IS_DELIBERATE` ১৫ · `STEPPING_ASIDE_FOR_NOW` ১৪।
     */
    /*
     * ── ⚠️ ২৪৬ → ২৪৯, ৩০ সেপ্টেম্বর ২০২৬ (abos-69) ──────────────────────
     * মালিকের QR (*"ekta qr add korbe …"*, *"ekoi code dilar scane kore …"*): তিনটা নতুন দরজা,
     * প্রত্যেকটা কারণসহ [[EveryRouteIsGuardedTest]]-এ —
     *   +১  OPEN_TO_THE_WORLD `sales.scan` — নিজে কিছু দেখায়/বদলায় না, কে এসেছেন দেখে পাঠায়
     *   +২  CUSTOMER_PORTAL `sales.portal.scan`, `.scan.received` — কেবল নিজের চালান, অন্যেরটা ৪০৪
     */
    /*
     * ── ⚠️ ২৪৯ → ২৫১, একই দিন ──────────────────────────────────────────
     *   +২  MoneyIsNeverAFloat::FLOAT_IS_DELIBERATE — PaperLook আর থার্মালের partial: কাগজের মাপ
     *       (মিমি, pt), টাকা নয়; নতুন নকশার A5 আর থার্মাল রূপ ভগ্নাংশে ছোট হয়
     */
    /*
     * ── ⚠️ ২৫১ → ২৬৫, ৩০ সেপ্টেম্বর ২০২৬ (abos-10) ─────────────────────
     *   +১৪  EveryExistsRuleNamesItsCompanyTest::NOT_YET — নতুন পাহারা (চূড়ান্ত অডিট ⛔১০) যে ১৪টা
     *        ফাইলে কোম্পানি না-ছাঁকা `exists` আগে থেকেই পেয়েছে। নতুন ফাঁক নয় — পুরনো ফাঁক প্রথমবার
     *        গোনা; Accounts-এর সবগুলো সারানো, বাকিগুলো সারালে সংখ্যা আর এই ছাদ দুইটাই নামবে।
     */
    /*
     * ── ⚠️ ২৬৫ → ২৮৮, ৫ অক্টোবর ২০২৬ (abos-95, কোঅর্ডিনেটর abos-63-এর সিদ্ধান্ত "ক") ─────────────
     * ছাদ না বদলেই ২৩টা সারি কমিট হয়েছিল, তাই পাহারা লাল ছিল। ⓘ মাপা, প্রতিফলনে, git ধরে (aef435a2-এ ২৬৫ → HEAD-এ ২৮৮);
     * কারণ প্রতিটা সারির নিজের ফাইল থেকে, নতুন বানানো নয়:
     *   +৮  EveryRouteIsGuardedTest::CUSTOMER_PORTAL — পোর্টালে নিজের DO (index, create, store, show, submit), নিজের
     *       বিক্রির দাগ (tracking, tracking.show), নিজের দাবির স্লিপ; সবগুলো নিজের গ্রাহক-id ধরে, অন্যেরটায় ৪০৩
     *   +৬  EveryRouteIsGuardedTest::GUARDED_INSIDE_THE_METHOD — বিক্রির দাগ (ওয়েব ও ফোন, তালিকা ও একটা):
     *       sales.delivery.view অথবা sales.order.view, mayTrack()-এ; DO-র অনুমোদিত পরিমাণ (ওয়েব ও ফোন):
     *       ApprovalEngine::canDecide()
     *   +৩  EveryRouteIsGuardedTest::TOKEN_SYNC (৪ যোগ, ১ বাদ) — নিজের ফোনের FCM টোকেন, নিজের কোম্পানি/শাখা বদল,
     *       ফোনের ড্যাশবোর্ড তালিকা ও মডিউল (প্রতিটা ঘর নিজের চাবিতে, মডিউলে $this->authorize())
     *   +২  EveryRouteIsGuardedTest::OPEN_TO_THE_WORLD — সই-করা কাগজের QR (নিজে কিছু দেখায় না, sales.scan-এ পাঠায়);
     *       টোকেন নবায়ন (refresh টোকেন নিয়ামক নিজে যাচাই করে)
     *   +২  EveryRouteIsGuardedTest::ANY_SIGNED_IN_USER — রিপোর্ট সেন্টার (প্রতিটা সারি নিজের মেনু-চাবিতে ছাঁকা);
     *       হোমের সাজ home.layout (কেবল নিজের users.home_layout, c738174c)
     *   +১  EveryChangeableRowRemembersWhoChangedItTest::EXEMPT — RecentPaper: কে কোন কাগজ শেষ কবে খুলেছেন, কেউ
     *       সম্পাদনা করে না
     *   +১  EveryReportStandsBehindTheBranchWallTest::SAME_FOR_EVERYONE — governance.periods: মাস বন্ধের তালা গোটা
     *       কোম্পানির (period_locks-এ branch_id নেই)
     */
    /*
     * ── ⚠️ ২৮৮ → ২৯০, একই দিন ─────────────────────────────────────────────────────────────────
     *   +২  EveryLedgerReaderSaysWhetherItShowsOrChecksTest::WHOLE_BY_DECISION — নতুন গোনা তালিকা (1847bb6c), আগে
     *       কোনো দিকেই বসানো ছিল না: কয়েক কোম্পানির একসাথে লাভ-ক্ষতি (GroupLedgerService — শাখার আইডি কেবল চলতি
     *       কোম্পানির); বাজেট (BudgetService — `fin_budgets`-এ শাখা নেই)
     */
    /*
     * ── ⚠️ ২৯০ → ৩১০, একই দিন — তিনটা তালিকা আগে কোনো দিকেই বসানো ছিল না, এখন গোনা শুরু ──────────────
     *   +৫   EveryListPageHasTheToolbarTest::NOT_A_LIST — তালিকা নয় এমন পাতা: বিক্রয়ের ড্যাশবোর্ড, বছর সমাপনী, খাতা
     *        মেলানোর যাচাই, পুরনো খাতা থেকে আনা, রান্নাঘরের বোর্ড
     *   +১১  EveryMoneyListShowsAGrandTotalTest::NOT_A_SUM — যোগ মিথ্যা বা অর্থহীন: নানা ধরনের সই, খাতের গাছ, বছর-শেষের
     *        পূর্বরূপ, সইয়ের সীমা, মাসের স্থিতি, চলমান স্থিতি, দুই দিকের স্থিতি, দুই দামের তালিকা, একক খরচ, ড্যাশবোর্ড
     *   +৪   EveryPartyListFollowsTheViewedBranchTest::EXCUSED — গ্রাহক-পোর্টালের লগইন, নাম ধরে খোঁজা (find, exists),
     *        কেবল মন্তব্যে নাম
     */
    /*
     * ── ⚠️ ৩১০ → ৩১৫, ৫ অক্টোবর ২০২৬ (abos-2c, DO+SO মেশানো, ধাপ ৯) ─────────────────────────────────────────
     *   +৫  EveryRouteIsGuardedTest::ANY_SIGNED_IN_USER — পোর্টালে গ্রাহকের নিজের বিক্রয় আদেশ (তালিকা, ফর্ম, লেখা,
     *       দেখা, জমা): গ্রাহকের কোনো চাবি থাকে না — DO-র পাঁচ দরজার হুবহু যমজ, দেয়াল [[CustomerPapers]]-এর সরু পথ
     */
    /*
     * ── ⚠️ ৩১৫ → ৩১৬, ৫ অক্টোবর ২০২৬ (abos-af, Inventory অডিট ম১) ─────────────────────────────────────────────
     *   +১  NoSensitiveFieldIsPrintedInTheOpenTest::OPEN_ON_PURPOSE — গণনার পাতার বাড়তির দর (count/form), stock/adjust-এর
     *       যমজ: খালি ইনপুট, কোনো সঞ্চিত দর ছাপা হয় না। ⛔ খরচের চাবির পেছনে লুকালে চাবিহীন গণনাকারী দরই দিতে পারতেন না,
     *       আর স্তর-ছাড়া বাড়তি আবার আটকাত (ম১-এর ভুলটাই)। ⚠️ ঘরের নাম বদলে পাহারা এড়ানো যেত — সেটা ফাঁকি, তাই ছাড়।
     */
    /*
     * ── ⚠️ ৩১৬ → ৩১৯, ৫ অক্টোবর ২০২৬ (abos-63, প্রতিটা তালিকায় যোগফলের পট্টি) ──────────────────────────────────
     *   +২  EveryListCarriesItsTotalsBarTest::EXEMPT — গ্রাহকের পোর্টালের DO আর আদেশের তালিকা: নিজের লেআউট, পট্টি
     *       আঁকার খোলসই নেই; ঘোষণা করলে কিছুই আঁকা হত না আর পাহারা মিথ্যা সবুজ হত
     *   +১  EveryListCarriesItsTotalsBarTest::PENDING — pricing-এর অকমিটেড দামের বইয়ের পাতা; পট্টি বসলেই নামটা কাটতে
     *       হয় (লাল), তাই সংখ্যাটা ফিরে ৩১৮-এ নামবে
     */
    /*
     * ── ⚠️ ৩১৯ → ৩১৮, ৫ অক্টোবর ২০২৬ (দর তালিকা, ধাপ ৩) ─────────────────────────────────────────────────────────
     *   −১  EveryListCarriesItsTotalsBarTest::PENDING — দামের বইয়ের পাতায় পট্টি বসল, নামটা কাটা হলো
     */
    /*
     * ── ⚠️ ৩২১ → ৩৩৪, ৬ অক্টোবর ২০২৬ (abos-ec, পাহারার মিথ্যা লাল — fe-র নির্দেশ) ─────────────────────────────────
     *   +৪  MoneyIsNeverAFloatTest::FLOAT_IS_DELIBERATE — লগইনের জায়গার অক্ষাংশ/দ্রাঘিমাংশ, দুইটা কেবল-তুলনা, আর কাউন্টারের
     *       পর্দার JS-এ পাঠানো দেখানোর সংখ্যা; কোনোটাই টাকা জমা বা গোনে না
     *   +২  MoneyNeverLandsOnAGroupAccountTest::GROUPS_BELONG_HERE — ছক আমদানির যমজ-খোঁজ আর খাতা-মেলানোর রিপোর্ট;
     *       কোনোটাই খাত বাছে না
     *   +৭  EveryPartyListFollowsTheViewedBranchTest::EXCUSED — একজনকে চাবি ধরে খোঁজা (পাঁচটা), আর আগেই শাখায় ছাঁকা
     *       আইডির নাম (দুই চার্ট); প্রতিটা লাইন পড়ে মেলানো
     */
    /*
     * ── ⚠️ +৩, ৬ অক্টোবর ২০২৬ (abos-2c, ফোনের ঘণ্টা) ─────────────────────────────────────────────────────────────
     *   +৩  EveryRouteIsGuardedTest::TOKEN_SYNC — api.notifications.index / read / read-all: নিজের খবর, ওয়েবের
     *       notifications.open আর read-all-এর মতোই চাবিহীন; মালিকানা NotificationService::markRead()-এ, অন্যেরটায় ৪০৪
     */
    /*
     * ── ⚠️ ৩৩৪ → ৩৩১, ৬ অক্টোবর ২০২৬ (abos-ec) ───────────────────────────────────────────────────────────────────
     *   −৩  ThePortalDoesNotCallThemDealersAgainTest::ALLOWED — পাহারা কেবল দেখা লেখা গোনে; তিনটা ছাড়ের শব্দই মন্তব্যে
     *       বা শনাক্তকারীতে ছিল, তাই তালিকা খালি
     */
    /*
     * ── ⚠️ ৩৪২ → ৩৪৩, ৭ অক্টোবর ২০২৬ (abos-a4, ফোনের ক্র্যাশের খবর) ─────────────────────────────────────────────
     *   +১  EveryRouteIsGuardedTest::OPEN_TO_THE_WORLD — api.app.crash: লগইনের পর্দাতেও অ্যাপ ভাঙে, তাই টোকেন ছাড়া;
     *       কেবল ভুলের খাতায় লেখে, কিছু ফেরায় না, throttle:10,1 আর প্রতিটা ঘরের আকারের সীমা (সমন্বয়কের অ্যাপ-অডিট)
     */
    /*
     * ── ⚠️ ৩৪৩ → ৩৫২, ১০ অক্টোবর ২০২৬ (বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ১ — মালিকের স্পেক) ────────────────────────────────
     *   +৫  EveryRouteIsGuardedTest (চাবিহীন, লগইন) — notifications.index / unread-count / bulk / read / archive: নিজের
     *       খবরের পাতা ও কাজ; প্রতিটা নিজের সারিতে সীমিত (NotificationService::mine()), অন্যেরটায় ৪০৩। চাবি চাইলে নিজের
     *       ঘণ্টা দেখতে প্রত্যেক কর্মীকে আলাদা চাবি দিতে হত — notifications.open আর read-all-এর একই যুক্তি
     *   +২  EveryRouteIsGuardedTest::TOKEN_SYNC — api.notifications.unread-count / archive: ফোনের একই কাজ, অন্যেরটায় ৪০৪
     *   +২  EveryChangeableRowRemembersWhoChangedItTest::EXEMPT — NotificationEvent (ঘটনার প্রতিধ্বনি) আর
     *       NotificationAuditLog (নিজেই নিরীক্ষার খাতা), Notification-এর একই যুক্তি
     */
    /*
     * ── ⚠️ ৩৫২ → ৩৫৭, ১০ অক্টোবর ২০২৬ (বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ২ — পৌঁছানোর মাধ্যম) ──────────────────────────────
     *   +২  EveryRouteIsGuardedTest (চাবিহীন, লগইন) — notifications.push.subscribe / unsubscribe: নিজের ব্রাউজারের Web
     *       Push; সারি কেবল নিজের নামে, মাধ্যম সংযুক্ত না হলে ৪০৯, throttle:10,1
     *   +৩  EveryChangeableRowRemembersWhoChangedItTest::EXEMPT — NotificationJob আর NotificationDeliveryAttempt (যন্ত্রের
     *       পৌঁছানোর খাতা; মানুষের আবার-চেষ্টা আর বাতিল notification_audit_logs-এ) আর NotificationSubscription (ব্যক্তির
     *       নিজের ব্রাউজার; চালু-বন্ধ নিরীক্ষায়)। NotificationChannel নিরীক্ষিত — ছাড় নয়
     */
    /*
     * ── ⚠️ ৩৫৭ → ৩৬২, ১০ অক্টোবর ২০২৬ (বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ৩ — নিয়ম ও টেমপ্লেট) ─────────────────────────────────
     *   +৫  EveryChangeableRowRemembersWhoChangedItTest::EXEMPT — NotificationTemplateVersion আর NotificationRuleVersion
     *       (একবার-লেখা সংস্করণ, নিজেরাই ইতিহাস), NotificationPreference (ব্যক্তির নিজের পছন্দ, NotificationChoice-এর
     *       মতো), NotificationDigest আর NotificationSuppression (যন্ত্রের খাতা)। নিয়ম, টেমপ্লেট, দল আর সূচি নিরীক্ষিত
     */
    /*
     * ── ⚠️ 362 → 365, ১০ অক্টোবর ২০২৬ (বিজ্ঞপ্তি ব্যবস্থাপনা — স্পেক §১২-এর বাকি API) ───────────────────────────────
     *   +৩  EveryRouteIsGuardedTest::TOKEN_SYNC — api.notifications.show, api.notification-preferences.show / update:
     *       নিজের খবর আর নিজের পছন্দ, ফোনের ঘণ্টার বাকি দরজার মতোই চাবিহীন; অন্যেরটায় ৪০৪
     */
    /*
     * ── ⚠️ 365 → 367, ১০ অক্টোবর ২০২৬ (বিজ্ঞপ্তি ব্যবস্থাপনা — প্রোভাইডারের ফেরত-খবর) ─────────────────────────────────
     *   +১  EveryRouteIsGuardedTest::OPEN_TO_THE_WORLD — api.notification-callbacks: প্রোভাইডার লগইন ছাড়া ডাকে; পাহারা
     *       মাধ্যমের গোপন চাবির HMAC স্বাক্ষর আর সময়-সীমা
     *   +১  EveryChangeableRowRemembersWhoChangedItTest::EXEMPT — NotificationProviderEvent (যন্ত্রের একবার-লেখা সারি)
     */
    /*
     * ── ⚠️ ৩৬৭ → ৩৬৮, ১১ অক্টোবর ২০২৬ (বাকি নিয়ন্ত্রণ ধাপ ১.৫, দেয়ালের সাক্ষ্য) ─────────────────────────────────────
     *   +১  EveryChangeableRowRemembersWhoChangedItTest::EXEMPT — `CreditDecision`: প্রতিটা কাউন্টার-বিক্রিতে দেয়ালের একটা
     *       সারি, আর মালিকের শর্ত "কাউন্টার ধীর নয় — একটাই INSERT"; অডিট বসালে প্রতি বিক্রিতে আরেকটা। সারি নিজেই সাক্ষ্য,
     *       বদলানো আর মোছা মডেলেই বন্ধ। ⓘ সীমা বদলের ইতিহাস (`CustomerCreditChange`) ছাড় নেয়নি — সে অডিটে।
     */
    /*
     * ── ⚠️ ৩৬৮ → ৩৯৩, ১৩ অক্টোবর ২০২৬ (তালার আবার-পড়া সব শাখা জুড়ে — fe) ──────────────────────────────────────────────────
     *   +১  ARowInHandIsLockedAcrossBranchesTest::EXCUSED — রেস্টুরেন্টের উৎপাদন: মালিক বলেছেন ২১ অক্টোবরের পরে
     *   +২৪ ARowInHandIsLockedAcrossBranchesTest::NOT_YET — অস্থায়ী: প্রতিটা সেবার সারাই নিজের সারি তোলে আর ছাদ ততটা কমায়
     */
    /*
     * ── ⚠️ ৩৬৯ → ৩৭১, ১৭ অক্টোবর ২০২৬ (ফোনের নিজের পর্দায় লেনদেন — মালিক; cb) ──────────────────────────────────────────────
     *   +২  EveryRouteIsGuardedTest::TOKEN_SYNC — api.papers.index / show: দরজা একটা, ধরন সতেরো, প্রতিটার চাবি ওয়েবের তালিকার
     *       নিজের — `documents.pdf`-এর মতোই পদ্ধতির ভেতরে; একই মানুষ চাবি ছাড়া ৪০৩, চাবিসহ ২০০ (ThePhoneShowsEveryPaperOnItsOwnScreenTest)
     */
    /*
     * ── ⚠️ ৩৭১ → ৪৫৩, ২০ অক্টোবর ২০২৬ (ফর্ম খোলার শাখায় জমা — RCV-0143, মালিক: কোনোভাবেই অন্য শাখায় নয়; ec) ─────────────
     *   +৮২ EveryNewPaperFormCarriesItsBranchTest::EXCLUDED — প্যারামিটারহীন POST দরজা যা `*.store` নয়, CREATE_DOORS-এও নয়:
     *       সুইচ, ব্যক্তিগত পছন্দ, বিজ্ঞপ্তি, লগইন, ডিফল্ট-তালিকা বসানো (মাস্টারের লুপের ২১টা সহ), মাসিক দৌড় (প্রতিটা কাগজ
     *       নিজের শাখায়), আর লেখে-না এমন পূর্বদর্শন। ⓘ বেশিরভাগ কাগজই বানায় না, তবু গোনা — কারণ থাকা মানে ছাড়টা ছাড় নয়, এমন
     *       নয় (২২২ → ২২৪-এর একই যুক্তি)। ⭐ কোনো দরজা কাগজ বানাতে শুরু করলে সারিটা CREATE_DOORS-এ যায় আর ছাদ এক কমে
     */
    /*
     * ── ⚠️ ৩৭১ → ৩৭২ (দুই শাখা মিলে ৩৭১ + ৮২ + ১ = ৪৫৪, fe বান্ডেল ২০ অক্টোবর), ১৯ অক্টোবর ২০২৬ (গ্রাহকের নামের পাশে পয়েন্ট আর শাখা — মালিকের স্থায়ী নিয়ম; a5) ──────────────────────
     *   +১  ACustomerNameAlwaysCarriesItsPlaceTest::NOT_YET — Sales-এর POS পর্দার গ্রাহক-পিকার: POS মালিকের আদেশে ২১ অক্টোবর
     *       পর্যন্ত বন্ধ; খুললে nameWithPoint() আর with(Customer::PLACE), তখন সারি ওঠে আর ছাদ কমে
     */
    /*
     * ── ⚠️ ৪৫৪ → ৪৫৬ (fe বান্ডেল ২১ অক্টোবর; শাখায় ছিল ৩৭১ → ৩৭৩), ২০ অক্টোবর ২০২৬ (অ্যাপের প্রোফাইল মেনু ০.৪.৪১ — fe; a6) ────────────────────────────────────────────
     *   +৪  EveryRouteIsGuardedTest::TOKEN_SYNC — api.me.photo.store / .destroy, api.me.devices.index / .destroy: নিজের ছবি আর
     *       নিজের ফোন, `/me`-র মতোই কোনো চাবি নেই (ঢুকতে পারা মানুষকে নিজের ছবি বদলাতে বা চুরি যাওয়া ফোন বের করতে বাধা নয়);
     *       পাহারা নিয়ামকে — কেবল নিজের সারি আর নিজের টোকেন, অন্যের ফোনের id ৪০৪ (AStolenPhoneStayedSignedInTest)
     *   −২  ছবির দরজা (`users.photo`, `api.users.photo`) ছাড় নেয়নি: পাহারা নীতিতে, `authorize('seeFace')` → UserPolicy::seeFace
     *       (AnyoneCouldSeeMyFaceTest); একই কারণে EveryUserListAsksWhichCompanyTest-এর ছাড়ও লাগেনি (`findByPublicId`)
     *   ⓘ মোট +২। ⛔ "সাজানো" authorize বসিয়ে বাকি চারটা লুকানো হয়নি — নিজের-সারির দরজায় পলিসির প্রশ্নটা ফাঁপা হত।
     *
     * ── ⚠️ ৪৫৬ → ৪৫৭, ২২ অক্টোবর ২০২৬ (cb, fe মেনেছেন) ─────────────────
     *   +১  EveryNewPaperFormCarriesItsBranchTest::EXCLUDED — `purchase.payment.simulate`: টাকা দেওয়ার পর্দার খাতা-প্রিভিউ,
     *       কোনো কাগজ বানায় না, কিছু লেখে না (দাবি: ThePaySupplierScreenFollowsTheDesignTest::test_item_10 — সারি গোনা আর
     *       নিরীক্ষা অপরিবর্তিত)। ⛔ CREATE_DOORS-এ তোলা মিথ্যা হত — ওখানে থাকা দরজা কাগজ বানায়।
     *
     * ── ⚠️ ৪৫৭ → ৪৫৮, ২২ অক্টোবর ২০২৬ (a4, ০.৪.৪৫ ভাষা বদল, fe মেনেছেন) ──────
     *   +১  EveryRouteIsGuardedTest::TOKEN_SYNC — api.me.locale: নিজের ভাষা, `/me` আর নিজের ছবির মতোই কোনো চাবি নেই (নিজের
     *       পছন্দ, ব্যবসার তথ্য নয়); পাহারা — কেবল নিজের সারি, কেবল bn বা en ([[UserLocale]]), বদল নিরীক্ষায় একবার
     *       (TheAppAndTheWebShareOneLanguageTest)। ⛔ সাজানো authorize বসানো হয়নি — নিজের-সারির দরজায় পলিসির প্রশ্ন ফাঁপা হত।
     *
     * ── ⚠️ ৪৫৮ → ৪৫৯, ২৩ অক্টোবর ২০২৬ (cb, ভাউচার চূড়ান্ত নকশা; fe-কে জানানো) ────────────
     *   +১  EveryNewPaperFormCarriesItsBranchTest::EXCLUDED — `accounts.voucher.simulate`: রসিদ/পরিশোধ ভাউচারের খাতা-প্রিভিউ,
     *       কোনো কাগজ বানায় না, কিছু লেখে না, হাতে লেখা নাম থেকে মানুষও বানায় না (দাবি: TheReceiptAndPaymentFollowTheFinalDesignTest
     *       — ভাউচার, খাতা আর মানুষের সংখ্যা অপরিবর্তিত)। ⛔ CREATE_DOORS-এ তোলা মিথ্যা হত — ওখানে থাকা দরজা কাগজ বানায়;
     *       `purchase.payment.simulate`-এর (৪৫৬ → ৪৫৭) একই সিদ্ধান্ত।
     *   ⓘ মাপা, অনুমান নয়: প্রতিফলনে গোনা ৪৫৯ (EXCLUDED ৮২ → ৮৩); একই দফার `SHOWS`-এর নতুন সারিটা ছাড় নয়, ঘোষণা (NOT_EXCUSES-এর
     *       মতো গোনায় নেই), আর অশ্রেণিবদ্ধ তালিকা শূন্য।
     *
     * ── ⚠️ ৪৫৯ → ৪৬১ (মূলের ৪৫৯ + আমাদের ২; শাখায় ছিল ৪৫৭ → ৪৫৯ → ৪৬০), ২২ অক্টোবর ২০২৬, main 2c026a303 মেশানো ২৪ অক্টোবর (টাকা নেওয়ার পর্দা, নকশা ১০০; a6) ─────────────────
     *   +২  EveryNewPaperFormCarriesItsBranchTest::EXCLUDED — `sales.collection.preview` (খাতার প্রিভিউ, JSON) আর
     *       `sales.collection.overview_new` (নিশ্চিতের আগের সারাংশের পপ-আপ, কেবল View ফেরায়). fe মেনেছেন এই শর্তে যে দুটোই কিছু লেখে না,
     *       আর সেটা দাবিতে বাঁধা: CollectionAppContractTest::test_item_10_no_preview_door_writes_anything_web_overview_or_phone (দুই দরজা আর
     *       ফোনের প্রিভিউ; sal_collections, sal_collection_lines, sal_collection_applications, ledger_entries, approvals,
     *       audit_trails, issued_numbers-এর সারি আগে = পরে);
     *       কাগজ লেখে কেবল `sales.collection.store`, আর সেটা পাহারায়। `purchase.payment.simulate`, `sales.direct.overview`-এর
     *       একই জাত। ⛔ CREATE_DOORS-এ তোলা মিথ্যা হত — ওখানে কাগজ বানানো দরজা, আর কিছু না লেখা প্রিভিউ তখন শাখার ছাপে
     *       আটকাত (JSON-এ ৪০৯)।
     *   ⓘ তৃতীয় ছাড়টা (AnAuditedModelMustSayWhoseBooksItBelongsToTest::EXEMPT-এ CollectionApplication) উঠে গেছে: মডেল নিজে
     *       auditCompanyId()/auditBranchId() বলে (আদায়ের কোম্পানি আর শাখা)। শাখায় ৩ যোগ হয়েছিল, থাকল ২।
     *
     * ── ⚠️ ৪৬১ → ৪৬৩, ২৪ অক্টোবর ২০২৬ (বাঁ মডিউল-রেলের নিজের সাজ; মালিক, fe-র অনুমোদন; a6) ─────────────────
     *   +১  EveryRouteIsGuardedTest::ANY_SIGNED_IN_USER — rail.layout: কেবল নিজের users.nav_layout (পিন আর ক্রম), অন্যের মডিউল
     *       কোড ফেলা হয়, নিরীক্ষায় যায় না (দাবি: EveryModuleIsOnTheRailOrBehindMoreTest); home.layout-এর একই জাত।
     *   +১  EveryNewPaperFormCarriesItsBranchTest::EXCLUDED — rail.layout: কোনো কাগজ বানায় না, শাখার ছাপ লাগে না।
     * ── ⚠️ ৪৫৯ → ৪৬৯, ২৪ অক্টোবর ২০২৬ (cb, তালিকার মোট — ListSummary; fe-র চাওয়া পাহারা) ────────────
     *   +১০ EveryListSummaryAddsDecimalsTest::KNOWN — ফোনের API-তে আজও নিজে যোগ করা দশটা ফাইল, মালিক আর কারণসহ: নয়টা ফাইলের কাগজের
     *       তালিকা ListSummary-তে সরবে (cb তিনটা; a6 ছয়টা — আদায়, DO, SO, বিল-চালান, আর fe-র কথায় বিক্রির ডেস্ক ও দরপত্র) —
     *       সরলেই সারি কমবে; দুইটা (খতিয়ানের বাকি, সরবরাহকারীর দেনা) "স্থায়ী — কাগজের তালিকা নয়"। ⛔ নতুন ছাড় নয়, পুরনো দেনা
     *       প্রথমবার গোনা (fe গ্রহণ করেছেন, কেবল এই কারণে আর তালিকা কেবল কমে বলে)।
     *   ⓘ মাপা: প্রতিফলনে গোনা ৪৬৯, অশ্রেণিবদ্ধ শূন্য (count_excuses.php)।
     *
     * ── ⭐ ৪৬৯ → ৪৬৮, ২৪ অক্টোবর ২০২৬ (cb, ভাউচারের মোট ListSummary-তে) ────────────
     *   −১  EveryListSummaryAddsDecimalsTest::KNOWN — VoucherApiController আর নিজে যোগ করে না: summary আর পুরনো total দুটোই
     *       ListSummary থেকে, শুধু পাকা কাগজ।
     *
     * ── ⚠️ ৪৬৮ → ৪৭২, ২৪ অক্টোবর ২০২৬ (cb, ভাউচারের অপেক্ষা এক জায়গায়; fe-র চাওয়া পাহারা) ────────────
     *   +৪  EveryVoucherWaitIsDecidedOnceTest::KNOWN — PENDING নিজে পড়া চার ফাইল (ছয় জায়গা), মালিক আর কারণসহ: VoucherWriter
     *       (cb, পোস্টের নিজের পথ — stopping()-এর ঠিক পরের অনুরোধ) আর কাউন্টার-বিক্রির তিন ফাইল (a5; বাসি অনুরোধে কাউন্টার কী
     *       দেখাবে a5 ঠিক করবে)। বাকি ছয় জায়গা এই কমিটেই decide()-এ সরেছে। ⛔ নতুন ছাড় নয়, পুরনো দেনা প্রথমবার গোনা।
     */
    // ⓘ ২৪ অক্টোবর ২০২৬: +১ — ANY_SIGNED_IN_USER `release.notes` (নতুন কী এল; রেপোর নোট, কোম্পানির তথ্য নেই)
    // ⓘ ২৬ অক্টোবর ২০২৬ (fe): main-এর +১ (release.notes, 460) আর cb/money-display-এর +৪ (459 থেকে 463) একসাথে = 464
    // ⓘ ৩০ অক্টোবর ২০২৬ (fe): cb/list-summary-এর +১৩ (৪৫৯ → ৪৭২) আর main-এর +৫ (৪৫৯ → ৪৬৪) একসাথে = ৪৭৭
    // ⓘ ৩১ অক্টোবর ২০২৬ (fe): +১ EveryListSummaryAddsDecimalsTest::KNOWN — অনুমোদনের ইনবক্সের মোট (দফা ২১), স্থায়ী, কাগজের তালিকা নয়
    /*
     * ── ⚠️ ৪৭৮ → ৫১৫, ১১ নভেম্বর ২০২৬ (fe, চার বোর্ড + SMS ফোন + কোপাইলট; Mac run of 80cd680a4) ──────────────────────
     *   +২৯ MoneyIsNeverAFloatTest::FLOAT_IS_DELIBERATE — চার বোর্ডের ২৭টা ফাইল (ভাগ, বৃদ্ধি %, চার্টের মাপ, ছোট করে দেখানো ৳ লাখ/কোটি;
     *       জমা হয় না, পোস্ট হয় না), ForecastEngine (আনুমানিক হার), ProductNeedTool (পরিমাণে কমা)। ⛔ দেনা: বোর্ডের ২৭টা bcmath-এ এলে −২৭
     *       — fe-র তালিকায়।
     *   +৮  কোপাইলট আর SMS ফোনের নিজের খাতা ও দরজা — AssistantEvent/SmsOutbox (নিজেরাই খাতা), SMS ফোনের দুই দরজা (নিজের চাবি), তার
     *       কোম্পানির দরজা, কোপাইলটের খাতার পাতা (টাকা নেই), "এটা ঠিক আছে" আর তাগাদা পাঠানো (কাগজ নেই), SMS ফোনের পাতা (হাতে গোনা),
     *       PurchaseStockSupply-র লাইন-টেবিল — প্রতিটা নিজের তালিকায় কারণসহ।
     */
    // ⓘ ১২ নভেম্বর ২০২৬ (fe): +১ EveryNewPaperFormCarriesItsBranchTest::EXCLUDED `assistant.quick` — উপরের বারের দ্রুত জিজ্ঞাসা, কাগজ নয় = ৫১৬
    // ⓘ ১৪ নভেম্বর ২০২৬ (fe, রিলিজ 1.2.0 — চার শাখা একসাথে; Mac run of b09c322b1: ৫১৭): +১ শাখাগুলো একসাথে মেলায় (কোপাইলটের
    //   মানে-ছাপের টেবিল `assistant_vectors` — PublicIdTest::FRAMEWORK, আর মাঠকর্মীর গাছের দুই ঘর: তালিকা নয় ও কাগজের ফর্ম নয়),
    //   +১ TheListThatGrowsForever…::WHOLE_ON_PURPOSE `FieldForceController` — গাছ পাতায় ভাঙে না, সারি কর্মীর সংখ্যায় = ৫১৮
    // ⓘ ৫১৮ → ৫১৯ (১৬ নভেম্বর ২০২৬): লেজারের ঠিকানা `accounts.statement` — দুই চাবির যেকোনো একটা (হিসাবের রিপোর্ট বা পক্ষকে দেখার
    //   অনুমতি), তাই পাহারা পদ্ধতির ভেতরে abort_unless()-এ (GUARDED_INSIDE_THE_METHOD); একটা can: মিডলওয়্যারে এটা বলা যায় না
    // ⓘ ৫১৯ → ৫২৪ (১৮ নভেম্বর ২০২৬, রিলিজ 1.3.4; Mac run of 0de6763e9 মাপল ৫২০):
    //   +১ জমার ধাপ গ — ব্যাংক-বিবরণী আনা আর হাতে একটা সারি (sales.claim.match.load/.line, EXCLUDED: কাগজ নয়, কিছু পোস্ট হয় না),
    //      মাপা হয়েছিল, ছাদ বাড়ানো হয়নি — এখানে লেখা হলো
    //   +৩ দিন শেষের হিসাব — দিন বন্ধ, আবার খোলা, পপআপের "পরে" (EXCLUDED: একটা DayClose সারি বা কেবল সেশন; কাগজ নয়, টাকা নড়ে না)
    //   +১ TheListThatGrowsForever…::WHOLE_ON_PURPOSE `DepositMatchController` — মেলানোর টেবিল পাতায় ভাঙলে খবর আর ব্যাংকের সারি
    //      আলাদা পাতায় পড়ত; কেবল না-মেলা সারি, প্রতিটা ২০০-তে বাঁধা
    // ⓘ ৫২৪ → ৫২৫ (২০ নভেম্বর ২০২৬, সব মডিউলের ড্যাশবোর্ড — মালিকের নমুনা RoPEayT7 "ok"): +১ MoneyIsNeverAFloat::FLOAT_IS_DELIBERATE
    //   `app/Core/Dashboard/Viz/Svg.php` — SVG আঁকার মাপ, টাকা নয়; মডিউলের গ্রাফের তথ্য স্ট্রিং/পূর্ণসংখ্যায় আসে, float কেবল এই এক জায়গায়
    // ⓘ ৫২৫ → ৫৩৪ (২১ নভেম্বর ২০২৬, নতুন প্রোফাইল পাতা — মালিকের নমুনা গ "ok"; Mac run rc138-par3):
    //   +৪ EveryRouteIsGuardedTest::ANY_SIGNED_IN_USER — me.profile, me.devices.forget, profile.cover, profile.cover.remove: নিজের
    //      পাতা, নিজের ফোন, নিজের মলাট; কেবল `$request->user()`, ঠিকানায় অন্যের id নেই (`profile.avatar`-এর জাত)
    //   +৪ EveryRouteIsGuardedTest::TOKEN_SYNC — api.me.profile, api.me.today, api.me.cover.store / .destroy: ফোনের একই চারটা
    //      (`api.me.photo.*`-এর জাত)
    //   +১ EveryNewPaperFormCarriesItsBranchTest::EXCLUDED — profile.cover: ছবি, কাগজ নয়, শাখা লাগে না
    //   ⓘ অন্যের পাতা (people.profile, api.users.profile) ছাড় নেয়নি: পাহারা নীতিতে, `authorize('seeProfile')` →
    //      UserPolicy::seeProfile, সহকর্মী না হলে ৪০৪ — মুখের দরজার (`seeFace`) একই সিদ্ধান্ত
    // ⭐ ৫৩৪ → ৫৩৭ (২১ নভেম্বর ২০২৬, ১.৩.৮ আর লাইভ হটফিক্স 436ee0093):
    //   +১ EveryRouteIsGuardedTest::ANY_SIGNED_IN_USER — notifications.banner.close: পপআপের "পরে মনে করাবেন"; লেখে কেবল নিজের লগইনের
    //      সেশনে। আগের `can:backup.view` দিন/মাস বন্ধকারীকে ৪০৩ দিত আর পপআপ সরত না — মালিকের নিয়ম "সতর্কবার্তা কাজ আটকায় না"
    //   +২ EveryListCarriesItsTotalsBarTest::EXEMPT — ডেলিভারি খরচ আর ক্রয় খরচের রিপোর্ট: টেবিলের নিজের মোটের সারি পুরো রিপোর্টের,
    //      মালিকের অনুমোদিত নমুনার (খরচের নমুনা v6) মতো একটাই; পট্টি দিলে একই যোগ দুবার — নমুনা থেকে সরে যেত
    // ⭐ ৫৩৭ → ৫৫৩ (২১ নভেম্বর ২০২৬, ১.৩.৯ — বার্তা ও কল, মালিক "ok"; Mac targeted run of 1a34b3477, count_excuses.php মাপল ৫৫৩):
    //   +৬ EveryChangeableRowRemembersWhoChangedItTest::EXEMPT — Message, MessageFile (গোপনীয়তা: খাতা প্রতিটা বার্তার কপি রাখত;
    //      অন্যের বার্তা কেবল লিখিত কারণের অডিট-দরজা দিয়ে, যা নিজেই খাতায়), Member (টিক প্রতিটা জিজ্ঞাসায় এগোয়), MemberMark
    //      (সারিটাই ইতিহাস), HiddenMessage ("আমার কাছ থেকে মুছুন"), Call (সারিটাই কলের খাতা); থ্রেড নিজে অডিটে। Messaging/module.php-র
    //      audit_exempt-এ একই ছয়টা, Backup-এর মতো দুই জায়গায়
    //   +৫ EveryNewPaperFormCarriesItsBranchTest::EXCLUDED — messaging.x.direct/.groups/.forward/.papers/.calls.start: চ্যাট খোলা,
    //      দল, ফরওয়ার্ড, কাগজের কার্ড পাঠানো (কাগজটা অটুট), কল বাজানো — কথা কোম্পানি-জুড়ে, কোনো কাগজ নয়, টাকা নড়ে না, শাখা লাগে না
    //   +৩ EveryUserListAsksWhichCompanyTest::EXEMPT_QUERY — চ্যাট/দল/কলে যাঁকে ডাকা হবে, id ধরে তোলা (তালিকা নয়); দেয়াল ঠিক পরের
    //      ধাপে MessengerAccess::mayTalk — অন্য কোম্পানি ৪০৩, যা MessengerThreadsTest-এর দেয়ালের দাবি দেখে। ⓘ অডিটের নাম-খোঁজ ছাড়
    //      নেয়নি — সেখানে whereHas('companies') বসেছে
    //   +২ MoneyIsNeverAFloatTest::FLOAT_IS_DELIBERATE — ভয়েস বার্তার ঢেউয়ের দাগ (০–১, আঁকার মাপ) আর পাঠানো অবস্থানের অক্ষাংশ/দ্রাঘিমাংশ;
    //      টাকা বা পরিমাণ নয়
    //   ⓘ ছাড় নেয়নি: বার্তার দুই অডিট-তালিকায় পট্টি বসেছে; বান্ডিলে নেই এমন তিন শ্রেণি আর নামহীন বোতাম সারানো হয়েছে
    //      (পাতার খোলস messaging.index NOT_REALLY_A_LIST-এ — চাহিদার তালিকা, গোনায় আসে না)
    // ⓘ ২৪ নভেম্বর ২০২৬ (মিটিং), ছাদ একই ৫৫৩: +১ OPEN_TO_THE_WORLD `api.messaging.livekit.webhook` (কল-সার্ভারের সই করা খবর);
    //   −১ NOT_WIRED_ON_PURPOSE `nameOf` — আর মৃত নয়: একক বদলালে productPacks::baseBecame() ওটাই ডাকে। ⛔ Mac-এ এখনো মাপা নয়
    // ⓘ ২৫ নভেম্বর ২০২৬ (1.3.12-এর রান), ছাদ একই ৫৫৩, প্রতিফলনে গোনা ৫৫৩: +৪ EXCLUDED `system_admin.module.{branches,companies}.{apply,preview}`
    //   (মডিউলের সুইচ, কাগজ নয়); −৩ EveryExistsRuleNamesItsCompanyTest::NOT_YET খালি; −১ কোপাইলটের খাতায় পট্টি বসেছে। ⛔ Mac-এ এখনো মাপা নয়
    // ⓘ ২৭ নভেম্বর ২০২৬ (মেইল — একদম নতুন মডিউল, মালিকের "ok" নমুনা v4), ছাদ ৫৫৩ → ৫৬৯ (+১৬), প্রতিটার কারণ নিজের তালিকায়:
    //   অডিট-ছাড় ৩ (MailLink, MailSend, MailOutbox — সারিটাই খাতা / পাঠালেই মোছে); কোম্পানির দরজা ১ (দিনের কাজ); খাতা-পাঠক ২ (গ্রাহকের গোটা
    //   পাওনা); পট্টি ২ (খাতার তালিকা, টাকা নেই); পাতা ভাগ ৩ (মেইলের খোলস, ঠিকানা, টেমপ্লেট — কয়েক ডজন); POST ৫ (কাগজ বা টাকা নয়);
    //   শাখা ৩ (ঠিকানা ধরে একজন / কমান্ড); float ৩ (মেইলবক্সের MB/GB, টাকা নয়); ফাইল-ঘর ২ (লুকানো, বোতাম বাংলায়) — কিছু ছাদে গোনা হয় না
    // ⓘ ২৭ নভেম্বর ২০২৬ বিকেল (মেইলের নতুন নিয়ম, মালিকের "নতুন নিয়ম যোগ করে তারপরে দাও"), ছাদ ৫৬৯ → ৫৭২ (+৩), সব এক জিনিসের —
    //   অফারের মেইল বন্ধের সই করা লিংক (RFC 8058; Gmail/Yahoo ২০২৪): লগইন ছাড়া রুট ১, POST দরজা ১ (কাগজ বা টাকা নয়),
    //   কোম্পানির দরজা ১ (লিংকের কোম্পানিতে কেবল ঐ ঠিকানা বাদ)। ⓘ GET আর POST এক রুটে রাখা, যাতে দুটো ছাড় না লাগে
    // ⓘ ৫৭২ → ৫৭৩ (২৮ নভেম্বর ২০২৬, মালিকের সিদ্ধান্ত ১-খ — তাঁর ok-এ ছাদ বাড়ানো): +১ TheListThatGrowsForever…::WHOLE_ON_PURPOSE
    //   `MailController` — মেইলের পাতা নিজে কোনো তালিকা আনে না; চিঠি সার্ভারেই পাতা ভাগ। ঠিকানা আর টেমপ্লেট আসলেই ৫০-এ ভাগ হয় (ছাড় নয়)।
    // ⓘ ৫৭৩ → ৫৭১ (২৮ নভেম্বর ২০২৬): ঠিকানা আর টেমপ্লেট এখন সত্যিই ৫০-এ ভাগ — NOT_REALLY_A_LIST থেকে ২টা সারি গেল, ছাদও ২ নামল
    // ⓘ ৫৭১ → ৫৭৪ (২ ডিসেম্বর ২০২৬, fe/si-targets, মালিকের হয়ে abos-20-এর ok), Mac-এ গুনে মাপা (প্রতিফলনে, ১e508f037 বনাম 6c998670b):
    //   +১ EveryNewPaperFormCarriesItsBranchTest::EXCLUDED `sales_intel.review.approve_many` — থাকা এন্ট্রিতে একসাথে অনুমোদন; নতুন কাগজ বা
    //      টাকা নয়, si_entries-এ শাখাই নেই (6c998670b-এ বসেছিল, ছাদে গোনা হয়নি);
    //   +২ EveryReportStandsBehindTheBranchWallTest::REFUSED (sales_intel.incentive, sales_intel.budget — বাকি দশটা SI রিপোর্টের একই কারণ,
    //      টেবিলে শাখা নেই)। ⓘ AMoneyListEndsInATotalTest::ALLOWED-এর ইনসেনটিভের সারি গোনায় আসে না — তালিকাটা চাবিহীন
    // ⓘ ৫৭৪ → ৫৭৫ (৩ ডিসেম্বর ২০২৬): +১ REFUSED `sales_intel.entries` — সারাংশের ৩০টা অঙ্কের উৎসের তালিকা (abos-20-এর চাওয়া: অঙ্কে চাপলে
    //   ঠিক সেই এন্ট্রিগুলো); si_entries-এ শাখাই নেই, বাকি বারোটা SI রিপোর্টের একই কারণ। ⓘ এর বদলে ৩০টা অঙ্ক KNOWN-এ রাখলে +৬ হত
    // ⓘ ৫৭১ → ৫৭২ (২ ডিসেম্বর ২০২৬, fe/docs-inbox-fav, মালিকের হয়ে abos-20-এর ok): +১ EveryListCarriesItsTotalsBarTest::EXEMPT
    //   `Documents/…/inbox.blade.php` — অনুমোদনের বোর্ডের নকল, নমুনার নিজের মোট আর পাতা বদল; পট্টি একই গোনা দুবার দেখাত
    // ⓘ ৫৭১ → ৫৭৬ (৩ ডিসেম্বর ২০২৬, মালিকের ok: "১ নাম্বারটা তোমার পরামর্শ করো") — Liquid Glass আর Material-এর নিজের পছন্দ:
    //   +২ ANY_SIGNED_IN_USER `look.glass`, `look.material` — কেবল নিজের users.look_prefs (ছবি, কাচ, রঙের ধাঁচ, মেনুর ধরন), `theme.switch`-এর মতো;
    //   +২ EXCLUDED একই দুই দরজা — কাগজ বানায় না, শাখার ছাপ লাগে না; +১ FLOAT_IS_DELIBERATE `GlassPrefs` — কাচের স্বচ্ছতা/চকচক (০–১.৫), CSS-এর মান, টাকা নয়।
    //   ⓘ মেনু খোলার ধরন একই `look.material`-এ জমা — নতুন দরজা নয়, তাই নতুন ছাড়ও নয়
    //   ⓘ তিন দফা একসাথে (৩ ডিসেম্বর ২০২৬, fe/demo-1204): ৫৭১ + ৪ (SI লক্ষ্য) + ১ (ডকুমেন্টের ইনবক্স) + ৫ (Glass/Material) = ৫৮১
    // ⓘ ৫৭৫ → ৫৮১ (৫ ডিসেম্বর ২০২৬, fe/si-connect — বিক্রয় বুদ্ধিমত্তার সংযোগ, নমুনা v4 পর্দা ১৯–২২; মালিকের স্থায়ী অনুমতিতে সমন্বয়কের ok):
    //   +৪ EveryRouteIsGuardedTest::OPEN_TO_THE_WORLD `api.sales_intel.ext.*` — বাইরের সফটওয়্যারের দরজা, মানুষের লগইন নয়, নিজের API চাবি
    //      (SMS ফোনের দরজার একই ছাঁচ); +২ EveryNewPaperFormCarriesItsBranchTest::EXCLUDED `sales_intel.connect.import.{check,reset}` —
    //      ফাইলের যাচাই আর ভুলে যাওয়া, কিছু লেখে না।
    //   ⓘ ছাড় নেয়নি (সারানো): ফোনের ৬ দরজায় can: (কন্ট্রোলারের middleware), ApiCall/LinkSend/LinkProduct-এ অডিট ও public_id,
    //      ABOS-সংযোগের তালিকা ৫০-এ ভাগ, ইমপোর্টের ফর্ম `create` (তালিকা নয়), বাছাইয়ের দরজায় `{drop}` ঠিকানায়, চাবির মালিক কোম্পানি ধরে
    // ⓘ ৫৮১ → ৫৮৭ (৭ ডিসেম্বর ২০২৬, fe/si-standalone-এ main আর fe/si-connect মেলানো): main-এর ৫৮১ + fe/si-connect-এর উপরের ৬টা (৪ OPEN_TO_THE_WORLD
    //   `api.sales_intel.ext.*` + ২ EXCLUDED `sales_intel.connect.import.{check,reset}`) — দুই শাখা আলাদা ৫৮১ গুনেছিল; নতুন ছাড় নেই।
    // ⓘ ৫৮৭ → ৫৯২ (৭ ডিসেম্বর ২০২৬, fe/si-standalone ধাপ ২ ও ৩ — ছাদ তখন বাড়ানো হয়নি, Mac রান ৮ ডিসেম্বর লাল ধরল; মালিকের স্থায়ী
    //   অনুমতিতে সমন্বয়কের ok, মালিককে জানানো): +২ EveryRouteIsGuardedTest `sales_intel.consent.{show,answer}` — ডিপোর মালিক লগইন
    //   ছাড়াই লিংকে দেখেন কী চাওয়া হচ্ছে আর হ্যাঁ/না দেন; টোকেন একটা চাবিরই, ৪৮ অক্ষর, কেবল তার সম্মতি বদলায় (নমুনা v6 পর্দা ২৪);
    //   +৩ EveryNewPaperFormCarriesItsBranchTest::EXCLUDED `sales_intel.connect.sales_file.{check,columns,reset}` — ফাইলের যাচাই,
    //   কলামের নাম মনে রাখা আর ভুলে যাওয়া; কাগজ বানায় না (এন্ট্রি API-র পথেই ঢোকে, শাখা সেখানে)।
    // ⓘ ৫৯২ → ৫৯৪ (৮ ডিসেম্বর ২০২৬, fe/si-standalone ধাপ ৪ — নমুনা v6 পর্দা ২৭-এর "GET SR" আর "GET আমার পাঠানোর ফল"; মালিকের স্থায়ী অনুমতিতে
    //   সমন্বয়কের ok, মালিককে জানানো): +২ EveryRouteIsGuardedTest::OPEN_TO_THE_WORLD `api.sales_intel.ext.{team,results}` — একই বাইরের
    //   দরজা, নিজের API চাবি; team-এ scope read আর ডিপোর চাবিতে কেবল নিজের রুটের SR (ফোন নম্বর নয়); results কেবল নিজের চাবির পাঠানো।
    // ⓘ ৫৯৪ → ৫৯৫ (৮ ডিসেম্বর ২০২৬, fe/si-standalone ধাপ ৯ — পরিকল্পনার গ-৫ ডিপোর মজুদ, নমুনা v6 পর্দা ২৭ "POST মজুদ"; মালিকের স্থায়ী
    //   অনুমতিতে সমন্বয়কের ok, মালিককে জানানো): +১ EveryRouteIsGuardedTest::OPEN_TO_THE_WORLD `api.sales_intel.ext.stock.store` — একই
    //   বাইরের দরজা, নিজের API চাবি, scope stock; ডিপোর চাবিতে কেবল নিজের ডিপো।
    //   ⓘ লগইনের নতুন নকশা, ধাপ ক–চ (fe/login-v2, মালিকের ok ৮ ডিসেম্বর ২০২৬: "হ্যাঁ, ৬২৭ করো"): ৫৮১ + ৪৬ = ৬২৭ —
    //   +১৪ OPEN_TO_THE_WORLD (লগইনের আগের দরজা: কোড, পাসকি, QR), +১৫ ANY_SIGNED_IN_USER (নিজের ডিভাইস, পাসকি, ব্যাকআপ কোড, idle,
    //   QR-এর ফোন), +১৫ শাখার ছাপের EXCLUDED (লগইনের ধাপ, কাগজ নয়), +২ EveryChangeableRowRemembersWhoChangedItTest::EXEMPT
    //   ⓘ নিষ্ক্রিয়তার মিনিট নিজে বাছা (মালিক, ৮ ডিসেম্বর ২০২৬; সমন্বয়কের ok, মালিকের দেওয়া ক্ষমতায় "যদি লাগে যা ভালো মনে হয় তা করো"):
    //   ৬২৭ + ২ = ৬২৯ — একটাই দরজা `me.idle` (নিজের একটা সেটিং): +১ ANY_SIGNED_IN_USER, +১ শাখার ছাপের EXCLUDED (লগইনের পরের ধাপ, কাগজ নয়)
    // ⭐ ৬২৯ → ৬৩৬ (+৭) — লগইনের নতুন সাত দরজা, EveryRouteIsGuardedTest-এ প্রতিটার নিজের কারণসহ: login.sso, login.sso.back,
    //   me.sso.link, me.sso.unlink, api.auth.pin.store, api.auth.pin.check, api.auth.pin.destroy (Google · Microsoft · SSO ·
    //   অ্যাপ PIN, মালিকের আদেশ ৮ ডিসেম্বর ২০২৬); ceiling 629→636, coordinator OK 8 Dec (owner delegation)
    // ⭐ ৬৩৬ → ৬৩৮ (+২) — EveryNewPaperFormCarriesItsBranchTest::EXCLUDED-এ login.sso আর me.sso.link (দুটোই কাগজ নয়; login.code ও
    //   me.idle-এর একই ধাঁচ); ceiling 636→638, coordinator OK 8 Dec (owner delegation)
    // ⓘ ৬৩৮ + ১৪ = ৬৫২ (৯ ডিসেম্বর ২০২৬, demo/9dec-login-এ demo/8dec-b আর fe/login-v2 মেলানো): দুই শাখাই main-এর ৫৮১ থেকে গুনেছিল —
    //   demo-র দিকের +১৪ (৫৮১ → ৫৯৫, si-connect/si-standalone) + login-এর দিকের +৫৭ (৫৮১ → ৬৩৮); নতুন ছাড় নেই।
    // ⭐ ৬৩৮ → ৬৪১ (+৩) — লগইনের আমন্ত্রণের তিন খোলা দরজা, EveryRouteIsGuardedTest::OPEN_TO_THE_WORLD-এ প্রতিটার নিজের কারণসহ:
    //   invite.show, invite.password, invite.sso ([[InviteController]]); ceiling 638→641, owner OK 9 Dec 2026
    //   demo/9dec-login-এ: ৬৫২ → ৬৫৫ (+৩, একই তিন দরজা), owner OK 9 Dec 2026
    // ⭐ ৬৪১ → ৬৪৩ (+২) — ফোনের Google/Microsoft লগইনের দুই খোলা দরজা, OPEN_TO_THE_WORLD-এ প্রতিটার নিজের কারণসহ:
    //   login.app_sso (ফোনের ব্রাউজার এখান থেকে provider-এ যায়), api.auth.sso (এককালীন টিকিট + ফোনের নিজের PKCE verifier
    //   → টোকেন); ceiling 641→643, owner OK 9 Dec 2026
    // ⭐ ৬৪৩ → ৬৪৫ (+২) — ফোনের আঙুলের ছাপের (Android passkey) দুই খোলা দরজা, OPEN_TO_THE_WORLD-এ প্রতিটার নিজের কারণসহ:
    //   api.auth.passkey.options (লগইনের আগের প্রশ্ন), api.auth.passkey (উত্তর → টোকেন); ceiling 643→645, owner OK 9 Dec 2026
    // ⭐ ৬৪৫ → ৬৪৭ (+২) — ফোনের "আমি" পাতায় আঙুলের ছাপ চালু করার দুই দরজা, EveryRouteIsGuardedTest::TOKEN_SYNC-এ প্রতিটার নিজের কারণসহ:
    //   api.auth.passkey.add.options, api.auth.passkey.add (আবার পাসওয়ার্ড, abilities:app, throttle:10,1); ceiling 645→647, owner OK 10 Dec 2026
    //   demo/9dec-login-এ: ৬৫৫ → ৬৬১ (+৬, একই ছয় দরজা: api.auth.sso, login.app_sso, api.auth.passkey.options, api.auth.passkey,
    //   api.auth.passkey.add.options, api.auth.passkey.add), owner OK 9 + 10 Dec 2026
    // ⭐ ৬৪৭ → ৬৪৯ (+২) — অফিসের SSO, SAML 2.0-র দুই খোলা দরজা, OPEN_TO_THE_WORLD-এ প্রতিটার নিজের কারণসহ: login.saml.metadata
    //   (IdP-তে বসানোর প্রকাশ্য SP মেটাডেটা), login.saml.acs (IdP-র সই করা উত্তর — মানুষের চাবি থাকা অসম্ভব; [[SamlController]]);
    //   ceiling 647→649, owner OK 9 Dec 2026 (login-v2-এর দুই +২-এর সাথে মেশানো: ৬৪৫, ৬৪৭)
    // ⭐ ৬৬১ → ৬৬৩ (+২) — 1.5.6-এ দুই শাখা মেশানো: উপরের login-v2-এর ৬৬১-র সাথে SAML-এর একই দুই দরজা (login.saml.metadata, login.saml.acs),
    //   SAML শাখায় ৬৪৭→৬৪৯ হিসেবে লেখা ছিল; owner OK 9 Dec 2026। নতুন কোনো দরজা নয় — কেবল দুই শাখার যোগফল।
    // ⭐ ৬৬৩ → ৬৬৪ (+১) — EveryNewPaperFormCarriesItsBranchTest::EXCLUDED `pos.display.push`: কাউন্টার নিজের বিলের অবস্থা ক্রেতার
    //   ডিসপ্লের জন্য ১৫ মিনিটের ক্যাশে রাখে ([[CustomerDisplayController::push()]], শাদা-তালিকা [[CustomerDisplayState]]); কাগজ নয়, টাকা নয়,
    //   ডাটাবেজে কিছু লেখে না — শাখা কেবল ক্যাশের চাবিতে। coordinator OK 13 Dec 2026 (owner delegation 28 Nov; ক্রেতার ডিসপ্লে owner OK 12 Dec)
    // ⭐ ৬৬৪ → ৬৬৭ (+৩) — e1e2a1532-এ বসানো তিনটা ছাড়, তখন ছাদ বাড়ানো হয়নি (Tab 2 ধরেছে, ১৩ ডিসেম্বর ২০২৬):
    //   +২ EveryNewPaperFormCarriesItsBranchTest::EXCLUDED `pos.purchase.piece`, `pos.purchase.pieces_file` — ক্রয় কাউন্টারে IMEI/সিরিয়াল
    //   যাচাই আর ফাইল পড়া; কেবল পড়ে, JSON দেয়, কিছু লেখে না — শাখার পিন বিল রাখায় (purchase.direct.store)
    //   +১ MoneyIsNeverAFloatTest::FLOAT_IS_DELIBERATE `RetailDashboard` — চার্টের আঁকার মাপ ([[Svg]] float নেয়); টাকা bcmath স্ট্রিং
    //   coordinator OK 13 Dec 2026 (owner delegation 28 Nov; গ্যাজেট ক্রয় কাউন্টার owner OK 11 Dec, রিটেইল ড্যাশবোর্ড owner OK 12 Dec)
    // ⭐ ৬৬৭ → ৬৭২ (+৫; ভিত্তি r156n-এর ৬৬৭, e1e2a1532-এর তিনটা সহ) — প্ল্যাটফর্ম ব্যবস্থাপনা, ধাপ ক (মালিকের সিদ্ধান্ত ১৩ ডিসেম্বর ২০২৬: *"গ্রাহক অনুরোধ করবে, নিজে নিবন্ধন করবে"*):
    //   +৩ EveryRouteIsGuardedTest::OPEN_TO_THE_WORLD — platform.signup, platform.signup.store, platform.request.store (লগইনের আগে নিবন্ধন
    //   আর অনুরোধ; throttle ৫/ঘণ্টা, ফাঁদ-ঘর, ABOS_PLATFORM বন্ধে ৪০৪); +১ EveryChangeableRowRemembersWhoChangedItTest::EXEMPT — PlatformEvent
    //   (প্ল্যাটফর্মের নিজের একবার-লেখা খাতা); +১ ACodeMadeFromANameCanComeOutEmptyTest::HANDLED — PlatformDesk (খালি কোডে এলোমেলো C-কোড)। coordinator OK 13 Dec 2026 (owner delegation 28 Nov; plan owner OK 13 Dec)
    // ⭐ ৬৭২ → ৬৭৩ (+১) — EveryNewPaperFormCarriesItsBranchTest::EXCLUDED 'platform.staff.roles.save': প্ল্যাটফর্ম অ্যাডমিন কর্মী-ভূমিকার নাম আর
    //   কাজ ঠিক করেন — সব কোম্পানির উপরে, কাগজ-টাকা-শাখা নেই (মালিক, ১৪ ডিসেম্বর ২০২৬: "আলাদা রুল ক্রিয়েট করতে পারবে"); platform_roles-এর
    //   কাঁচা কোয়েরি model-এ নেওয়া হলো, তাই সেখানে ছাড় লাগেনি। coordinator OK 14 Dec 2026 (owner delegation 28 Nov)
    // ⭐ ৬৭৩ → ৬৭৬ (+৩) — গ্যাজেট কাউন্টারের শাখাগুলো (pos-gadget-ui/exchange/return-used/warranty/emi, pos-bangla-qr) রিলিজে মেলানো
    //   (মালিক, ১৪ ডিসেম্বর ২০২৬: "যা কিছু কমপ্লিট করা আছে সমস্ত কিছু লাইভে দাও"); প্রতিটা শাখা নিজের রানে সবুজ ছিল, তিনটা ছাড় তাদের নিজের
    //   কারণসহ (যেমন কার্ড-মেশিনের দরজা: কাগজ-টাকা নেই, বিক্রিই পাহারা দেওয়া দরজা)। coordinator OK 14 Dec 2026 (owner delegation 28 Nov)
    /*
     * ⚠️ ৬৭৬ → ৭১৫, ১৬ ডিসেম্বর ২০২৬ — মালিকের "ওকে" ("যা আছে সব কিছু লাইভে দাও, টেস্ট হইলে"), পথ খ।
     * ⓘ বাড়তি ৩৯-এর বেশিরভাগ প্ল্যাটফর্মের কাজের (EveryRouteIsGuardedTest-এ প্ল্যাটফর্মের পাতার ছাড়, প্রতিটা কারণসহ) —
     *   সেগুলো আগেই লাইভে। ⭐ ছাদ এখন মাপা সংখ্যায়, তাই নতুন একটাও ঢুকবে না। ⛔ ঋণ: প্ল্যাটফর্মের পাতার অনুমতি ঠিক
     *   করে ছাড়গুলো সরানো, আর সরানোর সাথে সাথে ছাদ নামানো।
     */
    /*
     * ⭐ 715 → 696, 20 Dec 2026 (shop PWA): the open shop's 20 OPEN_TO_THE_WORLD rows became one door row
     *   (DOORS_THAT_CHECK_THEIR_OWN_KEY → OpensTheShopDoor, proved by AShopDoorShutsEveryShopPageUnlessTheShopIsLiveTest) - −19.
     */
    /*
     * ⭐ 696 → 743: মালিকের ৭৫৬-এর OK-এর ভেতরে, ১৯ ডিসেম্বর এখনকার সংখ্যায় বসানো; শুধু নামবে।
     *   ⓘ 696 was set on the belief that int stood at 715 or less; it stood at 756 (the owner's 756 OK of 18 Dec lived only on
     *   fe/merge-rehearsal-6). Counted on int d05af162a with the test's own rule: 743.
     */
    // ⭐ 743 → 737, 20 Dec 2026: Sales Intel's 7 ext addresses behind their key door (AuthenticatesAnApiKey), one door row
    // ⭐ 737 → 725, 20 Dec 2026: the repair shop's 13 open pages with a company code behind OpensTheRepairDoor, one door row
    // ⭐ 725 → 720, 20 Dec 2026: the repair status link's 5 pages behind TokenDoor (RepairTrackDoor, the job's public id)
    // ⭐ 720 → 718, 20 Dec 2026: the depot's consent link (2 pages) behind TokenDoor (DepotConsentDoor)
    // ⭐ 718 → 716, 20 Dec 2026: CRM's chat send (ChatWidgetDoor, like its messages) and web form (WebFormDoor) behind TokenDoor
    // ⭐ 713 → 736, 21 Dec 2026 (Abos CO, under the owner's 756 OK of 18 Dec): int had already grown to 721 by merges (the Mac run
    //   rt21v2 counted it); +11 Commerce's list PAPERS, a list nobody had counted (each row a buyer's page or a printed paper);
    //   +1 crm.shop_visit.seed (EXCLUDED: writes the default questions, no paper or branch); +1 the phone counter's top-8 order
    //   (KNOWN: SUM only sorts); +1 own backup's two information_schema reads (DECLARED); +1 the shop's browse page (EXEMPT: a buyer's
    //   page). Fixed instead of excused the same day: 7 decimal casts, 12 float files (Geo, Money::ceilWhole, treemap → Svg),
    //   2 dealer walls, 4 party look-ups by reach, core ↔ demo boundary (DemoBusiness → database/seeders).
    // ⭐ 736 → 738, 22 Dec 2026: CRM's form PAPERS list (2 rows: the chat iframe's own html colour, the contact tree's indent) was never counted
    // ⭐ 738 → 748, 22 Dec 2026: CRM's list PAPERS (11 rows — one record's page, a print, a buyer-facing page) were never counted; −1 the portal help-article HANDLED row (moved into PortalTickets)
    // ⭐ 748 → 771, 22 Dec 2026 (Abos CO): a counting slip, no new row — the 738 → 748 step counted CRM's list PAPERS as 11 rows; the
    //   list holds 33 (counted on the Mac, tree 9f25a3346, with this test's own rule; the same 33 since eac5f2d81). ⛔ debt: move CRM pages
    //   that are a list behind x-ui.toolbar and drop their rows, and lower this with each one.
    // ⭐ 771 → 780, 22 Dec 2026 (Abos CO): Service's printed papers and customer pages (EveryServiceFormAndPageFollowsTheHouseRulesTest::PAPERS)
    //   were a list nobody had counted — now counted; plus the day's new rows, each with its reason (branch.start_all: the person's own choice).
    //   Counted on the Mac with this test's own rule at int 9086cbe00: 780. ⛔ debt as before — only down from here.
    // ⭐ 780 → 797, 22 Dec 2026 (Abos CO): Service's list PAPERS (17 rows - printed papers and single-record pages beside its lists) was a
    //   list nobody had counted; counted on the Mac with this test's rule at int 8c… (this commit's parent). ⛔ only down from here.
    // ⭐ 797 → 799, 23 Dec 2026 (Abos CO's OK): 797 গোনায় দুটো তালিকা বাদ পড়েছিল, নতুন ছাড় নয় — both rows are `branch.start_all`
    //   (the owner's 22 Dec "start in all branches" choice): EveryNewPaperFormCarriesItsBranchTest::EXCLUDED +1 came in with the
    //   748 → 771 step (99a3c3ee1, true total 772) and EveryRouteIsGuardedTest::ANY_SIGNED_IN_USER +1 with the 771 → 780 step
    //   (4dbcc859c, true total 782). Measured with this test's own reflection rule at every ceiling commit: 736, 738, 771→772,
    //   780→782, 797→799; df4bdacf4 and int 70e75d0f6 both 799. ⛔ only down from here.
    // ⭐ 799 → 872, 23 Dec 2026 (Abos CO, after reading every row): not a looser check — a wider one. TheBranchWallStandsOnEveryDocument
    //   used to look only at HasDocumentStatus papers (19); since 7e10ac5eb it looks at every company model with a branch_id (200+), and
    //   each model that is not walled must say why: NO_WALL_ON_PURPOSE 4 → 56 with fe/branch-wall-guard (4c1b793f8, +52), then 20 Beauty
    //   models + Inventory ProductBranch (cf8c05260, +21) — the booking engine works across branches and walls on its paths (BranchWall::guard).
    //   Measured by Tab 3 with this test's own reflection rule at every first-parent commit from 29c074fb7^: 799 until 4c1b793f8, then 851, 872.
    //   ⛔ only down from here.
    private const CEILING = 872;

    /*
     * ── ⚠️ ২২২ → ২২৪, ২৩ সেপ্টেম্বর ২০২৬ ───────────────────────────
     * দুইটা সারি: `EveryRouteIsGuardedTest::ANY_SIGNED_IN_USER`-এ
     * `system_admin.notice.index` আর `system_admin.notice.show`।
     *
     * ⛔ নোটিশের পড়ার দরজায় `can:` বসানো **যায় না**, আর কারণটা
     * ফিচারটার নিজের সংজ্ঞায়: নোটিশ যাঁদের জন্য লেখা তাঁরাই পড়বেন।
     * ⚠️ চাবি চাইলে ঠিক তাঁরাই বাদ পড়তেন, আর যে নোটিশ প্রাপক পড়তে
     * পারেন না সেটা নোটিশই নয়।
     *
     * ── ⓘ তাহলে পাহারা কোথায় ─────────────────────────────────────
     * শ্রোতায়। ⓘ `show()` নিজে মেলায় নোটিশটা এই মানুষটার ভূমিকার
     * কি না, আর না হলে **৪০৪** — ৪০৩ নয়, যাতে অচেনা কেউ নোটিশটার
     * অস্তিত্বও জানতে না পারেন। ⚠️ `$this->authorize()` দিয়ে লিখলে
     * ওটা ৪০৩ হত, আর ঐ পার্থক্যটা এখানে আসল।
     *
     * ⓘ `index`-এ মেলানোর কিছু নেই — যাঁর চাবি নেই তিনি কেবল
     * **নিজের** নোটিশগুলোই দেখেন ([[NoticeBoard::forUser()]])।
     *
     * ⭐ তবু দুইটাই ছাড়ের ঘরে গোনা হচ্ছে, আর সেটাই ঠিক: কারণ থাকা
     * মানে ছাড়টা ছাড় নয় — এমন নয়।
     */

    /*
     * ── ⚠️ ২২১ → ২২২, ২২ সেপ্টেম্বর ২০২৬ ───────────────────────────
     * একটা সারি: `EveryRouteIsGuardedTest::ANY_SIGNED_IN_USER`-এ
     * `licence.show`।
     *
     * ⓘ লাইসেন্সের পর্দাটা তালার বাইরে থাকতেই **হয়** — নাহলে কাগজ
     * না থাকলে ব্যবস্থাটা নিজের বন্ধ হওয়ার কারণটাই দেখাতে পারত না,
     * আর মেরামতের পথও থাকত না। ⚠️ `can:` বসালে দুষ্টচক্র: অনুমতি
     * পড়তে ডাটাবেজ লাগে, আর ঐ পথটাই তখন বন্ধ।
     *
     * ⭐ তবু এটা ছাড়ের ঘরেই গোনা হচ্ছে, আর সেটা ঠিক: কারণ থাকা মানে
     * ছাড়টা ছাড় নয় — এমন নয়। ⓘ কেউ যদি একদিন তালাটা তুলে দেন,
     * এই সারিটাও তুলে ছাদ ২২১-এ ফেরত নেওয়া উচিত।
     */

    /*
     * ── ⓘ ২১৯ → ২২১, ২২ সেপ্টেম্বর ২০২৬ ───────────────────
     * একটা সারি: `OnlyTheEngineWritesToTheLedgerTest::WRITES_ONLY_THE_SEAL`
     * — [[LedgerChain]] ইঞ্জিন এড়িয়ে খতিয়ানে লেখে, তবে কেবল
     * সিলের ঘর।
     *
     * ⭐ নতুন পাহারাটা দুইটা তালিকা নিয়ে এসেছে, কিন্তু এখানে
     * গোনা হয়েছে **একটা**। ⓘ `THE_ENGINE` ছাড় নয় — সে নিয়মটার
     * সংজ্ঞা, আর তার নাম মুছলে পাহারা শক্ত হয় না।
     *
     * ⚠️ সিদ্ধান্তটা ইচ্ছাকৃত: এক তালিকায় দুইটা নাম রাখলে হিসাবটা
     * উল্টো কথা বলত — ইঞ্জিনকে একটা অজুহাত লিখত।
     *
     * ⓘ `LedgerChain` যদি কখনো `debit`/`credit`-ও ছোঁয়, তখন এই
     * সারিটা একটা গর্ত হয়ে যাবে — আর সেই দিনটার জন্যই এটা
     * এখানে গোনা হলো।
     *
     * ── ⚠️ দ্বিতীয় সারিটা আমার নয়, আর তবু গোনা ───────────
     * হিসাব করে পেয়েছিলাম ২২০ (২১৯ + আমার একটা), মেপে এল
     * ২২১। ⛔ অনুমান করে ছাদ বসানো মানে একটা সংখ্যা লেখা
     * যার কারণ কেউ জানে না, তাই প্রতিটা তালিকার আকার
     * গুনে দেখা হয়েছে।
     *
     * ⓘ বাড়তি সারিটা `EveryListScreenPaginatesTest::STILL_BEING_DONE`-এ:
     * `approval.flow.index`, একজন সহকর্মীর staged কাজ। ⭐ সংখ্যাটা
     * **মাপা**, অনুমান করা নয়।
     */

    /*
     * ── ⚠️ ২১৬ → ২১৯, ২২ সেপ্টেম্বর ২০২৬ — আর এটা একটা সিদ্ধান্ত ─────
     * তিনটা সারি যোগ হয়েছে `EveryUserListAsksWhichCompanyTest::EXEMPT_QUERY`
     * থেকে, আর **একটাও নতুন ছাড় নয়** — আগের একটা ছাড়কে ভেঙে তিনটা করা
     * হয়েছে।
     *
     * ⓘ আগে `ProfileController.php` আর `LoginHistoryController.php`
     * **ফাইল ধরে** ছাড় পেত, তাই গোনায় আসত দুইটা সারি। ⛔ কিন্তু
     * ফাইল-ছাড় ঐ ফাইলের **ভবিষ্যতের ভুলগুলোও** ঢেকে দিত।
     *
     * ⭐ এখন ছাড়টা কোয়েরি ধরে, তাই তিনটা আলাদা কোয়েরি তিনবার গোনা হয়।
     * ⚠️ সংখ্যাটা বেড়েছে, অথচ **পাহারা শক্ত হয়েছে** — আর সেটাই এই
     * ছাদটার একটা সীমা: সে ছাড়ের **সংখ্যা** গোনে, **সূক্ষ্মতা** নয়।
     *
     * ⓘ যদি কেউ পরে ঐ তিনটা কোয়েরি সরিয়ে দেন, ছাদটা ২১৬-এ ফেরত নেওয়া
     * উচিত — আর ছাড়ের নিজের পাহারা (`test_every_exemption_still_belongs
     * _to_a_real_query`) সেদিন লাল হয়ে মনে করিয়ে দেবে।
     */

    public function test_the_excuses_only_go_down(): void
    {
        $lists = $this->keyedLists();
        $total = 0;

        foreach (self::EXCUSES as $name) {
            $total += $lists[$name] ?? 0;
        }

        $this->assertLessThanOrEqual(self::CEILING, $total, implode("\n", [
            "\n⛔ ছাড়ের মোট সংখ্যা {$total}, ছাদ ".self::CEILING.'।',
            '',
            'ⓘ প্রতিটা ছাড় একটা করে নিয়ম যা আর খাটে না। ⚠️ আলাদা করে',
            'প্রতিটা যোগ যুক্তিসঙ্গত মনে হয় — বেড়ে যাওয়াটা কেবল মোটেই',
            'দেখা যায়, আর সেজন্যই এই সংখ্যাটা আছে।',
            '',
            '⭐ ছাড় না বাড়িয়ে জিনিসটা সারানোই আসল উত্তর। সত্যিই বাড়াতে',
            '   হলে CEILING বদলান — কারণসহ, কমিটে।',
        ]));
    }

    /**
     * ⭐ অশ্রেণিবদ্ধ একটা তালিকা মানেই সিদ্ধান্ত নেওয়া হয়নি।
     *
     * ⛔ এটা না থাকলে পাহারাটা নিজেই ফাঁকি দেওয়ার পথ হত: নতুন ছাড়গুলো
     * একটা **নতুন নামের** তালিকায় বসালে গোনাটা বাড়ত না, আর ছাদটা
     * চিরকাল সবুজ থাকত। ⓘ অর্থাৎ পাহারা থাকত, ছাড় বাড়ত।
     */
    public function test_no_list_escapes_by_being_new(): void
    {
        $known = array_merge(self::EXCUSES, self::NOT_EXCUSES);

        foreach (array_keys($this->keyedLists()) as $name) {
            $this->assertContains($name, $known, implode("\n", [
                "\n⛔ নতুন একটা তালিকা পাওয়া গেছে: {$name}",
                '',
                'ⓘ এটা কি একটা **ছাড়** (নিয়ম পাশ কাটানোর সারি), নাকি একটা',
                '   **চাহিদা** (যা থাকতেই হবে)?',
                '',
                'ছাড় হলে EXCUSES-এ বসান আর CEILING-টা মিলিয়ে নিন।',
                'চাহিদা হলে NOT_EXCUSES-এ বসান — গোনায় আসবে না।',
                '',
                '⚠️ সিদ্ধান্তটা এড়ানো যায় না, আর সেটাই এই দাবির কাজ।',
            ]));
        }
    }

    /**
     * ⭐ আর ঘোষিত তালিকাগুলো সত্যিই আছে — গোয়েন্দা অন্ধ নয়।
     *
     * ── ⚠️ কেন এই দাবিটা ছাড়া উপরের দুইটা অর্থহীন ──────────────────
     * ⛔ `keyedLists()` খালি ফিরলে যোগফল হয় শূন্য (ছাদের নিচে, সবুজ) আর
     * লুপটা শূন্যবার চলে (সবুজ)। ⓘ অর্থাৎ **প্রতিফলন ভেঙে গেলে পাহারাটা
     * সবচেয়ে জোরে সবুজ বলে** — ঠিক সেই ছাঁচ যেটা আজ রাতে আটটা পাহারায়
     * পাওয়া গেছে।
     *
     * ⚠️ তালিকাটা ধরে ধরে মেলানো হয়, গোনা মিলিয়ে নয়: গোনা মিললেও
     * **অন্য** কোনো তালিকা উধাও হতে পারত।
     */
    #[DataProvider('declaredLists')]
    public function test_a_declared_list_is_really_found(string $name): void
    {
        $this->assertArrayHasKey($name, $this->keyedLists(), implode("\n", [
            "\n⛔ ঘোষিত তালিকাটা আর খুঁজে পাওয়া যাচ্ছে না: {$name}",
            '',
            'ⓘ তালিকাটা সত্যিই মুছে ফেলা হয়েছে? তবে EXCUSES বা NOT_EXCUSES',
            '   থেকেও নামটা সরান — আর ছাড় হলে CEILING কমান।',
            '',
            '⛔ নয়তো প্রতিফলনটাই ভেঙেছে, আর তখন এই গোটা পাহারা শূন্য গুনে',
            '   "সব ঠিক আছে" বলবে।',
        ]));
    }

    /** @return list<array{0: string}> */
    public static function declaredLists(): array
    {
        return array_map(
            static fn (string $name) => [$name],
            array_merge(self::EXCUSES, self::NOT_EXCUSES),
        );
    }

    /**
     * স্থাপত্যের পাহারাগুলোর প্রতিটা চাবিওয়ালা ধ্রুবক, আর তার আকার।
     *
     * ── ⓘ খোঁজা নয়, গঠন ──────────────────────────────────────────────
     * ⚠️ `grep` দিয়ে ধ্রুবক খুঁজলে মন্তব্যে লেখা উদাহরণও ধরা পড়ত, আর
     * সারি গুনতে গেলে কমা গুনতে হত। ⭐ প্রতিফলনে সংখ্যাটা **আসল**।
     *
     * ⓘ কেবল **চাবিওয়ালা** তালিকা: ছাড় আর চাহিদা দুইটাতেই পাশে কারণ
     * লেখা থাকে, তাই চাবি থাকে। ⛔ শব্দভাণ্ডার (`ENTRY_POINTS`,
     * `LANGUAGES`) সরল তালিকা, আর ওগুলো গোনার জিনিস নয়।
     *
     * @return array<string, int>
     */
    private function keyedLists(): array
    {
        $found = [];

        foreach (glob(base_path('tests/Feature/Architecture/*.php')) ?: [] as $file) {
            $class = __NAMESPACE__.'\\'.basename($file, '.php');

            if (! class_exists($class) || $class === self::class) {
                continue;
            }

            foreach ((new ReflectionClass($class))->getReflectionConstants() as $constant) {
                if ($constant->getDeclaringClass()->getName() !== $class) {
                    continue;
                }

                $value = $constant->getValue();

                if (! is_array($value) || $value === []) {
                    continue;
                }

                foreach (array_keys($value) as $key) {
                    if (! is_string($key)) {
                        continue 2;
                    }
                }

                $found[basename($file, '.php').'::'.$constant->getName()] = count($value);
            }
        }

        return $found;
    }
}
