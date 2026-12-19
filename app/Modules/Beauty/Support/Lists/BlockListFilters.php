<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use App\Modules\Beauty\Models\Professional;
use Illuminate\Database\Eloquent\Builder;

/** ⭐ কর্মীর ব্লক-সময়ের তালিকার ছাঁকনি আর সাজানো ([[ProfessionalBlockController::index()]]) — আসছে/গেছে (আগে থেকে "আসছে"), দিন, কর্মী */
final class BlockListFilters
{
    public const SORTS = ['oldest' => ['starts_at', 'asc'], 'newest' => ['starts_at', 'desc']];

    public static function set(string $tz): FilterSet
    {
        $now = fn () => now()->utc()->toDateTimeString();

        return Columns::set([
            (new ChoiceFacet('when', __('beauty::list.filter.when'), [
                'coming' => ['label' => __('beauty::list.when.coming'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->where('ends_at', '>=', $now())],
                'past' => ['label' => __('beauty::list.when.past'), 'tone' => 'slate', 'apply' => fn (Builder $q) => $q->where('ends_at', '<', $now())],
                'all' => ['label' => __('beauty::list.when.all'), 'apply' => fn (Builder $q) => $q],
            ], multi: false, default: 'coming'))->look('green', '●'),
            BeautyFacets::localDates('starts_at', __('beauty::list.filter.day'), $tz),
            Columns::is('pro', __('beauty::list.filter.pro'), 'professional_id', Professional::query()->orderBy('display_name')->pluck('display_name', 'id')->all())?->look('teal', '★'),
        ]);
    }
}
