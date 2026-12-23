<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerMailbox;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Crm\Models\CannedReply;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\ConversationMessage;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Support\ModulesOn;
use App\Modules\Customer\Models\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/**
 * CRM C4 — এক ইনবক্স (NEXUS CrmInbox/CrmConversations-এর নিয়ম থেকে, nexus-kit/crm):
 *
 * - আসা বার্তা (receive): একই শাখা + মাধ্যম + ঠিকানার খোলা কথোপকথনে বসে, না থাকলে নতুন; বন্ধ থাকলে আবার খোলে।
 *   একই external_id দ্বিতীয়বার এলে নতুন সারি হয় না (গেটওয়ে আবার পাঠালেও এক বার্তা)।
 * - গ্রাহক মেলে শুধু সেই শাখার গ্রাহকে, মোবাইল বা ইমেইল ধরে (⛔ শাখাভিত্তিক আলাদা গ্রাহক)।
 * - উত্তর (reply): SMS যায় ABOS-এর SmsOutbox দিয়ে, মেইল Mail মডিউলের দরজায় ([[CustomerMailbox]], Mail চালু আর কর্মীর পাঠানোর বাক্স
 *   থাকলে)। ⛔ যে মাধ্যমের পাঠানোর পথ নেই (WhatsApp, চ্যাট, ফেসবুক…) সেখানে উত্তর ফেরে — "পাঠানো" লিখে চুপ থাকা নয় (১৭ ডিসেম্বর ২০২৬)। প্রথম মানুষের উত্তরের সময় থাকে,
 *   অপেক্ষা থামে, না-পড়া শূন্য হয়। ভেতরের নোট (note) গ্রাহকের কাছে যায় না।
 * - তৈরি উত্তর: ছোট নাম দিয়ে ডাকা, {name} {ticket} {agent} বসে, কতবার কাজে লাগল গোনা হয়।
 * - কথোপকথন থেকে টিকিট: TicketDesk দিয়েই (ইঞ্জিন একটাই), একবারই।
 */
final class Inbox
{
    public const CHANNELS = ['sms', 'whatsapp', 'email', 'chat', 'facebook', 'instagram'];

    public const STATUSES = ['open', 'pending', 'closed'];

    /** ইনবক্সের মাধ্যম => টিকিটের মাধ্যম */
    private const TICKET_CHANNEL = ['sms' => 'phone', 'whatsapp' => 'whatsapp', 'email' => 'email', 'chat' => 'chat', 'facebook' => 'facebook', 'instagram' => 'instagram'];

    public function __construct(
        private readonly TicketDesk $desk,
        private readonly SmsOutboxService $sms,
        private readonly CustomerMailbox $mailbox,
    ) {}

    /** এই কর্মী কি এই কথোপকথনে গ্রাহককে উত্তর পাঠাতে পারেন — পাঠানোর পথ আছে এমন মাধ্যমেই */
    public function canReply(Conversation $conversation, User $user): bool
    {
        return match ($conversation->channel) {
            'sms' => true,
            'email' => app(ModulesOn::class)->on('mail') && $this->mailbox->canSend($user),
            /* ⭐ ওয়েবসাইটের চ্যাট — দর্শক নিজের উইজেটে পরের বার জিজ্ঞেস করলে পান ([[LiveChat]], দ্বিতীয় ফাঁক ৩) */
            'chat' => str_starts_with((string) $conversation->address, LiveChat::ADDRESS_PREFIX),
            default => false,
        };
    }

    /** কথোপকথন — শাখা আর ডিলারের দেয়াল ছাড়া (গেটওয়ে বা সার্ভিসের নিজের পথ; পর্দা আগেই দেয়ালের ভেতরে খুঁজেছে) */
    private function unscoped(): \Illuminate\Database\Eloquent\Builder
    {
        return Conversation::acrossDealers()->withoutGlobalScope('user-branch');
    }

