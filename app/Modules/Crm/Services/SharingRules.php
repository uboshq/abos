<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\SharingRule;
use App\Modules\Crm\Models\Territory;
use App\Modules\Crm\Models\TerritoryMember;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Opportunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৮ — শেয়ারিং নিয়ম (Salesforce sharing rules): "ক দলের ডিল খ দল দেখবে / বদলাবে, এই শাখায়"।
 *
 * ⓘ দল = এলাকার দল ([[Territory]], সদস্য [[TerritoryMember]])। ক দলের সদস্য যে ডিলের বিক্রয়কর্মী, আর ডিলের গ্রাহক নিয়মের শাখার — সেই ডিল।
 * ⛔ শাখার দেয়াল: নিয়মের শাখা দেখার মানুষের নাগালে (হেডারে বাছা শাখায়) না থাকলে নিয়মটা তাঁর জন্য ঘুমায়।
 * ⛔ ডিলারের দেয়াল: গ্রাহক খোঁজা হয় Customer-এর নিজের scope দিয়ে ([[ScopedToUserDealers]]) — যে গ্রাহক তিনি দেখেন না, তাঁর ডিলও নয়।
 * ⓘ দেখার দেয়ালের একমাত্র দরজা [[Teams::widen()]] আর [[Teams::mayEdit()]] (Core-এর [[DealTeams]]) — Sales CRM-কে চেনে না।
 */
final class SharingRules
{
    /** @var array<string, list<array{owners: list<int>, branch: int, access: string}>> */
    private array $memo = [];

    /** @return list<array{owners: list<int>, branch: int, access: string}> */
    public function applying(User $user): array
    {
        $companyId = (int) CompanyContext::id();
        $key = $companyId.':'.$user->id;
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        $teams = TerritoryMember::query()->where('company_id', $companyId)->where('user_id', $user->id)->pluck('territory_id')->all();
        if ($teams === []) {
            return $this->memo[$key] = [];
        }
        $reach = app(DataScope::class)->viewBranchIds($user);
        $rules = SharingRule::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', true)
            ->whereIn('to_territory_id', $teams)
            ->when($reach !== null, fn ($q) => $q->whereIn('branch_id', $reach ?: [0]))
            ->orderBy('id')->get();

        $out = [];
        foreach ($rules as $rule) {
            $owners = TerritoryMember::query()->where('territory_id', $rule->from_territory_id)->pluck('user_id')
                ->map(fn ($id) => (int) $id)->reject(fn (int $id) => $id === (int) $user->id)->values()->all();
            if ($owners !== []) {
                $out[] = ['owners' => $owners, 'branch' => (int) $rule->branch_id, 'access' => (string) $rule->access];
            }
        }

        return $this->memo[$key] = $out;
    }

    /** ডিলের দেখার কোয়েরি চওড়া — প্রতিটা খাটা নিয়মে এক "অথবা", শাখা আর ডিলারের দেয়ালের ভেতরে */
    public function widen(Builder $query, User $user): void
    {
        foreach ($this->applying($user) as $rule) {
            $query->orWhere(fn (Builder $q) => $q->whereIn($q->getModel()->getTable().'.salesperson_user_id', $rule['owners'])
                ->whereIn($q->getModel()->getTable().'.customer_id', $this->customersIn($rule['branch'])));
        }
    }

    public function mayEdit(User $user, int $opportunityId, ?int $customerId): bool
    {
        $edit = array_values(array_filter($this->applying($user), fn (array $r): bool => $r['access'] === 'edit'));
        if ($edit === [] || $customerId === null) {
            return false;
        }
        $seller = (int) Opportunity::query()->withoutGlobalScopes()->whereKey($opportunityId)->value('salesperson_user_id');
        foreach ($edit as $rule) {
            if (in_array($seller, $rule['owners'], true) && $this->customersIn($rule['branch'])->where('customers.id', $customerId)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** @return Builder<Customer> নিয়মের শাখার গ্রাহক — Customer-এর নিজের দেয়ালসহ (ডিলার) */
    private function customersIn(int $branchId): Builder
    {
        return Customer::query()->select('customers.id')->where('customers.branch_id', $branchId);
    }

    public function save(int $companyId, int $branchId, int $from, int $to, string $access, ?int $by = null): SharingRule
    {
        if (! in_array($access, SharingRule::ACCESS, true)) {
            throw new InvalidArgumentException('Access is view or edit.');
        }
        if ($from === $to) {
            throw new InvalidArgumentException('A team does not share with itself.');
        }
        if (Territory::query()->where('company_id', $companyId)->whereKey([$from, $to])->count() !== 2) {
            throw new InvalidArgumentException('Both teams belong to this company.');
        }

        return DB::transaction(function () use ($companyId, $branchId, $from, $to, $access, $by): SharingRule {
            $rule = SharingRule::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('branch_id', $branchId)
                ->where('from_territory_id', $from)->where('to_territory_id', $to)->lockForUpdate()->first();
            if ($rule === null) {
                return SharingRule::query()->create(['company_id' => $companyId, 'branch_id' => $branchId, 'from_territory_id' => $from,
                    'to_territory_id' => $to, 'access' => $access, 'is_active' => true, 'created_by' => $by]);
            }
            $rule->forceFill(['access' => $access, 'is_active' => true])->save();

            return $rule;
        });
    }

    public function toggle(SharingRule $rule): SharingRule
    {
        return DB::transaction(function () use ($rule): SharingRule {
            $row = SharingRule::query()->withoutGlobalScopes()->whereKey($rule->id)->lockForUpdate()->firstOrFail();
            $row->forceFill(['is_active' => ! $row->is_active])->save();

            return $row;
        });
    }
}
