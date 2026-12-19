<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\Company;
use App\Models\User;

/**
 * ⭐ Business kind → modules, counter kinds, seats, roles, settings, all at once (owner's order, 20 Dec 2026; list:
 *   [[config/business_kinds.php]]). The admin module carries it ([[\App\Modules\SystemAdmin\Support\BusinessKindSetup]]).
 *
 * preview() changes nothing and lists exactly what apply() would change, so the platform can show it before a change of kind.
 *
 * @phpstan-type Changes array{kind: string, from: ?string, family: string,
 *   modules_on: list<string>, modules_off: list<string>, pos_on: list<string>, pos_off: list<string>,
 *   seats: array{now: ?int, to: ?int, source: string}, roles: list<string>, settings: array<string, array{from: mixed, to: mixed}>}
 */
interface SetsUpABusinessKind
{
    /** @return Changes */
    public function preview(Company $company, string $kind): array;

    /** @return Changes what was changed */
    public function apply(Company $company, string $kind, ?User $by): array;
}
