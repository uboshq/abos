<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerSalesPapers;
use App\Modules\Crm\Models\Segment;
use App\Modules\Crm\Models\SegmentMember;
use App\Modules\Crm\Support\ModulesOn;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * CRM C5 — ভাগ (NEXUS CrmSegments থেকে, nexus-kit/crm):
 *
 * - dynamic: নিয়মের তালিকা (সব নিয়ম মিলতে হবে — AND), প্রতিবার গোনার সময় নতুন করে খোঁজা।
 * - static: হাতে বাছা গ্রাহক (crm_segment_members)।
 * - নিয়ম শুধু জানা ঘরের — যা খুশি SQL নয়: branch, customer_type, mark, tier, has_phone, has_email,
 *   created_within_days, bought_within_days, not_bought_days।
 * - কেনার নিয়ম (bought_/not_bought_) Sales বন্ধ থাকলে চলে না — শুধু-CRM সংস্করণে বিক্রির খাতা নেই।
 * - বাতিল (retired) ভাগে নতুন প্রচারণা হয় না, কিন্তু পুরনো প্রচারণার হিসাব থাকে।
 * - ⭐ অন্য মডিউলের নিয়ম (পরিকল্পনা ৭১) — যেমন বিউটির শেষ আসা/সেবা/খরচ ([[ContributesSegmentRules]], module.php `segment_rules`);
 *   এখানে কেবল যাচাই আর জোড়া, প্রশ্নটা মডিউলের নিজের।
 */
final class Segments
{
    public const RULES = ['branch', 'customer_type', 'mark', 'tier', 'has_phone', 'has_email', 'created_within_days', 'bought_within_days', 'not_bought_days'];

    private const NEEDS_SALES = ['bought_within_days', 'not_bought_days'];

    public function __construct(private readonly ModulesOn $modules) {}

    /**
     * ⭐ অন্য মডিউলের নিয়ম, ফর্মের জন্য — চাবি => লেবেল/ধরন/বাছাই।
     *
     * @return array<string, array{label: string, kind: string, options?: array<int|string, string>}>
     */
    public function contributedRules(int $companyId): array
    {
        $out = [];
        foreach ($this->providers() as $provider) {
            foreach ($provider->segmentRules($companyId) as $key => $rule) {
                $out[$key] = $rule;
            }
        }

        return $out;
    }

    /** @param list<array{rule:string, value?:mixed}> $rules */
    public function save(int $companyId, string $name, string $kind, array $rules = [], ?int $by = null, ?Segment $segment = null): Segment
    {
        $name = trim($name);
        $this->mustBe($name !== '', 'A segment needs a name.');
        $this->mustBe(in_array($kind, ['dynamic', 'static'], true), "Unknown segment kind: {$kind}");
        $clean = [];
        $theirs = $this->contributedRules($companyId);
        foreach ($rules as $rule) {
            $key = (string) ($rule['rule'] ?? '');
            $this->mustBe(in_array($key, self::RULES, true) || isset($theirs[$key]), "Unknown segment rule: {$key}");
            $value = $rule['value'] ?? true;
            if (isset($theirs[$key]) && $theirs[$key]['kind'] === 'money') {
                $this->mustBe(is_numeric($value) && bccomp((string) $value, '0', 4) > 0, "{$key} needs an amount above 0.");
                $value = bcadd((string) $value, '0', 4);
            } elseif (isset($theirs[$key]) && $theirs[$key]['kind'] === 'choice') {
                $this->mustBe(array_key_exists((string) $value, $theirs[$key]['options'] ?? []), "{$key} needs one of its choices.");
                $value = (string) $value;
            } elseif (str_ends_with($key, '_days')) {
                $this->mustBe(is_numeric($value) && (int) $value > 0, "{$key} needs a number of days above 0.");
                $value = (int) $value;
            }
            $clean[] = ['rule' => $key, 'value' => $value];
        }
        $this->mustBe($kind === 'static' || $clean !== [], 'A dynamic segment needs at least one rule — or everybody would be in it.');

        $segment ??= new Segment(['company_id' => $companyId, 'created_by' => $by]);
        $segment->fill(['name' => $name, 'kind' => $kind, 'rules' => $kind === 'dynamic' ? $clean : []]);
        $segment->save();

        return $segment;
    }

    /** @param list<int> $customerIds */
    public function add(Segment $segment, array $customerIds): int
    {
        $this->mustBe($segment->kind === 'static', 'Only a hand-picked segment takes people by hand.');
        $valid = Customer::acrossDealers()->where('company_id', $segment->company_id)->whereIn('id', $customerIds)->pluck('id');
        $added = 0;
        foreach ($valid as $id) {
            $member = SegmentMember::query()->firstOrCreate(['segment_id' => $segment->id, 'customer_id' => $id], ['company_id' => $segment->company_id]);
            $added += $member->wasRecentlyCreated ? 1 : 0;
        }

        return $added;
    }

    public function remove(Segment $segment, int $customerId): void
    {
        SegmentMember::query()->where('segment_id', $segment->id)->where('customer_id', $customerId)->delete();
    }

    public function retire(Segment $segment, ?CarbonImmutable $now = null): void
    {
        $segment->retired_at = $now ?? CarbonImmutable::now();
        $segment->save();
    }

