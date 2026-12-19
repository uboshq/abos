<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerMailbox;
use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Models\Branch;
use App\Modules\Crm\Models\BranchSender;
use App\Modules\Crm\Models\EmailTemplate;
use App\Modules\Crm\Models\TrackedEmail;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৪ (২০ ডিসেম্বর ২০২৬) — রেকর্ড থেকে ১:১ মেইল, তৈরি লেখা আর খোলা/ক্লিকের খবর
 * (HubSpot sales email tracking, Zoho SalesInbox, SF Inbox)।
 *
 * - রেকর্ড: লিড, গ্রাহক, বা সুযোগ — কেবল যা কর্মী নিজে দেখতে পান (দেখার দেয়াল; গ্রাহক শাখার দেয়ালে)।
 * - পাঠানো Mail মডিউলের দরজায় ([[CustomerMailbox::send()]]) কর্মীর নিজের বাক্স থেকে — Mail বন্ধ বা বাক্স না থাকলে ফেরে।
 * - মাপা: প্রচারণার একই পথ ও একই দুই ঠিকানা ([[CampaignTracking]]) — খোলার ছবি আর লিংকের ঘুরপথ; প্রথম খোলায় কর্মীর ঘণ্টায় খবর।
 * - তৈরি লেখা: {name} {agent} {company} {deal} বসে; নিজের বা সবার।
 * ⭐ ষষ্ঠ তালিকা ৪২ (২১ ডিসেম্বর ২০২৬): আরও চলক {phone} {email} {branch} {amount}; শাখার প্রেরক ([[BranchSender]] — রেকর্ডের শাখার
 *   ভাগের বাক্স, কর্মীর অধিকার থাকলে); ⛔ যিনি মেইলে বন্ধ করেছেন তাঁকে ১:১ মেইলও যায় না ([[CustomerMailbox::stopped()]])।
 */
final class SalesEmails
{
    public const RECORDS = ['lead', 'customer', 'opportunity'];

    public function __construct(
        private readonly CustomerMailbox $mailbox,
        private readonly NotificationService $notifications,
    ) {}

    public function canSend(User $user): bool
    {
        return $this->mailbox->canSend($user);
    }

    /**
     * রেকর্ড আর তার ঠিকানা, নাম — দেখার দেয়ালের ভিতরে না থাকলে InvalidArgumentException।
     *
     * @return array{type: string, id: int, name: string, email: ?string, phone: ?string, branch_id: ?int, amount: ?string, deal: ?string, lead_id: ?int, customer_id: ?int, opportunity_id: ?int, url: string}
     */
    public function record(User $user, string $type, int $id): array
    {
        $this->mustBe(in_array($type, self::RECORDS, true), __('crm::email.record_bad'));

        if ($type === 'lead') {
            $lead = Lead::query()->visibleTo($user)->find($id);
            $this->mustBe($lead !== null, __('crm::email.record_bad'));

            return ['type' => $type, 'id' => $id, 'name' => (string) ($lead->contact_person ?: $lead->name), 'email' => $lead->email,
                'phone' => $lead->phone, 'branch_id' => $lead->branch_id ? (int) $lead->branch_id : null,
                'amount' => $lead->expected_value !== null ? (string) $lead->expected_value : null,
                'deal' => null, 'lead_id' => (int) $lead->id, 'customer_id' => $lead->customer_id ? (int) $lead->customer_id : null,
                'opportunity_id' => null, 'url' => route('sales.lead.show', $lead->id)];
        }

        if ($type === 'customer') {
            $customer = Customer::query()->find($id);
            $this->mustBe($customer !== null, __('crm::email.record_bad'));

            return ['type' => $type, 'id' => $id, 'name' => $customer->name(), 'email' => $customer->email,
                'phone' => $customer->getAttribute('phone'), 'branch_id' => $customer->branch_id ? (int) $customer->branch_id : null, 'amount' => null,
                'deal' => null, 'lead_id' => null, 'customer_id' => (int) $customer->id, 'opportunity_id' => null,
                'url' => route('customer.show', $customer->id)];
        }

        $deal = Opportunity::query()->visibleTo($user)->with(['customer', 'lead'])->find($id);
        $this->mustBe($deal !== null, __('crm::email.record_bad'));

        return ['type' => $type, 'id' => $id,
            'name' => $deal->customer?->name() ?? (string) ($deal->lead?->contact_person ?: $deal->lead?->name),
            'email' => $deal->customer?->email ?? $deal->lead?->email, 'deal' => (string) $deal->title,
            'phone' => $deal->customer?->getAttribute('phone') ?? $deal->lead?->phone,
            'branch_id' => ($b = $deal->customer?->branch_id ?? $deal->lead?->branch_id) ? (int) $b : null,
            'amount' => $deal->estimated_value !== null ? (string) $deal->estimated_value : null,
            'lead_id' => $deal->lead_id ? (int) $deal->lead_id : null, 'customer_id' => $deal->customer_id ? (int) $deal->customer_id : null,
            'opportunity_id' => (int) $deal->id, 'url' => route('sales.opportunity.show', $deal->id)];
    }

