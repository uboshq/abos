<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Prepaid;

use App\Core\Engines\Prepaid\Contracts\PrepaidStore;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\Sale;
use App\Core\Engines\Prepaid\UseLine;
use App\Core\Services\SettingsService;
use App\Modules\Beauty\Models\FamilyMember;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\PrepaidSale;
use App\Modules\Beauty\Models\PrepaidUse;
use App\Modules\Beauty\Models\Wallet;
use App\Modules\MasterData\Models\Tax;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটির টেবিলে আগাম-ইঞ্জিনের দোকান ([[PrepaidStore]], `module.php` bindings; নকশা §6)।
 *
 * ⓘ প্যাকেজ: `lines` = সেবা => বাকি সেশন; সব সেশন গেলে 'used_up', ফেরালে আবার 'active'।
 * ⓘ সদস্যপদ: সময়ে আয় ([[PrepaidEngine::accrue()]]); ওয়ালেট: ভরা − খরচ। কোম্পানির দেয়াল মডেলের ([[BelongsToCompany]])।
 */
final class BeautyPrepaidStore implements PrepaidStore
{
    public const USED_UP = 'used_up';

    public function __construct(private readonly SettingsService $settings) {}

    public function lockHolding(string $kind, int $id): Holding
    {
        return $this->toHolding($kind, $this->model($kind)::query()->lockForUpdate()->findOrFail($id));
    }

    public function findUse(string $idempotencyKey): ?int
    {
        $id = PrepaidUse::query()->where('idempotency_key', $idempotencyKey)->value('id');

        return $id === null ? null : (int) $id;
    }

    public function covers(Holding $holding, ?int $serviceId, ?int $productId = null): bool
    {
        $key = self::lineKey($serviceId, $productId);

        return match ($holding->kind) {
            Holding::WALLET => $productId === null,
            Holding::PACKAGE => $key !== null
                && (int) ($this->packageLines($holding->id)[$key] ?? 0) > 0,
            default => false,
        };
    }

