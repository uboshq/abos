<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use App\Modules\Beauty\Models\ResourceType;

/** ⭐ চেয়ার/রুম/যন্ত্রের তালিকার ছাঁকনি আর সাজানো ([[ResourceController::index()]]) — শাখা, ধরন, চালু/বন্ধ */
final class ResourceListFilters
{
    public const SORTS = ['name_az' => ['name', 'asc'], 'name_za' => ['name', 'desc'], 'newest' => ['id', 'desc']];

    public static function set(): FilterSet
    {
        $types = ResourceType::query()->orderBy('kind')->orderBy('name')->get()
            ->mapWithKeys(fn ($t) => [(string) $t->id => $t->name.' · '.__('beauty::master.kind.'.$t->kind)])->all();

        return Columns::set([
            BeautyFacets::branch('branch_id'),
            Columns::is('type', __('beauty::list.filter.type'), 'type_id', $types)?->look('violet', '◆'),
            BeautyFacets::active(),
        ]);
    }
}