    /** @return Builder<EmailTemplate> এই কর্মী যেগুলো ব্যবহার করতে পারেন — সবার আর নিজের */
    public function templatesFor(User $user): Builder
    {
        return EmailTemplate::query()->where('company_id', CompanyContext::id())->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('owner_user_id')->orWhere('owner_user_id', $user->id))->orderBy('name');
    }

    /** @param array{name: string, subject: string, body: string, shared?: bool} $data */
    public function saveTemplate(array $data, User $user, bool $mayShare): EmailTemplate
    {
        return EmailTemplate::create([
            'company_id' => CompanyContext::id(),
            'owner_user_id' => ($data['shared'] ?? false) && $mayShare ? null : $user->id,
            'name' => Str::limit(trim($data['name']), 120, ''),
            'subject' => Str::limit(trim($data['subject']), 200, ''),
            'body' => trim($data['body']),
            'is_active' => true,
            'created_by' => $user->id,
        ]);
    }

    /** তৈরি লেখার চলক বসানো */
    public function fill(string $text, array $record, User $user): string
    {
        $company = (string) (\App\Models\Company::query()->whereKey(CompanyContext::id())->value('name_en') ?? '');

        $branch = isset($record['branch_id']) ? Branch::query()->find($record['branch_id']) : null;
        $amount = isset($record['amount']) ? \App\Core\Support\Money::format($record['amount']) : '';

        return strtr($text, ['{name}' => $record['name'], '{agent}' => $user->name, '{company}' => $company, '{deal}' => (string) ($record['deal'] ?? ''),
            '{phone}' => (string) ($record['phone'] ?? ''), '{email}' => (string) ($record['email'] ?? ''),
            '{branch}' => $branch?->name() ?? '', '{amount}' => $amount]);
    }

    /**
     * পাঠানো — মাপার চাবি বসিয়ে, Mail-এর দরজায়; ফিরে আসে খাতার সারি।
     *
     * @throws InvalidArgumentException ঠিকানা/লেখা ভুল বা রেকর্ড দেখা যায় না
     * @throws LogicException Mail বন্ধ বা বাক্স নেই, বা পাঠানো গেল না
     */
    public function send(User $user, string $type, int $id, string $to, string $subject, string $body, ?int $templateId = null, ?CarbonImmutable $now = null): TrackedEmail
    {
        $now ??= CarbonImmutable::now();
        $record = $this->record($user, $type, $id);
        $to = mb_strtolower(trim($to));
        $this->mustBe(filter_var($to, FILTER_VALIDATE_EMAIL) !== false && mb_strlen($to) <= 200, __('crm::email.to_bad'));
        $subject = trim($subject);
        $body = trim($body);
        $this->mustBe($subject !== '' && mb_strlen($subject) <= 200 && $body !== '' && mb_strlen($body) <= 20000, __('crm::email.text_bad'));

        if (! $this->mailbox->canSend($user)) {
            throw new LogicException(__('crm::email.no_mailbox'));
        }
        // ⛔ মেইলে বন্ধ করেছেন — ১:১ মেইলও নয়
        $this->mustBe(! $this->mailbox->stopped($to), __('crm::email.unsubscribed'));

        $template = $templateId !== null ? $this->templatesFor($user)->whereKey($templateId)->first() : null;
        $token = Str::random(40);

        $row = TrackedEmail::create([
            'company_id' => CompanyContext::id(),
            'user_id' => $user->id,
            'lead_id' => $record['lead_id'],
            'customer_id' => $record['customer_id'],
            'opportunity_id' => $record['opportunity_id'],
            'template_id' => $template?->id,
            'to_email' => $to,
            'subject' => $subject,
            'body' => $body,
            'track_token' => $token,
            'sent_at' => $now,
        ]);

        try {
            $messageId = $this->mailbox->send($user, $to, $subject, $body, $this->tracking($token, $body), $this->senderFor($record['branch_id'] ?? null));
        } catch (\Throwable $e) {
            // ⓘ না গেলে খাতায় পাঠানো বলে কিছু থাকে না
            $row->forceDelete();
            throw new LogicException(__('crm::email.not_sent').' '.Str::limit($e->getMessage(), 200), 0, $e);
        }

        $row->update(['message_id' => Str::limit($messageId, 300, '')]);
        if ($template !== null) {
            $template->increment('uses');
        }

        return $row;
    }

    /** ⭐ ৪২ — রেকর্ডের শাখার প্রেরক বাক্স (public_id) বা null */
    public function senderFor(?int $branchId): ?string
    {
        return $branchId === null ? null
            : BranchSender::query()->where('company_id', CompanyContext::id())->where('branch_id', $branchId)->value('mailbox');
    }

    /**
     * ⭐ ৪২ — শাখার প্রেরক বসানো বা ($mailbox null) তোলা। ⛔ বাক্স কোম্পানির ভাগের বাক্সের একটা হতেই হবে।
     *
     * @throws InvalidArgumentException
     */
    public function setSender(int $branchId, ?string $mailbox, User $user): void
    {
        $this->mustBe(Branch::query()->whereKey($branchId)->exists(), __('crm::email.sender_bad'));
        if ($mailbox === null || $mailbox === '') {
            BranchSender::query()->where('company_id', CompanyContext::id())->where('branch_id', $branchId)->get()->each->delete();

            return;
        }
        $this->mustBe(array_key_exists($mailbox, $this->mailbox->sharedBoxes()), __('crm::email.sender_bad'));

        DB::transaction(function () use ($branchId, $mailbox, $user): void {
            $row = BranchSender::query()->where('company_id', CompanyContext::id())->where('branch_id', $branchId)->lockForUpdate()->first();
            if ($row === null) {
                BranchSender::create(['company_id' => CompanyContext::id(), 'branch_id' => $branchId, 'mailbox' => $mailbox, 'created_by' => $user->id]);

                return;
            }
            $row->update(['mailbox' => $mailbox]);
        });
    }

    /** ⭐ ৪২ — এই ঠিকানা মেইলে বন্ধ কি না (লেখার পাতায় আগেই জানাতে) */
    public function stopped(?string $to): bool
    {
        return $to !== null && $to !== '' && $this->mailbox->stopped($to);
    }

    /** @return array{open: string, links: array<string, string>} */
    private function tracking(string $token, string $body): array
    {
        $map = [];
        foreach (CampaignTracking::links($body) as $n => $url) {
            $map[$url] ??= route('crm.track.click', [$token, $n]);
        }

        return ['open' => route('crm.track.open', $token), 'links' => $map];
    }

    /** খোলা — প্রথমবার কর্মীকে খবর ([[CampaignTracking::opened()]] এখানে পাঠায়, প্রচারণার চাবি না মিললে) */
    public function opened(string $token, CarbonImmutable $now): bool
    {
        $row = TrackedEmail::query()->withoutGlobalScopes()->where('track_token', $token)->first();
        if ($row === null) {
            return false;
        }

        $first = DB::transaction(function () use ($row, $now) {
            $locked = TrackedEmail::query()->withoutGlobalScopes()->whereKey($row->id)->lockForUpdate()->first();
            $first = $locked->opened_at === null;
            $locked->open_count = (int) $locked->open_count + 1;
            $locked->opened_at ??= $now;
            $locked->save();

            return $first;
        });

        if ($first) {
            CompanyContext::forCompany((int) $row->company_id, fn () => $this->notifications->send(
                (int) $row->user_id,
                'crm.email_opened',
                __('crm::email.opened_title', ['to' => $row->to_email]),
                $row->subject,
                route('crm.email.index'),
                evenToSelf: true,
                key: 'crm.email_opened:'.$row->id,
            ));
        }

        return true;
    }

    /** ক্লিক — আসল ঠিকানা, বা null */
    public function clicked(string $token, int $linkNo, CarbonImmutable $now): ?string
    {
        $row = TrackedEmail::query()->withoutGlobalScopes()->where('track_token', $token)->first();
        $url = $row !== null ? (CampaignTracking::links((string) $row->body)[$linkNo] ?? null) : null;
        if ($url === null) {
            return null;
        }

        DB::transaction(function () use ($row, $url, $now) {
            $locked = TrackedEmail::query()->withoutGlobalScopes()->whereKey($row->id)->lockForUpdate()->first();
            $locked->click_count = (int) $locked->click_count + 1;
            $locked->clicked_at ??= $now;
            $locked->opened_at ??= $now;
            $locked->last_clicked_url = mb_substr($url, 0, 2000);
            $locked->save();
        });

        return $url;
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
