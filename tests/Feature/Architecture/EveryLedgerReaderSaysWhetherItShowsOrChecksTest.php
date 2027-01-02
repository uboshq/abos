<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Tests\TestCase;

/**
 * খাতা পড়ে এমন প্রতিটা ফাইল বলে দেয়: সে **দেখায়**, নাকি **যাচাই করে** — ২৯ সেপ্টেম্বর ২০২৬।
 *
 * ── কেন ─────────────────────────────────────────────────────────────────
 * মালিকের নির্দেশ: হেডারে শাখা বাছলে সব জায়গায় কেবল সেই শাখার ডাটা। ⛔ কিন্তু
 * খাতার সব পাঠে শাখা-ছাঁকনি বসালে টাকার নিয়মগুলো ভুল সিদ্ধান্ত নিত — বাকির
 * সীমা অন্য শাখার বকেয়া না গুনে পার হতে দিত, টিল শূন্যের নিচে নামত, খাতার
 * সিল অর্ধেক সারি দেখে "অক্ষত" বলত।
 *
 * ⭐ তাই দুই তালিকা:
 *   SHOWS  — পর্দা, ড্যাশবোর্ড, ফোনের দেখানো: **দেখার শাখা** মানবে
 *            ([[DataScope::viewBranchIds()]] / [[DataScope::viewsOneBranch()]])
 *   CHECKS — যাচাই, পোস্টিং, অখণ্ডতা, মাইগ্রেশন আর মূল উপকরণ: **গোটা কোম্পানি**,
 *            দেখার শাখা কখনো নয়
 *
 * ⛔ নতুন কোনো ফাইল খাতা পড়তে শুরু করলে তাকে এখানে উঠতে হয় — নইলে লাল। সিদ্ধান্তটা
 * এড়ানো যায় না, আর সেটাই এই দাবির কাজ।
 *
 * ⓘ রিপোর্টগুলো (`/Reports/`) এখানে নেই: তাদের পাহারা [[ReportEngine::branchWall()]]
 * আর [[EveryReportStandsBehindTheBranchWallTest]]।
 */
final class EveryLedgerReaderSaysWhetherItShowsOrChecksTest extends TestCase
{
    // ⓘ `balanceInView()` — দেখার জের, ভেতরে খাতা পড়ে ([[Account::balanceInView()]], অডিট ⛔১১, ৬ অক্টোবর ২০২৬)
    // ⓘ `activityBetween()` — এক সময়ের আয়-খরচ, বছর বন্ধের দাখিলা বাদে; এটাও খাতা পড়ে (৩০ ডিসেম্বর ২০২৬)
    private const PATTERN = '/LedgerEntry::query|table\(\'ledger_entries|LedgerBalances|->balanceOn\(|->balanceInView\(|->activityBetween\(/';

