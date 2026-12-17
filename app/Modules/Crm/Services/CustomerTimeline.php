<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerMailHistory;
use App\Core\Support\DocumentStatus;
use App\Models\PartyMessage;
use App\Modules\Crm\Models\ContactConsent;
use App\Modules\Crm\Models\StandingMove;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Support\ModulesOn;
use App\Modules\Crm\Support\TimelineEntry;
use App\Modules\Customer\Models\Customer;
use App\Modules\Promotion\Models\LoyaltyEntry;
use App\Modules\Sales\Models\Collection as SalesCollection;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * এক গ্রাহক, এক টাইমলাইন (CRM ধাপ C1; NEXUS "গ্রাহক ৩৬০°")।
 *
 * ⭐ বিল, আদায়, ফেরত, পয়েন্ট, গ্রাহককে পাঠানো বার্তা, স্তরের বদল আর সম্মতি — নতুন দেখা সবার আগে। প্রতিটা উৎস
 * নিজের খাতা থেকেই পড়া হয়, কোনো কপি রাখা হয় না, তাই টাইমলাইন আর খাতা কখনো আলাদা কথা বলে না।
 * ⭐ অভিযোগ (টিকিট, C3) — খোলার দিনে, এখনকার অবস্থাসহ।
 * ⭐ মেইল (১৯ ডিসেম্বর ২০২৬) — Gmail/Outlook/কোম্পানির বাক্স থেকে গ্রাহকের পাতায় রাখা মেইল, মেইল মডিউলের দরজা দিয়ে
 *   ([[CustomerMailHistory]]); মেইল বন্ধ থাকলে আসে না। CRM মেইল মডিউলের নাম জানে না।
 *
 * ⭐ শুধু-CRM সংস্করণ: বিক্রি বন্ধ থাকলে বিল, আদায় আর ফেরত আসে না; পয়েন্ট বন্ধ থাকলে পয়েন্ট আসে না ([[ModulesOn]])।
 *   বন্ধ মডিউলের কাগজ দেখানো মানে এমন ঠিকানার পথ, যা খোলে না।
 *
 * ⛔ শাখার নিয়ম: সব উৎস পড়া হয় এই গ্রাহক-ID ধরে। একই মানুষ অন্য শাখায় অন্য ID, তাই তার কিছু এখানে আসে না।
 * নাম বা ফোন মিলিয়ে কখনো শাখা পেরিয়ে টানা হয় না।
 * ⓘ খসড়া দেখানো হয় না। বাতিল দেখানো হয়, তার অবস্থাসহ, কারণ বাতিল হওয়াটাও গ্রাহকের ইতিহাস।
 */
final class CustomerTimeline
{
    public function __construct(private readonly ModulesOn $modules, private readonly CustomerMailHistory $mail) {}

    /** @return Collection<int, TimelineEntry> */
    public function for(Customer $customer, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null, int $limit = 200): Collection
    {
        $id = (int) $customer->getKey();
        $shown = [...DocumentStatus::POSTED, DocumentStatus::CANCELLED];
        $window = function ($query, string $column) use ($from, $to) {
            if ($from !== null) {
                $query->where($column, '>=', $column === 'trx_date' ? $from->toDateString() : $from->startOfDay());
            }
            if ($to !== null) {
                $query->where($column, '<=', $column === 'trx_date' ? $to->toDateString() : $to->endOfDay());
            }

            return $query;
        };

        $entries = collect();

        $salesPapers = $this->modules->on('sales') ? [
            ['bill', SalesInvoice::class, 'total'],
            ['collection', SalesCollection::class, 'amount'],
            ['return', SalesReturn::class, 'total'],
        ] : [];
        foreach ($salesPapers as [$kind, $model, $money]) {
            $rows = $window($model::query()->where('customer_id', $id)->whereIn('status', $shown), 'trx_date')
                ->orderByDesc('trx_date')->orderByDesc('id')->limit($limit)
                ->get(['id', 'document_no', 'trx_date', $money, 'status']);

            foreach ($rows as $row) {
                $sign = $kind === 'bill' ? '' : '-';
                $entries->push(new TimelineEntry(
                    $kind,
                    CarbonImmutable::parse($row->trx_date),
                    $row->document_no,
                    $sign.(string) $row->{$money},
                    (string) $row->status,
                    $model,
                    (int) $row->id,
                ));
            }
        }

        $points = ! $this->modules->on('promotion') ? collect() : $window(LoyaltyEntry::query()->where('customer_id', $id), 'occurred_at')
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit($limit)->get();
        foreach ($points as $row) {
            $entries->push(new TimelineEntry(
                'points', CarbonImmutable::parse($row->occurred_at), null, (string) $row->points,
                $row->kind->value, LoyaltyEntry::class, (int) $row->id, $row->note,
            ));
        }

        $messages = $window(PartyMessage::query()->where('party_type', 'customer')->where('party_id', $id), 'created_at')
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get();
        foreach ($messages as $row) {
            $entries->push(new TimelineEntry(
                'message', CarbonImmutable::parse($row->sent_at ?? $row->created_at), $row->document_no, null,
                (string) $row->status, PartyMessage::class, (int) $row->id, (string) $row->channel,
            ));
        }

        $moves = $window(StandingMove::query()->where('customer_id', $id), 'moved_at')
            ->orderByDesc('moved_at')->orderByDesc('id')->limit($limit)->get();
        foreach ($moves as $row) {
            $entries->push(new TimelineEntry(
                'tier', CarbonImmutable::parse($row->moved_at), null, null,
                $row->by_rule ? 'by_rule' : 'by_hand', StandingMove::class, (int) $row->id, $row->note,
            ));
        }

        $consents = $window(ContactConsent::query()->where('customer_id', $id), 'said_at')
            ->orderByDesc('said_at')->orderByDesc('id')->limit($limit)->get();
        foreach ($consents as $row) {
            $entries->push(new TimelineEntry(
                'consent', CarbonImmutable::parse($row->said_at), null, null,
                $row->state->value, ContactConsent::class, (int) $row->id, $row->channel->value,
            ));
        }

        $tickets = $window(Ticket::query()->where('customer_id', $id), 'created_at')
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get();
        foreach ($tickets as $row) {
            $entries->push(new TimelineEntry(
                'ticket', CarbonImmutable::parse($row->created_at), $row->ticket_no, null,
                (string) $row->status, Ticket::class, (int) $row->id, $row->subject,
            ));
        }

        foreach ($this->mail->forCustomer($id, $from, $to, $limit) as $row) {
            $entries->push(new TimelineEntry(
                'mail', $row['at'], null, null, null, 'mail_link', $row['id'],
                trim(($row['subject'] ?? '').($row['from'] ? ' · '.$row['from'] : '')) ?: null,
            ));
        }

        return $entries
            ->sortBy([fn (TimelineEntry $a, TimelineEntry $b) => [$b->at, $b->sourceId] <=> [$a->at, $a->sourceId]])
            ->take($limit)
            ->values();
    }
}