    /**
     * ⭐ এই ভাগের গ্রাহক — দেয়াল ছাড়া (প্রচারণা সবার কাছে যায়, যে-ই চালাক); শাখা দিলে শুধু সেই শাখা।
     *
     * @return Builder<Customer>
     */
    public function customers(Segment $segment, ?int $branchId = null, ?CarbonImmutable $now = null): Builder
    {
        $now ??= CarbonImmutable::now();
        $query = Customer::acrossDealers()->where('customers.company_id', $segment->company_id)
            ->when($branchId !== null, fn (Builder $q) => $q->where('customers.branch_id', $branchId));

        if ($segment->kind === 'static') {
            return $query->whereIn('customers.id', SegmentMember::query()->where('segment_id', $segment->id)->select('customer_id'));
        }

        foreach ((array) $segment->rules as $rule) {
            $this->apply($query, (int) $segment->company_id, (string) $rule['rule'], $rule['value'] ?? true, $now);
        }

        return $query;
    }

    public function count(Segment $segment, ?int $branchId = null, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $n = $this->customers($segment, $branchId, $now)->count();
        if ($branchId === null) {
            $segment->last_count = $n;
            $segment->counted_at = $now;
            $segment->save();
        }

        return $n;
    }

    /** @param Builder<Customer> $query */
    private function apply(Builder $query, int $companyId, string $rule, mixed $value, CarbonImmutable $now): void
    {
        if (in_array($rule, self::NEEDS_SALES, true) && ! $this->modules->on('sales')) {
            // ⓘ বিক্রির খাতা বন্ধ — কেনার নিয়মে কেউ মেলে না, ভুল করে সবাইকে পাঠানো হয় না
            $query->whereRaw('1 = 0');

            return;
        }

        if (! in_array($rule, self::RULES, true)) {
            // ⓘ অন্য মডিউলের নিয়ম — মডিউল এখন না থাকলে কেউ মেলে না
            foreach ($this->providers() as $provider) {
                if (array_key_exists($rule, $provider->segmentRules($companyId))) {
                    $provider->applySegmentRule($query, $companyId, $rule, $value, $now);

                    return;
                }
            }
            $query->whereRaw('1 = 0');

            return;
        }

        match ($rule) {
            'branch' => $query->where('customers.branch_id', (int) $value),
            'customer_type' => $query->where('customers.customer_type', (string) $value),
            'mark' => $query->whereExists(fn ($q) => $q->select(DB::raw(1))->from('crm_customer_marks')
                ->whereColumn('crm_customer_marks.customer_id', 'customers.id')->where('crm_customer_marks.mark_id', (int) $value)),
            'tier' => $query->whereExists(fn ($q) => $q->select(DB::raw(1))->from('crm_customer_standings')
                ->whereColumn('crm_customer_standings.customer_id', 'customers.id')->where('crm_customer_standings.tier_id', (int) $value)),
            'has_phone' => $value ? $query->whereNotNull('customers.phone')->where('customers.phone', '!=', '') : $query->where(fn ($q) => $q->whereNull('customers.phone')->orWhere('customers.phone', '')),
            'has_email' => $value ? $query->whereNotNull('customers.email')->where('customers.email', '!=', '') : $query->where(fn ($q) => $q->whereNull('customers.email')->orWhere('customers.email', '')),
            'created_within_days' => $query->where('customers.created_at', '>=', $now->subDays((int) $value)),
            /* ⓘ বিক্রয় বন্ধ — কেউ কেনেনি: "কিনেছে" কাউকে পায় না, "কেনেনি" সবাইকে ([[CustomerSalesPapers]]) */
            'bought_within_days' => ($buyers = $this->buyers($companyId, $now->subDays((int) $value))) === null
                ? $query->whereRaw('1 = 0') : $query->whereIn('customers.id', $buyers),
            'not_bought_days' => ($buyers = $this->buyers($companyId, $now->subDays((int) $value))) === null
                ? $query : $query->whereNotIn('customers.id', $buyers),
        };
    }

    /** @return Builder<\Illuminate\Database\Eloquent\Model>|null পাকা বিলের ক্রেতা; বিক্রয় বন্ধ হলে null */
    private function buyers(int $companyId, CarbonImmutable $since): ?Builder
    {
        return app(CustomerSalesPapers::class)->buyersSince($companyId, $since->toDateString());
    }

    /**
     * ⭐ ভাগে অন্য মডিউলের নিয়ম থাকলে সেই মডিউলের নিজের সম্মতিও "হ্যাঁ" কিনা — প্রচারণা পাঠানোর আগে ([[Campaigns::send()]])।
     * ⓘ যেমন বিউটি: কিছু না বলা মানে বিজ্ঞাপন নয় ([[\App\Modules\Beauty\Customers\BeautySegmentRules::mayPromote()]])।
     */
    public function contributorsAllow(Segment $segment, int $customerId, string $channel): bool
    {
        if ($segment->kind !== 'dynamic') {
            return true;
        }
        $used = array_map(fn ($r): string => (string) ($r['rule'] ?? ''), (array) $segment->rules);
        foreach ($this->providers() as $provider) {
            if (array_intersect($used, array_keys($provider->segmentRules((int) $segment->company_id))) !== [] && ! $provider->mayPromote($customerId, $channel)) {
                return false;
            }
        }

        return true;
    }

    /** @return list<\App\Core\Contracts\ContributesSegmentRules> */
    private function providers(): array
    {
        $out = [];
        foreach (app(\App\Core\Module\ModuleRegistry::class)->all() as $module) {
            foreach ($module->segmentRules as $class) {
                $out[] = app($class);
            }
        }

        return $out;
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
