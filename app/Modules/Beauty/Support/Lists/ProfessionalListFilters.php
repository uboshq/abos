<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use App\Modules\Beauty\Http\Controllers\Masters\ProfessionalController;
use App\Modules\Beauty\Http\Controllers\Masters\ServiceController;

/** ⭐ কর্মী-তালিকার ছাঁকনি আর সাজানো ([[ProfessionalController::index()]]) — শাখা, স্তর, চুক্তি, চালু/বন্ধ */
final class ProfessionalListFilters
{
    public const SORTS = ['name_az' => ['display_name', 'asc'], 'name_za' => ['display_name', 'desc'], 'newest' => ['id', 'desc']];

    public static function set(): FilterSet
    {
        return Columns::set([
            BeautyFacets::branch('home_branch_id'),
            BeautyFacets::choice('tier', 'tier', ServiceController::TIERS, 'beauty::calendar.tier.', '★'),
            BeautyFacets::choice('engagement', 'engagement', ProfessionalController::ENGAGEMENTS, 'beauty::master.engagement.', '◈'),
            BeautyFacets::active(),
        ]);
    }
}
