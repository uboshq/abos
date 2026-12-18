<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\User;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২২ — নতুন লিডের তথ্য, স্পিড-টু-লিডের জন্য ([[SpeedToLead]])।
 *
 * ⓘ লিড বিক্রয়ের জিনিস — পড়ে বিক্রয় ([[SalesLeadFacts]]); বিক্রয় বন্ধ থাকলে [[NoLeadFacts]] — কিছু নেই।
 * ⛔ কেবল যে লিড মানুষটি দেখেন।
 */
interface LeadFacts
{
    public const MOST = 2000;

    /**
     * সময়ের মধ্যে তৈরি লিড, বড়জোর MOST-টা; মালিক দিলে কেবল তাঁর
     *
     * @return list<array{id: int, document_no: string, name: string, owner_id: ?int, owner: ?string, source: ?string, status: string, created_at: string}>
     */
    public function newLeads(User $user, string $from, string $to, ?int $ownerId = null): array;
}
