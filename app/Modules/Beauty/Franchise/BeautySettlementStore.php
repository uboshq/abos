<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Franchise;

use App\Core\Engines\Settlement\Contracts\SettlementStore;
use App\Core\Engines\Settlement\RoyaltyTerms;
use App\Core\Services\SettingsService;
use App\Core\Support\DocumentStatus;
use App\Modules\Beauty\Models\Franchise\CrossRedemption;
use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use App\Modules\Beauty\Models\Franchise\RoyaltyRun;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Carbon\CarbonImmutable;

/**
 * ⭐ বিউটি — নিষ্পত্তি ইঞ্জিনের ডাটা-দরজা ([[SettlementEngine]]): চুক্তি, রয়্যালটি রান আর ক্রস-রিডেম্পশন bw_* টেবিলে;
 *   নিট বিক্রি বিক্রয়ের খাতা থেকে কেবল পড়া। হার কোম্পানির সেটিং `beauty.franchise.*` থেকে।
 */
final class BeautySettlementStore implements SettlementStore
{
    public function __construct(private readonly SettingsService $settings) {}

    public function rates(): array
    {
        return ['vat' => (string) $this->settings->get('beauty.franchise.vat_percent', '15'), 'wht' => (string) $this->settings->get('beauty.franchise.wht_percent', '10'),
            'bida_cap' => (string) $this->settings->get('beauty.franchise.bida_cap_percent', '6'), 'redemption' => (string) $this->settings->get('beauty.franchise.redemption_percent', '100')];
    }

    public function royaltyTerms(int $agreementId): RoyaltyTerms
    {
        $a = FranchiseAgreement::query()->with('parent')->findOrFail($agreementId);
        $r = (array) ($a->royalty ?? []);
        $tiers = [];
        foreach ((array) ($r['tiers'] ?? []) as $t) {
            if (is_array($t) && is_numeric($t['from'] ?? null) && is_numeric($t['percent'] ?? null)) {
                $tiers[] = ['from' => (string) $t['from'], 'percent' => (string) $t['percent']];
            }
        }
        $num = fn (mixed $v): string => is_numeric($v) ? (string) $v : '0';

        return new RoyaltyTerms(
            payerCompanyId: (int) $a->franchisee_company_id,
            mode: in_array($r['mode'] ?? 'percent', FranchiseAgreement::ROYALTY_MODES, true) ? (string) ($r['mode'] ?? 'percent') : 'percent',
            percent: $num($r['percent'] ?? null), fixed: $num($r['fixed'] ?? null), tiers: $tiers, minimum: $num($r['minimum'] ?? null),
            marketingPercent: $num($a->marketing_percent),
            managementFeePercent: $a->type === 'management' && $a->management_fee_percent !== null ? (string) $a->management_fee_percent : null,
            upstreamSharePercent: $a->parent?->master_share_percent !== null ? (string) $a->parent->master_share_percent : null,
            abroad: (bool) ($r['abroad'] ?? false),
            // শেষ বা বাতিল চুক্তির আগের মাসের হিসাব বাকি থাকতে পারে
            live: in_array($a->state, ['signed', 'active', 'ended', 'terminated'], true),
            startsOn: CarbonImmutable::parse($a->starts_on), endsOn: $a->ends_on !== null ? CarbonImmutable::parse($a->ends_on) : null,
        );
    }

    public function netSales(int $companyId, CarbonImmutable $from, CarbonImmutable $to): string
    {
        $sum = fn (string $model): string => (string) ($model::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereIn('status', DocumentStatus::POSTED)
            ->whereBetween('trx_date', [$from->toDateString(), $to->toDateString()])->selectRaw('COALESCE(SUM(total - tax), 0) as n')->value('n') ?? '0');

        return bcsub($sum(SalesInvoice::class), $sum(SalesReturn::class), 4);
    }

    public function lockRun(int $agreementId, string $period): ?array
    {
        $run = RoyaltyRun::query()->lockForUpdate()->where('agreement_id', $agreementId)->where('period', $period)->first(['id', 'state']);

        return $run === null ? null : ['id' => (int) $run->id, 'state' => (string) $run->state];
    }

    public function saveRun(int $agreementId, string $period, ?int $runId, array $figures, ?int $by): int
    {
        if ($runId !== null) {
            RoyaltyRun::query()->findOrFail($runId)->forceFill($figures)->save();

            return $runId;
        }

        return (int) RoyaltyRun::query()->create([...$figures, 'agreement_id' => $agreementId, 'period' => $period, 'state' => 'draft', 'created_by' => $by])->id;
    }

    public function lockRunById(int $runId): ?array
    {
        $run = RoyaltyRun::query()->lockForUpdate()->find($runId, ['id', 'state']);

        return $run === null ? null : ['id' => (int) $run->id, 'state' => (string) $run->state];
    }

    public function markRunApproved(int $runId, ?int $by): void
    {
        RoyaltyRun::query()->findOrFail($runId)->forceFill(['state' => 'approved', 'approved_by' => $by, 'approved_at' => now()])->save();
    }

    public function redemptionRate(int $companyId, int $otherCompanyId): ?string
    {
        $a = FranchiseAgreement::acrossAllCompanies()->whereIn('state', ['signed', 'active'])
            ->where(fn ($q) => $q->where(fn ($x) => $x->where('company_id', $companyId)->where('franchisee_company_id', $otherCompanyId))
                ->orWhere(fn ($x) => $x->where('company_id', $otherCompanyId)->where('franchisee_company_id', $companyId)))
            ->orderByDesc('id')->first();
        $r = $a !== null ? (((array) $a->royalty)['redemption_percent'] ?? null) : null;

        return is_numeric($r) ? (string) $r : null;
    }

    public function addRedemption(array $row, ?int $by): int
    {
        return (int) CrossRedemption::query()->create([...$row, 'created_by' => $by])->id;
    }

    public function lockOpenRedemptions(int $toCompanyId, string $period): array
    {
        return CrossRedemption::query()->lockForUpdate()->where('to_company_id', $toCompanyId)->where('period', $period)->whereNull('settled_at')
            ->get(['id', 'value', 'payable'])->map(fn (CrossRedemption $r): array => ['id' => (int) $r->id, 'value' => (string) $r->value, 'payable' => (string) $r->payable])->all();
    }

    public function nextStatementSerial(string $period): int
    {
        return CrossRedemption::query()->where('period', $period)->whereNotNull('statement_no')->distinct()->count('statement_no') + 1;
    }

    public function markSettled(array $ids, string $statementNo): void
    {
        CrossRedemption::query()->whereKey($ids)->update(['statement_no' => $statementNo, 'settled_at' => now()]);
    }
}
