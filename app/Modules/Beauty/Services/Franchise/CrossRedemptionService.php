<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Franchise;

use App\Modules\Beauty\Models\Franchise\CrossRedemption;
use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটি ফ্র্যাঞ্চাইজ — অন্য কোম্পানির দোকানে প্যাকেজ/গিফট/সদস্যপদ ব্যবহার (মালিকের পরিকল্পনা ৪.৩):
 *   দায় থাকে যে কোম্পানি বিক্রি করেছে তার কাছে (এই সারির company_id); যে দোকান সেবা দিল সে চুক্তির হারে পায়।
 *   হার: দুই কোম্পানির মধ্যের চালু চুক্তির royalty.redemption_percent (যেকোনো দিকে), না থাকলে সেটিং `beauty.franchise.redemption_percent` (শুরুতে ১০০)।
 *   মাস শেষে প্রতিটা জোড়ার এক বিবরণী — নম্বর বসে, সারিগুলো আর বদলায় না।
 */
final class CrossRedemptionService
{
    public function record(int $toCompanyId, ?int $toBranchId, string $kind, ?int $sourceId, ?string $reference, string $value, Carbon $at, ?int $by): CrossRedemption
    {
        if (! in_array($kind, CrossRedemption::KINDS, true) || bccomp($value, '0', 4) <= 0) {
            throw ValidationException::withMessages(['value' => __('beauty::franchise.v.bad_redemption')]);
        }
        if ($toCompanyId === (int) \App\Core\Support\CompanyContext::id()) {
            throw ValidationException::withMessages(['to_company_id' => __('beauty::franchise.v.same_company')]);
        }
        $rate = $this->rate($toCompanyId);
        $payable = bcadd(bcdiv(bcmul($value, $rate, 8), '100', 8), '0.00005', 4);

        return CrossRedemption::query()->create(['to_company_id' => $toCompanyId, 'to_branch_id' => $toBranchId, 'kind' => $kind, 'source_id' => $sourceId,
            'reference' => $reference, 'value' => $value, 'rate_percent' => $rate, 'payable' => $payable, 'period' => $at->format('Y-m'),
            'redeemed_at' => $at, 'created_by' => $by]);
    }

    public function rate(int $otherCompanyId): string
    {
        $me = (int) \App\Core\Support\CompanyContext::id();
        $agreement = FranchiseAgreement::acrossAllCompanies()->whereIn('state', ['signed', 'active'])
            ->where(fn ($q) => $q->where(fn ($a) => $a->where('company_id', $me)->where('franchisee_company_id', $otherCompanyId))
                ->orWhere(fn ($a) => $a->where('company_id', $otherCompanyId)->where('franchisee_company_id', $me)))
            ->orderByDesc('id')->first();
        $r = $agreement !== null ? (((array) $agreement->royalty)['redemption_percent'] ?? null) : null;
        $r = is_numeric($r) ? (string) $r : (string) app(\App\Core\Services\SettingsService::class)->get('beauty.franchise.redemption_percent', '100');

        return bccomp($r, '0', 4) < 0 || bccomp($r, '100', 4) > 0 ? '100' : $r;
    }

    /**
     * এক জোড়ার এক মাসের বিবরণী: নিষ্পত্তি না হওয়া সারিগুলোতে এক নম্বর আর সময় বসে।
     *
     * @return array{statement_no: string, rows: int, value: string, payable: string}
     */
    public function settle(int $toCompanyId, string $period): array
    {
        return DB::transaction(function () use ($toCompanyId, $period): array {
            $rows = CrossRedemption::query()->lockForUpdate()->where('to_company_id', $toCompanyId)->where('period', $period)->whereNull('settled_at')->get();
            if ($rows->isEmpty()) {
                throw ValidationException::withMessages(['period' => __('beauty::franchise.v.nothing_to_settle')]);
            }
            $no = 'XR-'.str_replace('-', '', $period).'-'.$toCompanyId.'-'.CrossRedemption::query()->where('period', $period)->whereNotNull('statement_no')->distinct()->count('statement_no');
            CrossRedemption::query()->whereKey($rows->pluck('id'))->update(['statement_no' => $no, 'settled_at' => now()]);

            return ['statement_no' => $no, 'rows' => $rows->count(),
                'value' => $rows->reduce(fn (string $s, CrossRedemption $r): string => bcadd($s, (string) $r->value, 4), '0'),
                'payable' => $rows->reduce(fn (string $s, CrossRedemption $r): string => bcadd($s, (string) $r->payable, 4), '0')];
        });
    }
}