    /**
     * @param  array{channel:string, address:string, body:string, branch_id:int, name?:?string, subject?:?string, external_id?:?string}  $data
     */
    public function receive(int $companyId, array $data, ?CarbonImmutable $now = null): ConversationMessage
    {
        $now ??= CarbonImmutable::now();
        $channel = (string) ($data['channel'] ?? '');
        $this->mustBe(in_array($channel, self::CHANNELS, true), __('crm::inbox.refuse.unknown_channel', ['channel' => $channel]));
        $address = $this->address($channel, (string) ($data['address'] ?? ''));
        $this->mustBe($address !== null, __('crm::inbox.refuse.no_address'));
        $body = trim((string) ($data['body'] ?? ''));
        $this->mustBe($body !== '', __('crm::inbox.refuse.empty_message'));
        $branchId = (int) ($data['branch_id'] ?? 0);
        $this->mustBe($branchId > 0, __('crm::inbox.refuse.no_branch'));
        $externalId = ($data['external_id'] ?? '') !== '' ? (string) $data['external_id'] : null;

        return DB::transaction(function () use ($companyId, $channel, $address, $body, $branchId, $externalId, $data, $now) {
            $conversation = $this->unscoped()
                ->where('company_id', $companyId)->where('branch_id', $branchId)
                ->where('channel', $channel)->where('address', $address)
                ->orderByDesc('id')->lockForUpdate()->first();

            if ($conversation !== null && $externalId !== null) {
                $seen = ConversationMessage::query()->where('conversation_id', $conversation->id)->where('external_id', $externalId)->first();
                if ($seen !== null) {
                    return $seen;
                }
            }

            if ($conversation === null) {
                $conversation = Conversation::query()->create([
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                    'channel' => $channel,
                    'address' => $address,
                    'contact_name' => ($data['name'] ?? '') !== '' ? Str::limit((string) $data['name'], 200, '') : null,
                    'customer_id' => $this->customerFor($companyId, $branchId, $channel, $address),
                    'status' => 'open',
                ]);
            } elseif ($conversation->status === 'closed') {
                $conversation->status = 'open';
                $conversation->closed_at = null;
            }

            $message = ConversationMessage::query()->create([
                'company_id' => $companyId,
                'conversation_id' => $conversation->id,
                'direction' => 'in',
                'kind' => 'text',
                'body' => $body,
                'subject' => ($data['subject'] ?? '') !== '' ? Str::limit((string) $data['subject'], 500, '') : null,
                'external_id' => $externalId,
                'status' => 'received',
                'at' => $now,
            ]);

            $conversation->unread = (int) $conversation->unread + 1;
            $conversation->last_in_at = $now;
            $conversation->last_message_at = $now;
            $conversation->last_text = Str::limit($body, 297);
            $conversation->waiting_since ??= $now;
            $conversation->save();

            if ($conversation->wasRecentlyCreated) {
                /* ⓘ নতুন কথোপকথন — নিয়মে চলা কাজ ([[Workflows]]), যেমন "অমুক শাখার WhatsApp রহিমকে" */
                app(Workflows::class)->fire('conversation.started', $conversation, $now);
            }

            return $message;
        });
    }

    /** গ্রাহককে উত্তর — তৈরি উত্তর দিলে তার লেখা বসে যায় (body খালি রাখলে) */
    public function reply(Conversation $conversation, string $body, int $byUserId, ?int $cannedReplyId = null, ?CarbonImmutable $now = null): ConversationMessage
    {
        $now ??= CarbonImmutable::now();
        $canned = null;
        if ($cannedReplyId !== null) {
            $canned = CannedReply::query()->whereKey($cannedReplyId)->where('company_id', $conversation->company_id)->where('is_active', true)->first();
            $this->mustBe($canned !== null, __('crm::inbox.refuse.no_canned'));
            $this->mustBe($canned->owner_user_id === null || (int) $canned->owner_user_id === $byUserId, __('crm::inbox.refuse.canned_not_yours'));
            if (trim($body) === '') {
                $body = $this->fill($canned, $conversation, $byUserId);
            }
        }
        $body = trim($body);
        $this->mustBe($body !== '', __('crm::inbox.refuse.empty_reply'));

        return DB::transaction(function () use ($conversation, $body, $byUserId, $canned, $now) {
            $conversation = $this->unscoped()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $this->mustBe($conversation->status !== 'closed', __('crm::inbox.closed_note'));

            $outboxId = null;
            $externalId = null;
            $status = 'queued';
            if ($conversation->channel === 'sms') {
                $outbox = CompanyContext::forCompany((int) $conversation->company_id,
                    fn () => $this->sms->queue((string) $conversation->address, $body, 'crm_conversation', (int) $conversation->id));
                $outboxId = (int) $outbox->id;
            } elseif ($conversation->channel === 'email') {
                $user = User::query()->whereKey($byUserId)->first();
                $this->mustBe($user !== null && $this->canReply($conversation, $user), __('crm::inbox.no_sender_mail'));
                $externalId = $this->sendMail($conversation, $user, $body);
                $status = 'sent';
            } elseif ($conversation->channel === 'chat' && str_starts_with((string) $conversation->address, LiveChat::ADDRESS_PREFIX)) {
                // ⓘ পাঠানোর গেটওয়ে নেই — উত্তরটা কথোপকথনেই থাকে, দর্শকের উইজেট তুলে নেয় ([[LiveChat::messages()]])
                $status = 'sent';
            } else {
                throw new InvalidArgumentException(__('crm::inbox.no_sender'));
            }

            $message = ConversationMessage::query()->create([
                'company_id' => $conversation->company_id,
                'conversation_id' => $conversation->id,
                'direction' => 'out',
                'kind' => 'text',
                'body' => $body,
                'sent_by_user_id' => $byUserId,
                'canned_reply_id' => $canned?->id,
                'sms_outbox_id' => $outboxId,
                'external_id' => $externalId,
                'status' => $status,
                'at' => $now,
            ]);

            if ($canned !== null) {
                $canned->uses = (int) $canned->uses + 1;
                $canned->save();
            }

            $conversation->first_human_at ??= $now;
            $conversation->waiting_since = null;
            $conversation->unread = 0;
            $conversation->owner_user_id ??= $byUserId;
            $conversation->last_message_at = $now;
            $conversation->last_text = Str::limit($body, 297);
            if ($conversation->status === 'pending') {
                $conversation->status = 'open';
            }
            $conversation->save();

            return $message;
        });
    }

