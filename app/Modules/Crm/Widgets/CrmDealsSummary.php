<?php

declare(strict_types=1);

namespace App\Modules\Crm\Widgets;

use App\Core\Support\Money;
use App\Core\Widgets\WidgetSummary;
use App\Models\User;
use App\Modules\Sales\Models\Opportunity;

/**
 * ⭐ CRM সপ্তম তালিকা ৫ — ফোনের হোম-স্ক্রিনে সুযোগ: তারিখ পেরোনো খোলা সুযোগ আর এ মাসে জেতা।
 *
 * ⓘ হোম পর্দার একই scope ([[CrmWidgets]], [[Opportunity::scopeOverdue()]]) — ফোন আর পর্দা এক সংখ্যা বলে;
 * দেখার দেয়াল visibleTo, তালিকার মতোই।
 */
final class CrmDealsSummary implements WidgetSummary
{
    public function key(): string
    {
        return 'crm_deals';
    }

    public function module(): string
    {
        return 'crm';
    }

    public function permission(): string
    {
        return 'sales.opportunity.view';
    }

    /** @return array{link: string, overdue: int, overdue_link: string, won_month: int, won_value: string, won_link: string} */
    public function data(User $user): array
    {
        $won = Opportunity::query()->visibleTo($user)
            ->wonBetween(now()->startOfMonth(), now())
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(estimated_value), 0) AS total')
            ->toBase()->first();

        return [
            'link' => '/sales/opportunities/pipeline',
            'overdue' => Opportunity::query()->visibleTo($user)->overdue(now()->toDateString())->count(),
            'overdue_link' => '/sales/opportunities?overdue=1',
            'won_month' => (int) ($won->n ?? 0),
            'won_value' => Money::format((string) ($won->total ?? '0')),
            'won_link' => '/sales/opportunities?won=month',
        ];
    }
}
