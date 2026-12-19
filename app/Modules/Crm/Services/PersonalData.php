<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Models\Approval;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Models\ContactConsent;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\ConversationMessage;
use App\Modules\Crm\Models\DataRequest;
use App\Modules\Crm\Models\Survey;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketMessage;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * ⭐ গ্রাহকের ব্যক্তিগত তথ্য — "কী রেখেছেন দেখান" আর "মুছে দিন" (আন্তর্জাতিক মানের ফাঁক; GDPR-এর ১৫ আর ১৭ ধারার মতো)।
 *
 * ── যা দেখানো হয় (export) ─────────────────────────────────────────────
 *   গ্রাহকের নিজের ঘর (নাম, ফোন, মেইল, ঠিকানা), সম্মতির খাতা, অভিযোগ আর তার বার্তা (ভেতরের টীকা নয়), কথোপকথন,
 *   জরিপ, প্রচারণার বার্তা, কাজ — এক JSON ফাইলে, কর্মী নামিয়ে গ্রাহককে দেন।
 *
 * ── যা মোছে (erase) — কেবল CRM-এর খাতা ──────────────────────────────
 *   অভিযোগের যোগাযোগ, বিবরণ আর বার্তা; কথোপকথনের ঠিকানা, নাম আর বার্তা; জরিপের নম্বর আর কথা; প্রচারণার ঠিকানা;
 *   কাজের বিবরণ আর স্থান — লেখা থাকে "[মোছা]", সারি থাকে (গোনা আর সময় ঠিক থাকে)।
 * ⛔ যা মোছে না: গ্রাহকের মূল ঘর আর বিল-হিসাব — আইনে রাখা বাধ্যতামূলক, আর গ্রাহক মডিউলের (মালিক: আসল কাগজে হাত নয়);
 *    সম্মতির খাতার "না" — মুছলে আবার বার্তা যেত, সেটাই তাঁর চাওয়ার উল্টো।
 * ⛔ মোছা ফেরানো যায় না — তাই সইয়ে ([[ApprovalEngine]], সই বন্ধ থাকলে জমা দেওয়াই অনুমোদন); একবারই।
 */
final class PersonalData
{
    public const MODULE = 'crm';

    public const ACTION = 'data_erase';

    public const ERASED = '[erased]';

    public const VIAS = ['in_person', 'phone', 'email', 'letter', 'portal'];

    public function __construct(
        private readonly ApprovalEngine $approvals,
        private readonly \App\Core\Module\ModuleRegistry $modules,
    ) {}

    public function open(Customer $customer, string $kind, string $via, ?string $note, ?int $by): DataRequest
    {
        if (! in_array($kind, ['export', 'erase'], true) || ! in_array($via, self::VIAS, true)) {
            throw new InvalidArgumentException('Unknown request kind or way.');
        }

        return DB::transaction(function () use ($customer, $kind, $via, $note, $by) {
            $next = (int) DataRequest::query()->withoutGlobalScopes()->where('company_id', $customer->company_id)->lockForUpdate()->count() + 1;

            return DataRequest::query()->create([
                'company_id' => $customer->company_id, 'branch_id' => $customer->branch_id, 'customer_id' => $customer->id,
                'request_no' => sprintf('PDR-%06d', $next), 'kind' => $kind, 'status' => 'open', 'asked_via' => $via,
                'note' => $note !== null ? trim($note) : null, 'created_by' => $by,
            ]);
        });
    }