    /** ভেতরের নোট — গ্রাহক দেখে না, অপেক্ষার ঘড়ি থামায় না */
    public function note(Conversation $conversation, string $body, int $byUserId, ?CarbonImmutable $now = null): ConversationMessage
    {
        $body = trim($body);
        $this->mustBe($body !== '', __('crm::inbox.refuse.empty_note'));

        return ConversationMessage::query()->create([
            'company_id' => $conversation->company_id,
            'conversation_id' => $conversation->id,
            'direction' => 'note',
            'kind' => 'text',
            'body' => $body,
            'sent_by_user_id' => $byUserId,
            'status' => 'internal',
            'at' => $now ?? CarbonImmutable::now(),
        ]);
    }

    public function read(Conversation $conversation): void
    {
        $conversation->unread = 0;
        $conversation->save();
    }

    public function assign(Conversation $conversation, ?int $userId): void
    {
        if ($userId !== null) {
            $user = User::query()->whereKey($userId)->first();
            $this->mustBe($user !== null && (bool) $user->is_active, __('crm::inbox.cannot_take'));
        }
        $conversation->owner_user_id = $userId;
        $conversation->save();
    }

    public function setStatus(Conversation $conversation, string $status, ?CarbonImmutable $now = null): void
    {
        $this->mustBe(in_array($status, self::STATUSES, true), __('crm::inbox.refuse.unknown_status', ['status' => $status]));
        $conversation->status = $status;
        $conversation->closed_at = $status === 'closed' ? ($now ?? CarbonImmutable::now()) : null;
        if ($status === 'closed') {
            $conversation->waiting_since = null;
        }
        $conversation->save();
    }

    /** কথোপকথন থেকে টিকিট — একবারই; আবার চাইলে আগেরটাই ফেরে */
    public function toTicket(Conversation $conversation, int $byUserId, ?string $subject = null, string $priority = 'normal', ?CarbonImmutable $now = null): Ticket
    {
        return DB::transaction(function () use ($conversation, $byUserId, $subject, $priority, $now) {
            $conversation = $this->unscoped()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            if ($conversation->ticket_id !== null) {
                $open = Ticket::acrossDealers()->whereKey($conversation->ticket_id)->first();
                if ($open !== null && $open->isOpen()) {
                    return $open;
                }
            }

            $firstIn = ConversationMessage::query()->where('conversation_id', $conversation->id)->where('direction', 'in')->orderBy('at')->orderBy('id')->first();
            $subject = trim((string) $subject) !== '' ? (string) $subject : Str::limit((string) ($firstIn->subject ?? $conversation->last_text ?? ''), 180);

            $ticket = $this->desk->open((int) $conversation->company_id, [
                'branch_id' => $conversation->branch_id,
                'customer_id' => $conversation->customer_id,
                'contact_name' => $conversation->contact_name,
                'contact_mobile' => in_array($conversation->channel, ['sms', 'whatsapp'], true) ? $conversation->address : ($conversation->customer_id === null ? $conversation->address : null),
                'subject' => $subject !== '' ? $subject : 'Message from '.$conversation->address,
                'description' => $firstIn?->body,
                'channel' => self::TICKET_CHANNEL[$conversation->channel],
                'priority' => $priority,
            ], $byUserId, $now);

            $conversation->ticket_id = $ticket->id;
            $conversation->save();

            return $ticket;
        });
    }

