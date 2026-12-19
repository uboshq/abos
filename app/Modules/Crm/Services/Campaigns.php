<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Contracts\CustomerMailbox;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Models\Approval;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Crm\Models\Campaign;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Models\Segment;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ModulesOn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * CRM C5 — প্রচারণা (NEXUS CrmCampaigns থেকে, nexus-kit/crm):
 *
 * খসড়া → জমা (কতজনে যাবে গোনা হয়) → অনুমোদন → পাঠানো → শেষ; খসড়া/জমা/অনুমোদিত অবস্থায় কারণসহ বাতিল।
 * - প্রতি গ্রাহকে একবারই (crm_campaign_sends unique): মাঝপথে থামলে আবার চালালে বাকিদের কাছেই যায়।
 * - ⛔ সম্মতি: ConsentRegister::mayPromote "না" হলে বাদ, কারণ "no_consent" লেখা থাকে; ঠিকানা না থাকলে "no_address"।
 * - A/B: ab_share% মানুষ (গ্রাহক আর প্রচারণা ধরে স্থির ভাগ — আবার চালালেও একই জন একই লেখা পান) B লেখা পান।
 * - SMS যায় ABOS-এর SmsOutbox দিয়ে ("queued"); মেইল যায় Mail মডিউলের নিজে-পাঠানোর বাক্স থেকে, বন্ধের লিংকসহ ([[CustomerMailbox]]
 *   sendPromotion, "sent")। ⛔ Mail বন্ধ বা বাক্স ঠিক করা নেই — মেইলের প্রচারণা জমা বা পাঠানো হয় না (আগে মিথ্যা "queued" জমত,
 *   ১৭ ডিসেম্বর ২০২৬)। মেইলে যিনি বন্ধ করেছেন — "unsubscribed"; পাঠানো না গেলে — "mail_failed" (দুটোই বাদের সারি)।
 * - ⭐ অনুমোদন সইয়ে (মালিকের নিয়ম: সই সব জায়গায়, on/off): জমা দিলে ABOS-এর অনুমোদন-ইঞ্জিনে যায় (crm · campaign);
 *   শেষ সই পড়লে অনুমোদিত, "না" হলে খসড়ায় ফেরে ([[ApproveTheSignedCampaign]])। সইয়ের ছক বন্ধ (কোম্পানি ছক বসায়নি) —
 *   জমা দেওয়াই অনুমোদন, যিনি জমা দিলেন তাঁর নামে (১৭ ডিসেম্বর ২০২৬)।
 */
final class Campaigns
{
    use ReadsTheRowUnderLock;

    public const ROADS = ['sms', 'email'];

    /** অনুমোদন-ইঞ্জিনে এই কাজের নাম */
    public const MODULE = 'crm';

    public const ACTION = 'campaign';

    public function __construct(
        private readonly Segments $segments,
        private readonly ConsentRegister $consent,
        private readonly SmsOutboxService $sms,
        private readonly CustomerMailbox $mailbox,
        private readonly ApprovalEngine $approvals,
    ) {}

    /** এই ডাকে কতজনকে মেইল গেল — ফাঁক রাখার জন্য */
    private int $mailed = 0;

    /** মেইলের প্রচারণা যেতে পারে কি না — Mail চালু আর কোম্পানির নিজে-পাঠানোর বাক্স ঠিক করা */
    public function mailReady(): bool
    {
        return app(ModulesOn::class)->on('mail') && $this->mailbox->canSendPromotions();
    }

