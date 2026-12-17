<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Crm\Models\Activity;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * কাজ: মিটিং, ফোন, করণীয়, ভিজিট (CRM ধাপ C2; NEXUS CrmActivityService)।
 *
 * ⭐ নিয়ম:
 *  - প্রতিটা কাজ অন্তত একটার সাথে বাঁধা: লিড, গ্রাহক, সুযোগ বা কোটেশন। কার কাজ (owner) আর কবে (due_at) লাগবেই।
 *  - ফোনে দিক লাগে (in/out); অন্য কাজে দিক থাকে না।
 *  - খোলা কাজ শেষ হয় একবার, ফলসহ; বাতিল হয় কারণসহ। শেষ বা বাতিল কাজ আবার খোলে না — নতুন কাজ লিখতে হয়।
 *  - "আমার দিন" = আজকের আর আগের দিনের পড়ে থাকা খোলা কাজ, পুরনোটা আগে।
 * ⛔ শাখা: গ্রাহকের কাজ গ্রাহকের শাখায় বসে; নইলে লেখার সময়ের শাখায়।
 */
final class Activities
{
    public const KINDS = ['meeting', 'call', 'todo', 'visit'];

    /** @param array<string, mixed> $data */
    public function schedule(array $data, ?int $by = null): Activity
    {
        $kind = (string) ($data['kind'] ?? '');
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException("Unknown activity kind '{$kind}'.");
        }
        if (empty($data['lead_id']) && empty($data['customer_id']) && empty($data['opportunity_id']) && empty($data['quotation_id'])) {
            throw new InvalidArgumentException('An activity belongs to a lead, a customer, an opportunity or a quotation.');
        }
        if ($kind === 'call' && ! in_array($data['call_direction'] ?? null, ['in', 'out'], true)) {
            throw new InvalidArgumentException('A call says whether it came in or went out.');
        }
        if ($kind !== 'call') {
            $data['call_direction'] = null;
        }
        if (empty($data['owner_user_id']) || empty($data['due_at']) || blank($data['subject'] ?? null)) {
            throw new InvalidArgumentException('An activity needs whose it is, when, and what.');
        }

        $branch = isset($data['customer_id'])
            ? Customer::query()->whereKey($data['customer_id'])->value('branch_id')
            : null;

        return Activity::query()->create([
            ...array_intersect_key($data, array_flip([
                'kind', 'subject', 'due_at', 'duration_minutes', 'location', 'call_direction', 'owner_user_id', 'lead_id',
                'customer_id', 'opportunity_id', 'quotation_id', 'description', 'followup_run_id', 'followup_step_no',
            ])),
            'branch_id' => $branch ?? CompanyContext::branchId(),
            'status' => 'open',
            'created_by' => $by ?? auth()->id(),
        ]);
    }

    /*
     * ⛔ তালা দিয়ে আবার পড়া, তারপর যাচাই (Service Mgt-এর রিভিউ, ১৯ ডিসেম্বর ২০২৬): একসাথে "শেষ" আর "বাতিল" এলে
     *   দুটোই হাতের পুরোনো মডেলে "খোলা" দেখত, পরেরটা আগেরটার ওপর লিখত। এখন দ্বিতীয়টা তালা পেরিয়ে "আর খোলা নেই" পায়।
     */
    public function complete(Activity $activity, string $outcome, ?CarbonImmutable $at = null): Activity
    {
        $this->mustBeOpen($activity);
        if (blank($outcome)) {
            throw new InvalidArgumentException('A finished activity says what came of it.');
        }

        return $this->closeLocked($activity, ['status' => 'done', 'outcome' => $outcome, 'done_at' => $at ?? CarbonImmutable::now()]);
    }

    public function cancel(Activity $activity, string $reason): Activity
    {
        $this->mustBeOpen($activity);
        if (blank($reason)) {
            throw new InvalidArgumentException('A cancelled activity says why.');
        }

        return $this->closeLocked($activity, ['status' => 'cancelled', 'outcome' => $reason]);
    }

    /** @param array<string, mixed> $fill */
    private function closeLocked(Activity $activity, array $fill): Activity
    {
        return DB::transaction(function () use ($activity, $fill): Activity {
            $row = Activity::query()->withoutGlobalScopes()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            $this->mustBeOpen($row);
            $row->forceFill($fill)->save();
            $activity->setRawAttributes($row->getAttributes(), true);

            return $activity;
        });
    }

    /** @return Collection<int, Activity> */
    public function myDay(int $userId, ?CarbonImmutable $today = null): Collection
    {
        $end = ($today ?? CarbonImmutable::today())->endOfDay();

        return Activity::query()->where('owner_user_id', $userId)->where('status', 'open')
            ->where('due_at', '<=', $end)->orderBy('due_at')->orderBy('id')->get();
    }

    /** @return Collection<int, Activity> */
    public function overdue(?CarbonImmutable $now = null): Collection
    {
        return Activity::query()->where('status', 'open')->where('due_at', '<', $now ?? CarbonImmutable::now())
            ->orderBy('due_at')->get();
    }

    private function mustBeOpen(Activity $activity): void
    {
        if ($activity->status !== 'open') {
            throw new LogicException('Only an open activity can be finished or cancelled — write a new one.');
        }
    }
}