    /** ⓘ প্যাকেজের সারির চাবি — সেবা "<id>", পণ্য "p<id>" ([[PlanBuilder::key()]]) */
    private static function lineKey(?int $serviceId, ?int $productId): ?string
    {
        return match (true) {
            $productId !== null => PlanBuilder::key(PlanBuilder::PRODUCT, $productId),
            $serviceId !== null => (string) $serviceId,
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private function packageLines(int $packageId): array
    {
        $lines = Package::query()->whereKey($packageId)->value('lines');
        $lines = is_string($lines) ? json_decode($lines, true) : $lines;

        return is_array($lines) ? $lines : [];
    }

    public function mayUse(Holding $holding, int $customerId): bool
    {
        return $customerId === $holding->customerId
            || FamilyMember::query()->where('head_customer_id', $holding->customerId)
                ->where('member_customer_id', $customerId)->where('may_use', true)->exists();
    }

    public function branchAllowed(Holding $holding, int $branchId): bool
    {
        if ($holding->kind !== Holding::PACKAGE) {
            return true;
        }

        $branches = Package::query()->whereKey($holding->id)->first()?->branches;

        return $branches === null || $branches === [] || in_array($branchId, array_map('intval', $branches), true);
    }

    public function insertUse(UseLine $line): int
    {
        $use = PrepaidUse::query()->create([
            'holding_kind' => $line->kind, 'holding_id' => $line->holdingId, 'reason' => $line->reason,
            'customer_id' => $line->customerId, 'branch_id' => $line->branchId, 'revenue_branch_id' => $line->revenueBranchId,
            'service_id' => $line->serviceId, 'product_id' => $line->productId, 'units' => $line->units, 'value' => $line->value,
            'source_type' => $line->sourceType, 'source_id' => $line->sourceId, 'reversal_of' => $line->reversalOf,
            'idempotency_key' => $line->idempotencyKey, 'voucher_id' => $line->voucherId, 'used_by' => $line->by, 'note' => $line->note,
            'net' => $line->net, 'vat' => $line->vat, 'vat_account_id' => $line->vatAccountId,
        ]);

        // ⓘ ইঞ্জিন সারিটা আগেই তালা দিয়েছে (lockHolding), তাই জের বদল একই লেনদেনে নিরাপদ
        $row = $this->model($line->kind)::query()->lockForUpdate()->findOrFail($line->holdingId);
        $row->released = bcadd((string) $row->released, $line->value, 4);

        if ($line->kind === Holding::PACKAGE && $line->units !== 0) {
            $lines = (array) $row->lines;

            if (($key = self::lineKey($line->serviceId, $line->productId)) !== null) {
                $lines[$key] = (int) ($lines[$key] ?? 0) - $line->units;
            }

            $row->lines = $lines;
            $row->units_left = (int) $row->units_left - $line->units;
            $row->state = match (true) {
                $row->state === Holding::ACTIVE && $row->units_left <= 0 => self::USED_UP,
                $row->state === self::USED_UP && $row->units_left > 0 => Holding::ACTIVE,
                default => $row->state,
            };
        }

        $row->save();

        return (int) $use->id;
    }

    public function lockUse(int $useId): array
    {
        $use = PrepaidUse::query()->lockForUpdate()->findOrFail($useId);

        return [
            'kind' => (string) $use->holding_kind, 'holding_id' => (int) $use->holding_id, 'reason' => (string) $use->reason,
            'customer_id' => (int) $use->customer_id, 'branch_id' => (int) $use->branch_id,
            'revenue_branch_id' => (int) $use->revenue_branch_id, 'units' => (int) $use->units,
            'value' => bcadd((string) $use->value, '0', 4), 'service_id' => $use->service_id !== null ? (int) $use->service_id : null,
            'product_id' => $use->product_id !== null ? (int) $use->product_id : null,
            'reversed' => PrepaidUse::query()->where('reversal_of', $use->id)->exists(),
            'source_type' => $use->source_type !== null ? (string) $use->source_type : null,
            'source_id' => $use->source_id !== null ? (int) $use->source_id : null,
            // ⓘ পুরোনো সারিতে নেই (null) — ইঞ্জিন তখন আজকের ভাগ ধরে
            'net' => $use->net !== null ? bcadd((string) $use->net, '0', 4) : null,
            'vat' => $use->vat !== null ? bcadd((string) $use->vat, '0', 4) : null,
            'vat_account_id' => $use->vat_account_id !== null ? (int) $use->vat_account_id : null,
        ];
    }

    public function addValue(string $kind, int $id, string $amount, ?string $sourceType, ?int $sourceId): void
    {
        $wallet = Wallet::query()->lockForUpdate()->findOrFail($id);
        $wallet->loaded = bcadd((string) $wallet->loaded, $amount, 4);
        $wallet->save();
    }

    public function dueToExpire(CarbonImmutable $today, int $limit, array $after = []): array
    {
        $day = $today->toDateString();
        $packages = Package::query()->where('state', Holding::ACTIVE)->whereNotNull('expires_on')->where('expires_on', '<', $day)
            ->where('id', '>', (int) ($after[Holding::PACKAGE] ?? 0))
            ->orderBy('id')->limit($limit)->pluck('id')->map(fn ($id) => [Holding::PACKAGE, (int) $id]);
        $memberships = Membership::query()->where('state', Holding::ACTIVE)->where('ends_on', '<', $day)
            ->where('id', '>', (int) ($after[Holding::MEMBERSHIP] ?? 0))
            ->orderBy('id')->limit($limit)->pluck('id')->map(fn ($id) => [Holding::MEMBERSHIP, (int) $id]);

        return $packages->concat($memberships)->values()->all();
    }

    public function accruing(CarbonImmutable $today, int $limit, int $after = 0): array
    {
        return Membership::query()->where('state', Holding::ACTIVE)->where('starts_on', '<=', $today->toDateString())->where('id', '>', $after)
            ->whereColumn('released', '<', 'price')->orderBy('id')->limit($limit)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** ⓘ চালু, বা সব সেশন গিয়ে 'used_up' (ফেরত এলে আবার চলে); 'expired', 'merged' ইত্যাদি বন্ধ */
    public function stillOpen(Holding $holding): bool
    {
        return in_array($holding->state, [Holding::ACTIVE, self::USED_UP, \App\Modules\Beauty\Services\MembershipBenefits::FROZEN], true);
    }

    public function close(string $kind, int $id, string $state): void
    {
        $row = $this->model($kind)::query()->lockForUpdate()->findOrFail($id);
        $row->state = $state;
        $row->save();
    }

    public function revenueBranchRule(): string
    {
        return $this->settings->get('beauty.revenue_branch', 'served') === 'sold' ? 'sold' : 'served';
    }

    public function breakageRule(): string
    {
        return $this->settings->get('beauty.breakage', 'on_expiry') === 'never' ? 'never' : 'on_expiry';
    }

    public function holdingsFor(int $customerId): array
    {
        $owners = FamilyMember::query()->where('member_customer_id', $customerId)->where('may_use', true)
            ->pluck('head_customer_id')->map(fn ($id) => (int) $id)->push($customerId)->unique()->values()->all();

        $out = [];
        foreach ([Holding::PACKAGE => Package::class, Holding::MEMBERSHIP => Membership::class, Holding::WALLET => Wallet::class] as $kind => $model) {
            foreach ($model::query()->whereIn('customer_id', $owners)->where('state', Holding::ACTIVE)->orderBy('id')->limit(200)->get() as $row) {
                $out[] = $this->toHolding($kind, $row);
            }
        }

        return $out;
    }

    /** @return class-string<Model> */
    private function model(string $kind): string
    {
        return match ($kind) {
            Holding::PACKAGE => Package::class,
            Holding::MEMBERSHIP => Membership::class,
            Holding::WALLET => Wallet::class,
        };
    }

    /** ⓘ সদস্যপদের মেয়াদ — পরিকল্পনার `period` থেকে মাস */
    public const PERIOD_MONTHS = ['month' => 1, 'quarter' => 3, 'half' => 6, 'year' => 12];

    public function quote(string $kind, int $planId, int $branchId, ?int $customerId = null): ?array
    {
        $plan = match ($kind) {
            Holding::PACKAGE => PackagePlan::query()->find($planId),
            Holding::MEMBERSHIP => MembershipPlan::query()->find($planId),
            default => null,
        };
        if ($plan === null || ! $plan->is_active || ($kind === Holding::MEMBERSHIP && ! isset(self::PERIOD_MONTHS[(string) $plan->period]))) {
            return null;
        }
        // ⓘ শাখার সীমা থাকলে এই শাখায় বিক্রি
        // ⓘ সদস্যপদেও শাখার সীমা (পরিকল্পনার পাতা, ২০ ডিসেম্বর ২০২৬)
        if (is_array($plan->branches) && $plan->branches !== [] && ! in_array($branchId, array_map('intval', $plan->branches), true)) {
            return null;
        }

        $price = bcadd((string) $plan->price, '0', 4);
        // ⭐ ভর্তি ফি — গ্রাহকের প্রথম সদস্যপদেই (আগে কোনো সদস্যপদ নেই); নবায়নে নয়। দায়ের সাথেই মেয়াদ জুড়ে আয় (IFRS 15)
        if ($kind === Holding::MEMBERSHIP && $customerId !== null && bccomp((string) ($plan->joining_fee ?? '0'), '0', 4) > 0
            && ! Membership::query()->where('customer_id', app(\App\Modules\Beauty\Customers\CustomerProfiles::class)->current($customerId))->exists()) {
            $price = bcadd($price, (string) $plan->joining_fee, 4);
        }
        $tax = $plan->vat_rate_id !== null ? Tax::query()->find((int) $plan->vat_rate_id) : null;
        if ($tax === null || bccomp((string) $tax->rate, '0', 4) <= 0) {
            return ['net' => $price, 'vat' => '0.0000', 'total' => $price, 'vat_account_id' => null];
        }
        $vat = bcadd($tax->amountOn($price), '0', 4);
        // ⓘ ভ্যাট দামের ভেতরে হলে মোট = দাম; বাইরে হলে মোট = দাম + ভ্যাট
        $total = $tax->is_inclusive ? $price : bcadd($price, $vat, 4);

        return ['net' => bcsub($total, $vat, 4), 'vat' => $vat, 'total' => $total,
            'vat_account_id' => $tax->account_id !== null ? (int) $tax->account_id : null];
    }

    public function issueHolding(string $kind, ?int $planId, int $customerId, int $branchId, string $net, CarbonImmutable $today, ?int $by): int
    {
        if ($kind === Holding::WALLET) {
            $wallet = Wallet::query()->where('customer_id', $customerId)->lockForUpdate()->first()
                ?? Wallet::query()->create(['customer_id' => $customerId, 'sold_branch_id' => $branchId, 'loaded' => '0', 'released' => '0', 'state' => Holding::ACTIVE]);
            $wallet->loaded = bcadd((string) $wallet->loaded, $net, 4);
            $wallet->save();

            return (int) $wallet->id;
        }

        if ($kind === Holding::PACKAGE) {
            $plan = PackagePlan::query()->findOrFail($planId);
            $lines = array_map('intval', (array) $plan->lines);

            return (int) Package::query()->create([
                'plan_id' => $plan->id, 'customer_id' => $customerId, 'sold_branch_id' => $branchId, 'price' => $net,
                'units_total' => array_sum($lines), 'units_left' => array_sum($lines), 'lines' => $lines, 'branches' => $plan->branches,
                // ⭐ প্রতি-সেশন মূল্য, বিক্রির দিনে — পরিকল্পনা পরে বদলালেও এই জিনিস বদলায় না ([[PlanBuilder::unitValues()]])
                'unit_values' => PlanBuilder::unitValues($plan->items, $net),
                'starts_on' => $today->toDateString(),
                'expires_on' => $plan->validity_days ? $today->addDays((int) $plan->validity_days)->toDateString() : null,
                'state' => Holding::ACTIVE, 'created_by' => $by,
            ])->id;
        }

        $plan = MembershipPlan::query()->findOrFail($planId);
        // ⛔ নতুন সদস্যপদ বসছে — গ্রাহকের খোলা নবায়ন-লিংক বাতিল, যাতে একই মেয়াদের টাকা দুবার না আসে (Tab2-এর review ১)
        app(\App\Modules\Beauty\Services\MembershipRenewals::class)->closeOpenLinks($customerId);

        return (int) Membership::query()->create([
            'plan_id' => $plan->id, 'customer_id' => $customerId, 'sold_branch_id' => $branchId, 'price' => $net,
            'starts_on' => $today->toDateString(),
            'ends_on' => $today->addMonthsNoOverflow(self::PERIOD_MONTHS[(string) $plan->period])->subDay()->toDateString(),
            'state' => Holding::ACTIVE, 'created_by' => $by,
            // ⭐ সুবিধা বিক্রির দিনের — পরিকল্পনা পরে বদলালেও এই সদস্যের মেয়াদে বদলায় না ([[\App\Modules\Beauty\Services\MembershipBenefits]])
            'benefits' => $plan->benefits, 'auto_renew' => (bool) ($plan->auto_renew ?? false),
        ])->id;
    }

    public function unitShare(Holding $holding, ?int $serviceId, ?int $productId = null): ?string
    {
        $key = self::lineKey($serviceId, $productId);
        if ($holding->kind !== Holding::PACKAGE || $key === null) {
            return null;
        }
        $values = Package::query()->whereKey($holding->id)->value('unit_values');
        $values = is_string($values) ? json_decode($values, true) : $values;
        $share = is_array($values) ? ($values[$key] ?? null) : null;

        return is_numeric($share) ? bcadd((string) $share, '0', 4) : null;
    }

    public function findSale(string $idempotencyKey): ?int
    {
        $id = PrepaidSale::query()->withoutGlobalScope('user-branch')->where('idempotency_key', $idempotencyKey)->value('holding_id');

        return $id === null ? null : (int) $id;
    }

    public function insertSale(Sale $sale): void
    {
        PrepaidSale::query()->create([
            'branch_id' => $sale->branchId, 'kind' => $sale->kind, 'plan_id' => $sale->planId, 'holding_id' => $sale->holdingId,
            'customer_id' => $sale->customerId, 'net' => $sale->net, 'vat' => $sale->vat, 'total' => $sale->total,
            'source_type' => $sale->sourceType, 'source_id' => $sale->sourceId, 'idempotency_key' => $sale->idempotencyKey,
            'voucher_id' => $sale->voucherId, 'created_by' => $sale->by,
        ]);
    }

    private function toHolding(string $kind, Model $row): Holding
    {
        $date = fn ($d) => $d === null ? null : CarbonImmutable::parse($d);

        return match ($kind) {
            Holding::PACKAGE => new Holding($kind, (int) $row->id, (int) $row->customer_id, (int) $row->sold_branch_id,
                bcadd((string) $row->price, '0', 4), bcadd((string) $row->released, '0', 4), (int) $row->units_total, (int) $row->units_left,
                (string) $row->state, $date($row->starts_on), $date($row->expires_on), 'PKG-'.$row->id),
            Holding::MEMBERSHIP => new Holding($kind, (int) $row->id, (int) $row->customer_id, (int) $row->sold_branch_id,
                bcadd((string) $row->price, '0', 4), bcadd((string) $row->released, '0', 4), 0, 0,
                (string) $row->state, $date($row->starts_on), $date($row->ends_on), 'MEM-'.$row->id),
            Holding::WALLET => new Holding($kind, (int) $row->id, (int) $row->customer_id, (int) $row->sold_branch_id,
                bcadd((string) $row->loaded, '0', 4), bcadd((string) $row->released, '0', 4), 0, 0,
                (string) $row->state, null, null, 'WAL-'.$row->id),
        };
    }
}
