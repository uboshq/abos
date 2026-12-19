<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ এই খসড়া বিলের দাম কি অন্য মডিউল ঠিক করেছে — যেমন বিউটির রাখা বিল (সদস্যের ছাড়, স্বাগত কুপন, প্যাকেজ দামের ভিতরেই)।
 *
 * ⓘ কাউন্টার তখন দাম আবার কষে না: অফার/কুপন/পয়েন্ট/বান্ডল বসে না, সারি নতুন করে লেখা হয় না, আগে বসা অফারও উল্টায় না
 *   ([[\App\Modules\Sales\Services\PosService]])। মডিউল যোগ দেয় module.php-র `priced_bills`-এ, সবাইকে জিজ্ঞেস করে [[\App\Core\Services\PricedBillsBook]]; কেউ না দিলে সব বিল কাউন্টারের নিজের।
 */
interface BillPricedElsewhere
{
    /** দাম যে মডিউলের ('beauty' …), কারো না হলে null */
    public function owner(int $salesInvoiceId): ?string;

    /**
     * ⭐ এই সারির দাম কি এই মডিউলের ইঞ্জিন এইমাত্র ঠিক করেছে (প্যাকেজ বা সদস্যের ফ্রি সেশন 0, সদস্যের ছাড়, স্বাগত কুপন) — হলে কারণ,
     *   যা সারিতে লেখা হয়; না হলে null। বিক্রির দাম-নিয়ম ([[\App\Modules\Sales\Models\PricingRule]]) কেবল এই সারিকে মাফ করে।
     *
     * ⛔ উত্তর আসে কেবল সার্ভারের ভেতরের ডাক থেকে — মডিউল নিজে বিল রাখার সময় সারিগুলো জানিয়ে রাখে, প্রতিটা একবারই খাটে;
     *   অনুরোধের কোনো ঘর থেকে কখনো নয়, নইলে যে-কেউ দাম-নিয়ম এড়াত (Abos CO, 19 Dec 2026)।
     */
    public function pricedLine(int $productId, string $rate): ?string;

    /**
     * Lines of this bill whose price was paid before the visit - a package session, a wallet, a member's free session - so
     * the line itself carries 0 and the income comes from releasing the prepaid liability (IFRS 15).
     * [[\App\Modules\Sales\Services\SalesInvoiceService]] confirms a bill worth nothing only when every line is one of these
     * (Abos CO, 19 Dec 2026); a module with no prepaid answers [].
     *
     * @return list<int> sales invoice line ids
     */
    public function paidBefore(int $salesInvoiceId): array;
}
