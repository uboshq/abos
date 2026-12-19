<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\SetsUpABusinessKind;
use App\Models\Company;
use App\Models\User;

/** ⓘ No admin module - the kind is only written on the company, nothing else is set up ([[SetsUpABusinessKind]]). */
final class NoBusinessKindSetup implements SetsUpABusinessKind
{
    public function preview(Company $company, string $kind): array
    {
        return ['kind' => $kind, 'from' => $company->business_type, 'family' => 'shop', 'modules_on' => [], 'modules_off' => [],
            'pos_on' => [], 'pos_off' => [], 'seats' => ['now' => null, 'to' => null, 'source' => 'none'], 'roles' => [], 'settings' => []];
    }

    public function apply(Company $company, string $kind, ?User $by): array
    {
        $company->forceFill(['business_type' => $kind])->save();

        return $this->preview($company, $kind);
    }
}
