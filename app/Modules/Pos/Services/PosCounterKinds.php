<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Core\Contracts\CounterKinds;
use App\Core\Support\CompanyContext;

/** ⭐ [[CounterKinds]]-এর বাস্তবায়ন — প্যাকের চালু ধরন থেকে ([[PackEngine::enabledKinds()]]); আগে বিক্রয়ের CounterFeatures-এ ছিল (fc20). */
final class PosCounterKinds implements CounterKinds
{
    public const PHARMACY_KIND = 'pharmacy';

    public function __construct(private readonly PackEngine $packs) {}

    public function isPharmacy(?int $branchId, ?int $tillId = null): bool
    {
        return $this->packs->enabledKinds(CompanyContext::id(), $branchId, $tillId)
            ->contains(fn ($kind): bool => $kind->key === self::PHARMACY_KIND || $kind->group_key === self::PHARMACY_KIND);
    }
}
