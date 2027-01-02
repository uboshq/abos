<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Accounts\Services\AccountService;
use App\Modules\Accounts\Services\MoneyAccountRule;
use App\Modules\MasterData\Models\PaymentMethod;

/**
 * ⭐ কার্ড ও MFS-এর টাকা কাউন্টারে নেওয়ার মুহূর্তে কোথায় বসে — মালিকের বিকল্প খ, 13 Dec 2026 ("আন্তর্জাতিক মান, এন্টারপ্রাইজ
 *   গ্রেড হলে আলাদাই করো")।
 *
 * ── আগে কী হত ───────────────────────────────────────────────────────────
 * কাউন্টারের কার্ড বা MFS রসিদ সাথে সাথে ব্যাংক বা MFS-এর খাতে বসত, কোনো সই ছাড়া ([[PosService::takeMoney()]])। অথচ টাকাটা
 * তখনো ব্যাংকে আসেনি: ব্যাংক পরদিন settlement-এ পাঠায়, ফি (MDR) কেটে — আর কোনো স্লিপের টাকা কখনো আসেই না। ব্যাংকের খাতা
 * তাই এমন টাকা দেখাত যা ব্যাংকে নেই, আর গরমিল ধরা পড়ত মাস শেষে, কার স্লিপ তা আর বোঝা যেত না।
 *
 * ── এখন ────────────────────────────────────────────────────────────────
 * - কার্ড বা MFS পদ্ধতির ([[PaymentMethod::SETTLES_LATER]]) রসিদ বসে সেই পদ্ধতির নিজের clearing খাতে (`1106-<id>`)।
 * - settlement মিলিয়ে ব্যাংক-নিয়ন্ত্রকের সইয়ে তবেই clearing → পদ্ধতির খাতে (ব্যাংক বা MFS), ফি খরচে ([[CardSettlements]])।
 * - নগদ, ব্যাংক ট্রান্সফার আর চেক আগের মতোই। ⓘ পদ্ধতির খাত বলা না থাকলে (settlement কোথায় নামবে অজানা) আগের পথ —
 *   [[MethodFitsAccount]] আর টাকার খাতের পাহারা তখন আগের মতো থামায়।
 * ⛔ পুরনো পোস্ট করা রসিদ যেমন আছে তেমন — এই নিয়ম কেবল নতুন রসিদে।
 */
final class CardClearing
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly MoneyAccountRule $money,
    ) {}

    /** এই পদ্ধতির টাকা কি settlement-এ পরে আসে — কার্ড বা MFS, আর কোথায় নামবে তা বলা আছে */
    public function settlesLater(?PaymentMethod $method): bool
    {
        return $method !== null
            && in_array($method->kind, PaymentMethod::SETTLES_LATER, true)
            && filled($method->account_id);
    }

    /**
     * কাউন্টারের রসিদ কোন খাতে বসবে — clearing হলে তার id, নইলে null (ডাকনেওয়ালা আগের পথে যায়)।
     *
     * ⛔ settlement যে খাতে নামবে সেটা এখনই যাচাই — মাথা, নিষ্ক্রিয় বা টাকার নয় এমন খাত হলে বিক্রির মুহূর্তেই থামা, settlement-এর দিনে নয়।
     */
    public function accountFor(?PaymentMethod $method): ?int
    {
        if ($method === null || ! $this->settlesLater($method)) {
            return null;
        }

        $this->money->assert((int) $method->account_id, false, 'payment_method_id');

        return (int) $this->accounts->clearingFor((int) $method->id, (string) $method->name_en, $method->name_bn)->id;
    }

    /**
     * অনলাইনে বা কুরিয়ারে আসা টাকা কোন খাতে বসবে — clearing, নইলে পদ্ধতির নিজের খাত; যেটাই হোক এখানেই যাচাই করা।
     *
     * ⛔ ফেরানো খাত ডাকনেওয়ালা আবার "টাকার খাত কি না" দেখবে না — clearing খাত ইচ্ছা করেই টাকার খাত নয়, তাই সেই দেখায় রসিদ আটকে যেত
     *   (ধরা ২ জানুয়ারি ২০২৭: বিউটির অনলাইন অগ্রিম টাকা পেত, রসিদ পেত না)।
     */
    public function landingFor(?PaymentMethod $method): ?int
    {
        $clearing = $this->accountFor($method);

        if ($clearing !== null || $method === null || blank($method->account_id)) {
            return $clearing;
        }

        $this->money->assert((int) $method->account_id, false, 'payment_method_id');

        return (int) $method->account_id;
    }
}
