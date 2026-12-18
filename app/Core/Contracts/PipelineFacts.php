<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\User;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২১ — পাইপলাইন পরিদর্শন (SF Pipeline Inspection, HubSpot deal changes, Dynamics pipeline view)।
 *
 * ⓘ সুযোগ বিক্রয়ের জিনিস — পড়ে বিক্রয় ([[SalesPipelineFacts]]); CRM কেবল জিজ্ঞেস করে। বিক্রয় বন্ধ থাকলে [[NoPipelineFacts]] — কিছু নেই।
 * ⛔ কেবল যে সুযোগ মানুষটি দেখেন (শাখার দেয়াল, দল)। টাকা লেখা (string), কখনো float নয়।
 */
interface PipelineFacts
{
    public const MOST = 2000;

    /**
     * খোলা সুযোগ (জেতা বা হারা নয়), বড়জোর MOST-টা; মালিক দিলে কেবল তাঁর
     *
     * @return list<array{id: int, document_no: string, title: string, stage_id: ?int, value: string, close_on: ?string, owner_id: ?int, owner: ?string}>
     */
    public function openDeals(User $user, ?int $ownerId = null): array;

    /**
     * সময়ের মধ্যে সুযোগের মূল্য আর শেষ-তারিখের বদল (অডিটের ঘর-বদল থেকে) — নতুন আগে
     *
     * @return list<array{id: int, document_no: string, title: string, field: 'value'|'close_on', old: ?string, new: ?string, at: string, by: ?string}>
     */
    public function changes(User $user, string $from, string $to, ?int $ownerId = null): array;
}
