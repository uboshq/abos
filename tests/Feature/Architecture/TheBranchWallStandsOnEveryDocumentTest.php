<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasDocumentStatus;
use App\Core\Concerns\ScopedToUserBranch;
use App\Modules\Accounts\Models\MoneyTransfer;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

/**
 * শাখার দেয়াল প্রতিটা দলিলের উপর দাঁড়ায় — কেবল কয়েকটার উপর নয়।
 *
 * ── কী ভাঙা ছিল, ২ সেপ্টেম্বর ২০২৬ ───────────────────────────────────
 * [[ScopedToUserBranch]] কোম্পানির **ভেতরে** দেয়াল তোলে: যাঁর শাখা বাঁধা
 * আছে তিনি অন্য শাখার সারি দেখেন না, আর দেয়ালটা কোয়েরি স্তরে বসে বলে
 * রুট-বাইন্ডিংও ছাঁকা হয় — অর্থাৎ আইডি জেনেও খোলা যায় না।
 *
 * **কিন্তু trait-টা বসানো ছিল মাত্র চারটা দলিলে**: বিক্রয় বিল, ক্রয় বিল,
 * জাবেদা ও আদায়। একই পরিবারের বাকিগুলোয় নয় — বিক্রয়াদেশ, চালান,
 * ফেরত, ক্রয়াদেশ, প্রাপ্তি, পরিশোধ, স্থানান্তর, উৎপাদন, চালানপত্র,
 * বেতনের দৌড়।
 *
 * অর্থাৎ দেয়ালটা ছিল **অর্ধেক দেয়াল**: একজন শাখা-সীমিত ব্যবহারকারী
 * অন্য শাখার বিলটা দেখতে পেতেন না, অথচ সেই বিলের **ক্রয়াদেশটা** দেখতে
 * পেতেন — আর ক্রয়াদেশে দর, পরিমাণ ও সরবরাহকারী সবই লেখা।
 *
 * ── কেন আজ কিছুই বদলায়নি, তবু কাজটা আজই ──────────────────────────────
 * আজ কোনো ব্যবহারকারীর শাখা-সীমা বসানো নেই, তাই trait-টা কারও জন্য
 * কিছু ছাঁকে না — **আজকের আচরণ অবিকল আগের মতো**। কিন্তু যেদিন প্রথম
 * ব্যবহারকারীর সীমা বসবে, সেদিন দেয়ালটা হয় পুরো থাকবে, নয় থাকবে না।
 * সেদিন এটা খুঁজে বের করার চেয়ে আজ বসিয়ে রাখা সস্তা।
 *
 * ── কেন পাহারাটা দরকার ───────────────────────────────────────────────
 * নতুন দলিল যোগ হবে, আর `use ScopedToUserBranch;` লাইনটা ভুলে যাওয়ার
 * **কোনো লক্ষণ নেই**: পর্দা খোলে, তালিকা আসে, কেউ অভিযোগ করেন না।
 * ভুলটা কেবল সেই ব্যবহারকারীর কাছে দেখা যায় যাঁর সেটা দেখার কথা নয়,
 * আর তিনি বলতে আসেন না।
 */
class TheBranchWallStandsOnEveryDocumentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * যেসব সারিতে দেয়াল ইচ্ছাকৃতভাবে নেই — আর প্রতিটা কার দেয়াল পায়।
     *
     * ⭐ ২২ ডিসেম্বর ২০২৬: আগে পাহারা কেবল `HasDocumentStatus`-ওয়ালা মডেল দেখত, তাই ৯০টার বেশি
     *   শাখা-রাখা মডেল তার চোখের বাইরে ছিল। এখন branch_id কলাম আছে এমন প্রতিটা কোম্পানির মডেল
     *   দেখা হয়; যেটা দেয়ালের বাইরে, তার কারণ এখানে লেখা — কাগজ হলে দেয়াল, নইলে কার দেয়াল পায়।
     *
     * @var array<class-string, string>
     */
    private const NO_WALL_ON_PURPOSE = [
        // ── মাস্টার: কোম্পানির, শাখার নয় — branch_id কেবল বলে কোথা থেকে খোলা ──
        'App\Modules\Customer\Models\Customer' => 'গ্রাহক কোম্পানির, শাখার নয়। এক শাখা থেকে খোলা গ্রাহক অন্য শাখা থেকেও কেনেন; দেয়াল তুললে দ্বিতীয় শাখা তাঁকে আবার খুলত — একই মানুষ দুইবার, দুই বকেয়া। ডিলারের দেয়াল (ScopedToUserDealers) আলাদা, সেটা আছে।',
        'App\Modules\Supplier\Models\Supplier' => 'গ্রাহকের একই কারণ: branch_id কেবল বলে কোথা থেকে খোলা হয়েছিল, কার সম্পত্তি তা নয়।',
        'App\Modules\Commerce\Models\TradeMember' => 'পাইকারি সদস্য গ্রাহকেরই আরেক মুখ — গ্রাহকের কারণেই কোম্পানির; ডিলারের দেয়াল আছে।',
        'App\Modules\MasterData\Models\Location' => 'ঠিকানা/এলাকার মাস্টার — সব শাখা একই তালিকা থেকে বাছে।',
        'App\Modules\Restaurant\Models\Equipment' => 'রান্নাঘরের যন্ত্রের মাস্টার; এর পরিষ্কারের খাতা (HygieneCheck) দেয়ালের ভেতরে।',
        'App\Modules\Restaurant\Models\MenuCard' => 'মেনু কার্ড একটা সেটিংস সারি; অর্ডার (RestOrder) দেয়ালের ভেতরে।',
        'App\Modules\Beauty\Models\Academy\Batch' => 'একাডেমির ব্যাচ পাঠসূচির সারি — তারিখ, আসন, প্রশিক্ষক; টাকা লেখে ভর্তির দরজা, ব্যাচ নয়।',

        // ── সেটিংস: শাখার জন্য রাখা নিয়ম, দলিল নয় — যন্ত্র সব শাখার জন্য পড়ে ──
        'App\Modules\Accounts\Models\CashTill' => 'ক্যাশ ড্রয়ার একটা সেটিংস সারি; এর টাকার নড়াচড়া (ShiftMovement → CounterShift, MoneyTransfer) দেয়ালের ভেতরে।',
        'App\Models\NumberSeries' => 'নম্বরের ধারা — দেয়াল থাকলে অন্য শাখা দেখা ব্যবহারকারীর হাতে ধারাটা না পেয়ে নতুন ধারা খুলে একই নম্বর দুবার দিত।',
        'App\Models\DayClose' => 'দিন বন্ধ — OpenPeriod পড়ে এন্ট্রি আটকায়; দেয়াল থাকলে এক শাখা দেখা অবস্থায় কোম্পানির (শাখাহীন) বন্ধ দিন চোখে পড়ত না, আর বন্ধ দিনে লেখা চলে যেত।',
        'App\Models\BranchModule' => 'কোন শাখায় কোন মডিউল চালু — সুইচের যন্ত্র প্রতি অনুরোধে সব শাখার জন্য পড়ে।',
        'App\Models\BranchModulePackage' => 'শাখার মডিউল-প্যাকেজ — BranchModule-এর একই কারণ।',
        'App\Models\ApprovalLimit' => 'অনুমোদনের সীমা — নিয়ম, দলিল নয়; অনুমোদনের যন্ত্র সব শাখার জন্য পড়ে।',
        'App\Models\NotificationRule' => 'নোটিশের নিয়ম — সেটিংস, দলিল নয়।',
        'App\Modules\Hr\Models\Holiday' => 'ছুটির দিন — হাজিরা আর বেতনের যন্ত্র সব শাখার জন্য পড়ে।',
        'App\Modules\Crm\Models\BranchSender' => 'শাখার SMS প্রেরকের নাম — সেটিংস।',
        'App\Modules\Pos\Models\EfdDevice' => 'শাখার EFD যন্ত্রের সেটিংস।',
        'App\Modules\Pos\Models\KindSetting' => 'ব্যবসার ধরনের সেটিংস সারি।',

        // ── লাইন, জমা, খাতা আর নড়াচড়ার সারি: মাথার কাগজের দেয়াল পায় — পর্দা খোলে মাথা দিয়ে ──
        'App\Models\LedgerEntry' => 'খাতার লাইন — ভাউচারের (Voucher) দেয়াল পায়; খাতার রিপোর্ট ReportEngine::branchWall দিয়ে ছাঁকে, আর রেওয়ামিল কোম্পানির একটাই।',
        'App\Modules\Accounts\Models\VoucherExpenseLine' => 'ভাউচারের খরচের লাইন — Voucher-এর দেয়াল।',
        'App\Modules\Accounts\Models\BankStatementLine' => 'ব্যাংক বিবরণীর লাইন — মেলানো হয় ভাউচারের লাইনের সাথে, Voucher-এর দেয়াল।',
        'App\Modules\Accounts\Models\LoanMovement' => 'ঋণের নড়াচড়া — Loan-এর দেয়াল।',
        'App\Modules\Accounts\Models\AssetTaxYear' => 'সম্পদের করবর্ষের সারি — FixedAsset-এর দেয়াল।',
        'App\Modules\Finance\Models\DepositAccrual' => 'জমার সুদ জমা — Deposit-এর দেয়াল।',
        'App\Modules\Finance\Models\FacilityStatement' => 'সুবিধার বিবরণী — BankFacility-র দেয়াল।',
        'App\Modules\Finance\Models\InterestAccrual' => 'সুদ জমা — BankFacility-র দেয়াল।',
        'App\Modules\Finance\Models\InsurancePrepayment' => 'বিমার আগাম খরচের সারি — InsurancePolicy-র দেয়াল।',
        'App\Modules\Finance\Models\RentalAccrual' => 'ভাড়ার জমা — RentalContract-এর দেয়াল।',
        'App\Modules\Finance\Models\RentalAdjustment' => 'ভাড়ার সমন্বয় — RentalContract-এর দেয়াল।',
        'App\Modules\Finance\Models\RentalTerm' => 'ভাড়ার শর্ত — RentalContract-এর দেয়াল।',
        'App\Modules\Finance\Models\TenancyCharge' => 'ভাড়াটের চার্জ — Tenancy-র দেয়াল।',
        'App\Modules\Finance\Models\TenancyMove' => 'ভাড়াটের নড়াচড়া — Tenancy-র দেয়াল।',
        'App\Modules\Hr\Models\GratuityProvision' => 'গ্র্যাচুইটির মাসিক জমা — খাতায় বসে ভাউচারে (Voucher-এর দেয়াল); কর্মী (Employee) দেয়ালের ভেতরে।',
        'App\Modules\Beauty\Models\Commission\CommissionLine' => 'কমিশনের সারি — প্রফেশনালের খাতা; টাকা দেয় ভাউচার (Voucher-এর দেয়াল)।',
        'App\Modules\Service\Models\CommissionPayout' => 'কোন কাজের কমিশন মিটল তার চিহ্ন, খাতায় কিছু লেখে না — Technician আর Voucher-এর দেয়াল।',
        'App\Modules\Sales\Models\ShiftMovement' => 'ক্যাশ শিফটের নড়াচড়া — CounterShift-এর দেয়াল।',
        'App\Modules\Sales\Models\DeliveryOrderStockHold' => 'ডেলিভারি অর্ডারের মজুদ ধরে রাখা — DeliveryOrder-এর দেয়াল।',
        'App\Modules\Pos\Models\EfdSend' => 'বিল EFD-তে পাঠানোর চিহ্ন — SalesInvoice-এর দেয়াল।',
        'App\Modules\Promotion\Models\PromotionApplication' => 'বিলে প্রচারের প্রয়োগ — বিলের (SalesInvoice) দেয়াল।',
        'App\Modules\Documents\Models\DocumentVersion' => 'নথির সংস্করণ — Document-এর দেয়াল।',
        'App\Models\DocumentShare' => 'কাগজ ভাগের লিংক — যে কাগজ ভাগ হলো তার দেয়াল; লিংক খোলে টোকেনে।',
        'App\Models\DocumentDelivery' => 'ভাগ করা কাগজ পাঠানোর চিহ্ন — DocumentShare-এর মতোই।',

        // ── গ্রাহকের গায়ে লাগা সারি: গ্রাহক কোম্পানির, তাই এগুলোও — ডিলারের দেয়াল আছে ──
        'App\Modules\Promotion\Models\PointAdjustment' => 'পয়েন্টের সমন্বয় গ্রাহকের খাতায় — গ্রাহক যেকোনো শাখায় পয়েন্ট খরচ করেন।',
        'App\Modules\Promotion\Models\TierChange' => 'গ্রাহকের স্তর বদল — গ্রাহকের কারণেই কোম্পানির।',
        'App\Modules\Sales\Models\CreditDecision' => 'গ্রাহকের ধারের সিদ্ধান্ত — সীমা কোম্পানির, সব শাখার বিক্রিতে খাটে।',
        'App\Modules\Sales\Models\CustomerHold' => 'গ্রাহকের জন্য রাখা পণ্য — যেকোনো শাখার কাউন্টার দেখে না দিলে একই জিনিস দুবার বিকোত।',
        'App\Modules\Sales\Models\RefillReminder' => 'গ্রাহককে আবার-কেনার মনে করানো — বিল (SalesInvoice) দেয়ালের ভেতরে।',
        'App\Modules\Pos\Models\GiftCard' => 'এক শাখায় বিক্রি, যেকোনো শাখায় খরচ — দেয়াল থাকলে অন্য শাখার কাউন্টার কার্ডটা চিনত না (CO, ২২ ডিসেম্বর ২০২৬)।',

        // ── গুদামের দেয়াল: শাখার বদলে গুদাম ধরে ছাঁকে (ScopedToUserWarehouse) ──
        'App\Modules\Inventory\Models\Warehouse' => 'গুদাম নিজেই গুদামের দেয়ালে (ScopedToUserWarehouse) — যাঁর গুদাম বাঁধা তিনি অন্য গুদাম দেখেন না; শাখা ধরে আরেক দেয়াল তুললে শাখার বাইরের গুদামে বদলি দেখা যেত না।',
        'App\Modules\Inventory\Models\Batch' => 'লট গুদামের দেয়ালে (ScopedToUserWarehouse) — Warehouse-এর একই কারণ।',
        'App\Modules\Inventory\Models\StorageLocation' => 'তাক/খোপ — যে গুদামে আছে সেই Warehouse-এর দেয়াল।',

        // ── বিউটি: ইঞ্জিন সব শাখা জুড়ে, দেয়াল খোলার পথে ([[BranchWall]]) — fe/int-24, ২৩ ডিসেম্বর ২০২৬ ──
        'App\Modules\Beauty\Models\Appointment' => 'বুকিং — বিউটির বুকিং-ইঞ্জিন সব শাখা জুড়ে কাজ করে (অন্য শাখায় বদলি কর্মীর দুই-বুকিং ঠেকানো, গ্রাহকের সব শাখার ইতিহাস, অনলাইন বুকিং)। দেয়াল মডেলে দিলে এক শাখা বাছা মালিকের কাছে অন্য শাখার বুকিং হারাত আর একই কর্মী দুই শাখায় একই সময়ে বসত। ⓘ বিউটির দেয়াল মডেলে নয়, পথে — [[BranchWall::guard()]] খোলার প্রতিটা পথে (বিল, যাত্রা, সামনের ডেস্ক); নিজের দিন ([[MyDayController]]) কেবল নিজের লাইনের বুকিং।',
        'App\Modules\Beauty\Models\BackbarUse' => 'সেবায় খরচ হওয়া মালের খাতা — লেখে কেবল [[BackbarEngine]] বিল নিশ্চিত হলে; নিজে খোলার পর্দা নেই, মজুদের নড়াচড়া নিজের দেয়ালেই ছাঁকা।',
        'App\Modules\Beauty\Models\BillLine' => 'বিলের লাইন কোন কর্মীর — বিলের ভেতর দিয়েই পৌঁছায় (বিল দেয়ালে), আর কমিশন কর্মীর সব শাখার লাইন একসাথে গোনে।',
        'App\Modules\Beauty\Models\BranchClosure' => 'শাখার ছুটির দিন — বুকিং-ইঞ্জিনের সেটিং, দলিল নয়; অনলাইন বুকিং আর বদলি কর্মীর দিন সব শাখার ছুটি পড়ে।',
        'App\Modules\Beauty\Models\BranchProfile' => 'শাখার সময়, টাইমজোন আর অনলাইন বুকিংয়ের সীমা — শাখাপ্রতি একটা সেটিং সারি, দলিল নয়; ইঞ্জিন আর ওয়েবসাইট সব শাখারটা পড়ে।',
        'App\Modules\Beauty\Models\ClassSession' => 'ক্লাসের সূচি — কর্মী আর রুম ধরা থাকে তার বুকিংয়ে (Appointment-এর একই কারণ); ওয়েবসাইট সব শাখার ক্লাস দেখায়।',
        'App\Modules\Beauty\Models\ColourFormula' => 'গ্রাহকের রঙের কার্ড — গ্রাহক কোম্পানির (Customer-এর একই কারণ), অন্য শাখায় গেলেও আগের ফর্মুলা দেখা চাই।',
        'App\Modules\Beauty\Models\MembershipRenewal' => 'সদস্যপদের নবায়ন — সদস্যপদ কোম্পানির গ্রাহকের, যেকোনো শাখায় চলে; নবায়ন চালায় দৈনিক কাজ, আর খোলা হয় সদস্যপদের ভেতর দিয়ে।',
        'App\Modules\Beauty\Models\PayLink' => 'বুকিংয়ের টাকা চাওয়ার লিংক — অতিথি খোলেন টোকেনে (কেবল sha256 রাখা), কর্মী নয়; বুকিংয়ের ভেতর দিয়ে বানানো হয়, যেটা ⓘ বিউটির দেয়াল মডেলে নয়, পথে — [[BranchWall::guard()]]।',
        'App\Modules\Beauty\Models\PmsLink' => 'শাখার হোটেল-PMS সংযোগ — শাখাপ্রতি একটা সেটিং সারি, পড়ে কেবল সংযোগের কাজ আর সেটিং-পর্দা (মালিক/সেটিংয়ের চাবি)।',
        'App\Modules\Beauty\Models\PrepaidUse' => 'আগাম জিনিসের ব্যবহারের খাতা — আগাম কেনা (PrepaidSale, দেয়ালে) যেকোনো শাখায় খরচ হয়; বাকি গোনা সব শাখা জুড়ে, নইলে এক শাখার ব্যবহার অন্য শাখায় অদেখা থেকে দুবার খরচ।',
        'App\Modules\Beauty\Models\ProfessionalBranch' => 'কর্মীর অন্য শাখায় সাময়িক বদলি — ইঞ্জিন দুই শাখাতেই এটা পড়ে (কে কোথায় কবে); দলিল নয়।',
        'App\Modules\Beauty\Models\ProfileConsent' => 'গ্রাহকের বার্তার সম্মতি — মানুষের সিদ্ধান্ত, কোম্পানি জুড়ে মানা হয়; দেয়াল দিলে এক শাখায় "না" বলা মানুষ অন্য শাখা থেকে বার্তা পেতেন।',
        'App\Modules\Beauty\Models\Resource' => 'চেয়ার, রুম বা যন্ত্র — বুকিং-ইঞ্জিনের মাস্টার সারি, দলিল নয়।',
        'App\Modules\Beauty\Models\RoomCharge' => 'হোটেলের রুমে পাঠানো বিল — চালায় PMS-এর কাজ (আবার চেষ্টা, মেলানো), খোলা হয় বিলের ভেতর দিয়ে (বিল দেয়ালে)।',
        'App\Modules\Beauty\Models\ServicePrice' => 'ব্র্যান্ড/শাখা/কর্মীর স্তরে দাম — দামের মাস্টার, দলিল নয়; সবচেয়ে নির্দিষ্টটা বাছতে সব স্তর একসাথে পড়া চাই।',
        'App\Modules\Beauty\Models\Shift' => 'কর্মীর শিফট — বুকিং-ইঞ্জিনের সূচি; বদলি কর্মীর দুই শাখার শিফট একসাথে দেখে তবেই খালি সময় বলা যায়।',
        'App\Modules\Beauty\Models\SlotHold' => 'দুই-বুকিংয়ের তালা (প্রতি ৫ মিনিটে unique সারি) — দেয়াল দিলে অন্য শাখার তালা অদেখা থেকে একই কর্মী একই সময়ে দুই শাখায় বসতেন।',
        'App\Modules\Beauty\Models\WaitlistEntry' => 'অপেক্ষার তালিকা — খালি সময় হলে বুকিং-ইঞ্জিন SMS দেয়; পর্দা নিজেই দেখার শাখা ধরে ছাঁকে (WaitlistController)।',
        'App\Modules\Beauty\Models\WebOrder' => 'ব্র্যান্ডের ওয়েবসাইটে কেনা প্যাকেজ/সদস্যপদ/ওয়ালেট/গিফট কার্ড — অতিথির, শাখার নয়; টাকা মেলানো দৈনিক কাজের, আর জিনিসটা যেকোনো শাখায় চলে।',
        'App\Modules\Inventory\Models\ProductBranch' => 'পণ্যটা কোন শাখায় বিক্রি হয় — পণ্যের মাস্টারের সারি (Product::branches()-এর পিভট), দলিল নয়; পণ্যের পাতা সব শাখার সারি একসাথে দেখায় ও বদলায়; পণ্য নিজে কোম্পানির, তাই কোথায় বিক্রি হয় সেই তালিকাও।',

        // ── লগ: কে কী করল তার চিহ্ন — পড়ার পর্দা নিজেই অনুমতি দেখে ──
        'App\Models\AuditTrail' => 'অডিটের খাতা — পড়ে কেবল অডিটের অনুমতিওয়ালা, আর শাখার দেয়াল দিলে এক শাখা দেখা অবস্থায় শাখাহীন বদলগুলো হারাত।',
        'App\Models\AssistantEvent' => 'সহকারীর ঘটনার লগ — দেখে কেবল নিজের সারি।',
        'App\Models\ExportLog' => 'রপ্তানির লগ — কে কী নামাল তার চিহ্ন; যা নামানো হয় তা নিজের দেয়ালেই ছাঁকা।',
        'App\Models\Notification' => 'নোটিশ একজন ব্যবহারকারীর নিজের — ব্যবহারকারী ধরে ছাঁকা, শাখা ধরে নয়।',
        'App\Models\NotificationEvent' => 'নোটিশ পাঠানোর ঘটনা — Notification-এর একই কারণ।',
    ];

    /**
     * শাখা রাখে এমন প্রতিটা দলিল দেয়ালের ভেতরে।
     */
    public function test_every_document_that_records_a_branch_is_walled(): void
    {
        $documents = $this->documentModels();

        /*
         * ⚠️ মেঝেটা "খালি নয়" থেকে **১৫** করা হয়েছে, ২২ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ "খালি নয়" মানে মেঝে **একটা**: ঊনিশটার আঠারোটা হারিয়ে গেলেও
         * পাহারাটা সবুজ থাকত। ⓘ খোঁজার নিয়মটা একটু বদলালেই — যেমন
         * `/Models/` পথের শর্ত, বা `branch_id` fillable-এ না থাকা —
         * তালিকাটা নীরবে ছোট হয়ে যায়, আর কেউ টের পায় না।
         *
         * ⓘ আজ ১৯টা। ১৫ রাখা হলো যাতে একটা-দুইটা মডেল সরালে মিথ্যা লাল
         * না হয়, কিন্তু তালিকাটা ধসে গেলে ধরা পড়ে।
         */
        // ⓘ ২২ ডিসেম্বর ২০২৬: খোঁজা হয় প্রতিটা শাখা-রাখা কোম্পানির মডেল — সেদিন ২০০-র বেশি; ১৫০ মেঝে
        $this->assertGreaterThanOrEqual(150, count($documents), implode(PHP_EOL, [
            'শাখা-রাখা মডেল পাওয়া গেল মাত্র '.count($documents).'টা (২২ ডিসেম্বর ২০২৬-এ ছিল ২০০-র বেশি)।',
            '',
            'হয় মডেলগুলো সরেছে, নয় খোঁজার নিয়মটাই ভেঙেছে — দ্বিতীয়টা',
            'হলে পাহারাটা কিছু না দেখেই সবুজ বলছে।',
        ]));

        $open = [];

        foreach ($documents as $model) {
            if (array_key_exists($model, self::NO_WALL_ON_PURPOSE)) {
                continue;
            }

            if (! $this->walled($model)) {
                $open[] = $model;
            }
        }

        $this->assertSame([], $open, implode(PHP_EOL, [
            'এই দলিলগুলো শাখা রাখে, কিন্তু শাখার দেয়ালের বাইরে:',
            '',
            implode(PHP_EOL, $open),
            '',
            'অর্থাৎ শাখা-সীমিত একজন ব্যবহারকারী আইডি জানলেই অন্য শাখার',
            'নথিটা খুলতে পারবেন।',
            '',
            'মডেলে `use ScopedToUserBranch;` যোগ করুন। সত্যিই দেয়াল না',
            'থাকার কথা হলে এই ফাইলের NO_WALL_ON_PURPOSE তালিকায় কারণসহ',
            'লিখুন।',
        ]));
    }

    /**
     * ছাড়ের তালিকাটা বাসি হয়ে পড়ে থাকে না।
     *
     * একটা মডেল মুছে গেলে বা দেয়ালের ভেতরে চলে এলে উপরের পরীক্ষাটা
     * সবুজই থাকত, আর ব্যাখ্যাটা চিরকাল পড়ে থাকত — এমন একটা সিদ্ধান্তের
     * কারণ যা আর কেউ নেয়নি।
     */
    public function test_the_exemption_list_stays_true(): void
    {
        $stale = [];

        foreach (array_keys(self::NO_WALL_ON_PURPOSE) as $model) {
            if (! class_exists($model)) {
                $stale[] = class_basename($model).' — ক্লাসটাই নেই';

                continue;
            }

            if ($this->walled($model)) {
                $stale[] = class_basename($model).' — এখন দেয়ালের ভেতরে, ছাড়টা অর্থহীন';

                continue;
            }

            if (! in_array($model, $this->documentModels(), true)) {
                $stale[] = class_basename($model).' — আর শাখা রাখে না (বা কোম্পানির নয়), ছাড়টা অর্থহীন';
            }
        }

        $this->assertSame([], $stale, implode(PHP_EOL, [
            'ছাড়ের তালিকায় বাসি সারি:',
            '',
            implode(PHP_EOL, $stale),
        ]));
    }

    // ── মাপার যন্ত্রপাতি ─────────────────────────────────────────────

    /**
     * দলিল = অবস্থা রাখে **আর** শাখা রাখে।
     *
     * দুইটা শর্তই দরকার। কেবল `branch_id` দেখলে প্রতিটা সেটিংস সারিও
     * তালিকায় আসত; কেবল অবস্থা দেখলে শাখাহীন কাগজও আসত, আর ওদের
     * উপর দেয়াল তোলার কিছু নেই।
     *
     * @return list<class-string>
     */
    /**
     * ⭐ দেয়াল চেনার যন্ত্রটা সত্যিই চেনে — ২২ সেপ্টেম্বর ২০২৬।
     *
     * ── ⛔ কেন এটা লাগল ─────────────────────────────────────────────
     * উপরের সুইপ প্রতিটা দলিলকে জিজ্ঞেস করে *"তুমি কি দেয়ালের ভিতরে"*,
     * আর উত্তরটা আসে [[uses()]] থেকে। ⚠️ ঐ পদ্ধতিটা যদি সবসময় **হ্যাঁ**
     * বলত, প্রতিটা দলিল দেয়ালঘেরা মনে হত আর সুইপ বলত সব নিরাপদ —
     * অথচ শাখা-সীমিত একজন ব্যবহারকারী আইডি জানলেই অন্য শাখার কাগজ
     * খুলে ফেলতেন।
     *
     * ⓘ তাই দুই দিকেই মাপা হয়, আর নমুনাদুটো **আসল**: একটা সত্যিই
     * দেয়ালের ভিতরে, আরেকটা ছাড়ের তালিকাতেই আছে (গ্রাহক কোম্পানির,
     * শাখার নয়)। ⚠️ বানানো নমুনা হলে সেটা কোডের সাথে সম্পর্কহীন হত।
     */
    public function test_the_wall_detector_can_tell_the_two_apart(): void
    {
        $this->assertFalse($this->walled(Customer::class),
            'গ্রাহক শাখার দেয়ালের বাইরে থাকার কথা, অথচ যন্ত্র বলছে ভিতরে।');

        $walled = null;

        foreach ($this->documentModels() as $model) {
            if (! array_key_exists($model, self::NO_WALL_ON_PURPOSE) && $this->uses($model, ScopedToUserBranch::class)) {
                $walled = $model;
                break;
            }
        }

        $this->assertNotNull($walled, 'ScopedToUserBranch-ওয়ালা একটাও মডেল নেই — নমুনা পাওয়া গেল না।');

        // ⓘ নিজের হাতে লেখা দেয়ালও চেনে — টাকা বদলি দুই দিকের শাখা দেখে, trait নয় (MoneyTransfer)
        $this->assertTrue($this->walled(MoneyTransfer::class),
            'MoneyTransfer-এর নিজের user-branch দেয়াল যন্ত্র চিনছে না।');

        $this->assertTrue($this->walled($walled), implode(PHP_EOL, [
            class_basename($walled).' দেয়ালের ভিতরে, অথচ যন্ত্র সেটা চিনতে পারছে না।',
            '',
            '⛔ অর্থাৎ উপরের সুইপটা উল্টো দিক থেকেও ভাঙা — সে প্রতিটা',
            'দলিলকেই দেয়ালের বাইরে বলত, আর তালিকাটা পড়ার অযোগ্য হত।',
        ]));

        /*
         * ⓘ উত্তরাধিকারও দেখা দরকার — `uses()` মূল শ্রেণির উপরে হেঁটে
         * যায়। ⚠️ ঐ হাঁটাটা ভাঙলে যে মডেলগুলো ভিত্তি-শ্রেণি থেকে দেয়াল
         * পায় তারা হঠাৎ অরক্ষিত দেখাত।
         */
        $this->assertFalse($this->uses(Customer::class, HasDocumentStatus::class.'NopeNotReal'),
            'যে ট্রেইট নেই তাকেও যন্ত্র আছে বলছে — তাহলে সব উত্তরই হ্যাঁ।');
    }

    /**
     * শাখা রাখে এমন প্রতিটা কোম্পানির মডেল — `app/Models` আর `app/Modules/<মডিউল>/Models`।
     *
     * ⭐ ২২ ডিসেম্বর ২০২৬: শর্ত কেবল দুটো — কোম্পানির (`BelongsToCompany`) আর টেবিলে `branch_id`
     *   কলাম। ⚠️ আগে লাগত `HasDocumentStatus` আর fillable-এ branch_id — ফলে লাইন, খাতা, কর্মী,
     *   ফেরতের মতো ৯০টার বেশি মডেল পাহারার চোখেই পড়ত না। কলামটা ডাটাবেজ থেকে, কারণ
     *   `$guarded = []` মডেলের fillable খালি।
     *
     * @return list<class-string<Model>>
     */
    private function documentModels(): array
    {
        static $models = null;

        if ($models !== null) {
            return $models;
        }

        $models = [];

        foreach ([app_path('Models'), app_path('Modules')] as $root) {
            $walk = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($walk as $file) {
                $path = str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname());

                if (! $file->isFile() || ! str_ends_with($path, '.php')
                    || (! str_contains($path, '/Models/') && ! str_contains($path, '/app/Models'))) {
                    continue;
                }

                $class = 'App\\'.str_replace('/', '\\', substr($path, strpos($path, '/app/') + 5, -4));

                if (! class_exists($class) || ! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
                    continue;
                }

                if (! $this->uses($class, BelongsToCompany::class)) {
                    continue;
                }

                if (! Schema::hasColumn((new $class)->getTable(), 'branch_id')) {
                    continue;
                }

                $models[] = $class;
            }
        }

        $models = array_values(array_unique($models));
        sort($models);

        return $models;
    }

    /**
     * দেয়ালের ভেতরে কি না — `user-branch` নামের global scope ধরে, যা [[ScopedToUserBranch]] বসায়;
     * নিজের হাতে লেখা একই নামের দেয়ালও (MoneyTransfer: বদলির দুই দিকের শাখা) গোনে।
     *
     * @param  class-string<Model>  $class
     */
    private function walled(string $class): bool
    {
        new $class;

        return $class::hasGlobalScope('user-branch');
    }

    /**
     * ক্লাসটা এই trait ব্যবহার করে কি না — উত্তরাধিকার সহ।
     *
     * @param  class-string  $class
     * @param  class-string  $trait
     */
    private function uses(string $class, string $trait): bool
    {
        $reflection = new ReflectionClass($class);
        $traits = [];

        while ($reflection !== false) {
            $traits = [...$traits, ...$reflection->getTraitNames()];
            $reflection = $reflection->getParentClass();
        }

        return in_array($trait, $traits, true);
    }
}
