<?php

declare(strict_types=1);

namespace App\Providers;

use App\Core\Contracts\BillPricedElsewhere;
use App\Core\Contracts\CapitalisesABillLine;
use App\Core\Contracts\ChoosesShopKinds;
use App\Core\Contracts\ConsentRecorder;
use App\Core\Contracts\CounterGiftCards;
use App\Core\Contracts\CounterKinds;
use App\Core\Contracts\CreditHolds;
use App\Core\Contracts\CreditWall;
use App\Core\Contracts\CustomerConsent;
use App\Core\Contracts\CustomerGiftCards;
use App\Core\Contracts\CustomerMailbox;
use App\Core\Contracts\CustomerMailHistory;
use App\Core\Contracts\CustomerQuotations;
use App\Core\Contracts\CustomerSalesFilters;
use App\Core\Contracts\CustomerSalesPapers;
use App\Core\Contracts\CustomerServiceContracts;
use App\Core\Contracts\CustomerTrade;
use App\Core\Contracts\DayCloseReminder;
use App\Core\Contracts\DealLines;
use App\Core\Contracts\DealStageGate;
use App\Core\Contracts\DealTeams;
use App\Core\Contracts\ExportRules;
use App\Core\Contracts\FreeGoodsOffers;
use App\Core\Contracts\GiftCardIssuer;
use App\Core\Contracts\HomeBoard;
use App\Core\Contracts\HomeSalesFilters;
use App\Core\Contracts\KnowsAUsersEmployee;
use App\Core\Contracts\LastPurchaseCost;
use App\Core\Contracts\LeadFacts;
use App\Core\Contracts\LeadIntake;
use App\Core\Contracts\LinkedDocuments;
use App\Core\Contracts\OldReceiptPapers;
use App\Core\Contracts\OnlineGiftCards;
use App\Core\Contracts\OnlineMoneyBooks;
use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Contracts\OnlinePaymentRecheck;
use App\Core\Contracts\OrderLinePricedElsewhere;
use App\Core\Contracts\ParcelCouriers;
use App\Core\Contracts\PartyCreditLimit;
use App\Core\Contracts\PartyOpenBills;
use App\Core\Contracts\PartyTaxIds;
use App\Core\Contracts\PayableOpenBills;
use App\Core\Contracts\PayeeBankAccount;
use App\Core\Contracts\PayeeBankGuard;
use App\Core\Contracts\PayeeBankView;
use App\Core\Contracts\PayrollExtras;
use App\Core\Contracts\PeopleOnLeave;
use App\Core\Contracts\PieceSources;
use App\Core\Contracts\PipelineBulk;
use App\Core\Contracts\PipelineFacts;
use App\Core\Contracts\PurchaseProposals;
use App\Core\Contracts\ReceiptFiscalMark;
use App\Core\Contracts\RecipeBook;
use App\Core\Contracts\RecordRules;
use App\Core\Contracts\SalesHandover;
use App\Core\Contracts\SalesOffers;
use App\Core\Contracts\SalesOrderFreight;
use App\Core\Contracts\SalesOrderHolds;
use App\Core\Contracts\SalesQuotas;
use App\Core\Contracts\SellersOwed;
use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Contracts\ShapesANewCompany;
use App\Core\Contracts\SignaturesWaitingElsewhere;
use App\Core\Contracts\StockDemand;
use App\Core\Contracts\StockSupply;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Events\EventRegistry;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\ExportRuleBook;
use App\Core\Services\NoBusinessKindSetup;
use App\Core\Services\NoCapitalisesABillLine;
use App\Core\Services\NoConsentRecorder;
use App\Core\Services\NoCounterGiftCards;
use App\Core\Services\NoCounterKinds;
use App\Core\Services\NoCreditHolds;
use App\Core\Services\NoCreditWall;
use App\Core\Services\NoCustomerConsent;
use App\Core\Services\NoCustomerGiftCards;
use App\Core\Services\NoCustomerMailbox;
use App\Core\Services\NoCustomerMailHistory;
use App\Core\Services\NoCustomerQuotations;
use App\Core\Services\NoCustomerSalesFilters;
use App\Core\Services\NoCustomerSalesPapers;
use App\Core\Services\NoCustomerServiceContracts;
use App\Core\Services\NoCustomerTrade;
use App\Core\Services\NoDayCloseReminder;
use App\Core\Services\NoDealLines;
use App\Core\Services\NoDealStageGate;
use App\Core\Services\NoDealTeams;
use App\Core\Services\NoFreeGoodsOffers;
use App\Core\Services\NoGiftCardIssuer;
use App\Core\Services\NoHomeBoard;
use App\Core\Services\NoHomeSalesFilters;
use App\Core\Services\NoKnowsAUsersEmployee;
use App\Core\Services\NoLastPurchaseCost;
use App\Core\Services\NoLeadFacts;
use App\Core\Services\NoLeadIntake;
use App\Core\Services\NoLinkedDocuments;
use App\Core\Services\NoOldReceiptPapers;
use App\Core\Services\NoOnlineGiftCards;
use App\Core\Services\NoOnlineMoneyBooks;
use App\Core\Services\NoOnlinePaymentGateways;
use App\Core\Services\NoOnlinePaymentRecheck;
use App\Core\Services\NoOrderLinePricedElsewhere;
use App\Core\Services\NoParcelCouriers;
use App\Core\Services\NoPartyCreditLimit;
use App\Core\Services\NoPartyOpenBills;
use App\Core\Services\NoPartyTaxIds;
use App\Core\Services\NoPayableOpenBills;
use App\Core\Services\NoPayeeBankAccount;
use App\Core\Services\NoPayeeBankGuard;
use App\Core\Services\NoPayeeBankView;
use App\Core\Services\NoPayrollExtras;
use App\Core\Services\NoPeopleOnLeave;
use App\Core\Services\NoPieceSources;
use App\Core\Services\NoPipelineBulk;
use App\Core\Services\NoPipelineFacts;
use App\Core\Services\NoPurchaseProposals;
use App\Core\Services\NoReceiptFiscalMark;
use App\Core\Services\NoRecipeBook;
use App\Core\Services\NoRecordRules;
use App\Core\Services\NoSalesHandover;
use App\Core\Services\NoSalesOffers;
use App\Core\Services\NoSalesOrderFreight;
use App\Core\Services\NoSalesOrderHolds;
use App\Core\Services\NoSalesQuotas;
use App\Core\Services\NoSellersOwed;
use App\Core\Services\NoShapingOfANewCompany;
use App\Core\Services\NoShopKinds;
use App\Core\Services\NoSignaturesWaitingElsewhere;
use App\Core\Services\NoStockDemand;
use App\Core\Services\NoStockSupply;
use App\Core\Services\PricedBillsBook;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * প্রতিটা মডিউলের রুট, ভিউ, অনুবাদ ও মাইগ্রেশন নিজে থেকে নিবন্ধন করে।
 *
 * প্ল্যান সেকশন ১৯.৩ — মডিউল নিজের ফোল্ডারে যা রাখবে, কোর সেটা খুঁজে নেবে।
 * এখানে কোনো মডিউলের নাম লেখা নেই এবং কখনো লেখা হবে না; নাম লিখতে হলে
 * "কোর কোড না ছুঁয়ে নতুন মডিউল" কথাটাই মিথ্যা হয়ে যায়।
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn () => new ModuleRegistry(app_path('Modules')));
        $this->app->singleton(ReportEngine::class);

        $this->bindDefaults();
        $this->bindWhatModulesDeclare();
    }

    /**
     * কোরের চুক্তিগুলোর "কিছুই করে না" বাস্তবায়ন।
     *
     * ── ⛔ কেন ডিফল্ট থাকতেই হবে ────────────────────────────────────
     * যে কোম্পানিতে রেস্তোরাঁ মডিউল বন্ধ, সেখানে কেউ [[RecipeBook]]
     * বাঁধে না। ⚠️ বাঁধন ছাড়া কনটেইনার ছুঁড়ত, আর বিক্রয়ের সেবা ওটা
     * ইনজেক্ট করে বলে **প্রতিটা বিল কাটা বন্ধ হয়ে যেত** — যে ডিপো
     * জীবনে একটা রেসিপিও লেখেনি তার ওখানেও।
     *
     * ⓘ পুরো কারণটা [[NoRecipeBook]]-এর ডকে লেখা।
     */
    private function bindDefaults(): void
    {
        $this->app->bind(RecipeBook::class, NoRecipeBook::class);

        // ⓘ অফারের মডিউল বন্ধ থাকলে অর্ডারের লাইনে ফ্রি নেই ([[FreeGoodsOffers]])
        $this->app->bind(FreeGoodsOffers::class, NoFreeGoodsOffers::class);

        // ⓘ বিক্রয় বন্ধ থাকলে ডিও বা খসড়া বিল নেই — আটকে থাকা টাকা শূন্য
        $this->app->bind(CreditHolds::class, NoCreditHolds::class);

        // ⭐ ডিলের ধাপের শর্ত আর ধাপ বদলের খাতা — CRM বন্ধ থাকলে কিছু নেই ([[DealStageGate]])
        $this->app->bind(DealStageGate::class, NoDealStageGate::class);
        // ⭐ সুযোগ আর গ্রাহকের দল — CRM বন্ধ থাকলে দল নেই ([[DealTeams]])
        $this->app->bind(DealTeams::class, NoDealTeams::class);
        // ⭐ লিড আর গ্রাহকের রেকর্ডের নিজের নিয়ম — CRM বন্ধ থাকলে নেই ([[RecordRules]], CRM তৃতীয় ফাঁক ১৯)
        $this->app->bind(RecordRules::class, NoRecordRules::class);
        // ⭐ লিড আর সুযোগের হাতবদল — বিক্রয় বন্ধ থাকলে কিছু নেই ([[SalesHandover]], CRM তৃতীয় ফাঁক ১৬)
        $this->app->bind(SalesHandover::class, NoSalesHandover::class);
        // ⭐ সুযোগের সারি, আয়ের কিস্তির জন্য — বিক্রয় বন্ধ থাকলে কিছু নেই ([[DealLines]], CRM তৃতীয় ফাঁক ১৭)
        $this->app->bind(DealLines::class, NoDealLines::class);
        // ⭐ বাইরের পথের লিড — বিক্রয় বন্ধ থাকলে লিড নেই ([[LeadIntake]], CRM তৃতীয় ফাঁক ২০)
        $this->app->bind(LeadIntake::class, NoLeadIntake::class);
        // ⭐ পাইপলাইন পরিদর্শন — বিক্রয় বন্ধ থাকলে কিছু নেই ([[PipelineFacts]], CRM চতুর্থ ফাঁক ২১)
        $this->app->bind(PipelineFacts::class, NoPipelineFacts::class);
        // ⭐ বেতনের বাড়তি সারি (বিউটির কমিশন আর টিপ) — কেউ না দিলে খালি, কারো বেতন বদলায় না
        $this->app->bind(PayrollExtras::class, NoPayrollExtras::class);
        // ⭐ নতুন লিড — বিক্রয় বন্ধ থাকলে কিছু নেই ([[LeadFacts]], CRM চতুর্থ ফাঁক ২২)
        $this->app->bind(LeadFacts::class, NoLeadFacts::class);
        // ⭐ একসাথে বদল — বিক্রয় বন্ধ থাকলে কিছু নেই ([[PipelineBulk]], CRM চতুর্থ ফাঁক ২৪)
        $this->app->bind(PipelineBulk::class, NoPipelineBulk::class);
        // ⭐ মডিউলের বাড়তি রপ্তানি-নিয়ম — না থাকলে কিছু নয় ([[ExportRules]], CRM চতুর্থ ফাঁক ৩০)
        $this->app->bind(ExportRules::class, ExportRuleBook::class);

        // ⭐ স্টক ছাড়া বিক্রয় ভাউচারের বাকির দেয়াল — বিক্রয় বন্ধ থাকলে নেই (নকশা v5, ২৩ নভেম্বর ২০২৬)
        $this->app->bind(CreditWall::class, NoCreditWall::class);

        // ⭐ মজুদের ড্যাশবোর্ডের চাহিদা ও যোগান — বিক্রয়/ক্রয় বন্ধ থাকলে শূন্য (মালিকের চূড়ান্ত নমুনা, 10 নভেম্বর 2026 রাত)
        $this->app->bind(StockDemand::class, NoStockDemand::class);
        $this->app->bind(StockSupply::class, NoStockSupply::class);
        // ⭐ ক্রয়ের প্রস্তাব — ক্রয় বন্ধ থাকলে রাখার জায়গা নেই ([[PurchaseProposals]], উৎপাদনের MRP)
        $this->app->bind(PurchaseProposals::class, NoPurchaseProposals::class);

        // ⓘ সরবরাহকারী বন্ধ থাকলে কারো ব্যাংক তথ্য নেই — ভাউচারের ব্যাংকে-পাঠানো আটকানোর মতো কিছু নেই ([[PayeeBankGuard]])
        $this->app->bind(PayeeBankGuard::class, NoPayeeBankGuard::class);

        // ⓘ পক্ষের তথ্য হিসাবের পর্দায় — মালিক মডিউল বন্ধ থাকলে বলার কিছু নেই (মিল-তালিকা #১৯, #৬০, #৬৬; ২৫ অক্টোবর ২০২৬)
        $this->app->bind(PartyCreditLimit::class, NoPartyCreditLimit::class);
        $this->app->bind(PartyTaxIds::class, NoPartyTaxIds::class);
        $this->app->bind(PayeeBankView::class, NoPayeeBankView::class);
        // ⭐ ব্যাংক ফাইলের পুরো হিসাব — সরবরাহকারী মডিউল না থাকলে কিছুই নয় (cb-ma-4)
        $this->app->bind(PayeeBankAccount::class, NoPayeeBankAccount::class);
        // ⭐ কমার্সের টাকার খাতা আর গিফট কার্ড — হিসাব বা খুচরা বিক্রি না থাকলে নেই (রিভিউ, ১৯ ডিসেম্বর ২০২৬)
        $this->app->bind(OnlineMoneyBooks::class, NoOnlineMoneyBooks::class);
        $this->app->bind(OnlineGiftCards::class, NoOnlineGiftCards::class);
        // ⓘ অর্থ মডিউল বন্ধ থাকলে ইজারার ভাড়া নেই — নগদ প্রবাহ আগের মতো (IFRS 16)
        $this->app->bind(\App\Core\Contracts\LeaseCash::class, \App\Core\Services\NoLeaseCash::class);
        // Online payment gateways for other modules (Beauty deposits / pay links) - none without Commerce
        $this->app->bind(OnlinePaymentGateways::class, NoOnlinePaymentGateways::class);
        $this->app->bind(OnlinePaymentRecheck::class, NoOnlinePaymentRecheck::class);
        // Couriers for other modules (ordinary challans) - none without Commerce
        $this->app->bind(ParcelCouriers::class, NoParcelCouriers::class);
        // Gift cards issued from a customer's advance (Beauty online sale) - none without the gift card module
        $this->app->bind(GiftCardIssuer::class, NoGiftCardIssuer::class);

        // ⓘ বিক্রয় বন্ধ থাকলে বিল বা আদায় নেই — গ্রাহকের সারাংশ কেবল খাতা আর সীমা দেখায়
        $this->app->bind(CustomerTrade::class, NoCustomerTrade::class);

        // ⓘ বিক্রয় বন্ধ থাকলে গ্রাহকের তালিকায় টপ/বটম বিক্রি আর "ভালো কাস্টমার" কাউকে পায় না ([[CustomerSalesFilters]])
        $this->app->bind(CustomerSalesFilters::class, NoCustomerSalesFilters::class);
        // ⓘ বিক্রয় বন্ধ — পূর্বাভাসে লক্ষ্য-অর্জনের ঘর নেই ([[SalesQuotas]])
        $this->app->bind(SalesQuotas::class, NoSalesQuotas::class);
        // ⓘ HR বন্ধ থাকলে কেউ ছুটিতে নেই — লিড বণ্টন আগের মতো চলে ([[PeopleOnLeave]], CRM পঞ্চম ফাঁক ৩৭)
        $this->app->bind(PeopleOnLeave::class, NoPeopleOnLeave::class);
        // ⓘ বিক্রয় বন্ধ থাকলে CRM বিল, আদায়, ফেরত বা ক্রেতা পায় না ([[CustomerSalesPapers]], CRM রিভিউ ৫)
        $this->app->bind(CustomerSalesPapers::class, NoCustomerSalesPapers::class);
        // ⓘ বিক্রয় বন্ধ থাকলে কোটেশন নেই — উত্তর বা আদেশ চাইলে না ([[CustomerQuotations]])
        $this->app->bind(CustomerQuotations::class, NoCustomerQuotations::class);

        // ⓘ ক্রেতার হ্যাঁ/না লেখা — CRM না থাকলে লেখা যায় না ([[ConsentRecorder]], কমার্স D6)
        $this->app->bind(ConsentRecorder::class, NoConsentRecorder::class);

        // ⓘ কমার্স না থাকলে বিক্রয় আদেশের বিলে ডেলিভারি চার্জ নেই ([[SalesOrderFreight]], D4)
        $this->app->bind(SalesOrderFreight::class, NoSalesOrderFreight::class);
        // ⓘ কমার্স না থাকলে আদেশের সারির দর দোকানের নয় — বিলের দাম-নিয়ম আগের মতো ([[\App\Core\Contracts\OrderLinePricedElsewhere]])
        $this->app->bind(OrderLinePricedElsewhere::class, NoOrderLinePricedElsewhere::class);
        // ⓘ কমার্স না থাকলে কোনো বিক্রয় আদেশ আটকানো নয় ([[SalesOrderHolds]], কমার্স গ্যাপ ২৯)
        $this->app->bind(SalesOrderHolds::class, NoSalesOrderHolds::class);
        // ⓘ সম্মতির খাতা (CRM) না থাকলে "জানা নেই" ([[CustomerConsent]], কমার্স D5জ)
        $this->app->bind(CustomerConsent::class, NoCustomerConsent::class);
        // ⓘ ক্রেতার হ্যাঁ/না লেখা — CRM না থাকলে লেখা যায় না ([[ConsentRecorder]], কমার্স D6)
        $this->app->bind(ConsentRecorder::class, NoConsentRecorder::class);

        // ⓘ বিক্রয় বন্ধ থাকলে রসিদে বাছার মতো খোলা বিল নেই ([[PartyOpenBills]], অডিট ম১)
        $this->app->bind(PartyOpenBills::class, NoPartyOpenBills::class);
        // ⓘ বিক্রয় বন্ধ থাকলে কোনো বিক্রেতার টাকা রাখা নেই ([[SellersOwed]])
        $this->app->bind(SellersOwed::class, NoSellersOwed::class);

        // ⓘ সেবা মডিউল না থাকলে কারো সেবা-চুক্তি নেই — CRM-এর অভিযোগ কোম্পানির নিজের ঘণ্টায় চলে ([[CustomerServiceContracts]])
        $this->app->bind(CustomerServiceContracts::class, NoCustomerServiceContracts::class);
        // ⓘ মেইল মডিউল না থাকলে মেইলে উত্তর যায় না — CRM-এর ইনবক্সে মেইলের উত্তরের ঘর বন্ধ ([[CustomerMailbox]])
        $this->app->bind(CustomerMailbox::class, NoCustomerMailbox::class);
        // ⓘ মেইল মডিউল না থাকলে গ্রাহকের পাতায় রাখা মেইলও নেই — CRM-এর টাইমলাইনে মেইলের সারি আসে না ([[CustomerMailHistory]])
        $this->app->bind(CustomerMailHistory::class, NoCustomerMailHistory::class);
        // ⓘ প্রশাসন মডিউল না থাকলে নতুন কোম্পানির শুরুর সাজ নেই ([[\App\Core\Contracts\ShapesANewCompany]], প্ল্যাটফর্ম ১৩ ডিসেম্বর ২০২৬)
        $this->app->bind(ShapesANewCompany::class, NoShapingOfANewCompany::class);
        // ⓘ no admin module: the business kind is only written on the company; no counter module: no shop kinds (20 Dec 2026)
        $this->app->bind(SetsUpABusinessKind::class, NoBusinessKindSetup::class);
        $this->app->bind(ChoosesShopKinds::class, NoShopKinds::class);
        // ⓘ ক্রয় বন্ধ থাকলে পরিশোধ ভাউচারে সরবরাহকারীর খোলা বিল নেই ([[\App\Core\Contracts\PayableOpenBills]], cb-ma-5)
        $this->app->bind(PayableOpenBills::class, NoPayableOpenBills::class);
        // ⓘ ক্রয় বন্ধ থাকলে সরাসরি বিক্রয়ের "ক্রয়মূল্য"-তে কোনো ক্রয় নেই, কেবল খাতার খরচ ([[\App\Core\Contracts\LastPurchaseCost]])
        $this->app->bind(LastPurchaseCost::class, NoLastPurchaseCost::class);
        // ⓘ হিসাব বন্ধ থাকলে চলন্ত বারে দিন বন্ধের খবর নেই ([[\App\Core\Contracts\DayCloseReminder]])
        $this->app->bind(DayCloseReminder::class, NoDayCloseReminder::class);

        // ⓘ বিক্রয় বন্ধ থাকলে হোমের ছাঁকনিতে বাছার কিছু নেই ([[HomeSalesFilters]])
        $this->app->bind(HomeSalesFilters::class, NoHomeSalesFilters::class);

        // ⓘ Executive বন্ধ থাকলে হোমের গোটা-ব্যবসার বোর্ডে কিছুই নেই — হোম আগের অংশগুলো নিয়েই থাকে ([[HomeBoard]])
        $this->app->bind(HomeBoard::class, NoHomeBoard::class);
        // ⓘ জোড়া রাখার মডিউল বন্ধ থাকলে দলের মোট থেকে কিছু বাদ যায় না ([[\App\Core\Contracts\SisterTrades]])
        $this->app->bind(\App\Core\Contracts\SisterTrades::class, \App\Core\Services\NoSisterTrades::class);

        // ⓘ অফারের মডিউল বন্ধ থাকলে বিক্রয়ের কাগজে অফারের প্যানেল আঁকা হয় না ([[SalesOffers]])
        $this->app->bind(SalesOffers::class, NoSalesOffers::class);
        // ⓘ কোনো মডিউল খসড়া বিলের দাম ধরে না রাখলে কাউন্টার আগের মতো ([[\App\Core\Contracts\BillPricedElsewhere]], বিউটি ২০ ডিসেম্বর ২০২৬)
        // ⭐ কয়েকটা মডিউল একসাথে (বিউটি, রেস্টুরেন্ট) — প্রত্যেকে module.php-র `priced_bills`-এ, বই সবাইকে জিজ্ঞেস করে ([[\App\Core\Services\PricedBillsBook]])
        $this->app->bind(BillPricedElsewhere::class, PricedBillsBook::class);
        // ⓘ Pos বন্ধ থাকলে রসিদে NBR যন্ত্রের নম্বর/QR নেই ([[\App\Core\Contracts\ReceiptFiscalMark]])
        $this->app->bind(ReceiptFiscalMark::class, NoReceiptFiscalMark::class);
        // ⓘ Pos বন্ধ থাকলে কাউন্টারের কোনো ধরন চালু নয়, আর উপহার কার্ড/স্টোর ক্রেডিট নেই ([[CounterKinds]], [[CounterGiftCards]], fc20)
        $this->app->bind(CounterKinds::class, NoCounterKinds::class);
        $this->app->bind(CounterGiftCards::class, NoCounterGiftCards::class);
        $this->app->bind(CustomerGiftCards::class, NoCustomerGiftCards::class);
        // ⓘ ক্রয় বন্ধ থাকলে পিসের কেনার উৎস জানা নেই ([[PieceSources]], fc20)
        $this->app->bind(PieceSources::class, NoPieceSources::class);

        // ⓘ ক্রয় বন্ধ থাকলে সম্পদে তোলার মতো বিলের সারি নেই ([[CapitalisesABillLine]], স্থায়ী সম্পদ ধাপ ১)
        $this->app->bind(CapitalisesABillLine::class, NoCapitalisesABillLine::class);

        // ⓘ HR বন্ধ থাকলে কেউই কর্মী নন — "আমার সম্পদ" খালি ([[KnowsAUsersEmployee]], স্থায়ী সম্পদ ধাপ ৪)
        $this->app->bind(KnowsAUsersEmployee::class, NoKnowsAUsersEmployee::class);
        // ⓘ জোড়া কাগজ — ডকুমেন্ট মডিউল বন্ধ থাকলে খালি ([[NoLinkedDocuments]])
        $this->app->bind(LinkedDocuments::class, NoLinkedDocuments::class);
        // ⓘ ছকের বাইরের সই — কোনো মডিউল না দিলে অনুমোদনের বাক্সে বাড়তি কিছু নেই ([[SignaturesWaitingElsewhere]])
        $this->app->bind(SignaturesWaitingElsewhere::class, NoSignaturesWaitingElsewhere::class);
        // ⓘ রসিদের তালিকায় আগের টাকা-ঢোকার কাগজ — কোনো মডিউল না দিলে নেই ([[\App\Core\Contracts\OldReceiptPapers]], ২০ নভেম্বর ২০২৬)
        $this->app->bind(OldReceiptPapers::class, NoOldReceiptPapers::class);
    }

    /**
     * মডিউলের নিজের ঘোষণা — `module.php`-র `bindings`।
     *
     * ── ⭐ এখানেও কোনো মডিউলের নাম লেখা নেই ─────────────────────────
     * ক্লাসের নামগুলো **ডেটা**, কোড নয় — সেগুলো আসে মডিউলের নিজের
     * ফাইল থেকে। তাই উপরের প্রতিশ্রুতিটা ("এখানে কোনো মডিউলের নাম
     * লেখা নেই এবং কখনো লেখা হবে না") অটুট থাকে।
     *
     * ⚠️ `register()`-এ, `boot()`-এ নয়: বাঁধন বসার আগেই অন্য কোনো সেবা
     * চুক্তিটা চেয়ে বসতে পারে, আর তখন সে ডিফল্ট শূন্য-বাস্তবায়নটা পেত
     * যদিও মডিউলটা আসলটা দিত। ⓘ দুইটার পার্থক্য নীরব — বিল কাটা হত,
     * কেবল উপকরণ কাটা হত না।
     */
    private function bindWhatModulesDeclare(): void
    {
        foreach ($this->app->make(ModuleRegistry::class)->all() as $module) {
            foreach ($module->bindings as $contract => $implementation) {
                $this->app->bind($contract, $implementation);
            }
        }
    }

    public function boot(ModuleRegistry $registry, EventRegistry $events): void
    {
        /*
         * শ্রোতাদের নিবন্ধন — মডিউলের ঘোষণা থেকে, কোরের তালিকা থেকে নয়।
         *
         * লুপের বাইরে, কারণ এক মডিউল অন্য মডিউলের ঘটনা শোনে; দুইটাই
         * পড়া শেষ না হলে ক্রম নিয়ে ভাবতে হত (§১৯.৭)।
         */
        $events->register();

        /*
         * রিপোর্টও মডিউলের নিজের — module.php-তে ঘোষিত, তাই নতুন মডিউলের রিপোর্ট যোগ করতে কোর ফাইলে নাম লিখতে হয় না।
         *
         * ⭐ ইঞ্জিন প্রথম যখন চাওয়া হয়, তখনই — প্রতিটা অনুরোধে নয় (লাইভের গতি, মালিক, ২৪ ডিসেম্বর ২০২৬)। ⛔ আগে প্রতিটা পাতা,
         *   লগইনও, ১০০টা রিপোর্ট-ফাইল লোড করে প্রতিটা রিপোর্টের সংজ্ঞা গড়ত। ⓘ ইঞ্জিন singleton, তাই নিবন্ধন একবারই; কেউ
         *   আগেই চেয়ে থাকলে (এখনই গড়া) সাথে সাথে নিবন্ধন।
         */
        $register = function (ReportEngine $reports) use ($registry): void {
            foreach ($registry->all() as $module) {
                foreach ($module->reports as $provider) {
                    $provider::registerAll($reports);
                }
            }
        };

        if ($this->app->resolved(ReportEngine::class)) {
            $register($this->app->make(ReportEngine::class));
        } else {
            $this->app->afterResolving(ReportEngine::class, $register);
        }

        foreach ($registry->all() as $module) {
            $this->registerTranslations($module->dir('Resources', 'lang'), $module->code);
            $this->registerViews($module->dir('Resources', 'views'), $module->code);
            $this->registerMigrations($module->dir('Database', 'Migrations'));
            $this->registerRoutes($module->dir('Routes'), $module->code, $module->namespace);

            /*
             * মডিউলের নিজের লগইন-প্রোভাইডার।
             *
             * ── কেন কোর ক্লাসের নামটা জানে না ───────────────────────
             * ডিলারের গার্ডের একটা নিজস্ব প্রোভাইডার দরকার (কারণটা
             * `CustomerProvider`-এ লেখা)। প্রথমে সেটা
             * `AppServiceProvider`-এ নিবন্ধন করা হয়েছিল, আর সাথে
             * সাথেই `BoundariesTest` ধরল: কোর একটা মডিউলের ক্লাসের
             * নাম জেনে ফেলেছে (§১৯.৭)।
             *
             * এখন নামটা module.php-তে, আর কোর কেবল পড়ে — রিপোর্ট ও
             * শ্রোতাদের মতোই।
             */
            foreach ($module->authProviders as $name => $class) {
                Auth::provider($name, fn ($app, array $config) => new $class(
                    $app['hash'], $config['model'],
                ));
            }
        }
    }

    private function registerTranslations(string $path, string $code): void
    {
        // দুই ভাষার ফাইলই থাকতে হবে — নিয়ম ৯। একটা থাকলে অন্যটায় ফলব্যাক
        // হয়ে যাবে আর কেউ টের পাবে না, তাই দুটোই দাবি করা হয়।
        foreach (['bn', 'en'] as $locale) {
            if (! is_dir($path.DIRECTORY_SEPARATOR.$locale)) {
                return;
            }
        }

        $this->loadTranslationsFrom($path, $code);

        // ⭐ ভুলের বার্তায় ঘরের নাম — মডিউলের `attributes.php` (CO, ২০ ডিসেম্বর ২০২৬: বাংলা পর্দায় "starts on" ধরনের ইংরেজি ঘরের নাম)
        if (is_file($path.DIRECTORY_SEPARATOR.'bn'.DIRECTORY_SEPARATOR.'attributes.php')) {
            $this->app->booted(fn () => $this->mergeAttributeNames($code));
        }
    }

    /**
     * মডিউলের ঘরের নাম Laravel-এর `validation.attributes`-এ — অ্যাপের নিজের নাম থাকলে সেটাই থাকে, কেবল নতুনগুলো যোগ হয়।
     * ⛔ আগে মূল `validation` ফাইল পড়ে নেওয়া — `addLines` দলটাকে "পড়া হয়েছে" দাগায়, নইলে মূল ফাইল আর কখনো পড়া হত না
     *   আর সব ভুলের বার্তা চাবি হয়ে দেখাত।
     */
    private function mergeAttributeNames(string $code): void
    {
        $translator = $this->app->make('translator');
        foreach (['bn', 'en'] as $locale) {
            $translator->load('*', 'validation', $locale);
            $have = (array) $translator->get('validation.attributes', [], $locale, false);
            $mine = $translator->get($code.'::attributes', [], $locale, false);
            if (! is_array($mine)) {
                continue;
            }
            $lines = [];
            foreach ($mine as $field => $name) {
                if (! array_key_exists($field, $have) && is_string($name)) {
                    $lines['validation.attributes.'.$field] = $name;
                }
            }
            $translator->addLines($lines, $locale);
        }
    }

    private function registerViews(string $path, string $code): void
    {
        if (is_dir($path)) {
            $this->loadViewsFrom($path, $code);
        }
    }

    private function registerMigrations(string $path): void
    {
        if (is_dir($path)) {
            $this->loadMigrationsFrom($path);
        }
    }

    private function registerRoutes(string $path, string $code, string $namespace): void
    {
        /*
         * ⭐ রুট ক্যাশ থাকলে মডিউলের রুট-ফাইল আর পড়া নয় — লাইভের গতি (মালিক, ২৪ ডিসেম্বর ২০২৬)।
         * ⛔ আগে ক্যাশ থাকা সত্ত্বেও প্রতিটা অনুরোধে ৬৭টা রুট-ফাইল পড়ে সব রুট আবার গড়া হত, আর ক্যাশের রুটের উপর বসত।
         * ⓘ ক্যাশটা (`route:cache`) এই একই নিবন্ধন থেকেই তৈরি, তাই কোনো রুট হারায় না।
         */
        if ($this->app->routesAreCached()) {
            return;
        }

        $web = $path.DIRECTORY_SEPARATOR.'web.php';

        if (is_file($web)) {
            Route::middleware('web')
                ->namespace($namespace.'\\Http\\Controllers')
                ->name($code.'.')
                ->group($web);
        }

        $api = $path.DIRECTORY_SEPARATOR.'api.php';

        if (is_file($api)) {
            Route::middleware('api')
                ->prefix('api')
                ->namespace($namespace.'\\Http\\Controllers')
                ->name('api.'.$code.'.')
                ->group($api);
        }
    }
}
