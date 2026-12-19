<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Franchise;

use App\Core\Engines\Settlement\Contracts\SettlementStore;
use App\Core\Engines\Settlement\RoyaltyTerms;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Beauty\Models\Franchise\CrossRedemption;
use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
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

    /**
     * ফ্র্যাঞ্চাইজরের খাতায় ডেবিট ১১৮০ (পাওনা, কাটা কর বাদে) + ১১৩৫ (কাটা কর) / ক্রেডিট ৪৩৯০ + ২১৬২ + ২১২০;
     * ফ্র্যাঞ্চাইজির খাতায় ([[CompanyContext::forCompany()]]) ডেবিট ৫২৩০ + ৫২৩১ + ১১৩৯ / ক্রেডিট ১১৮০ + ২১২১। তারিখ মাসের শেষ দিন।
     * ⓘ ভেতরের ভুল (অর্থবছর নেই ইত্যাদি) ফ্র্যাঞ্চাইজির নাম জুড়ে ফেরে — কোন খাতায় দেখতে হবে তা লেখা থাকে।
     */
    public function postRoyaltyInvoice(int $runId, ?int $by): array
    {
        /** @var RoyaltyRun $run */
        $run = RoyaltyRun::query()->with('agreement')->findOrFail($runId);
        $agreement = $run->agreement;
        $date = \Carbon\CarbonImmutable::createFromFormat('!Y-m', (string) $run->period)->endOfMonth()->toDateString();
        $vouchers = app(VoucherService::class);
        $narration = __('beauty::franchise.rs.narration', ['no' => (string) $agreement->document_no, 'period' => (string) $run->period]);
        $line = fn (string $code, string $debit, string $credit): array => ['account_id' => (int) StandardChart::accountFor($code)->id,
            'debit' => $debit, 'credit' => $credit, 'narration' => $narration];
        $keep = fn (array $lines): array => array_values(array_filter($lines, fn (array $l): bool => bccomp($l['debit'], '0', 4) !== 0 || bccomp($l['credit'], '0', 4) !== 0));
        [$royalty, $marketing, $vat, $wht, $due] = [(string) $run->royalty, (string) $run->marketing, (string) $run->vat, (string) $run->wht, (string) $run->total_due];

        $ours = $vouchers->post($vouchers->create(['type' => Voucher::JOURNAL, 'trx_date' => $date, 'narration' => $narration, 'branch_id' => null], $keep([
            $line(StandardChart::INTER_COMPANY, $due, '0'),
            $line(StandardChart::ADVANCE_INCOME_TAX, $wht, '0'),
            $line(StandardChart::FRANCHISE_ROYALTY_INCOME, '0', $royalty),
            $line(StandardChart::FRANCHISE_MARKETING_FUND, '0', $marketing),
            $line(StandardChart::VAT_PAYABLE, '0', $vat),
        ])));

        $franchisee = \App\Models\Company::query()->withoutGlobalScopes()->findOrFail((int) $agreement->franchisee_company_id);
        try {
            $theirs = CompanyContext::forCompany((int) $franchisee->id, function () use ($vouchers, $date, $narration, $line, $keep, $royalty, $marketing, $vat, $wht, $due) {
                app(StandardChart::class)->install();

                return $vouchers->post($vouchers->create(['type' => Voucher::JOURNAL, 'trx_date' => $date, 'narration' => $narration, 'branch_id' => null], $keep([
                    $line(StandardChart::FRANCHISE_ROYALTY_EXPENSE, $royalty, '0'),
                    $line(StandardChart::FRANCHISE_MARKETING_LEVY, $marketing, '0'),
                    $line(StandardChart::INPUT_VAT_RECOVERABLE, $vat, '0'),
                    $line(StandardChart::INTER_COMPANY, '0', $due),
                    $line(StandardChart::TAX_DEDUCTED_AT_SOURCE, '0', $wht),
                ])));
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['period' => array_map(fn (string $m): string => $franchisee->name().': '.$m, \Illuminate\Support\Arr::flatten($e->errors()))]);
        }

        $refs = ['ours' => (int) $ours->id, 'theirs' => (int) $theirs->id];

        // ⓘ ওপরের স্তরের ভাগ (মাস্টার → হেড-অফিস, মূল চুক্তির master_share_percent): এই রানের কোম্পানি (মাস্টার) খরচ আর পাওনা,
        //   মূল চুক্তির ফ্র্যাঞ্চাইজর (হেড-অফিস) আয় আর পাবে — দুই খাতা মেলে (Tab2-এর review, CO ১৯ ডিসেম্বর)
        $share = (string) $run->master_share;
        $parent = $agreement->parent_agreement_id !== null ? FranchiseAgreement::acrossAllCompanies()->find((int) $agreement->parent_agreement_id) : null;
        if ($parent !== null && bccomp($share, '0', 4) > 0 && (int) $parent->company_id !== (int) $agreement->company_id) {
            $upNarration = __('beauty::franchise.rs.master_narration', ['no' => (string) $agreement->document_no, 'period' => (string) $run->period]);
            $up = fn (string $code, string $debit, string $credit): array => [...$line($code, $debit, $credit), 'narration' => $upNarration];
            $refs['master'] = (int) $vouchers->post($vouchers->create(['type' => Voucher::JOURNAL, 'trx_date' => $date, 'narration' => $upNarration, 'branch_id' => null], [
                $up(StandardChart::FRANCHISE_ROYALTY_EXPENSE, $share, '0'),
                $up(StandardChart::INTER_COMPANY, '0', $share),
            ]))->id;
            $headOffice = \App\Models\Company::query()->withoutGlobalScopes()->findOrFail((int) $parent->company_id);
            try {
                $refs['head_office'] = (int) CompanyContext::forCompany((int) $headOffice->id, function () use ($vouchers, $date, $upNarration, $up, $share) {
                    app(StandardChart::class)->install();

                    return $vouchers->post($vouchers->create(['type' => Voucher::JOURNAL, 'trx_date' => $date, 'narration' => $upNarration, 'branch_id' => null], [
                        $up(StandardChart::INTER_COMPANY, $share, '0'),
                        $up(StandardChart::FRANCHISE_ROYALTY_INCOME, '0', $share),
                    ]));
                })->id;
            } catch (\Illuminate\Validation\ValidationException $e) {
                throw \Illuminate\Validation\ValidationException::withMessages(['period' => array_map(fn (string $m): string => $headOffice->name().': '.$m, \Illuminate\Support\Arr::flatten($e->errors()))]);
            }
        }

        return $refs;
    }

    public function markRunInvoiced(int $runId, array $refs): void
    {
        RoyaltyRun::query()->findOrFail($runId)->forceFill(['state' => 'invoiced', 'franchisor_voucher_id' => $refs['ours'],
            'franchisee_voucher_id' => $refs['theirs'], 'master_voucher_id' => $refs['master'] ?? null, 'head_office_voucher_id' => $refs['head_office'] ?? null,
            'invoiced_at' => now()])->save();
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

    public function inNetwork(int $companyId, int $otherCompanyId): bool
    {
        $live = fn () => FranchiseAgreement::acrossAllCompanies()->whereIn('state', ['signed', 'active']);
        if ($live()->where(fn ($q) => $q->where(fn ($x) => $x->where('company_id', $companyId)->where('franchisee_company_id', $otherCompanyId))
            ->orWhere(fn ($x) => $x->where('company_id', $otherCompanyId)->where('franchisee_company_id', $companyId)))->exists()) {
            return true;
        }
        $franchisors = fn (int $c) => $live()->where('franchisee_company_id', $c)->pluck('company_id')->map(fn ($id): int => (int) $id)->all();

        return array_intersect($franchisors($companyId), $franchisors($otherCompanyId)) !== [];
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
