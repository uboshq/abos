<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;

/** The brand list's filters and sorts ([[\App\Modules\Beauty\Http\Controllers\Masters\BrandController::index()]]) - on/off only. */
final class BrandListFilters
{
    public const SORTS = ['name_az' => ['name_en', 'asc'], 'name_za' => ['name_en', 'desc'], 'newest' => ['id', 'desc']];

    public static function set(): FilterSet
    {
        return Columns::set([BeautyFacets::active()]);
    }
}
