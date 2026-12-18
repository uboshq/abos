<?php

declare(strict_types=1);

namespace App\Core\Engines\Prepaid\Contracts;

use App\Core\Engines\Prepaid\Holding;

/**
 * ⭐ আগাম-ইঞ্জিনের খাতা-দরজা — দায় থেকে আয়ে যাওয়া আর মেয়াদের breakage (IFRS 15 "contract liability")।
 *
 * ⓘ ইঞ্জিন কোনো খাত বা ভাউচার চেনে না; মডিউল নিজের খাতে বসায় (প্যাকেজ/সদস্যপদ → আগাম প্যাকেজের দায়, ওয়ালেট → গিফট/স্টোর
 * ক্রেডিটের দায়)। প্রতিটা ফেরত দেয় ভাউচারের id, অঙ্ক শূন্য হলে null।
 */
interface PrepaidBooks
{
    /**
     * দায় → আয়, এই শাখায়। ⓘ `$serviceId` — কোন সেবায় খরচ হলো: ওয়ালেট (বহু-কাজের স্টোর-ক্রেডিট, ভরার দিনে ভ্যাট নেই) থেকে
     *   খরচে অঙ্কটা ভ্যাটসহ ধরে সেই সেবার হারে ভ্যাট আলাদা হয়।
     */
    public function release(Holding $holding, int $branchId, string $amount, string $memo, ?int $serviceId = null): ?int;

    /** উল্টো: আয় → দায় (ভুল ব্যবহার ফেরানো) — একই ভাগে। */
    public function unrelease(Holding $holding, int $branchId, string $amount, string $memo, ?int $serviceId = null): ?int;

    /**
     * ⭐ বিক্রির দিন — ডেবিট গ্রাহকের পাওনা (total) / ক্রেডিট দায় (net) আর ভ্যাট (vat); টাকা আগেই রসিদে গ্রাহকের অগ্রিমে।
     *
     * @param  array{net: string, vat: string, total: string, vat_account_id: ?int}  $quote
     */
    public function sold(string $kind, int $customerId, int $branchId, array $quote, string $memo): ?int;

    /** মেয়াদ পেরোনো বাকি দায় → অন্যান্য আয়, বেচা শাখায়। */
    public function breakage(Holding $holding, string $amount, string $memo): ?int;
}
