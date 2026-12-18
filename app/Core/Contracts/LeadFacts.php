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

    /** ⭐ চতুর্থ ফাঁক ২৫ — যে ঘরগুলো দিয়ে লিডের পূর্ণতা মাপা হয় */
    public const QUALITY_FIELDS = ['phone', 'email', 'contact_person', 'address', 'location_id', 'source', 'expected_value'];

    /**
     * খোলা লিডের পূর্ণতা ([[FieldFill]]) — মোট, গড়, ঘর ধরে ভরার হার, আর সবচেয়ে কম-ভরা আগে তালিকা (document_no, name, owner_user_id)
     *
     * @return array{total: int, average: ?int, fill: array<string, ?int>, rows: \Illuminate\Pagination\LengthAwarePaginator}
     */
    public function quality(User $user, ?int $ownerId, int $perPage, string $pageName): array;

    /**
     * খোলা লিড যেগুলো $before-এর পরে আর বদলায়নি — বড়জোর MOST-টা, পুরনোটা আগে
     *
     * @return list<array{id: int, document_no: string, name: string, owner_id: ?int, updated_at: string}>
     */
    public function quietOpenLeads(User $user, string $before, ?int $ownerId = null): array;
}
