<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ এই খসড়া বিলের দাম কি অন্য মডিউল ঠিক করেছে — যেমন বিউটির রাখা বিল (সদস্যের ছাড়, স্বাগত কুপন, প্যাকেজ দামের ভিতরেই)।
 *
 * ⓘ কাউন্টার তখন দাম আবার কষে না: অফার/কুপন/পয়েন্ট/বান্ডল বসে না, সারি নতুন করে লেখা হয় না, আগে বসা অফারও উল্টায় না
 *   ([[\App\Modules\Sales\Services\PosService]])। কোনো মডিউল না দিলে [[\App\Core\Services\NoBillPricedElsewhere]] — সব বিল কাউন্টারের নিজের।
 */
interface BillPricedElsewhere
{
    /** দাম যে মডিউলের ('beauty' …), কারো না হলে null */
    public function owner(int $salesInvoiceId): ?string;
}
