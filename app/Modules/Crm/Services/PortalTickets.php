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

    /** @return \Illuminate\Support\Collection<int, \App\Modules\Crm\Models\TicketMessage> গ্রাহকের দেখার কথা — ভেতরের নোট বাদ */
    public function messagesOf(Ticket $ticket): \Illuminate\Support\Collection
    {
        return $ticket->messages()->withoutGlobalScopes()->where('company_id', $ticket->company_id)
            ->where('is_internal', false)->orderBy('id')->get();
    }

    /** ⛔ কোম্পানির প্রকাশিত, গ্রাহকের জন্য খোলা সাহায্য-লেখা — খসড়া, অবসরে, ভেতরের বা অন্য কোম্পানির ৪০৪ */
    public function article(Customer $customer, int $id): \App\Modules\Crm\Models\KbArticle
    {
        return \App\Modules\Crm\Models\KbArticle::query()->withoutGlobalScopes()->where('company_id', $customer->company_id)
            ->where('status', 'published')->where('for_customers', true)->findOrFail($id);
    }
}
