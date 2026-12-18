<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerSalesFilters;
use App\Models\User;
use App\Modules\Crm\Models\RepurchaseReminder;
use App\Modules\Crm\Models\RepurchaseRule;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\ProductCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩২ — আবার কেনার মনে করানো (NEXUS §২.২ "ফেস ওয়াশ ৪৫ দিন পর শেষ হয়"; HubSpot/Zoho-র replenishment reminder)।
 *
 * - নিয়ম: একটা শাখার, একটা পণ্য-শ্রেণি, কত দিন পরে, আর কার হাতে কাজ যাবে।
 * - রাতের ঘড়ি: যে গ্রাহক ওই শ্রেণিতে শেষ কিনেছেন ঠিক "দিন" আগে বা তার পরের ধরার জানালায় (WINDOW_DAYS), আর তারপর আর কেনেননি,
 *   তাঁর জন্য কর্মীর একটা "আবার কেনার সময়" কাজ ([[Activities]] — এক ইঞ্জিন)। একটা কেনার জন্য একবারই (অনন্য চাবি)।
 * ⛔ নিজে থেকে কোনো SMS বা বার্তা গ্রাহকের কাছে যায় না — মালিক চালু না করলে স্বয়ংক্রিয় SMS নয়। কাজ কেবল কর্মীর।
 * ⛔ কেনাবেচা পড়া হয় কোরের চুক্তি দিয়ে ([[CustomerSalesFilters::lastBoughtInCategory()]]); বিক্রয় বন্ধ থাকলে কিছুই হয় না।
 * ⛔ শাখার দেয়াল — নিয়ম তার নিজের শাখার গ্রাহকদেরই দেখে।
 */
final class Repurchase
{
    public const MOST_DAYS = 365;

    /** ঘড়ি কোনো রাত না চললেও পরের রাতে ধরা পড়ে — শেষ কেনার দিন "দিন"-এর পরে এত দিনের ভেতরে হলে তবেই */
    public const WINDOW_DAYS = 14;

    public function __construct(
        private readonly CustomerSalesFilters $sales,
        private readonly Activities $activities,
    ) {}

    public function save(int $companyId, int $branchId, int $categoryId, int $days, int $ownerId, ?int $by = null): RepurchaseRule
    {
        if ($days < 1 || $days > self::MOST_DAYS) {
            throw new InvalidArgumentException('Days must be between 1 and '.self::MOST_DAYS.'.');
        }
        if (! ProductCategory::query()->whereKey($categoryId)->exists()) {
            throw new InvalidArgumentException('Unknown product category.');
        }
        $owner = User::query()->whereKey($ownerId)->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey($companyId))->first();
        if ($owner === null) {
            throw new InvalidArgumentException('The task goes to someone of this company.');
        }

        return DB::transaction(function () use ($companyId, $branchId, $categoryId, $days, $ownerId, $by): RepurchaseRule {
            $rule = RepurchaseRule::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('branch_id', $branchId)
                ->where('category_id', $categoryId)->lockForUpdate()->first();
            if ($rule === null) {
                return RepurchaseRule::query()->create(['company_id' => $companyId, 'branch_id' => $branchId, 'category_id' => $categoryId,
                    'days' => $days, 'owner_user_id' => $ownerId, 'is_active' => true, 'created_by' => $by]);
            }
            $rule->forceFill(['days' => $days, 'owner_user_id' => $ownerId, 'is_active' => true])->save();

            return $rule;
        });
    }

    public function toggle(RepurchaseRule $rule): RepurchaseRule
    {
        return DB::transaction(function () use ($rule): RepurchaseRule {
            $row = RepurchaseRule::query()->withoutGlobalScopes()->whereKey($rule->id)->lockForUpdate()->firstOrFail();
            $row->forceFill(['is_active' => ! $row->is_active])->save();

            return $row;
        });
    }

    /** @return int কয়টা কাজ তৈরি হলো — রোজ রাতের ঘড়ি ডাকে */
    public function run(int $companyId, CarbonImmutable $now): int
    {
        $made = 0;
        $today = $now->startOfDay();
        $rules = RepurchaseRule::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', true)
            ->with('category')->orderBy('id')->get();

        foreach ($rules as $rule) {
            $dueBy = $today->subDays($rule->days);
            $rows = $this->sales->lastBoughtInCategory((int) $rule->category_id,
                $dueBy->subDays(self::WINDOW_DAYS)->toDateString(), $today->toDateString());
            if ($rows === null) {
                return $made;
            }
            $due = collect($rows)->filter(fn (array $r): bool => $r['last_on'] <= $dueBy->toDateString())->keyBy('customer_id');
            if ($due->isEmpty()) {
                continue;
            }
            $owner = User::query()->whereKey($rule->owner_user_id)->where('is_active', true)
                ->whereHas('companies', fn ($q) => $q->whereKey($companyId))->first();
            if ($owner === null) {
                continue;
            }
            $customers = Customer::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('branch_id', $rule->branch_id)
                ->where('is_active', true)->whereIn('id', $due->keys()->all())->get();
            $category = $rule->category ? (string) ($rule->category->name_bn ?: $rule->category->name_en) : '';

            foreach ($customers as $customer) {
                $boughtOn = (string) $due[(int) $customer->id]['last_on'];
                try {
                    DB::transaction(function () use ($rule, $customer, $boughtOn, $owner, $category, $today, &$made): void {
                        $reminder = RepurchaseReminder::query()->create(['company_id' => $rule->company_id, 'branch_id' => $rule->branch_id,
                            'rule_id' => $rule->id, 'customer_id' => $customer->id, 'bought_on' => $boughtOn]);
                        $task = $this->activities->schedule([
                            'kind' => 'call', 'call_direction' => 'out', 'owner_user_id' => $owner->id,
                            'subject' => __('crm::repurchase.task_subject', ['category' => $category]),
                            'description' => __('crm::repurchase.task_note', ['date' => $boughtOn, 'days' => $rule->days]),
                            'due_at' => $today->setTime(10, 0), 'customer_id' => $customer->id,
                        ]);
                        $reminder->forceFill(['activity_id' => $task->id])->save();
                        $made++;
                    });
                } catch (UniqueConstraintViolationException) {
                    /* ⓘ এই কেনার জন্য আগেই মনে করানো হয়েছে — দ্বিতীয়বার নয় */
                }
            }
        }

        return $made;
    }
}
