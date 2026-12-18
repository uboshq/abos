<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\User;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৪ — লিড আর সুযোগ একসাথে বদলানো (SF mass update/transfer, Dynamics bulk edit, HubSpot bulk edit)।
 *
 * ⓘ লিড আর সুযোগ বিক্রয়ের — লেখে বিক্রয় নিজে, নিজের নিয়মে ([[SalesPipelineBulk]]): প্রতিটা সারি আলাদা তালায়, দেখা আর
 *   লেখার অধিকার সারি ধরে; না পারলে সারিটা বাদ, কারণসহ — বাকিগুলো চলে। বিক্রয় বন্ধ থাকলে [[NoPipelineBulk]]।
 */
interface PipelineBulk
{
    public const MOST = 500;

    /**
     * পর্দার বাছাই — লিডের বসানো যায় এমন অবস্থা, উৎস আর খোলা ধাপ, লেবেলসহ
     *
     * @return array{statuses: array<string, string>, sources: array<string, string>, stages: array<int, string>}
     */
    public function choices(): array;

    /**
     * @param  array{owner_id?: ?int, status?: ?string, source?: ?string, q?: ?string}  $filter
     * @return list<array{id: int, document_no: string, name: string, owner: ?string, status: string, source: ?string}>
     */
    public function findLeads(User $user, array $filter): array;

    /**
     * @param  array{owner_id?: ?int, stage_id?: ?int, q?: ?string}  $filter
     * @return list<array{id: int, document_no: string, name: string, owner: ?string, stage: ?string, value: string}>
     */
    public function findDeals(User $user, array $filter): array;

    /**
     * @param  list<int>  $ids
     * @param  array{owner_user_id?: ?int, status?: ?string, lost_reason?: ?string, source?: ?string}  $change
     * @return array{done: int, skipped: array<string, string>}  skipped: কাগজের নম্বর => কারণ
     */
    public function changeLeads(User $user, array $ids, array $change): array;

    /**
     * @param  list<int>  $ids
     * @param  array{salesperson_user_id: int}  $change
     * @return array{done: int, skipped: array<string, string>}
     */
    public function changeDeals(User $user, array $ids, array $change): array;
}
