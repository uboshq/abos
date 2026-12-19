<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Platform\BusinessKinds;
use App\Models\Company;
use App\Models\User;

/** ⓘ No admin module - the kinds are only written on the company, nothing else is set up ([[SetsUpABusinessKind]]). */
final class NoBusinessKindSetup implements SetsUpABusinessKind
{
    public function preview(Company $company, string|array $kind): array
    {
        $kinds = BusinessKinds::normalise($kind);
        $from = $company->businessKinds();

        return ['kind' => $kinds[0], 'kinds' => $kinds, 'from' => $from[0] ?? null, 'from_kinds' => $from, 'family' => 'shop',
            'modules_on' => [], 'modules_off' => [], 'pos_on' => [], 'pos_off' => [], 'seats' => ['now' => null, 'to' => null, 'source' => 'none'],
            'roles' => [], 'settings' => []];
    }

    public function apply(Company $company, string|array $kind, ?User $by): array
    {
        $kinds = BusinessKinds::normalise($kind);
        $company->forceFill(['business_type' => $kinds[0], 'business_kinds' => $kinds])->save();

        return $this->preview($company, $kinds);
    }
}
