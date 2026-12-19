<?php

declare(strict_types=1);

namespace App\Core\Engines\Settlement\Contracts;

use App\Core\Engines\Settlement\RoyaltyTerms;
use Carbon\CarbonImmutable;

/**
 * ⭐ নিষ্পত্তি ইঞ্জিনের ডাটা-দরজা — ইঞ্জিন Core-এ, চুক্তি আর সারি মডিউলে (বিউটি: bw_franchise_agreements, bw_royalty_runs,
 *   bw_cross_redemptions)। মডিউল `module.php`-র `bindings`-এ বাস্তবায়ন দেয়।
 * ⓘ রান আর ক্রস-রিডেম্পশনের সারি বদলানো কেবল ইঞ্জিনের ডাকে — পর্দা নিজে লেখে না।
 */
interface SettlementStore
{
    /** কোম্পানির চলতি হার: vat, wht, bida_cap (বছরে নিট বিক্রির %), redemption (ডিফল্ট ভাগ %)। @return array{vat: string, wht: string, bida_cap: string, redemption: string} */
    public function rates(): array;

    public function royaltyTerms(int $agreementId): RoyaltyTerms;

    /** অন্য কোম্পানির নিট বিক্রি — চূড়ান্ত চালান (মোট − ভ্যাট) বাদ চূড়ান্ত ফেরত; কেবল পড়া। */
    public function netSales(int $companyId, CarbonImmutable $from, CarbonImmutable $to): string;

    /** মাসের রান (তালা দিয়ে, লেনদেনের ভেতরে ডাকা হয়)। @return array{id: int, state: string}|null */
    public function lockRun(int $agreementId, string $period): ?array;

    /** @param array{net_sales: string, royalty: string, marketing: string, master_share: string, vat: string, wht: string, total_due: string, workings: array<string, mixed>} $figures */
    public function saveRun(int $agreementId, string $period, ?int $runId, array $figures, ?int $by): int;

    /** @return array{id: int, state: string}|null */
    public function lockRunById(int $runId): ?array;

    public function markRunApproved(int $runId, ?int $by): void;

    /** রানের চালান দুই খাতায় বসানো (লেনদেনের ভেতরে)। @return array{ours: int, theirs: int} */
    public function postRoyaltyInvoice(int $runId, ?int $by): array;

    /** @param array{ours: int, theirs: int} $refs */
    public function markRunInvoiced(int $runId, array $refs): void;

    /** দুই কোম্পানির চালু চুক্তিতে লেখা ক্রস-রিডেম্পশনের হার (যেকোনো দিকে), না থাকলে null। */
    public function redemptionRate(int $companyId, int $otherCompanyId): ?string;

    /** দুই কোম্পানি এক নেটওয়ার্কে কি না: তাদের মধ্যে সই করা/চালু চুক্তি, নয়তো দুজনেরই চালু চুক্তি একই ফ্র্যাঞ্চাইজরের সাথে */
    public function inNetwork(int $companyId, int $otherCompanyId): bool;

    /** @param array{to_company_id: int, to_branch_id: ?int, kind: string, source_id: ?int, reference: ?string, value: string, rate_percent: string, payable: string, period: string, redeemed_at: CarbonImmutable} $row */
    public function addRedemption(array $row, ?int $by): int;

    /** নিষ্পত্তি না হওয়া সারি, তালা দিয়ে। @return list<array{id: int, value: string, payable: string}> */
    public function lockOpenRedemptions(int $toCompanyId, string $period): array;

    public function nextStatementSerial(string $period): int;

    /** @param list<int> $ids */
    public function markSettled(array $ids, string $statementNo): void;
}
