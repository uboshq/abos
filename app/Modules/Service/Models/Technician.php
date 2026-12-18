<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ টেকনিশিয়ান — একজন ব্যবহারকারী, তাঁর দক্ষতা আর বেঞ্চ (সার্ভিস ম্যানেজমেন্ট S3, অংশ ৫)।
 * ⓘ শাখা ঐচ্ছিক — ফাঁকা মানে সব শাখার কাজ পান (কেন্দ্রীয় ওয়ার্কশপ)।
 */
class Technician extends Model
{
    use BelongsToCompany;

    // ⭐ হেডারের শাখা তালিকাও ছাঁকে ([[ListedInViewedBranch]]; Service পাতার ফাঁক, ১৮ ডিসেম্বর ২০২৬)
    use ListedInViewedBranch;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_technicians';

    /** ⓘ দক্ষতা — যন্ত্রের ধরন আর কাজের ধরন (RepairDesk-এর "skills" তালিকার মতো) */
    public const SKILLS = ['phone', 'tablet', 'laptop', 'watch', 'board_level', 'screen', 'battery', 'water_damage', 'software'];

    /** ⭐ ফাঁক ১২২ — গ্রেড; সাধারণের হার সবসময় ১০০% */
    public const GRADES = ['standard', 'senior', 'expert'];

    protected $fillable = ['company_id', 'branch_id', 'van_warehouse_id', 'user_id', 'skills', 'skill_valid_until', 'bench', 'is_active', 'off_until', 'grade', 'daily_target', 'created_by', 'max_visits_per_day', 'work_days'];

    protected function casts(): array
    {
        return ['skill_valid_until' => 'array', 'skills' => 'array', 'is_active' => 'boolean', 'off_until' => 'date', 'daily_target' => 'integer', 'max_visits_per_day' => 'integer', 'work_days' => 'array'];
    }

    /**
     * ⭐ ফাঁক ১২২ — এই গ্রেডের মজুরির হার, শতাংশে। ১০০-এর নিচে কখনো নয় (কম হার = ছাড় = মালিকের সই; এখানে তা হয় না),
     *   ১০০০-এর ওপরেও নয় (টাইপের ভুল ধরা)।
     */
    public function ratePercent(): int
    {
        $grade = in_array($this->grade, self::GRADES, true) ? (string) $this->grade : 'standard';
        if ($grade === 'standard') {
            return 100;
        }
        $pct = (int) app(\App\Core\Services\SettingsService::class)->get('service.labour.rate.'.$grade, 100);

        return max(100, min(1000, $pct));
    }

    /** ⭐ ফাঁক ১২২ — তালিকার মজুরি গ্রেডের হারে */
    public function labourPrice(string $listPrice): string
    {
        $pct = $this->ratePercent();

        return $pct === 100 ? $listPrice : \App\Core\Support\Money::round(bcdiv(bcmul($listPrice, (string) $pct, 4), '100', 4));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(JobCard::class);
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ১১ (১৮ ডিসেম্বর ২০২৬) — কাকে দেওয়া যায়: হাতে কত কাজ আর এই যন্ত্রের দক্ষতা আছে কিনা, তালিকাতেই
     *   (Zoho FSM / RepairDesk-এর "workload-aware dispatch")। আগে যাঁর দক্ষতা মেলে, তারপর যাঁর হাতে কম কাজ।
     *   ⓘ "প্রস্তুত" কাজ হাতের কাজ নয় (মেরামত শেষ) — গোনা হয় না। বাছাই নিজে হয় না; কেবল দেখায়।
     *
     * @return array<int, string>
     */
    public static function choicesFor(JobCard $job): array
    {
        $busy = array_values(array_diff(JobCard::OPEN_STATES, [JobCard::READY]));

        // ⭐ ফাঁক ৬০ — ছুটির মানুষ তালিকায় নেই (এই কাজের এখনকার জন বাদে, যাতে বাছাইয়ে নাম থাকে)
        return self::query()->with('user')->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('off_until')->orWhereDate('off_until', '<', \Illuminate\Support\Carbon::today())->orWhere('id', (int) $job->technician_id))
            ->withCount(['jobs as open_jobs' => fn ($q) => $q->whereIn('status', $busy)])
            ->get()
            ->map(fn (self $t) => ['t' => $t, 'fits' => $job->device_type !== null && $t->skilledIn((string) $job->device_type)])
            ->sortBy([fn ($a, $b) => $b['fits'] <=> $a['fits'], fn ($a, $b) => $a['t']->open_jobs <=> $b['t']->open_jobs, fn ($a, $b) => $a['t']->name() <=> $b['t']->name()])
            ->mapWithKeys(fn ($r) => [$r['t']->id => $r['t']->name().' — '.__('service::field.in_hand', ['count' => $r['t']->open_jobs])
                .($r['fits'] ? ' · ✓ '.__('service::field.skill_is.'.$job->device_type) : '')])
            ->all();
    }

