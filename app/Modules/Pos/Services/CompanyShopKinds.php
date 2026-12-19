<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Core\Contracts\ChoosesShopKinds;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Pos\Catalogue\KindCatalogue;
use App\Modules\Pos\Models\BusinessKind;
use App\Modules\Pos\Models\KindSetting;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ The company-level shop kinds, for the platform's business kind ([[\App\Core\Contracts\SetsUpABusinessKind]], 20 Dec 2026).
 * ⓘ Same rows the kinds page writes ([[\App\Modules\Pos\Http\Controllers\BusinessKindController]]): at the company level
 *   "off" is no row (nothing above it), "on" is a row with enabled. Branch and counter rows stay as their people set them.
 */
final class CompanyShopKinds implements ChoosesShopKinds
{
    public function on(Company $company): array
    {
        return CompanyContext::forCompany((int) $company->id, fn (): array => BusinessKind::query()
            ->whereIn('id', KindSetting::query()->whereNull('branch_id')->whereNull('cash_till_id')->where('enabled', true)->pluck('business_kind_id'))
            ->orderBy('sort')->pluck('key')->map(fn ($k): string => (string) $k)->unique()->values()->all());
    }

    public function known(Company $company, array $keys): array
    {
        $visible = BusinessKind::query()->visibleTo((int) $company->id)->where('is_active', true)->whereIn('key', $keys)
            ->pluck('key')->map(fn ($k): string => (string) $k)->all();

        return array_values(array_filter($keys, fn ($k): bool => in_array($k, $visible, true)));
    }

    public function names(array $keys): array
    {
        $out = [];
        foreach (KindCatalogue::KINDS as $kinds) {
            foreach ($kinds as $key => $name) {
                if (in_array($key, $keys, true)) {
                    $out[$key] = app()->getLocale() === 'bn' ? $name[0] : $name[1];
                }
            }
        }

        return array_merge(array_combine($keys, $keys), $out);
    }

    public function choose(Company $company, array $keys, ?int $by): int
    {
        $companyId = (int) $company->id;

        return CompanyContext::forCompany($companyId, fn (): int => DB::transaction(function () use ($companyId, $keys, $by): int {
            $changed = 0;
            foreach (BusinessKind::query()->visibleTo($companyId)->where('is_active', true)->get() as $kind) {
                $want = in_array((string) $kind->key, $keys, true);
                $where = ['company_id' => $companyId, 'branch_id' => null, 'cash_till_id' => null, 'business_kind_id' => (int) $kind->id];
                $row = KindSetting::query()->where($where)->first();

                if (! $want) {
                    if ($row !== null) {
                        $changed += $row->enabled ? 1 : 0;
                        $row->delete();
                    }

                    continue;
                }
                if ($row === null || ! $row->enabled) {
                    ($row ?? new KindSetting($where))->fill(['enabled' => true, 'updated_by' => $by])->save();
                    $changed++;
                }
            }

            return $changed;
        }));
    }
}