    /** @param array{branch_id:int, segment_id:int, name:string, road?:string, subject?:?string, body:string, body_b?:?string, ab_share?:?int, send_at?:?string} $data */
    public function draft(int $companyId, array $data, ?int $by = null): Campaign
    {
        $road = ($data['road'] ?? '') !== '' ? (string) $data['road'] : 'sms';
        $this->mustBe(in_array($road, self::ROADS, true), "Unknown road: {$road}");
        $this->mustBe(trim((string) ($data['name'] ?? '')) !== '' && trim((string) ($data['body'] ?? '')) !== '', 'A campaign needs a name and words.');
        $this->mustBe($road !== 'email' || trim((string) ($data['subject'] ?? '')) !== '', 'An email campaign needs a subject.');
        $segment = Segment::query()->whereKey((int) ($data['segment_id'] ?? 0))->where('company_id', $companyId)->first();
        $this->mustBe($segment !== null && $segment->retired_at === null, 'Pick a segment that is still in use.');
        $this->mustBe((int) ($data['branch_id'] ?? 0) > 0, 'A campaign belongs to a branch.');

        $bodyB = trim((string) ($data['body_b'] ?? ''));
        $share = $data['ab_share'] ?? null;
        if ($bodyB !== '') {
            $this->mustBe(is_numeric($share) && (int) $share >= 5 && (int) $share <= 50, 'The B share is between 5% and 50%.');
        }

        return DB::transaction(fn () => Campaign::query()->create([
            'company_id' => $companyId,
            'branch_id' => (int) $data['branch_id'],
            'document_no' => $this->nextNumber($companyId),
            'name' => trim((string) $data['name']),
            'segment_id' => $segment->id,
            'road' => $road,
            'subject' => ($data['subject'] ?? '') !== '' ? (string) $data['subject'] : null,
            'body' => trim((string) $data['body']),
            'body_b' => $bodyB !== '' ? $bodyB : null,
            'ab_share' => $bodyB !== '' ? (int) $share : null,
            /* ⓘ খোলা-ক্লিক মাপা — না বললে হ্যাঁ (কেবল মেইলে কাজে লাগে) */
            'track' => (bool) ($data['track'] ?? true),
            'send_at' => ($data['send_at'] ?? '') !== '' ? CarbonImmutable::parse((string) $data['send_at']) : null,
            'status' => 'draft',
            'created_by' => $by,
        ]));
    }

    public function submit(Campaign $campaign, ?CarbonImmutable $now = null, ?int $by = null): Campaign
    {
        $this->mustBe($campaign->status === 'draft', 'Only a draft is sent for approval.');
        $this->mustBe($campaign->road !== 'email' || $this->mailReady(), 'Mail is off, or no company mailbox is set for automatic mail.');
        $segment = Segment::query()->findOrFail($campaign->segment_id);
        $campaign->planned = $this->segments->count($segment, (int) $campaign->branch_id, $now);
        $this->mustBe($campaign->planned > 0, 'Nobody is in this segment in this branch.');
        $campaign->status = 'waiting';
        $campaign->save();

        $approval = $this->approvals->request(
            document: $campaign,
            module: self::MODULE,
            action: self::ACTION,
            amount: null,
            reason: $campaign->document_no.' · '.$campaign->name.' · '.$campaign->planned,
            userId: $by,
        );

        /* ⓘ সইয়ের ছক বন্ধ — জমা দেওয়াই অনুমোদন */
        if ($approval === null) {
            return $this->approve($campaign, (int) ($by ?? $campaign->created_by ?? 0), $now);
        }

        return $campaign;
    }

