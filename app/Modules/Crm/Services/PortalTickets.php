<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\Ticket;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/**
 * ⭐ পোর্টালের গ্রাহকের নিজের অভিযোগ — একটাই পথ (২১ ডিসেম্বর ২০২৬; [[EveryPortalScreenAsksTheNarrowPathTest]])।
 *
 * ⓘ গ্রাহক আসে পোর্টালের গার্ড থেকে, কোনো আইডি পাঠানো যায় না; কোম্পানির ছাঁকনি গ্রাহকের নিজের কোম্পানি — কর্মীর লগইন নেই,
 *   তাই টেন্যান্টের গ্লোবাল স্কোপ এখানে চলতি কোম্পানি চেনে না, হাতে বসানো।
 */
final class PortalTickets
{
    /** @return Builder<Ticket> */
    public function of(Customer $customer): Builder
    {
        return Ticket::query()->withoutGlobalScopes()
            ->where('company_id', $customer->company_id)->where('customer_id', $customer->id);
    }
}