    /** @return array<string, mixed> গ্রাহকের CRM-এ রাখা সব — ফাইলে যায় */
    public function export(DataRequest $request, ?int $by = null): array
    {
        if ($request->kind !== 'export') {
            throw new LogicException('This is not an export request.');
        }
        $customer = $this->customer($request);
        $ticketIds = Ticket::query()->withoutGlobalScopes()->where('company_id', $customer->company_id)->where('customer_id', $customer->id)->pluck('id');
        $conversationIds = $this->conversations($customer)->pluck('id');

        $out = [
            'request' => $request->request_no,
            'made_at' => CarbonImmutable::now()->toIso8601String(),
            'customer' => $customer->only(['code', 'name_en', 'name_bn', 'phone', 'email', 'address_en', 'address_bn', 'customer_type', 'created_at']),
            'consents' => ContactConsent::query()->withoutGlobalScopes()->where('company_id', $customer->company_id)->where('customer_id', $customer->id)
                ->get(['channel', 'state', 'source', 'said_at'])->toArray(),
            'complaints' => Ticket::query()->withoutGlobalScopes()->whereIn('id', $ticketIds)
                ->get(['id', 'ticket_no', 'subject', 'description', 'status', 'created_at'])->toArray(),
            'complaint_messages' => TicketMessage::query()->withoutGlobalScopes()->whereIn('ticket_id', $ticketIds)->where('is_internal', false)
                ->get(['ticket_id', 'body', 'from_customer', 'created_at'])->toArray(),
            'conversations' => ConversationMessage::query()->withoutGlobalScopes()->whereIn('conversation_id', $conversationIds)
                ->get(['conversation_id', 'direction', 'subject', 'body', 'at'])->toArray(),
            'surveys' => Survey::query()->withoutGlobalScopes()->where('company_id', $customer->company_id)->where('customer_id', $customer->id)
                ->get(['kind', 'status', 'score', 'comment', 'answered_at'])->toArray(),
            'campaign_messages' => CampaignSend::query()->withoutGlobalScopes()->where('company_id', $customer->company_id)->where('customer_id', $customer->id)
                ->get(['campaign_id', 'address', 'status', 'at'])->toArray(),
            'activities' => Activity::query()->withoutGlobalScopes()->where('company_id', $customer->company_id)->where('customer_id', $customer->id)
                ->get(['kind', 'subject', 'description', 'due_at', 'done_at'])->toArray(),
        ];
        // ⭐ অন্য মডিউলের রাখা তথ্য — বিউটির অ্যালার্জি, ফর্মুলা, ছবি… (পরিকল্পনা ৪৩; [[HoldsCustomerPersonalData]])
        $counts = collect($out)->except(['request', 'made_at', 'customer'])->map(fn ($rows) => count($rows))->all();
        foreach ($this->holders() as $holder) {
            $part = $holder->export((int) $customer->company_id, (int) $customer->id);
            $out[$holder->section()] = $part;
            foreach ($part as $name => $rows) {
                $counts[$holder->section().'.'.$name] = count($rows);
            }
        }
        $request->forceFill(['status' => 'done', 'done_by' => $by, 'done_at' => CarbonImmutable::now(), 'result' => $counts])->save();

        return $out;
    }

    /** মোছার অনুরোধ সইয়ে — ছক বন্ধ থাকলে জমা দেওয়াই অনুমোদন, তখনই মোছা */
    public function submitErase(DataRequest $request, ?int $by): DataRequest
    {
        if ($request->kind !== 'erase' || $request->status !== 'open') {
            throw new LogicException('Only an open erase request is sent for signature.');
        }
        $request->forceFill(['status' => 'waiting'])->save();
        $approval = $this->approvals->request(document: $request, module: self::MODULE, action: self::ACTION, amount: null,
            reason: $request->request_no, userId: $by);
        if ($approval === null) {
            $this->erase($request, $by);
        }

        return $request->fresh();
    }

