<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * গ্রাহকের সেবা-চুক্তি (AMC), অন্য মডিউলের চোখে। খাতা একটাই: Service-এর চুক্তি ([[ServiceCustomerContracts]])।
 *
 * ⓘ CRM এখান দিয়ে জানে অভিযোগটা কোন চুক্তিতে পড়ে আর কোন চুক্তি নবায়নের কাছে এল। Service-এর মডেল সরাসরি ডাকে না,
 * তাই Service ছাড়াও CRM চলে ([[NoCustomerServiceContracts]] খালি উত্তর দেয়, মিথ্যা উত্তর নয়)।
 * ⛔ শাখার গ্রাহক: গ্রাহক-ID শাখার, তাই চুক্তিও সেই শাখার।
 */
interface CustomerServiceContracts
{
    /**
     * এই দিনে গ্রাহকের চালু চুক্তি; একাধিক হলে যেটা শেষে ফুরায়।
     *
     * @return array{id:int, document_no:string, title:string, ends_on:string}|null
     */
    public function activeOn(int $customerId, string $date): ?array;

    /**
     * একটা চুক্তি — দেখার মানুষের শাখার দেয়ালের ভেতরে; না পেলে null।
     *
     * @return array{id:int, customer_id:int, document_no:string, title:string, status:string, ends_on:string}|null
     */
    public function one(int $contractId): ?array;

    /**
     * গ্রাহকের সব চুক্তি, নতুন আগে।
     *
     * @return list<array{id:int, document_no:string, title:string, status:string, starts_on:string, ends_on:string, url:?string}>
     */
    public function ofCustomer(int $customerId): array;

    /**
     * কোম্পানির চালু চুক্তি যেগুলো এই দুই দিনের মধ্যে শেষ হয়।
     *
     * @return list<array{id:int, customer_id:int, branch_id:int, document_no:string, title:string, ends_on:string}>
     */
    public function endingBetween(int $companyId, string $from, string $to): array;
}