    /** @var array<string, string> দেখায় — দেখার শাখা মানবে (ধাপ খ) */
    private const SHOWS = [
        'app/Modules/Accounts/Services/PartyAdvances.php' => 'স্থিতিপত্রের অগ্রিম আর পুরনো পণ্যের বিক্রেতার পাওনা — কেবল দেখানো; শাখা ধরে যে ছাঁকে '
            .'সে-ই নিজের দেয়াল হাতে দেয় ($branches: BalanceSheetService, CoreReports; ৩০ ডিসেম্বর ২০২৬)',
        'app/Modules/Pos/Http/Controllers/GiftCardController.php' => 'গিফট কার্ডের দায়ের পাতা (CO/মালিক, ২০ ডিসেম্বর ২০২৬) — খাতায় 2151-এর জের '
            .'কার্ডগুলোর বাকির পাশে, কেবল দেখানো: balanceInView() দিয়ে দেখার শাখা ধরে, কার্ডগুলোও inViewedBranch()',
        'app/Modules/Accounts/Http/Controllers/VoucherController.php' => 'জার্নালের "পোস্টের আগে ও পরে জের" (মালিকের ok, ২ ডিসেম্বর ২০২৬) — '
            .'কেবল দেখানো, balanceInView() দিয়ে দেখার শাখা ধরে; পোস্টিং নিজে PostingEngine-এ, এখানে নয়',
        'app/Modules/Accounts/Support/PartyStatement.php' => 'লেজার (হিসাব বিবরণী, মালিক ১৫ নভেম্বর ২০২৬) — দলের পাতার খাতার হুবহু: দেখার শাখা ধরে '
            .'(ViewedBranch::narrow), তাই শেষ জের পাতার বকেয়া/দেনার সমান; অপর পাশের নাম খুঁজতে একই কাগজের সারি — কেবল নাম, অঙ্ক নয়',
        'app/Modules/Accounts/Dashboard/AccountsBoard.php' => 'হিসাবের বোর্ড (মালিকের চূড়ান্ত নমুনা, ১০ নভেম্বর ২০২৬ রাত) — আয়-ব্যয়, জের, খাতের যোগ সবই দেখার শাখা ধরে '
            .'(ViewedBranch::narrow / balanceInView); কেবল "বন্ধ মাসে দেরির সারি" গোটা কোম্পানির — মাস বন্ধ হয় কোম্পানি ধরে',
        'app/Modules/Inventory/Dashboard/InventoryBoard.php' => 'মজুদের বোর্ড — মজুদ খাতের মাসের ধারা, দেখার শাখা ধরে (ViewedBranch::narrow; মালিকের চূড়ান্ত নমুনা, ১০ নভেম্বর ২০২৬)',
        'app/Modules/Sales/Dashboard/SalesBoard.php' => 'বিক্রয়ের বোর্ড — লাভের সিঁড়ির খরচের খাত, দেখার শাখা ধরে (DataScope::viewBranchIds() প্রতিটা শাখার activityBetween; মালিকের চূড়ান্ত নমুনা)',
        'app/Modules/Accounts/Models/Voucher.php' => 'সইকারীর "অনুমোদন দিলে কী হবে" — টাকার খাতের জের, ভাউচার ফর্মের "খাতে আছে"-র একই হিসাব (Account::balanceInView(); নমুনা v4, ৯ নভেম্বর ২০২৬)',
        'app/Modules/Executive/Services/DailySummary.php' => 'প্রতিদিনের সারাংশ — হেডারে বাছা শাখার দিন (মালিক, ৭ নভেম্বর ২০২৬)',
        'app/Modules/Executive/Services/MonthClose/MonthBooks.php' => 'মাস শেষের হিসাব — লাভ-ক্ষতি, টাকা, পাওনা, দেনা, মজুদ, মূসক; হেডারে বাছা শাখা ধরে (ViewedBranch::narrow; মালিক, ১৭ নভেম্বর ২০২৬)',
        'app/Modules/Executive/Services/DayClosingService.php' => 'দিন শেষের হিসাব — টাকা এল/গেল, খরচ, জের, কর্মীর হাতে নগদ; হেডারে বাছা শাখার দিন (ViewedBranch::narrow, balanceOn শাখাসহ; মালিকের নমুনা v7, ১৮ নভেম্বর ২০২৬)',
        'app/Modules/Accounts/Services/DayBookService.php' => 'দৈনিক খতিয়ান — এক দিনের সব জাবেদা, হেডারে বাছা শাখা ধরে (ViewedBranch::narrow; মালিকের নমুনা v7, ১৮ নভেম্বর ২০২৬); জাবেদার ক্রমিক নম্বর গোটা কোম্পানির, যাতে শাখা বাছলে নম্বর বদলায় না',
        'app/Modules/Accounts/Services/DayChecklist.php' => 'দিন বন্ধের চেকলিস্ট আর পপআপ — নগদ নড়েছে কি না, কর্মীর হাতে নগদ, সরবরাহকারীকে দেওয়া, বন্ধ-না-হওয়া দিন: হেডারে বাছা শাখা ধরে (ViewedBranch::narrow); কেবল "দিনের ডেবিট = ক্রেডিট" গোটা কোম্পানির, কারণ একটা জাবেদা শাখা পেরিয়ে মেলে (মালিক, ১৮ নভেম্বর ২০২৬)',
        'app/Modules/Accounts/Resources/views/voucher/simple-form.blade.php' => 'রসিদ ও পরিশোধ ভাউচারে "খাতে আছে ৳…" — টাকার খাতের জের, দেখার শাখা ধরে (Account::balanceInView(); টাকা দেওয়ার পর্দার একই হিসাব; fe, ২৩ অক্টোবর ২০২৬)',
        'app/Modules/Purchase/Http/Controllers/PaymentController.php' => 'টাকা দেওয়ার পর্দায় "খাতে আছে ৳…" — টাকার খাতের জের, দেখার শাখা ধরে (Account::balanceInView(); নকশা #২৪, ২২ অক্টোবর ২০২৬)',
        'app/Modules/Accounts/Services/AccountLedger.php' => 'খাতের খাতা আর ছকের জের — ওয়েব আর ফোনের একই সেবা, দেখার শাখা ধরে (ViewedBranch::one(); মালিক, ১৭ অক্টোবর ২০২৬)',
        'app/Modules/Accounts/Http/Controllers/AccountLedgerApiController.php' => 'ফোনের ছক আর খাতের খাতা — জের [[AccountLedger]] থেকে, দেখার শাখা ধরে (ViewedBranch::one())',
        'app/Modules/Accounts/Dashboard/AccountsWidgets.php' => 'ড্যাশবোর্ডের টাকার ঘর',
        // ⭐ ফোনের উইজেট — ওয়েবের পাতার একই হিসাব, দেখার শাখায় (DataScope::inView; ২০ অক্টোবর ২০২৬)
        'app/Modules/Accounts/Widgets/ExpensesSummary.php' => 'ফোনের উইজেট: এই মাসের খরচ, খাত ধরে — দেখার শাখায়',
        'app/Modules/Accounts/Widgets/ProfitSummary.php' => 'ফোনের উইজেট: এই মাসের লাভ — দেখার শাখায়',
        'app/Modules/Customer/Support/CustomerListFilters.php' => 'গ্রাহক তালিকার বকেয়া ও অগ্রিমের ছাঁকনি — দেখার শাখা ধরে',
        'app/Modules/Customer/Http/Controllers/CustomerSummaryController.php' => 'গ্রাহকের সারাংশের বকেয়া — দেখার শাখা ধরে (পুনঃঅডিট ৯ অক্টোবর ২০২৬, গ্রাহক ১৩)',
        'app/Modules/Accounts/Http/Controllers/CashTillController.php' => 'টিলের তালিকা আর জের',
        'app/Modules/Accounts/Http/Controllers/ChartOfAccountsController.php' => 'খাতের তালিকার জের',
        'app/Modules/Accounts/Http/Controllers/FinanceControlController.php' => 'অর্থ-নিয়ন্ত্রণের পর্দা',
        'app/Modules/Accounts/Http/Controllers/MoneyCustodyController.php' => 'টাকা কার হাতে — পর্দা',
        // ⭐ ফোনের একই পর্দা — ওয়েবের পাতার একই সারি, দেখার শাখায় (১৭ অক্টোবর ২০২৬)
        'app/Modules/Accounts/Http/Controllers/MoneyPhoneController.php' => 'টাকা কার হাতে — ফোনের পর্দা, ওয়েবের পাতার একই হিসাব',
        'app/Modules/Accounts/Http/Controllers/VoucherListController.php' => 'ভাউচারের তালিকার অঙ্ক',
        'app/Modules/Accounts/Resources/views/coa/show.blade.php' => 'একটা খাতের পাতা',
        'app/Modules/Accounts/Services/AccountsFacts.php' => 'হিসাবের পর্দার তথ্য',
        'app/Modules/Accounts/Services/BalanceSheetService.php' => 'স্থিতিপত্রের পর্দা',
        'app/Modules/Accounts/Services/FinancialStatements.php' => 'আর্থিক বিবরণীর কাগজ — স্থায়ী সম্পদ আর নগদের নোট, লাভ-ক্ষতির তুলনা; স্থিতিপত্রের একই শাখার নিয়ম (ViewedBranch::one() / DataScope::inView(); মালিক, ১৭ নভেম্বর ২০২৬)',
        'app/Modules/Accounts/Services/GroupLedgerService.php' => 'দলগত খতিয়ানের পর্দা',
        'app/Modules/Customer/Http/Controllers/CustomerController.php' => 'গ্রাহকের পাতার বকেয়া (সীমার পাশে গোটা কোম্পানির বকেয়াও — সমন্বয়কারীর সিদ্ধান্ত)',
        'app/Modules/Customer/Services/CustomerMetrics.php' => 'গ্রাহকের পাতার অঙ্ক',
        'app/Modules/Finance/Http/Controllers/InstitutionController.php' => 'প্রতিষ্ঠানের পাতা',
        'app/Modules/Finance/Services/AccountAnalysis.php' => 'খাত-বিশ্লেষণের পর্দা',
        // ⛔ পুনঃঅডিট, ৯ অক্টোবর ২০২৬: আগে CHECKS-এ ছিল ("পোস্টিং"), অথচ ফাইলটা কেবল চার্জের রিপোর্ট — গোটা কোম্পানি দেখাত
        'app/Modules/Finance/Services/BankCharges.php' => 'ব্যাংক চার্জের রিপোর্ট — দেখার শাখায় (ViewedBranch::narrow)',
        'app/Modules/Finance/Services/BudgetService.php' => 'বাজেট বনাম আসল — পর্দা',
        'app/Modules/Finance/Services/CarrierAndLabourLedger.php' => 'বাহক আর শ্রমিকের খতিয়ান — পর্দা',
        'app/Modules/Finance/Services/CfoFigures.php' => 'অর্থ-প্রধানের সংখ্যা — পর্দা',
        'app/Modules/Finance/Services/WorkingCapital.php' => 'চলতি মূলধন — অর্থের ড্যাশবোর্ড আর ফোনের হোম, যেকোনো তারিখে, দেখার শাখার নাগালে (মালিক, ৯ নভেম্বর ২০২৬)',
        'app/Modules/Finance/Services/FinanceCharts.php' => 'অর্থের ড্যাশবোর্ডের আট চার্ট — দুই তারিখের জেরের ফারাক (খরচ, বিক্রি, বিক্রীত পণ্যের খরচ) পর্দায় দেখায়, কিছু আটকায় না',
        'app/Modules/Finance/Services/LoanBox.php' => 'অর্থের ড্যাশবোর্ডের ঋণের ঘর — ঋণ, ওভারড্রাফট, মূলধন আর সুদের খাতের জের পর্দায় দেখায়, কিছু আটকায় না',
        'app/Modules/Finance/Services/HeadTotals.php' => 'মাথাভিত্তিক যোগফল — পর্দা',
        'app/Modules/Purchase/Http/Controllers/PurchaseApiController.php' => 'ফোনের প্রিন্সিপালের খাতা — ওয়েবের সরবরাহকারীর পাতার একই সারি, দেখার শাখায় (ViewedBranch::narrow)',
        'app/Modules/Sales/Http/Controllers/CustomerLedgerApiController.php' => 'ফোনের দোকানের খাতা — ওয়েবের গ্রাহক-পাতার একই সারি, দেখার শাখায় (ViewedBranch::narrow)',
        'app/Modules/Finance/Services/InstitutionPosition.php' => 'প্রতিষ্ঠানের এক পাতা — জোড়া হিসাবের জের, হেডারে বাছা শাখায় (ViewedBranch::one())',
        'app/Modules/Inventory/Services/StockFacts.php' => 'মজুদের চার্টের টাকা — ঢোকা আর বেরোনো, কেনা দরে',
        'app/Modules/Sales/Services/RouteMetrics.php' => 'রুটের পর্দার অঙ্ক',
        'app/Modules/Sales/Services/SalesCustomerTrade.php' => 'গ্রাহকের কেনাবেচার পর্দা',
        'app/Modules/Supplier/Dashboard/SupplierWidgets.php' => 'ড্যাশবোর্ডের পাওনা',
        'app/Modules/Supplier/Http/Controllers/SupplierController.php' => 'সরবরাহকারীর পাতার পাওনা',
        // ⭐ পাওনা-দেনা নিশ্চিতকরণের চিঠি (ISA 505) — পক্ষের পাতার খাতার একই ভিত্তি, তাই পাতার মতোই দেখার শাখা ধরে (হিসাবের ফাঁক #১৯)
        'app/Modules/Customer/Http/Controllers/CustomerBalanceConfirmationController.php' => 'গ্রাহকের জের নিশ্চিতকরণের চিঠি — গ্রাহকের পাতার একই খাতা, দেখার শাখা ধরে',
        'app/Modules/Supplier/Http/Controllers/SupplierBalanceConfirmationController.php' => 'সরবরাহকারীর জের নিশ্চিতকরণের চিঠি — সরবরাহকারীর পাতার একই দেনার খাতা, দেখার শাখা ধরে',
        // ⭐ বছর-শেষের রেওয়ামিল (মালিক, ১৭ নভেম্বর ২০২৬ "ok")
        'app/Modules/Accounts/Services/YearEndTrialBalance.php' => 'বছর-শেষের রেওয়ামিল — আগে, সমন্বয়, পরে আর আগের বছর; হেডারে বাছা শাখা ধরে (ViewedBranch::one(), স্থিতিপত্রের একই নিয়ম) আর রিপোর্টের শাখার দেয়ালে (ReportEngine::branchWall)',
        // ⓘ নিজে থেকে পাঠানো (মালিকের "ok", ২৩ নভেম্বর ২০২৬) — 1.3.10-এর লাল
        'app/Core/Services/PartyAutoSend.php' => 'টাকা পাওয়ার বিজ্ঞপ্তির "যা যাবে" নমুনা — শেষ পাকা রসিদ, দেখার শাখা ধরে (ViewedBranch::narrow), যাতে অন্য শাখার পার্টি ও অঙ্ক নমুনায় না আসে',
    ];