    /** ⭐ শেষ সই — মোছা; "না" — অনুরোধ ফেরানো ([[EraseTheSignedPersonalData]]) */
    public function applySigned(Approval $approval, ?int $signer): void
    {
        $request = DataRequest::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)->find($approval->approvable_id);
        if ($request === null || $request->status !== 'waiting') {
            return;
        }
        if ($approval->status === Approval::APPROVED) {
            $this->erase($request, $signer ?? $approval->requested_by);
        } elseif ($approval->status === Approval::REJECTED) {
            $request->forceFill(['status' => 'refused', 'done_at' => CarbonImmutable::now(), 'done_by' => $signer])->save();
        }
    }

    /** @return array<string, int> কী কয়টা সারিতে মুছল */
    public function erase(DataRequest $request, ?int $by): array
    {
        return DB::transaction(function () use ($request, $by) {
            $locked = DataRequest::query()->withoutGlobalScopes()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->kind !== 'erase' || $locked->status === 'done') {
                throw new LogicException('This erase request is already done or is not an erase.');
            }
            $customer = $this->customer($locked);
            $companyId = (int) $customer->company_id;
            $tickets = Ticket::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('customer_id', $customer->id);
            $ticketIds = (clone $tickets)->pluck('id');
            $conversations = $this->conversations($customer)->get(['id']);

            $done = [
                'complaints' => (clone $tickets)->update(['contact_name' => null, 'contact_mobile' => null, 'subject' => self::ERASED, 'description' => null]),
                'complaint_messages' => TicketMessage::query()->withoutGlobalScopes()->whereIn('ticket_id', $ticketIds)->update(['body' => self::ERASED]),
                'conversation_messages' => ConversationMessage::query()->withoutGlobalScopes()->whereIn('conversation_id', $conversations->pluck('id'))
                    ->update(['body' => self::ERASED, 'subject' => null]),
                'conversations' => 0,
                'surveys' => Survey::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('customer_id', $customer->id)
                    ->update(['mobile' => null, 'comment' => null]),
                'campaign_messages' => CampaignSend::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('customer_id', $customer->id)
                    ->update(['address' => null]),
                'activities' => Activity::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('customer_id', $customer->id)
                    ->update(['description' => null, 'location' => null]),
            ];
            // ⛔ গ্রাহকের কলের রেকর্ড (গলার আওয়াজ) — চিরতরে মোছা ([[CallRecordings]])
            $calls = Activity::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('customer_id', $customer->id)->where('kind', 'call')->pluck('id');
            $done['call_recordings'] = 0;
            \App\Models\Attachment::query()->withoutGlobalScopes()->where('company_id', $companyId)
                ->where('source_module', CallRecordings::MODULE)->where('source_entity', CallRecordings::ENTITY)->whereIn('source_entity_id', $calls)->get()
                ->each(function (\App\Models\Attachment $a) use (&$done): void {
                    app(CallRecordings::class)->forget($a);
                    $done['call_recordings']++;
                });
            foreach ($conversations as $c) {
                Conversation::query()->withoutGlobalScopes()->whereKey($c->id)
                    ->update(['address' => 'erased:'.$c->id, 'contact_name' => null, 'last_text' => null]);
                $done['conversations']++;
            }
            // ⭐ অন্য মডিউলের ভাগও একই লেনদেনে — একটা ভাঙলে পুরো মোছা ফেরে ([[HoldsCustomerPersonalData]])
            foreach ($this->holders() as $holder) {
                foreach ($holder->erase($companyId, (int) $customer->id) as $name => $n) {
                    $done[$holder->section().'.'.$name] = $n;
                }
            }
            $locked->forceFill(['status' => 'done', 'done_by' => $by, 'done_at' => CarbonImmutable::now(), 'result' => $done])->save();

            return $done;
        });
    }

    /** @return list<\App\Core\Contracts\HoldsCustomerPersonalData> */
    private function holders(): array
    {
        $out = [];
        foreach ($this->modules->all() as $module) {
            foreach ($module->personalData as $class) {
                $out[] = app($class);
            }
        }

        return $out;
    }

    private function customer(DataRequest $request): Customer
    {
        return Customer::query()->withoutGlobalScopes()->where('company_id', $request->company_id)->findOrFail($request->customer_id);
    }

    /** গ্রাহকের কথোপকথন — গ্রাহক-ID-তে, বা তাঁর শাখায় তাঁর ফোন/মেইলে (শাখাপিছু আলাদা গ্রাহক: অন্য শাখার নয়) */
    private function conversations(Customer $customer)
    {
        $addresses = array_values(array_filter([$customer->phone, $customer->email]));

        return Conversation::query()->withoutGlobalScopes()->where('company_id', $customer->company_id)
            ->where(function ($q) use ($customer, $addresses) {
                $q->where('customer_id', $customer->id);
                if ($addresses !== [] && $customer->branch_id !== null) {
                    $q->orWhere(fn ($w) => $w->where('branch_id', $customer->branch_id)->whereIn('address', $addresses));
                }
            });
    }
}
