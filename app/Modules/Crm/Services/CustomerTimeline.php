<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerMailHistory;
use App\Core\Support\DocumentStatus;
use App\Models\PartyMessage;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\ContactConsent;
use App\Modules\Crm\Models\StandingMove;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TrackedEmail;
use App\Modules\Crm\Support\ModulesOn;
use App\Modules\Crm\Support\TimelineEntry;
use App\Modules\Customer\Models\Customer;
use App\Modules\Promotion\Models\LoyaltyEntry;
use App\Modules\Sales\Models\Opportunity;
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
 * ⭐ ষষ্ঠ তালিকা ৪৮ — কাজও (ফোন, করণীয়, দেখা-সাক্ষাৎ: crm_activities), ডিল (সুযোগ), আর রেকর্ড থেকে পাঠানো ১:১ মেইল;
 *   ধরন ধরে ছাঁকা ($kinds) আর পুরো পাতা পাতায় পাতায় ([[CustomerTimelineController]])।
 * ⓘ খসড়া দেখানো হয় না। বাতিল দেখানো হয়, তার অবস্থাসহ, কারণ বাতিল হওয়াটাও গ্রাহকের ইতিহাস।
 */
final class CustomerTimeline
{
    public function __construct(private readonly ModulesOn $modules, private readonly CustomerMailHistory $mail) {}

    /** @return Collection<int, TimelineEntry> */
    /** ⭐ ৪৮ — ছাঁকার ধরন (পাতার ফিল্টার) */
    public const KINDS = ['bill', 'collection', 'return', 'points', 'message', 'tier', 'consent', 'ticket', 'mail', 'call', 'task', 'meeting', 'deal'];

    /** @param  list<string>|null  $kinds  null = সব */
    public function for(Customer $customer, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null, int $limit = 200, ?array $kinds = null): Collection
    {
        $entries = $this->collect($customer, $from, $to, $limit);
        if ($kinds !== null) {
            $entries = $entries->filter(fn (TimelineEntry $e) => in_array($e->kind, $kinds, true))->values();
        }

        return $entries;
    }

    private function collect(Customer $customer, ?CarbonImmutable $from, ?CarbonImmutable $to, int $limit): Collection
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

        /* ⓘ বিল, আদায়, ফেরত বিক্রয়ের চুক্তি দিয়ে — CRM বিক্রির মডেল চেনে না ([[CustomerSalesPapers]], রিভিউ ৫) */
        $salesPapers = $this->modules->on('sales')
            ? app(\App\Core\Contracts\CustomerSalesPapers::class)->timeline($id, $shown, $from, $to, $limit) : [];
        foreach ($salesPapers as $row) {
            $sign = $row->kind === 'bill' ? '' : '-';
            $entries->push(new TimelineEntry(
                $row->kind,
                $row->trx_date ?? CarbonImmutable::now(),
                $row->document_no,
                $sign.$row->amount,
                $row->status,
                $row->sourceType,
                $row->id,
            ));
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

        /* ⭐ ৪৮ — কাজ: ফোন, করণীয়, দেখা-সাক্ষাৎ (দেখা/সফর) — যেদিন হল, নাহলে যেদিনের কথা */
        $activities = Activity::query()->where('customer_id', $id)
            ->when($from !== null || $to !== null, fn ($q) => $window($q, 'created_at'))
            ->orderByDesc('id')->limit($limit)->get(['id', 'kind', 'subject', 'status', 'due_at', 'done_at', 'created_at', 'outcome']);
        foreach ($activities as $row) {
            $entries->push(new TimelineEntry(
                match ((string) $row->kind) { 'call' => 'call', 'todo' => 'task', default => 'meeting' },
                CarbonImmutable::parse($row->done_at ?? $row->due_at ?? $row->created_at), null, null,
                (string) $row->status, Activity::class, (int) $row->id, trim($row->subject.($row->outcome ? ' — '.$row->outcome : '')) ?: null,
            ));
        }

        /* ⭐ ৪৮ — ডিল: খোলার দিনে, মূল্যসহ (কাগজ বিক্রির; এখানে শুধু দেখা) */
        $deals = $window(Opportunity::query()->where('customer_id', $id), 'created_at')
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get(['id', 'document_no', 'title', 'estimated_value', 'closed_at', 'created_at']);
        foreach ($deals as $row) {
            $entries->push(new TimelineEntry(
                'deal', CarbonImmutable::parse($row->created_at), $row->document_no, (string) $row->estimated_value,
                $row->closed_at !== null ? 'closed' : 'open', Opportunity::class, (int) $row->id, $row->title,
            ));
        }

        /* ⭐ ৪৮ — রেকর্ড থেকে পাঠানো ১:১ মেইল ([[SalesEmails]]) */
        $sent = $window(TrackedEmail::query()->where('customer_id', $id), 'sent_at')
            ->orderByDesc('sent_at')->orderByDesc('id')->limit($limit)->get(['id', 'subject', 'to_email', 'sent_at', 'opened_at']);
        foreach ($sent as $row) {
            $entries->push(new TimelineEntry(
                'mail', CarbonImmutable::parse($row->sent_at), null, null, $row->opened_at !== null ? 'opened' : 'sent',
                TrackedEmail::class, (int) $row->id, trim($row->subject.' · '.$row->to_email),
            ));
        }

        return $entries
            ->sortBy([fn (TimelineEntry $a, TimelineEntry $b) => [$b->at, $b->sourceId] <=> [$a->at, $a->sourceId]])
            ->take($limit)
            ->values();
    }
}
