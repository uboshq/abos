<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Prepaid;

use App\Core\Engines\Prepaid\Contracts\PrepaidStore;
use App\Core\Engines\Prepaid\Holding;
use App\Core\Engines\Prepaid\UseLine;
use App\Core\Services\SettingsService;
use App\Modules\Beauty\Models\FamilyMember;
use App\Modules\Beauty\Models\Membership;
use App\Modules\Beauty\Models\Package;
use App\Modules\Beauty\Models\PrepaidUse;
use App\Modules\Beauty\Models\Wallet;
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

    public function covers(Holding $holding, ?int $serviceId): bool
    {
        return match ($holding->kind) {
            Holding::WALLET => true,
            Holding::PACKAGE => $serviceId !== null
                && (int) ((array) Package::query()->whereKey($holding->id)->value('lines'))[(string) $serviceId] > 0,
            default => false,
        };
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
            'service_id' => $line->serviceId, 'units' => $line->units, 'value' => $line->value,
            'source_type' => $line->sourceType, 'source_id' => $line->sourceId, 'reversal_of' => $line->reversalOf,
            'idempotency_key' => $line->idempotencyKey, 'voucher_id' => $line->voucherId, 'used_by' => $line->by, 'note' => $line->note,
        ]);

        // ⓘ ইঞ্জিন সারিটা আগেই তালা দিয়েছে (lockHolding), তাই জের বদল একই লেনদেনে নিরাপদ
        $row = $this->model($line->kind)::query()->lockForUpdate()->findOrFail($line->holdingId);
        $row->released = bcadd((string) $row->released, $line->value, 4);

        if ($line->kind === Holding::PACKAGE && $line->units !== 0) {
            $lines = (array) $row->lines;

            if ($line->serviceId !== null) {
                $lines[(string) $line->serviceId] = (int) ($lines[(string) $line->serviceId] ?? 0) - $line->units;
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
            'reversed' => PrepaidUse::query()->where('reversal_of', $use->id)->exists(),
            'source_type' => $use->source_type !== null ? (string) $use->source_type : null,
            'source_id' => $use->source_id !== null ? (int) $use->source_id : null,
        ];
    }

    public function addValue(string $kind, int $id, string $amount, ?string $sourceType, ?int $sourceId): void
    {
        $wallet = Wallet::query()->lockForUpdate()->findOrFail($id);
        $wallet->loaded = bcadd((string) $wallet->loaded, $amount, 4);
        $wallet->save();
    }

    public function dueToExpire(CarbonImmutable $today, int $limit): array
    {
        $day = $today->toDateString();
        $packages = Package::query()->where('state', Holding::ACTIVE)->whereNotNull('expires_on')->where('expires_on', '<', $day)
            ->orderBy('id')->limit($limit)->pluck('id')->map(fn ($id) => [Holding::PACKAGE, (int) $id]);
        $memberships = Membership::query()->where('state', Holding::ACTIVE)->where('ends_on', '<', $day)
            ->orderBy('id')->limit($limit)->pluck('id')->map(fn ($id) => [Holding::MEMBERSHIP, (int) $id]);

        return $packages->concat($memberships)->values()->all();
    }

    public function accruing(CarbonImmutable $today, int $limit): array
    {
        return Membership::query()->where('state', Holding::ACTIVE)->where('starts_on', '<=', $today->toDateString())
            ->whereColumn('released', '<', 'price')->orderBy('id')->limit($limit)->pluck('id')->map(fn ($id) => (int) $id)->all();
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
