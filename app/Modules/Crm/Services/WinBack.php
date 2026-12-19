<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Models\User;
use App\Modules\Crm\Models\WinBackReminder;
use App\Modules\Crm\Models\WinBackRule;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৯ — হারানো ডিল ফেরানোর সারি (HubSpot closed-lost nurture)।
 *
 * ⓘ নিয়ম: শাখা, হারানোর কারণে যে শব্দ থাকলে (খালি = যেকোনো কারণ), আর হারানোর কত দিন পরে। রোজ রাতের ঘড়ি ([[CrmClock]]) দেখে:
 *   ডিল হারানো ধাপে, বন্ধ হওয়ার দিন "দিন" পেরিয়েছে (WINDOW_DAYS-এর ভেতরে — ঘড়ি এক রাত না চললেও পরের রাতে ধরা), গ্রাহক নিয়মের
 *   শাখার — তখন ডিলের বিক্রয়কর্মীর হাতে আবার যোগাযোগের কাজ, কারণ লেখা। প্রতি ডিলে একবারই (খাতার unique)।
 * ⛔ বিক্রয়কর্মী বন্ধ বা কোম্পানির বাইরে হলে কাজ নয় (পরে কেউ ঠিক করলে পরের রাতে, জানালার ভেতরে থাকলে)। গ্রাহকের কাছে কিছু যায় না।
 * ⓘ প্রথম মেলা নিয়মই (id ক্রমে) — এক ডিলে দুই কাজ নয়।
 */
final class WinBack
{
    public const MOST_DAYS = 730;

    public const WINDOW_DAYS = 14;

    public function __construct(private readonly Activities $activities) {}

    public function save(int $companyId, int $branchId, ?string $reason, int $days, ?int $by = null): WinBackRule
    {
        if ($days < 1 || $days > self::MOST_DAYS) {
            throw new InvalidArgumentException('Days must be between 1 and '.self::MOST_DAYS.'.');
        }
        $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 120) : null;

        return DB::transaction(fn (): WinBackRule => WinBackRule::query()->create(['company_id' => $companyId, 'branch_id' => $branchId,
            'reason' => $reason, 'days' => $days, 'is_active' => true, 'created_by' => $by]));
    }

    public function toggle(WinBackRule $rule): WinBackRule
    {
        return DB::transaction(function () use ($rule): WinBackRule {
            $row = WinBackRule::query()->withoutGlobalScopes()->whereKey($rule->id)->lockForUpdate()->firstOrFail();
            $row->forceFill(['is_active' => ! $row->is_active])->save();

            return $row;
        });
    }

    /** @return int কয়টা কাজ বসল */
    public function run(int $companyId, CarbonImmutable $now): int
    {
        $made = 0;
        $today = $now->startOfDay();
        $rules = WinBackRule::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', true)->orderBy('id')->get();

        foreach ($rules as $rule) {
            $lostBy = $today->subDays($rule->days)->endOfDay();
            $deals = Opportunity::query()->withoutGlobalScopes()->where('sal_opportunities.company_id', $companyId)
                ->join('sal_opportunity_stages as st', 'st.id', '=', 'sal_opportunities.stage_id')->where('st.is_lost', true)
                ->join('customers as c', 'c.id', '=', 'sal_opportunities.customer_id')->where('c.branch_id', $rule->branch_id)
                ->whereNotNull('sal_opportunities.closed_at')
                ->whereBetween('sal_opportunities.closed_at', [$lostBy->subDays(self::WINDOW_DAYS)->startOfDay(), $lostBy])
                ->when($rule->reason !== null, fn ($q) => $q->where('sal_opportunities.lost_reason', 'like', '%'.addcslashes((string) $rule->reason, '%_\\').'%'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('crm_winback_reminders as r')->whereColumn('r.opportunity_id', 'sal_opportunities.id'))
                ->orderBy('sal_opportunities.id')->limit(500)
                ->get(['sal_opportunities.id', 'sal_opportunities.document_no', 'sal_opportunities.title', 'sal_opportunities.customer_id',
                    'sal_opportunities.salesperson_user_id', 'sal_opportunities.lost_reason', 'sal_opportunities.closed_at']);

            foreach ($deals as $deal) {
                $seller = User::query()->whereKey($deal->salesperson_user_id)->where('is_active', true)
                    ->whereHas('companies', fn ($q) => $q->whereKey($companyId))->first();
                if ($seller === null) {
                    continue;
                }
                try {
                    DB::transaction(function () use ($rule, $deal, $seller, $today, &$made): void {
                        $reminder = WinBackReminder::query()->create(['company_id' => $rule->company_id, 'branch_id' => $rule->branch_id,
                            'rule_id' => $rule->id, 'opportunity_id' => $deal->id]);
                        $task = $this->activities->schedule([
                            'kind' => 'call', 'call_direction' => 'out', 'owner_user_id' => $seller->id,
                            'subject' => __('crm::winback.task_subject', ['deal' => $deal->document_no.' · '.$deal->title]),
                            'description' => __('crm::winback.task_note', ['date' => substr((string) $deal->closed_at, 0, 10),
                                'reason' => (string) ($deal->lost_reason ?: '—'), 'days' => $rule->days]),
                            'due_at' => $today->setTime(10, 0), 'customer_id' => $deal->customer_id, 'opportunity_id' => $deal->id,
                        ]);
                        $reminder->forceFill(['activity_id' => $task->id])->save();
                        $made++;
                    });
                } catch (UniqueConstraintViolationException) {
                    /* ⓘ এই ডিলের জন্য আগেই বসেছে — দ্বিতীয়বার নয় */
                }
            }
        }

        return $made;
    }
}