    /** ⭐ শেষ সই পড়লে অনুমোদিত, "না" হলে খসড়ায় — অন্য অবস্থার প্রচারণায় কিছু হয় না ([[ApproveTheSignedCampaign]]) */
    public function applySigned(Approval $approval, ?int $signer = null): void
    {
        DB::transaction(function () use ($approval, $signer): void {
            $campaign = Campaign::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)
                ->whereKey($approval->approvable_id)->lockForUpdate()->first();

            if ($campaign === null || $campaign->status !== 'waiting') {
                return;
            }

            if ($approval->status === Approval::APPROVED) {
                $this->approve($campaign, (int) ($signer ?? $approval->requested_by ?? 0));
            } elseif ($approval->status === Approval::REJECTED) {
                $campaign->status = 'draft';
                $campaign->planned = null;
                $campaign->save();
            }
        });
    }

    public function approve(Campaign $campaign, int $by, ?CarbonImmutable $now = null): Campaign
    {
        return DB::transaction(function () use ($campaign, $by, $now): Campaign {
            $this->lockFresh($campaign);
            $this->mustBe($campaign->status === 'waiting', 'Only a campaign waiting for approval is approved.');
            $campaign->status = 'approved';
            $campaign->approved_by = $by > 0 ? $by : null;
            $campaign->approved_at = $now ?? CarbonImmutable::now();
            $campaign->save();

            return $campaign;
        });
    }

    public function cancel(Campaign $campaign, string $reason): Campaign
    {
        $this->mustBe(trim($reason) !== '', 'Say why it is cancelled.');

        return DB::transaction(function () use ($campaign, $reason): Campaign {
            $this->lockFresh($campaign);
            $this->mustBe(in_array($campaign->status, ['draft', 'waiting', 'approved'], true), 'A campaign already sending or sent cannot be cancelled.');
            $campaign->status = 'cancelled';
            $campaign->cancel_reason = trim($reason);
            $campaign->save();

            return $campaign;
        });
    }

    /** ⭐ সময় হলে পাঠানো — ফেরত: এবার কতজনের সারি লেখা হলো (পাঠানো + বাদ) */
    public function send(Campaign $campaign, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $campaign = DB::transaction(function () use ($campaign, $now) {
            $locked = Campaign::query()->withoutGlobalScope('user-branch')->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['approved', 'sending'], true)) {
                throw new LogicException('Only an approved campaign is sent.');
            }
            if ($locked->send_at !== null && $locked->send_at->greaterThan($now)) {
                throw new LogicException('Its time has not come yet.');
            }
            if ($locked->road === 'email' && ! $this->mailReady()) {
                throw new LogicException('Mail is off, or no company mailbox is set for automatic mail.');
            }
            $locked->status = 'sending';
            $locked->started_at ??= $now;
            $locked->save();

            return $locked;
        });

        $segment = Segment::query()->findOrFail($campaign->segment_id);
        $channel = $campaign->road === 'email' ? ConsentChannel::EMAIL : ConsentChannel::SMS;
        $written = 0;

        $this->segments->customers($segment, (int) $campaign->branch_id, $now)
            ->whereNotIn('customers.id', CampaignSend::query()->where('campaign_id', $campaign->id)->select('customer_id'))
            ->orderBy('customers.id')
            ->chunkById(200, function ($customers) use ($campaign, $channel, $now, $segment, &$written) {
                foreach ($customers as $customer) {
                    $address = $channel === ConsentChannel::EMAIL ? ConsentRegister::email($customer->email) : ConsentRegister::phone($customer->phone);
                    $variant = $this->variant($campaign, (int) $customer->id);
                    $row = ['company_id' => $campaign->company_id, 'campaign_id' => $campaign->id, 'customer_id' => $customer->id, 'variant' => $variant, 'address' => $address, 'at' => $now];

                    if ($address === null) {
                        CampaignSend::query()->create($row + ['status' => 'skipped', 'skip_reason' => 'no_address']);
                    } elseif (! $this->consent->mayPromote($customer, $channel) || ! $this->segments->contributorsAllow($segment, (int) $customer->id, $channel->value)) {
                        CampaignSend::query()->create($row + ['status' => 'skipped', 'skip_reason' => 'no_consent']);
                    } elseif ($channel === ConsentChannel::EMAIL) {
                        CampaignSend::query()->create($row + $this->mailOne($campaign, $address, $variant));
                    } else {
                        DB::transaction(function () use ($campaign, $row, $address, $variant, $channel) {
                            $outboxId = null;
                            if ($channel === ConsentChannel::SMS) {
                                $body = $variant === 'b' ? (string) $campaign->body_b : (string) $campaign->body;
                                $outboxId = (int) CompanyContext::forCompany((int) $campaign->company_id,
                                    fn () => $this->sms->queue($address, $body, 'crm_campaign', (int) $campaign->id))->id;
                            }
                            CampaignSend::query()->create($row + ['status' => 'queued', 'sms_outbox_id' => $outboxId]);
                        });
                    }
                    $written++;
                }
            }, 'customers.id', 'id');

        $campaign->status = 'done';
        $campaign->finished_at = $now;
        $campaign->save();

        return $written;
    }

    /** @return array{queued:int, sent:int, skipped:int, no_consent:int, no_address:int, unsubscribed:int, mail_failed:int, a:int, b:int} */
    public function results(Campaign $campaign): array
    {
        $rows = CampaignSend::query()->where('campaign_id', $campaign->id)->get(['status', 'skip_reason', 'variant']);
        $out = $rows->whereIn('status', ['queued', 'sent']);

        return [
            'queued' => $rows->where('status', 'queued')->count(),
            'sent' => $rows->where('status', 'sent')->count(),
            'skipped' => $rows->where('status', 'skipped')->count(),
            'no_consent' => $rows->where('skip_reason', 'no_consent')->count(),
            'no_address' => $rows->where('skip_reason', 'no_address')->count(),
            'unsubscribed' => $rows->where('skip_reason', 'unsubscribed')->count(),
            'mail_failed' => $rows->where('skip_reason', 'mail_failed')->count(),
            'a' => $out->where('variant', 'a')->count(),
            'b' => $out->where('variant', 'b')->count(),
        ];
    }

    /**
     * একজনকে মেইল — ফেরত: সারির অবস্থা। ⓘ একজনের মেইল না গেলে বাকিরা থামে না; কারণটা খাতায় (report)।
     *
     * ⓘ প্রচারণায় মাপা চালু থাকলে মেইলের নিজের চাবি, খোলার ছবি আর লিংকের ঘুরপথ ([[CampaignTracking]])।
     *
     * @return array{status:string, skip_reason?:string, track_token?:string}
     */
    private function mailOne(Campaign $campaign, string $address, string $variant): array
    {
        $body = $variant === 'b' ? (string) $campaign->body_b : (string) $campaign->body;
        $token = $campaign->track ? \Illuminate\Support\Str::random(40) : null;
        $tracking = $token === null ? [] : app(CampaignTracking::class)->forMail($token, $body);

        /* ⓘ মেইলের ফাঁক — [[MailAuto]]-এর মতোই দুই সেকেন্ড, নইলে মেইল-সার্ভার একসাথে অনেক মেইলকে স্প্যাম ধরে */
        if ($this->mailed++ > 0) {
            \Illuminate\Support\Sleep::for(2)->seconds();
        }

        try {
            $id = CompanyContext::forCompany((int) $campaign->company_id,
                fn () => $this->mailbox->sendPromotion($address, (string) $campaign->subject, $body, 'crm_campaign:'.$campaign->document_no, $tracking));
        } catch (LogicException $e) {
            report($e);

            return ['status' => 'skipped', 'skip_reason' => 'mail_failed'];
        }

        if ($id === null) {
            return ['status' => 'skipped', 'skip_reason' => 'unsubscribed'];
        }

        return $token === null ? ['status' => 'sent'] : ['status' => 'sent', 'track_token' => $token];
    }

    public function pickWinner(Campaign $campaign, string $variant): void
    {
        $this->mustBe($campaign->body_b !== null, 'This campaign has only one text.');
        $this->mustBe(in_array($variant, ['a', 'b'], true), 'The winner is a or b.');
        $campaign->ab_winner = $variant;
        $campaign->save();
    }

    private function variant(Campaign $campaign, int $customerId): string
    {
        if ($campaign->body_b === null || ! $campaign->ab_share) {
            return 'a';
        }

        return (crc32($campaign->id.'-'.$customerId) % 100) < (int) $campaign->ab_share ? 'b' : 'a';
    }

    private function nextNumber(int $companyId): string
    {
        $last = Campaign::query()->withoutGlobalScope('user-branch')->where('company_id', $companyId)->lockForUpdate()->orderByDesc('id')->value('document_no');
        $n = $last !== null && preg_match('/(\d+)$/', (string) $last, $m) ? (int) $m[1] + 1 : 1;

        return 'CMP-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
