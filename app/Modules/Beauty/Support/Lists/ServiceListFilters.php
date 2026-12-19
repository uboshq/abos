<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use App\Modules\Beauty\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Builder;

/** ⭐ সেবা-তালিকার ছাঁকনি আর সাজানো ([[ServiceController::index()]]) — ধরন, চালু/বন্ধ, অনলাইন, ক্লিনিক্যাল */
final class ServiceListFilters
{
    public const SORTS = ['code' => ['code', 'asc'], 'name_az' => ['name_en', 'asc'], 'name_za' => ['name_en', 'desc'], 'newest' => ['id', 'desc']];

    public static function set(): FilterSet
    {
        $bn = app()->getLocale() === 'bn';
        $cats = ServiceCategory::query()->orderBy('sort')->orderBy('name_en')->get()
            ->mapWithKeys(fn ($c) => [(string) $c->id => (string) ($bn && $c->name_bn ? $c->name_bn : $c->name_en)])->all();

        return Columns::set([
            Columns::is('category', __('beauty::list.filter.category'), 'category_id', $cats)?->look('violet', '◆'),
            BeautyFacets::active(),
            (new ChoiceFacet('flag', __('beauty::list.filter.flag'), [
                'online' => ['label' => __('beauty::master.service.online'), 'apply' => fn (Builder $q) => $q->where('online_bookable', true)],
                'clinical' => ['label' => __('beauty::master.service.clinical'), 'tone' => 'amber', 'apply' => fn (Builder $q) => $q->where('clinical', true)],
                'consent' => ['label' => __('beauty::master.service.consent'), 'apply' => fn (Builder $q) => $q->whereNotNull('consent_form_id')],
            ]))->look('sky', '⚑'),
        ]);
    }
}