    /** @var array<string, string> যাচাই করে — গোটা কোম্পানি, দেখার শাখা কখনো নয় */
    private const CHECKS = [
        'app/Modules/Accounts/Integrity/StockValueChecks.php' => 'খাতার মজুদের খাত আর মজুদের মূল্য মেলানো — গোটা কোম্পানির জের, হিসাবের স্বাস্থ্য-পরীক্ষা; দেখায় না (২১ ডিসেম্বর ২০২৬)',
        'app/Modules/Sales/Services/SalesInvoiceService.php' => 'unpost(): আগেই পুরো দাম মেটানো (প্যাকেজ/ওয়ালেট) শূন্য বিলের ভাউচার আদৌ বসেছিল কি না দেখা — নিজের বিলের সারি, উল্টানোর আগে; দেখায় না (CO, ba4, ১৯ ডিসেম্বর ২০২৬)',
        'app/Modules/Promotion/Services/PointsLiability.php' => 'পয়েন্টের দায় (IFRS 15) — ২১৬৩-এর গোটা কোম্পানির জের মেলানোর জাবেদার আগে; দায় কোম্পানির, শাখার নয় (রিওয়ার্ড পয়েন্ট P2, ২০ ডিসেম্বর ২০২৬)',
        'app/Modules/Mail/Http/Controllers/MailController.php' => 'মেইলের প্রেরকের কার্ড আর তালিকার চিহ্নে গ্রাহকের বকেয়া — গোটা কোম্পানির পাওনা (টাকা জমা নিন বোতামের আগে আসল অঙ্ক); কেবল customer.view চাবিতে',
        'app/Modules/Mail/Services/MailFields.php' => 'টেমপ্লেটের {বাকি টাকা} — গ্রাহককে পাঠানো চিঠিতে তার গোটা পাওনা; শাখা ধরে কাটলে চিঠিতে ভুল অঙ্ক যেত',
        'app/Modules/Sales/Services/AutoDues.php' => 'বিলের অটো বাকি — গ্রাহকের গোটা কোম্পানির জের, সব শাখার বিলে ভাগ (মালিক, ২৫ নভেম্বর ২০২৬); দেখার শাখা পরে বিলের তালিকা নিজেই মানে',
        // ⓘ শ্রম আইনের দুই পাঠক (২৫ নভেম্বর ২০২৬)
        'app/Modules/Hr/Services/HeldWages.php' => 'বাতিল ভাউচার খাতায় কখনো বসেছিল কি না — একটা ভাউচারের নিজের সারি, গোটা কোম্পানি; আধা দেখলে মজুরি দুইবার ছাড়া হত',
        'app/Modules/Hr/Services/WppfService.php' => 'তহবিলের ভিত্তির মুনাফা — আইনে গোটা কোম্পানির; শাখায় সীমিত মানুষ পর্দাটাই পান না (seesTheWholeCompany)',
        'app/Modules/Accounts/Services/NoteService.php' => 'নোট বাতিলের আগে মেলায়: নোটের (source_type, source_id) ধরে খাতায় সারি আছে কি না ↔ নোটের অবস্থা "পোস্ট" — দুটোই হলে উল্টায়; কেবল মাল ফেরতের নোটে নিজের সারি থাকে না। গোটা কোম্পানি: শাখা ছাঁকলে দাখিলা না পেয়ে না উল্টেই বাতিল হত',
        'app/Modules/Accounts/Services/TradeVoucherService.php' => 'ভাউচার উল্টানোর আগে মেলায়: ভাউচারের (source_type, source_id) ধরে খাতায় সারি আছে কি না ↔ ভাউচারের অবস্থা "পোস্ট" — দুটোই হলে উল্টায়। গোটা কোম্পানি, একই কারণ',
        'app/Modules/Accounts/Services/NetWorthStatement.php' => 'মালিকের নিট সম্পদ — প্রতিটা কোম্পানির গোটা খাতা, সব শাখা মিলিয়ে; মালিকের প্রশ্ন "সব বিক্রি-আদায় করে সব দেনা শোধ করলে কী থাকে", শাখার ভাগ নয় (ড্যা-৮, ২৫ অক্টোবর ২০২৬)',
        'app/Core/Services/SourceParties.php' => 'পর্দায় আগে থেকে থাকা কাগজের পক্ষ কে — খাতার সারি থেকে কেবল party_type/party_id, কোনো অঙ্ক নয়; কাগজটা তালিকার নিজের শাখা-ছাঁকনিতে আগেই বাছা, তাই খোঁজ গোটা কোম্পানি ধরে (নম্বরের পাশে পক্ষ, a5, ১৯ অক্টোবর ২০২৬)',
        'app/Modules/Accounts/Services/DeferredTaxService.php' => 'বিলম্বিত করের খাতের জের, জাবেদার আগে (IAS 12) — কর কোম্পানির, শাখার নয়; শাখায় সীমিত মানুষকে পাতাটাই ফেরায় (assertWholeCompany)',
        'app/Modules/Finance/Services/LeaseService.php' => 'ইজারার খাতের জের বিলম্বিত করের হিসাবে (carryingOn) আর কাগজ খাতায় বসেছে কি না — গোটা কোম্পানির, এক শাখা বাছলেও জাবেদার অঙ্ক বদলানো চলে না',
        'app/Modules/CreditControl/Services/ReceivableCreditLoss.php' => 'IFRS 9 ভাতার খাতের জের আর গ্রাহকের বকেয়া — গোটা কোম্পানি ধরে; ভাতা কোম্পানির, এক শাখার বকেয়া দেখে বসালে ভুল অঙ্ক পাকা হত (হিসাবের ফাঁক #১৮)',
        'app/Core/Concerns/PickableWhileOwing.php' => 'টাকার কাগজের বাছাইয়ে নিষ্ক্রিয় পক্ষের এখনো জের আছে কি না — গোটা কোম্পানি ধরে; জের শাখায় ভাগ হয় না (Customer/Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬)',
        'app/Modules/Accounts/Services/AccountService.php' => 'খাতের দিক বা মা বদলের আগে নিচে দাখিলা আছে কি না — গোটা কোম্পানি ধরে; দেখার শাখা খাটলে অন্য শাখার দাখিলা বাদ পড়ে বদল ভুল করে চলত (a6, ১৩ অক্টোবর ২০২৬)',
        'app/Modules/Accounts/Database/Migrations/2027_02_18_100000_an_account_says_which_parties_it_holds.php' => 'কোন খাতে আজ পক্ষসহ সারি আছে — খাত কোন পক্ষ রাখে তা আজকের খাতা থেকে; গোটা কোম্পানি, শাখা নয় (অডিট হিসাব ⚠️১২, ৭ অক্টোবর ২০২৬)',
        'app/Modules/Hr/Services/PayrollService.php' => '⛔ বাতিলের আগে বেতন-দেনা কতটা পরিশোধ হয়েছে — রান যত বসিয়েছিল আর খাতায় যত বাকি; গোটা কোম্পানি ধরে, কারণ দেনা এক খাতে আর রান গোটা কোম্পানির (অডিট HR ⚠️৬, ৬ অক্টোবর ২০২৬)',
        'app/Modules/Hr/Support/AdvanceBalance.php' => '⛔ কর্মীর খোলা অগ্রিম — বেতন থেকে কাটার সীমা আর খরচের দাবি মেটানো; কর্মীর নামে, গোটা কোম্পানি ধরে; অগ্রিম মানুষের, শাখার নয় (অডিট HR ⛔৪, ৬ অক্টোবর; মালিকের আদেশ ৭ অক্টোবর ২০২৬)',
        'app/Modules/Accounts/Services/MoneyTransferService.php' => 'স্থানান্তরের আগে বাক্সের সবচেয়ে কম জের — নিজের খাত, গোটা কোম্পানি ধরে; দেখার শাখা খাটলে অন্য শাখার দাখিলা বাদ পড়ে জের ভুল হত (অডিট ম৯, ৫ অক্টোবর ২০২৬)',
        'app/Modules/Finance/Services/OwnerCapital.php' => 'মালিকের শুরুর মূলধন — রেজিস্টার আর ৩১০০-এর জের মেলানো, গোটা কোম্পানি ধরে, শাখা আলাদা করে; দেখার শাখা খাটলে অন্য শাখার ফাঁক অদৃশ্য হত (৫ অক্টোবর ২০২৬)',
        'app/Core/Engines/Posting/PostingEngine.php' => 'খাতায় লেখা — পোস্টিং',
        'app/Core/Security/LedgerChain.php' => 'খাতার সিল — প্রতিটা সারি দেখতেই হয়',
        'app/Console/Commands/HandLoanParty.php' => 'পুরনো হাতধারের ভাউচারে নাম বসানো — একটা কাগজের নিজের খোলা দাখিলা উল্টে আবার বসায়, গোটা কোম্পানি ধরে; দেখার শাখা খাটলে অন্য শাখার সারি বাদ পড়ত (৫ অক্টোবর ২০২৬)',
        'app/Console/Commands/CustomerReceiptAccount.php' => 'বাগে ভুল খাতে বসা গ্রাহকের রসিদ — খোলা দাখিলা পড়ে উল্টে একই দিনে ঠিক খাতে (লাইভ, ৪ ডিসেম্বর ২০২৬)',
        'app/Core/Services/RevisionKeeper.php' => 'সংশোধনের আগে-পরের ছবি — একটা কাগজের নিজের খোলা দাখিলা, গোটা কোম্পানি ধরে; দেখার শাখা খাটলে অন্য শাখার সারি "আগে" থেকে বাদ পড়ত (৩ অক্টোবর ২০২৬)',
        'app/Core/Services/LedgerBalances.php' => 'মূল উপকরণ — ডাকার জন ঠিক করে শাখা',
        'app/Models/Company.php' => 'কোম্পানিতে পোস্টিং আছে কি না',
        'app/Modules/Accounts/Services/NoteAccounts.php' => 'নোটের চলতি খাত — পক্ষের খাতা কোন খাতে আছে, গোটা কোম্পানি ধরে (দেখানো নয়, অনুমতির তালিকা)',
        'app/Providers/AppServiceProvider.php' => 'LedgerBalances-এর বাঁধন',
        'app/Modules/Accounts/Database/Migrations/2026_09_09_100000_the_delivery_cost_had_nowhere_to_land.php' => 'তথ্য-সারাইয়ের মাইগ্রেশন',
        'app/Modules/Accounts/Database/Migrations/2026_10_24_100000_one_payable_head_held_three_different_debts.php' => 'তথ্য-সারাইয়ের মাইগ্রেশন',
        'app/Modules/Accounts/Integrity/AccountsChecks.php' => 'অখণ্ডতার পরীক্ষা',
        'app/Modules/Accounts/Integrity/FixedAssetChecks.php' => 'অখণ্ডতার পরীক্ষা — সম্পদের নিবন্ধন আর সম্পদের খাতের জের, গোটা কোম্পানি ধরে; দেখার শাখা খাটলে অন্য শাখার সম্পদ বাদ পড়ে মিলটা মিথ্যা হত (স্থায়ী সম্পদ ধাপ ৫, ১০ অক্টোবর ২০২৬)',
        'app/Modules/Accounts/Services/BankReconciliationService.php' => 'ব্যাংক মেলানো — খাতের পুরো জের, গোটা কোম্পানি ধরে (অডিট গ৬, ৪ অক্টোবর ২০২৬)',
        'app/Modules/Accounts/Models/Account.php' => 'মূল উপকরণ — balanceOn() শাখা নেয়, ডাকার জন ঠিক করে',
        'app/Modules/Accounts/Models/CashTill.php' => 'টিলের জের — টাকা বেরোনোর যাচাইয়ে',
        'app/Modules/Accounts/Models/Loan.php' => 'ঋণের বাকি — কিস্তির নিয়মে',
        'app/Modules/Accounts/Services/CashOnHand.php' => 'টিল শূন্যের নিচে নয়',
        'app/Modules/Accounts/Services/ChequeService.php' => 'চেকের পোস্টিং',
        'app/Modules/Accounts/Services/MonthEndChecklist.php' => 'মাস-শেষের অখণ্ডতা',
        'app/Modules/Accounts/Services/OpeningBalanceService.php' => 'খোলা জের — পোস্টিং',
        'app/Modules/Accounts/Services/YearEndService.php' => 'বছর বন্ধ — পোস্টিং',
        'app/Modules/Customer/Models/Customer.php' => 'মূল উপকরণ — বকেয়া (বাকির সীমা এখান থেকে পড়ে)',
        'app/Modules/Finance/Services/BankFacilityService.php' => 'ব্যাংক সুবিধার সীমা',
        'app/Modules/Finance/Services/ProfitDistribution.php' => 'লাভ বণ্টন — পোস্টিং',
        'app/Modules/Finance/Listeners/UndoThePaperOfACancelledVoucher.php' => 'বাতিল ভাউচার খাতায় বসেছিল কি না — একটা ভাউচারের নিজের সারি, শাখা নয় (Finance লাইন-নিরীক্ষা, ১৩ অক্টোবর ২০২৬)',
        'app/Modules/Customer/Sync/CustomerDueSync.php' => '⛔ ফোনের বকেয়া বাকির সীমার পাশে বসে — বিক্রয়কর্মী সীমা মেনে অর্ডার নেন; হেডারের শাখা ওয়েবের ধারণা, আর জলচিহ্ন শাখা বদলালে ভাঙত (৩০ সেপ্টেম্বর)',
        'app/Modules/Sales/Services/CustomerPapers.php' => '⛔ গ্রাহক-পোর্টাল: দেখছেন গ্রাহক নিজে, কর্মী নয় — পুরো পক্ষের খাতাই নিরাপত্তার নকশা; হেডারের শাখা এখানে নেই (৩০ সেপ্টেম্বর)',
        'app/Modules/Promotion/Services/PromotionReversal.php' => 'উপহার ফেরতে — উপহারের খরচ খাতায় উঠেছিল কি না, তবেই উল্টানো (৪ অক্টোবর ২০২৬); একটা কাগজের নিজের সারি, শাখা নয়',
        'app/Modules/Sales/Services/CreditExposure.php' => '⛔ বাকির সীমা — মালিকের "সীমা পরম", গোটা কোম্পানি',
        'app/Modules/Sales/Services/CustomerTargetService.php' => '⛔ ডিলারের মাসের লক্ষ্য — টাকা আদায় ডিলার ধরে (মালিক, ২ অক্টোবর); হেডারের শাখা বদলালে অর্জন বদলাত, অথচ ডিলারের লক্ষ্য একটাই',
        'app/Modules/Sales/Http/Controllers/SalesPrintController.php' => '⛔ ছাপা বিলে ডিলারের মাসের খাতা আর লক্ষ্য — কাগজ যায় ডিলারের হাতে; কে কোন শাখা বেছে ছাপলেন তাতে বিবরণী বদলালে কাগজটাই মিথ্যা হত (৩ অক্টোবর)',
        'app/Modules/Sales/Services/DeliveryChallanService.php' => 'চালানে বাকির দেয়াল',
        'app/Modules/Sales/Services/SalesReturnService.php' => 'ফেরতের পোস্টিং',
        'app/Modules/Sales/Services/ShiftService.php' => 'কাউন্টারের পালার নগদ মেলানো',
        'app/Modules/Supplier/Models/Supplier.php' => 'মূল উপকরণ — পাওনা',
        // ⭐ চালানের লোডিং খরচ (মালিক, ১৮ নভেম্বর ২০২৬ "ওকে")
        'app/Modules/Sales/Services/ChallanLoading.php' => 'চালানের লোডিং খরচ বাতিল/সম্পাদনায় — একটা চালানের নিজের খোলা দাখিলা আছে কি না দেখে উল্টায়, গোটা কোম্পানি ধরে; দেখার শাখা খাটলে অন্য শাখার সারি বাদ পড়ে উল্টানো বাদ পড়ত (DeliveryChallanService::unpost()-এর একই পাহারা)',
        // ⭐ সরবরাহকারীর বাকির দেয়াল (মালিক, ১৮ নভেম্বর ২০২৬)
        'app/Modules/Supplier/Services/SupplierCreditWall.php' => '⛔ সরবরাহকারীর বাকির সীমা — দেনা আর বিল-না-আসা মাল, গোটা কোম্পানি ধরে; সীমা সরবরাহকারীর, শাখার নয় (গ্রাহকের CreditExposure-এর একই নিয়ম); তালিকার ঘরও দেয়াল যা দেখে তা-ই',
        'app/Modules/Purchase/Services/PurchaseBillService.php' => 'বিলের দামে মালের দামের সংশোধনী — একটা বিলের নিজের খোলা দাখিলা উল্টে মিলিয়ে আবার বসায়, গোটা কোম্পানি ধরে; দেখার শাখা খাটলে অন্য শাখার সারি বাদ পড়ত (ক্রয় ⚠️৩, ১০ অক্টোবর ২০২৬)',
        // ⓘ পার্টিকে বার্তা (মালিকের "ok", ২৩ নভেম্বর ২০২৬) — 1.3.10-এর লাল
        'app/Core/Services/PartyMessages.php' => 'লেখার {due} — পার্টির এখনকার মোট বাকি, পক্ষের সব দাখিলা সব শাখার (PartyLedger::withoutUndoneEdits, হিসাব বিবরণীর একই ভিত্তি); বার্তাটা পার্টির কাছে যায়, তাই তার পুরো বাকিটাই — পাঠানো মানুষটার শাখারটা নয় (owner, 24 Nov 2026: whole due by decision)',
    ];

