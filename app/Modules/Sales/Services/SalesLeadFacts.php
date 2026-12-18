<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\LeadFacts;
use App\Models\User;
use App\Modules\Sales\Models\Lead;

/** ⭐ নতুন লিড, স্পিড-টু-লিডের জন্য ([[LeadFacts]], CRM চতুর্থ ফাঁক ২২) — কেবল যেগুলো মানুষটি দেখেন */
final class SalesLeadFacts implements LeadFacts
{
    public function __construct(private readonly LeadService $leads) {}

    public function newLeads(User $user, string $from, string $to, ?int $ownerId = null): array
    {
        return $this->leads->visibleTo($user)
            ->whereBetween('sal_leads.created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->when($ownerId !== null, fn ($q) => $q->where('sal_leads.owner_user_id', $ownerId))
            ->with('owner:id,name')
            ->orderBy('sal_leads.created_at')->orderBy('sal_leads.id')
            ->limit(self::MOST)
            ->get(['sal_leads.id', 'sal_leads.document_no', 'sal_leads.name', 'sal_leads.owner_user_id', 'sal_leads.source', 'sal_leads.status', 'sal_leads.created_at'])
            ->map(fn (Lead $l) => [
                'id' => (int) $l->id,
                'document_no' => (string) $l->document_no,
                'name' => (string) $l->name,
                'owner_id' => $l->owner_user_id !== null ? (int) $l->owner_user_id : null,
                'owner' => $l->owner?->name,
                'source' => $l->source !== null ? (string) $l->source : null,
                'status' => (string) $l->status,
                'created_at' => (string) $l->getRawOriginal('created_at'),
            ])->values()->all();
    }
}
