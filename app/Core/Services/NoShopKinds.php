<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\ChoosesShopKinds;
use App\Models\Company;

/** ⓘ No counter module - no shop kinds to switch ([[ChoosesShopKinds]]). */
final class NoShopKinds implements ChoosesShopKinds
{
    public function on(Company $company): array
    {
        return [];
    }

    public function known(Company $company, array $keys): array
    {
        return [];
    }

    public function names(array $keys): array
    {
        return array_combine($keys, $keys);
    }

    public function choose(Company $company, array $keys, ?int $by): int
    {
        return 0;
    }
}
