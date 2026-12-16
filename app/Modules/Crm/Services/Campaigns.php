<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Modules\Crm\Models\Campaign;
use App\Modules\Crm\Models\CampaignSend;
use App\Modules\Crm\Models\Segment;
use App\Modules\Crm\Support\ConsentChannel;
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
 * - SMS যায় ABOS-এর SmsOutbox দিয়ে; ইমেইল সারিতে থাকে ("queued") — Mail-এর পাঠানোর সাথে জোড়া পর্দার সাথে।
 * - ⓘ অনুমোদন আপাতত approve() দিয়ে; অনুমোদন-ইঞ্জিনের সই জুড়বে প্রচারণার পর্দার সাথে (মালিকের নিয়ম: সই সব জায়গায়)।
 */
final class Campaigns
{
    public const ROADS = ['sms', 'email'];

    public function __construct(
        private readonly Segments $segments,
        private readonly ConsentRegister $consent,
        private readonly SmsOutboxService $sms,
    ) {}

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
            'send_at' => ($data['send_at'] ?? '') !== '' ? CarbonImmutable::parse((string) $data['send_at']) : null,
            'status' => 'draft',
            'created_by' => $by,
        ]));
    }

    public function submit(Campaign $campaign, ?CarbonImmutable $now = null): Campaign
    {
        $this->mustBe($campaign->status === 'draft', 'Only a draft is sent for approval.');
        $segment = Segment::query()->findOrFail($campaign->segment_id);
        $campaign->planned = $this->segments->count($segment, (int) $campaign->branch_id, $now);
        $this->mustBe($campaign->planned > 0, 'Nobody is in this segment in this branch.');
        $campaign->status = 'waiting';
        $campaign->save();

        return $campaign;
    }

    public function approve(Campaign $campaign, int $by, ?CarbonImmutable $now = null): Campaign
    {
        $this->mustBe($campaign->status === 'waiting', 'Only a campaign waiting for approval is approved.');
        $campaign->status = 'approved';
        $campaign->approved_by = $by;
        $campaign->approved_at = $now ?? CarbonImmutable::now();
        $campaign->save();

        return $campaign;
    }

    public function cancel(Campaign $campaign, string $reason): Campaign
    {
        $this->mustBe(in_array($campaign->status, ['draft', 'waiting', 'approved'], true), 'A campaign already sending or sent cannot be cancelled.');
        $this->mustBe(trim($reason) !== '', 'Say why it is cancelled.');
        $campaign->status = 'cancelled';
        $campaign->cancel_reason = trim($reason);
        $campaign->save();

        return $campaign;
    }

    /** ⭐ সময় হলে পাঠানো — ফেরত: এবার কতজনের সারি লেখা হলো (পাঠানো + বাদ) */
    public function send(Campaign $campaign, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $campaign = DB::transaction(function () use ($campaign, $now) {
            $locked = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['approved', 'sending'], true)) {
                throw new LogicException('Only an approved campaign is sent.');
            }
            if ($locked->send_at !== null && $locked->send_at->greaterThan($now)) {
                throw new LogicException('Its time has not come yet.');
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
            ->chunkById(200, function ($customers) use ($campaign, $channel, $now, &$written) {
                foreach ($customers as $customer) {
                    $address = $channel === ConsentChannel::EMAIL ? ConsentRegister::email($customer->email) : ConsentRegister::phone($customer->phone);
                    $variant = $this->variant($campaign, (int) $customer->id);
                    $row = ['company_id' => $campaign->company_id, 'campaign_id' => $campaign->id, 'customer_id' => $customer->id, 'variant' => $variant, 'address' => $address, 'at' => $now];

                    if ($address === null) {
                        CampaignSend::query()->create($row + ['status' => 'skipped', 'skip_reason' => 'no_address']);
                    } elseif (! $this->consent->mayPromote($customer, $channel)) {
                        CampaignSend::query()->create($row + ['status' => 'skipped', 'skip_reason' => 'no_consent']);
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

    /** @return array{queued:int, skipped:int, no_consent:int, no_address:int, a:int, b:int} */
    public function results(Campaign $campaign): array
    {
        $rows = CampaignSend::query()->where('campaign_id', $campaign->id)->get(['status', 'skip_reason', 'variant']);

        return [
            'queued' => $rows->where('status', 'queued')->count(),
            'skipped' => $rows->where('status', 'skipped')->count(),
            'no_consent' => $rows->where('skip_reason', 'no_consent')->count(),
            'no_address' => $rows->where('skip_reason', 'no_address')->count(),
            'a' => $rows->where('status', 'queued')->where('variant', 'a')->count(),
            'b' => $rows->where('status', 'queued')->where('variant', 'b')->count(),
        ];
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
        $last = Campaign::query()->where('company_id', $companyId)->lockForUpdate()->orderByDesc('id')->value('document_no');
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
