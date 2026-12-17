<?php

declare(strict_types=1);

namespace App\Modules\Mail\Services;

use App\Core\Contracts\CustomerMailHistory;
use App\Modules\Customer\Models\Customer;
use App\Modules\Mail\Models\MailLink;
use Carbon\CarbonImmutable;

/**
 * ⭐ গ্রাহকের পাতায় রাখা মেইল ([[CustomerMailHistory]]) — `mail_links` থেকে, যেটা মেইলবক্সের "গ্রাহকের পাতায় রাখুন" লেখে।
 *   Gmail আর Outlook-এর বাক্স IMAP-এ জোড়া, তাই সেগুলোর মেইলও এখানেই।
 */
final class MailCustomerMailHistory implements CustomerMailHistory
{
    public function forCustomer(int $customerId, ?CarbonImmutable $from, ?CarbonImmutable $to, int $limit): array
    {
        return MailLink::query()
            ->where('linkable_type', (new Customer)->getMorphClass())->where('linkable_id', $customerId)
            ->when($from !== null, fn ($q) => $q->where(fn ($w) => $w->where('sent_at', '>=', $from->startOfDay())->orWhere(fn ($n) => $n->whereNull('sent_at')->where('created_at', '>=', $from->startOfDay()))))
            ->when($to !== null, fn ($q) => $q->where(fn ($w) => $w->where('sent_at', '<=', $to->endOfDay())->orWhere(fn ($n) => $n->whereNull('sent_at')->where('created_at', '<=', $to->endOfDay()))))
            ->orderByDesc('id')->limit(max(1, min(500, $limit)))->get()
            ->map(fn (MailLink $l): array => [
                'id' => (int) $l->id,
                'at' => CarbonImmutable::parse($l->sent_at ?? $l->created_at),
                'subject' => $l->subject,
                'from' => $l->from_email,
            ])->values()->all();
    }
}
