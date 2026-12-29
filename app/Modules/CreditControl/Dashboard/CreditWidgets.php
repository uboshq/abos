<?php

declare(strict_types=1);

namespace App\Modules\CreditControl\Dashboard;

use App\Core\Contracts\DashboardWidgets;
use App\Core\Dashboard\Widget;
use App\Core\Support\Money;

/**
 * ⭐ হোমের "এখন কী দেখা দরকার"-এ মেয়াদ পেরোনো পাওনা (অডিট C-08, ৩০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ সীমা ছাড়ানো গ্রাহক আর কমে আসা মাল হোমে ছিল, কিন্তু যে টাকা আদায়ের দিন চলে গেছে সেটা দেখতে বাকি নিয়ন্ত্রণের পাতা খুলতে হত।
 *
 * ⓘ সংখ্যাটা ঐ পাতারই, একই হিসাব থেকে ([[CreditDashboard::overdue()]]); চাপলে একই বিলের তালিকা। শূন্য হলে নিচের শান্ত সারিতে।
 */
final class CreditWidgets implements DashboardWidgets
{
    /** @return list<Widget> */
    public static function widgets(): array
    {
        $overdue = CreditDashboard::overdue();
        $some = bccomp($overdue, '0', 4) > 0;

        return [new Widget(
            group: 'todo',
            label: __('credit_control::dashboard.overdue'),
            value: $some ? Money::format($overdue) : '0',
            href: CreditDashboard::reportUrl('overdue-bills'),
            permission: 'credit_control.view',
            tone: $some ? 'warn' : 'neutral',
            sort: 58,
            icon: 'wallet',
        )];
    }
}