    public function test_every_ledger_reader_is_declared_and_no_declaration_is_stale(): void
    {
        $found = $this->readers();
        $declared = array_merge(array_keys(self::SHOWS), array_keys(self::CHECKS));

        $this->assertGreaterThan(40, count($found), 'খোঁজাটাই ভেঙেছে — খাতা পড়া ফাইল মাত্র '.count($found).'টা।');

        $undeclared = array_values(array_diff($found, $declared));
        $stale = array_values(array_diff($declared, $found));

        $this->assertSame([], $undeclared, implode("\n", [
            'এই ফাইলগুলো খাতা পড়ে, অথচ বলেনি দেখায় না যাচাই করে:', '', ...$undeclared, '',
            'SHOWS (দেখার শাখা মানবে) বা CHECKS (গোটা কোম্পানি) — একটায় কারণসহ তুলুন।',
        ]));
        $this->assertSame([], $stale, "তালিকায় আছে অথচ আর খাতা পড়ে না:\n".implode("\n", $stale));
    }

    /**
     * দেখায়, কিন্তু ইচ্ছা করে গোটা কোম্পানি — সিদ্ধান্তটা এখানে, কারণসহ।
     *
     * @var array<string, string>
     */
    private const WHOLE_BY_DECISION = [
        'app/Modules/Accounts/Services/GroupLedgerService.php' => 'কয়েক কোম্পানির একসাথে লাভ-ক্ষতি — হেডারের শাখার আইডি কেবল চলতি কোম্পানির, ছাঁকলে বাকি কোম্পানিগুলো শূন্য হত; তবে প্রতিটা কোম্পানিতে মানুষটার নিজের শাখার নাগাল খাটে (পুনঃঅডিট, ৯ অক্টোবর ২০২৬)',
        'app/Modules/Finance/Services/BudgetService.php' => 'বাজেটে শাখা নেই (`fin_budgets`) — এক শাখার খরচ গোটা কোম্পানির বাজেটের পাশে বসলে তুলনাটাই মিথ্যা হত',
    ];

