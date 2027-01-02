<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * এক মালিকের কোম্পানিগুলো নিজেদের মধ্যে যা কেনাবেচা করে — দলের মোট থেকে বাদ দেওয়ার জন্য (IFRS 10.B86; ২ জানুয়ারি ২০২৭)।
 * ⓘ জোড়া কেবল মানুষের বসানো; নাম মিলিয়ে আন্দাজ নয়। মডিউল না থাকলে কিছুই নেই।
 */
interface SisterTrades
{
    /**
     * @param  list<int>  $companyIds  কেবল এই কোম্পানিগুলোর নিজেদের মধ্যের জোড়া
     * @return list<array{company: int, party_type: string, party_id: int, sister: int, sells: bool}> `sells` = কোম্পানিটা এই পক্ষকে বেচে
     */
    public function links(array $companyIds): array;

    /**
     * বোন-কোম্পানির কাছ থেকে কেনা যে মাল ঐ দিনেও গুদামে, তাতে ধরা লাভ — দলের কাছে যা এখনো লাভ নয়।
     *
     * @param  list<int>  $companyIds
     */
    public function unrealisedProfit(array $companyIds, string $on): string;
}
