<?php

declare(strict_types=1);

namespace App\Modules\Crm\Dashboard;

use App\Core\Contracts\DashboardWidgets;
use App\Core\Dashboard\Widget;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Ticket;

/**
 * ⭐ CRM সপ্তম তালিকা ১ — হোম পর্দায় CRM-এর তিনটা সংখ্যা (১৯ ডিসেম্বর ২০২৬)।
 *
 * করণীয়: তারিখ পেরোনো খোলা সুযোগ, সময় পেরোনো টিকিট। মাস: এ মাসে জেতা সুযোগ।
 *
 * ⓘ প্রতিটা সংখ্যা আর তার তালিকা একই scope থেকে ([[Opportunity::scopeOverdue()]], [[Ticket::scopeLate()]]) —
 * "৩টা" দেখে ক্লিক করলে ঠিক ওই তিনটাই খোলে (নিয়ম ১)। দেখার দেয়ালও তালিকার মতোই: সুযোগে visibleTo,
 * টিকিটে হেডারের শাখা আর মডেলের শাখা-দেয়াল।
 * ⓘ চাবি না থাকলে গোনাই হয় না — হোমের কোয়েরি-ছাদ বাঁচাতে (রেজিস্ট্রি পরে আবার চাবি মেলায়)।
 */
final class CrmWidgets implements DashboardWidgets
{
    /** @return list<Widget> */
    public static function widgets(): array
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        $out = [];

        // ⓘ সুযোগের দুই সংখ্যা বিক্রয়ের নিজের উইজেটে — সারিগুলো বিক্রয়ের, চাবিও ([[DealWidgets]], ২২ ডিসেম্বর ২০২৬)
        if ($user->can('crm.ticket.view')) {
            $out[] = self::lateTickets();
        }

        return $out;
    }

    private static function lateTickets(): Widget
    {
        $count = Ticket::query()
            ->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()))
            ->late()
            ->count();

        return new Widget(
            group: 'todo',
            label: __('crm::dashboard.tickets_late'),
            value: (string) $count,
            href: route('crm.ticket.index', ['late' => 1]),
            permission: 'crm.ticket.view',
            tone: $count > 0 ? 'warn' : 'neutral',
            sort: 71,
            icon: 'messaging',
        );
    }
}
