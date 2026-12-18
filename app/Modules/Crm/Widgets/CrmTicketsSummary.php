<?php

declare(strict_types=1);

namespace App\Modules\Crm\Widgets;

use App\Core\Support\CompanyContext;
use App\Core\Widgets\WidgetSummary;
use App\Models\User;
use App\Modules\Crm\Models\Ticket;

/**
 * ⭐ CRM সপ্তম তালিকা ৫ — ফোনের হোম-স্ক্রিনে অভিযোগ: খোলা আর সময় পেরোনো টিকিট।
 *
 * ⓘ হোম পর্দার একই scope ([[CrmWidgets]], [[Ticket::scopeLate()]]); শাখার দেয়াল মডেলের আর হেডারের, তালিকার মতোই।
 */
final class CrmTicketsSummary implements WidgetSummary
{
    public function key(): string
    {
        return 'crm_tickets';
    }

    public function module(): string
    {
        return 'crm';
    }

    public function permission(): string
    {
        return 'crm.ticket.view';
    }

    /** @return array{link: string, open: int, late: int, late_link: string} */
    public function data(User $user): array
    {
        $tickets = fn () => Ticket::query()
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()));

        return [
            'link' => '/crm/tickets',
            'open' => $tickets()->whereIn('status', ['open', 'in_progress'])->count(),
            'late' => $tickets()->late()->count(),
            'late_link' => '/crm/tickets?late=1',
        ];
    }
}