    /**
     * ⭐ ধাপ খ (৩০ সেপ্টেম্বর ২০২৬): প্রতিটা দেখানো পাঠক সত্যিই দেখার শাখা মানে।
     *
     * ⛔ ২৯ সেপ্টেম্বরে তালিকাটা বানানো হয়েছিল, কিন্তু কেউ মাপেনি তালিকার ফাইলগুলো শাখা
     * মানে কি না — ২৪টার ২১টা মানত না, আর মালিক "ময়মনসিংহ" বেছে অন্য শাখার টাকা দেখতেন।
     *
     * ⓘ মাপ: মন্তব্য বাদে কোডে দেখার শাখার কোনো দরজা ডাকা হয় কি না —
     * [[ViewedBranch]], [[DataScope::viewBranchIds()]], [[DataScope::viewsOneBranch()]] বা
     * `inView()`। ⚠️ ডাকা মানেই ঠিক নয়, কিন্তু না-ডাকা মানে নিশ্চিত ভুল; ঠিক-ভুল মাপে
     * [[OneBranchPickedShowsOnlyThatBranchsMoneyTest]]।
     */
    public function test_every_shows_reader_narrows_to_the_viewed_branch(): void
    {
        $blind = [];

        foreach (array_keys(self::SHOWS) as $path) {
            if (array_key_exists($path, self::WHOLE_BY_DECISION)) {
                continue;
            }

            $code = $this->codeOf(base_path($path));

            // ⓘ `balanceInView()` আর `CashTill::visibleBranchIds()` নিজেরাই দেখার শাখা আর নাগাল মানে (DataScope-এর ভেতরে)
            if (preg_match('/ViewedBranch::|viewBranchIds\(|viewsOneBranch\(|->inView\(|->balanceInView\(|visibleBranchIds\(/', $code) !== 1) {
                $blind[] = $path;
            }
        }

        $this->assertSame([], $blind, implode("\n", [
            'এই পর্দাগুলো খাতা দেখায়, অথচ হেডারে বাছা শাখা মানে না:', '', ...$blind, '',
            'ViewedBranch::narrow()/one() দিয়ে ছাঁকুন — বা কারণসহ WHOLE_BY_DECISION-এ তুলুন।',
        ]));
        $this->assertSame([], array_values(array_diff(array_keys(self::WHOLE_BY_DECISION), array_keys(self::SHOWS))),
            'WHOLE_BY_DECISION-এর ফাইল SHOWS-এ নেই — বাসি সিদ্ধান্ত।');
    }

    public function test_no_file_is_both(): void
    {
        $this->assertSame([], array_values(array_intersect(array_keys(self::SHOWS), array_keys(self::CHECKS))));
    }

    /** @return list<string> */
    private function readers(): array
    {
        $root = base_path();
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/app', \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

            if (! str_ends_with($path, '.php') || str_contains($path, '/Reports/') || str_contains($path, 'Engines/Report/')) {
                continue;
            }

            // ⚠️ মন্তব্য বাদে — মন্তব্যে কোনো নাম লিখলেই ফাইলটা "পাঠক" হয়ে যেত
            if (preg_match(self::PATTERN, $this->codeOf($file->getPathname())) === 1) {
                $found[] = $path;
            }
        }

        sort($found);

        return $found;
    }

    /** ফাইলের কোড, মন্তব্য ছাড়া। */
    private function codeOf(string $file): string
    {
        $code = '';

        foreach (token_get_all((string) file_get_contents($file)) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }
}
