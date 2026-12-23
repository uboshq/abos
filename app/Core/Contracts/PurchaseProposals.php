<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ ক্রয়ের প্রস্তাব (খসড়া চাহিদাপত্র) — যে মডিউল "কী কিনতে হবে" জানে, সে ক্রয়কে না চিনেই প্রস্তাব রাখে
 *   (উৎপাদনের MRP, প্রোডাকশন স্যুট ধাপ ৩, ২২ ডিসেম্বর ২০২৬)। ক্রয় চালু থাকলে ক্রয়ের চাহিদাপত্র, না থাকলে কিছুই নয়।
 */
interface PurchaseProposals
{
    /** ক্রয় চালু আছে কি না, আর এই ব্যবহারকারী প্রস্তাব রাখতে পারেন কি না — না হলে বোতামই নেই */
    public function available(): bool;

    /**
     * খসড়া চাহিদাপত্র — সারি: পণ্য আর পরিমাণ।
     *
     * @param  list<array{product_id: int, qty: string}>  $lines
     * @return array{no: string, url: ?string}  চাহিদাপত্রের নম্বর আর পাতা
     */
    public function propose(array $lines, string $purpose, ?string $neededBy = null): array;

    /**
     * ⭐ যা কেনার প্রস্তাব খোলা আছে, এখনো ক্রয় আদেশ হয়নি — পণ্য ধরে পরিমাণ (MRP এটাকে "আসছে" ধরে; ২২ ডিসেম্বর ২০২৬)।
     * ⛔ নাহলে "কিনুন" দুইবার চাপলে (দুই পাতা থেকে, ভিন্ন `_once`) একই ঘাটতির দুই প্রস্তাব হত।
     *
     * @return array<int, string>
     */
    public function proposedByProduct(): array;
}
