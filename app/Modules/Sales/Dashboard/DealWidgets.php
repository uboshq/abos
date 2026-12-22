<?php

declare(strict_types=1);

namespace App\Modules\Sales\Dashboard;

use App\Core\Contracts\DashboardWidgets;
use App\Core\Dashboard\Widget;
use App\Core\Support\Money;
use App\Models\User;
use App\Modules\Sales\Models\Opportunity;

/**
 * ⭐ হোমে সুযোগের দুই সংখ্যা — তারিখ পেরোনো খোলা সুযোগ, এ মাসে জেতা (CRM সপ্তম তালিকা ১; ২২ ডিসেম্বর ২০২৬ থেকে বিক্রয়ের নিজের,
 *   কারণ সারি আর চাবি দুটোই বিক্রয়ের — [[DashboardTest]])। ⓘ টিকিটের সংখ্যা CRM-এই থাকে ([[CrmWidgets]])।
 */
final class DealWidgets implements DashboardWidgets
{
    public static function widgets(): array
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->can('sales.opportunity.view')) {
            return [];
        }

        return [self::overdueDeals($user), self::wonThisMonth($user)];
    }

    private static function overdueDeals(User $user): Widget
    {
        $count = Opportunity::query()->visibleTo($user)->overdue(now()->toDateString())->count();

        return new Widget(
            group: 'todo',
            label: __('sales::dashboard.deals_overdue'),
            value: (string) $count,
            href: route('sales.opportunity.index', ['overdue' => 1]),
            permission: 'sales.opportunity.view',
            tone: $count > 0 ? 'warn' : 'neutral',
            sort: 70,
            icon: 'star',
        );
    }

    private static function wonThisMonth(User $user): Widget
    {
        $row = Opportunity::query()->visibleTo($user)
            ->wonBetween(now()->startOfMonth(), now())
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(estimated_value), 0) AS total')
            ->toBase()->first();

        $count = (int) ($row->n ?? 0);

        return new Widget(
            group: 'month',
            label: __('sales::dashboard.deals_won_month'),
            value: (string) $count,
            href: route('sales.opportunity.index', ['won' => 'month']),
            permission: 'sales.opportunity.view',
            tone: $count > 0 ? 'good' : 'neutral',
            hint: __('sales::dashboard.deals_won_worth', ['amount' => Money::format((string) ($row->total ?? '0'))]),
            sort: 70,
            icon: 'star',
        );
    }
}