    /**
     * ⭐ ফাঁক ৬৪ — নিজে থেকে কাজ দেওয়ার জন্য সবচেয়ে উপযুক্তজন (Zoho FSM-এর auto-assign): কাজের শাখার (বা শাখাহীন), সক্রিয়, ছুটিতে নয়;
     *   যন্ত্রের ধরনের দক্ষতা যাঁদের আছে তাঁদের মধ্যে (কেউ না থাকলে `$skilledOnly` হলে কেউ নয়, নইলে সবার মধ্যে) — যাঁর হাতে খোলা কাজ সবচেয়ে কম; সমান হলে আগে যোগ দেওয়া জন।
     *   ⓘ `$max` > ০ হলে যাঁর হাতে এতগুলো বা বেশি, তিনি বাদ। কেউ না থাকলে null — ডেস্ক নিজে দেবে।
     */
    public static function best(JobCard $job, int $max = 0, bool $skilledOnly = true): ?self
    {
        $busy = array_values(array_diff(JobCard::OPEN_STATES, [JobCard::READY]));
        $people = self::query()->where('is_active', true)
            // ⓘ নিষ্ক্রিয় ব্যবহারকারী নয় (abos-64), আর এই কোম্পানি থেকে সরানো কর্মী নয় — companies() নিজেই pivot is_active দেখে (CRM)
            ->whereHas('user', fn ($q) => $q->where('is_active', true)->whereHas('companies', fn ($c) => $c->whereKey((int) $job->company_id)))
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', (int) $job->branch_id))
            ->where(fn ($q) => $q->whereNull('off_until')->orWhereDate('off_until', '<', \Illuminate\Support\Carbon::today()))
            ->withCount(['jobs as open_jobs' => fn ($q) => $q->withoutGlobalScopes()->whereIn('status', $busy)])
            ->orderBy('id')->get()
            ->filter(fn (self $t): bool => $max <= 0 || (int) $t->open_jobs < $max);
        $fit = $people->filter(fn (self $t): bool => $job->device_type !== null && $t->skilledIn((string) $job->device_type));

        // ⓘ দক্ষ কেউ না থাকলে: সেটিং `service.auto_assign_skilled_only` (ডিফল্ট হ্যাঁ) — ডেস্কের হাতে; বন্ধ হলে সবার মধ্যে কম হাতের জন
        if ($fit->isEmpty() && $skilledOnly) {
            return null;
        }

        return ($fit->isNotEmpty() ? $fit : $people)->sortBy([['open_jobs', 'asc'], ['id', 'asc']])->first();
    }

    /** ⭐ ফাঁক ৯৮ — দক্ষতা আছে আর সনদের মেয়াদ (থাকলে) আজও চলছে */
    public function skilledIn(string $skill): bool
    {
        return in_array($skill, $this->skills ?? [], true) && ! $this->skillExpired($skill);
    }

    /** ⭐ ফাঁক ৯৮ — এই দক্ষতার সনদের শেষ দিন (না থাকলে null) */
    public function skillUntil(string $skill): ?\Illuminate\Support\Carbon
    {
        $date = ($this->skill_valid_until ?? [])[$skill] ?? null;

        return is_string($date) && $date !== '' ? \Illuminate\Support\Carbon::parse($date)->startOfDay() : null;
    }

    public function skillExpired(string $skill): bool
    {
        $until = $this->skillUntil($skill);

        return $until !== null && $until->lt(\Illuminate\Support\Carbon::today());
    }

    /** @return list<string> আজ গোনা দক্ষতাগুলো */
    public function liveSkills(): array
    {
        return array_values(array_filter((array) ($this->skills ?? []), fn ($s) => is_string($s) && ! $this->skillExpired($s)));
    }

    /** ⭐ ফাঁক ৭৯ — ভ্যানের গুদাম (চালু থাকলে) */
    /** ⭐ ফাঁক ৩৩৫ — এখন তাঁর হাতে থাকা যন্ত্র (ফেরত না আসা ধার) */
    public function openToolLoans(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ToolLoan::class)->whereNull('back_at');
    }

    public function van(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Inventory\Models\Warehouse::class, 'van_warehouse_id');
    }

    /** ⭐ ফাঁক ৬০ — আজ ছুটিতে কি না (শেষ দিন পর্যন্ত ছুটি) */
    /** ⭐ ফাঁক ৩৩৭ — এই দিনে কাজ করেন কি (কাজের দিন না বসালে সব দিন) */
    public function worksOn(\Illuminate\Support\Carbon $day): bool
    {
        $days = $this->work_days;

        return ! is_array($days) || $days === [] || in_array($day->dayOfWeekIso, array_map('intval', $days), true);
    }

    public function onLeave(): bool
    {
        return $this->off_until !== null && $this->off_until->greaterThanOrEqualTo(\Illuminate\Support\Carbon::today());
    }

    public function name(): string
    {
        return (string) ($this->user?->name ?? '#'.$this->id);
    }
}
