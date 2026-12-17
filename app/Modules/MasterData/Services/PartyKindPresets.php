<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Services;

use App\Core\Contracts\PresetsPartyKinds;
use App\Models\Company;
use App\Modules\MasterData\Support\PartyKinds;

/** ⓘ [[PresetsPartyKinds]]-এর বাস্তবায়ন — কাজটা [[PartyKinds::presetFor()]]-এর, এখানে কেবল চুক্তির দরজা। */
final class PartyKindPresets implements PresetsPartyKinds
{
    public function presetFor(Company $company, string $businessType): void
    {
        PartyKinds::presetFor($company, $businessType);
    }
}
