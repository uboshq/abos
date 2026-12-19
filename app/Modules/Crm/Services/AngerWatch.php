<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Services\NotificationService;
use App\Modules\Crm\Models\DeskMember;
use App\Modules\Crm\Models\DeskSetting;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketEscalation;
use App\Modules\Crm\Models\TicketMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৬ — রাগ বাড়লে সতর্কতা (NEXUS §২.৭, Zendesk/Freshdesk)। ⛔ বাইরের AI নয় — তিনটা সাদা নিয়ম, প্রতিটার কারণ লেখা:
 *
 *  - anger_reopened — মেটানো টিকিট আবার খুলল (গ্রাহক লিখলেন, বা কেউ আবার চালু করলেন)।
 *  - anger_repeat — একই গ্রাহক anger_repeat_days দিনে anger_repeat_count বা তার বেশিবার লিখলেন (নতুন টিকিট + নিজের বার্তা); ০ = ঘুমায়।
 *  - anger_word — টিকিটে বা গ্রাহকের বার্তায় কোম্পানির শব্দ-তালিকার কোনো শব্দ (ডেস্কের নিয়মে, কমা দিয়ে; খালি হলে এই নিয়ম ঘুমায়)।
 *
 * ⓘ তখন: সিঁড়ির একই খাতায় এক সারি ([[TicketEscalation]], কারণসহ) — প্রতি টিকিটে প্রতি নিয়ম একবারই (খাতার unique); টিকিট এক ধাপ
 *   উপরে ([[TicketDesk::change()]], তাই সময়ও নতুন করে); আর ম্যানেজারকে ঘণ্টির নোটিশ — তত্ত্বাবধায়ক আর যিনি ধরেছেন তাঁর দলনেতা।
 * ⛔ গ্রাহকের কাছে কিছু যায় না। নোটিশ কেবল ভেতরের মানুষের কাছে।
 */
final class AngerWatch
{
    public const LEVELS = ['anger_reopened', 'anger_repeat', 'anger_word'];

    public function __construct(private readonly NotificationService $notifications) {}

    /** মেটানো টিকিট আবার খুলল */
    public function reopened(Ticket $ticket, ?CarbonImmutable $now = null): void
    {
        $this->raise($ticket, 'anger_reopened', null, $now ?? CarbonImmutable::now());
    }

    /** গ্রাহক কিছু লিখলেন — নতুন টিকিট বা নিজের বার্তা; বারবার আর শব্দ দুই নিয়মই দেখা */
    public function heard(Ticket $ticket, string $text, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();
        $settings = DeskSetting::query()->where('company_id', $ticket->company_id)->first();

        $word = $this->wordIn($text, (string) ($settings?->anger_words ?? ''));
        if ($word !== null) {
            $this->raise($ticket, 'anger_word', $word, $now, ['word' => $word]);
        }

        $count = (int) ($settings?->anger_repeat_count ?? 0);
        $days = max(1, (int) ($settings?->anger_repeat_days ?? 2));
        if ($count < 2) {
            return; // ⓘ ০ = এই নিয়ম ঘুমায় — কোম্পানি ডেস্কের নিয়মে চালু করে
        }
        $times = $this->timesWritten($ticket, $now->subDays($days));
        if ($times >= $count) {
            $this->raise($ticket, 'anger_repeat', $times.'/'.$days, $now, ['n' => $times, 'days' => $days]);
        }
    }

    /** শব্দ-তালিকার প্রথম যে শব্দটা লেখায় আছে (বড়-ছোট হাতের তফাত নেই) */
    public function wordIn(string $text, string $list): ?string
    {
        foreach (preg_split('/[,\n]+/u', $list) ?: [] as $word) {
            $word = trim($word);
            if ($word !== '' && mb_stripos($text, $word) !== false) {
                return $word;
            }
        }

        return null;
    }

    /** একই গ্রাহক (না থাকলে একই মোবাইল) কয়বার লিখলেন — নতুন টিকিট আর নিজের বার্তা */
    private function timesWritten(Ticket $ticket, CarbonImmutable $since): int
    {
        $mine = Ticket::acrossDealers()->where('company_id', $ticket->company_id)
            ->when($ticket->customer_id !== null,
                fn ($q) => $q->where('customer_id', $ticket->customer_id),
                fn ($q) => $q->where('contact_mobile', (string) $ticket->contact_mobile));
        if ($ticket->customer_id === null && trim((string) $ticket->contact_mobile) === '') {
            return 0;
        }
        $tickets = (clone $mine)->where('created_at', '>=', $since)->count();
        $messages = TicketMessage::query()->where('company_id', $ticket->company_id)->where('from_customer', true)
            ->where('created_at', '>=', $since)->whereIn('ticket_id', (clone $mine)->select('id'))->count();

        return $tickets + $messages;
    }

    /** @param array<string, int|string> $why নোটিশের লেখার মান */
    private function raise(Ticket $ticket, string $level, ?string $reason, CarbonImmutable $now, array $why = []): void
    {
        if (! in_array($ticket->status, ['open', 'in_progress'], true)
            || TicketEscalation::query()->where('ticket_id', $ticket->id)->where('level', $level)->exists()) {
            return;
        }
        $settings = DeskSetting::query()->where('company_id', $ticket->company_id)->first();
        $holder = $ticket->assignee_user_id !== null ? (int) $ticket->assignee_user_id : null;
        $lead = $holder !== null ? DeskMember::query()->where('company_id', $ticket->company_id)->where('user_id', $holder)->value('lead_user_id') : null;
        $told = array_values(array_unique(array_filter([
            $settings?->supervisor_user_id !== null ? (int) $settings->supervisor_user_id : null,
            $lead !== null ? (int) $lead : null,
        ])));

        try {
            DB::transaction(function () use ($ticket, $level, $reason, $now, $holder, $told): void {
                TicketEscalation::query()->create([
                    'company_id' => $ticket->company_id, 'ticket_id' => $ticket->id, 'level' => $level, 'holder_user_id' => $holder,
                    'told_user_ids' => $told, 'due_at' => $now, 'at' => $now, 'reason' => $reason !== null ? mb_substr($reason, 0, 190) : null,
                ]);
                $at = max(0, (int) array_search($ticket->priority, TicketDesk::PRIORITIES, true));
                $up = TicketDesk::PRIORITIES[min($at + 1, count(TicketDesk::PRIORITIES) - 1)];
                if ($up !== $ticket->priority) {
                    app(TicketDesk::class)->change($ticket, ['priority' => $up], $now);
                }
            });
        } catch (UniqueConstraintViolationException) {
            return; // ⓘ এই টিকিটে এই নিয়ম আগেই ধরা পড়েছে — দ্বিতীয়বার নয়
        }

        foreach ($told as $userId) {
            $this->notifications->send(
                $userId,
                'crm.ticket_anger',
                __('crm::anger.notice_title', ['ticket' => $ticket->ticket_no]),
                __('crm::anger.why.'.$level, $why),
                route('crm.ticket.show', $ticket->id),
                evenToSelf: true,
                key: 'crm.ticket_anger:'.$ticket->id.':'.$level,
                about: $ticket,
            );
        }
    }
}