    /** কোনো তৈরি উত্তর ছোট নামে — এই মানুষ যেটা দেখতে পান (সবার বা নিজের) */
    public function canned(int $companyId, string $shortcut, int $userId): ?CannedReply
    {
        return CannedReply::query()->where('company_id', $companyId)->where('shortcut', ltrim(strtolower(trim($shortcut)), '/'))
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('owner_user_id')->orWhere('owner_user_id', $userId))
            ->first();
    }

    /** @param array{shortcut:string, title:string, body:string, category?:?string, owner_user_id?:?int, is_active?:bool} $data */
    public function saveCanned(int $companyId, array $data, ?CannedReply $reply = null): CannedReply
    {
        $shortcut = ltrim(strtolower(trim((string) ($data['shortcut'] ?? ''))), '/');
        $this->mustBe(preg_match('/^[a-z0-9_-]{1,30}$/', $shortcut) === 1, __('crm::inbox.refuse.shortcut_shape'));
        $this->mustBe(trim((string) ($data['title'] ?? '')) !== '' && trim((string) ($data['body'] ?? '')) !== '', __('crm::inbox.refuse.canned_needs_words'));
        $taken = CannedReply::query()->where('company_id', $companyId)->where('shortcut', $shortcut)
            ->when($reply !== null, fn ($q) => $q->whereKeyNot($reply->id))->exists();
        $this->mustBe(! $taken, __('crm::inbox.refuse.shortcut_taken', ['shortcut' => $shortcut]));

        $reply ??= new CannedReply(['company_id' => $companyId]);
        $reply->fill([
            'shortcut' => $shortcut,
            'title' => trim((string) $data['title']),
            'body' => trim((string) $data['body']),
            'category' => ($data['category'] ?? '') !== '' ? (string) $data['category'] : null,
            'owner_user_id' => $data['owner_user_id'] ?? null,
            /* ⓘ বন্ধ করা উত্তর মোছা হয় না — পুরনো বার্তায় কোনটা ব্যবহার হয়েছিল তা থেকে যায় */
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
        $reply->save();

        return $reply;
    }

    public function fill(CannedReply $reply, Conversation $conversation, int $agentId): string
    {
        $name = $conversation->contact_name;
        if ($conversation->customer_id !== null) {
            $name = Customer::query()->whereKey($conversation->customer_id)->value('name_en') ?? $name;
        }
        $ticketNo = $conversation->ticket_id !== null ? Ticket::acrossDealers()->whereKey($conversation->ticket_id)->value('ticket_no') : null;

        return strtr((string) $reply->body, [
            '{name}' => (string) ($name ?? ''),
            '{ticket}' => (string) ($ticketNo ?? ''),
            '{agent}' => (string) (User::query()->whereKey($agentId)->value('name') ?? ''),
        ]);
    }

    /** মেইলের উত্তর — প্রথম আসা মেইলের বিষয়ে "Re:"; পাঠানো না গেলে কারণসহ ফেরে, বার্তা জমে না */
    private function sendMail(Conversation $conversation, User $user, string $body): string
    {
        $subject = ConversationMessage::query()->where('conversation_id', $conversation->id)->where('direction', 'in')
            ->whereNotNull('subject')->orderBy('at')->orderBy('id')->value('subject');
        $subject = $subject !== null && $subject !== '' ? (str_starts_with(strtolower((string) $subject), 're:') ? (string) $subject : 'Re: '.$subject) : 'Re: your message';

        try {
            return $this->mailbox->send($user, (string) $conversation->address, Str::limit($subject, 250, ''), $body);
        } catch (RuntimeException $e) {
            throw new LogicException(__('crm::inbox.refuse.mail_failed', ['why' => $e->getMessage()]), 0, $e);
        }
    }

    private function customerFor(int $companyId, int $branchId, string $channel, string $address): ?int
    {
        $query = Customer::acrossDealers()->where('company_id', $companyId)->where('branch_id', $branchId);

        if ($channel === 'email') {
            $id = $query->whereRaw('LOWER(email) = ?', [$address])->orderBy('id')->value('id');

            return $id !== null ? (int) $id : null;
        }

        /*
         * ⛔ ফোন যেমন লেখা তেমনই রাখা ("+880 1711-000111") — শেষ দশ অঙ্ক একটানা খুঁজলে ফাঁক-ড্যাশওয়ালা নম্বর কখনো মিলত না,
         *   বার্তা গ্রাহক ছাড়াই বসত (rt21v2, 21 Dec 2026)। প্রতিটা অঙ্কের মাঝে যা খুশি থাকতে পারে; পাকা মেলানো নিচে, পুরো নম্বরে।
         */
        $digits = '%'.implode('%', str_split(substr($address, -10)));
        foreach ($query->where('phone', 'like', $digits)->orderBy('id')->get(['id', 'phone']) as $customer) {
            if (ConsentRegister::phone((string) $customer->phone) === $address) {
                return (int) $customer->id;
            }
        }

        return null;
    }

    private function address(string $channel, string $raw): ?string
    {
        if ($channel === 'email') {
            $email = ConsentRegister::email($raw);

            return $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
        }
        if (in_array($channel, ['sms', 'whatsapp'], true)) {
            return ConsentRegister::phone($raw);
        }

        $raw = trim($raw);

        return $raw === '' ? null : Str::limit($raw, 320, '');
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
