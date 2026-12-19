<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\Company;

/**
 * ⭐ The counter's shop kinds (supershop, mobile phone, pharmacy …) a company has switched on, at the company level.
 *   The counter module carries it ([[\App\Modules\Pos\Services\CompanyShopKinds]]); without it nothing changes.
 */
interface ChoosesShopKinds
{
    /** @return list<string> kind keys on at the company level */
    public function on(Company $company): array;

    /** @return list<string> of $keys, the ones the company can see (unknown keys drop out) */
    public function known(Company $company, array $keys): array;

    /**
     * @param  list<string>  $keys
     * @return array<string, string> key => name in the reader's language (unknown keys show as they are)
     */
    public function names(array $keys): array;

    /**
     * Exactly these kinds on at the company level, every other company-level row off. Branch and counter rows are left alone.
     *
     * @param  list<string>  $keys
     * @return int rows changed
     */
    public function choose(Company $company, array $keys, ?int $by): int;
}
