<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use App\Modules\Beauty\Models\ConsentForm;
use Illuminate\Database\Eloquent\Builder;

/** ⭐ সম্মতির তালিকার ছাঁকনি আর সাজানো ([[ConsentController::index()]]) — দেওয়া/অপেক্ষায়, ফর্ম, পাঠানোর দিন, শাখা */
final class ConsentListFilters
{
    public const SORTS = ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']];

    public static function set(): FilterSet
    {
        return Columns::set([
            (new ChoiceFacet('signed', __('beauty::list.filter.state'), [
                'yes' => ['label' => __('beauty::foh.consent.signed'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->whereNotNull('signed_at')],
                'no' => ['label' => __('beauty::foh.consent.waiting'), 'tone' => 'amber', 'apply' => fn (Builder $q) => $q->whereNull('signed_at')],
            ], multi: false))->look('green', '●'),
            Columns::is('form', __('beauty::foh.consent.forms'), 'form_id', ConsentForm::query()->orderBy('name')->pluck('name', 'id')->all())?->look('violet', '◆'),
            Columns::between(__('beauty::list.filter.sent'), 'created_at', true, 'day_from', 'day_to'),
            BeautyFacets::branch('branch_id'),
        ]);
    }
}
