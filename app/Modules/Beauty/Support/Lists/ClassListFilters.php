<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use App\Modules\Beauty\Models\ClassSession;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use Illuminate\Database\Eloquent\Builder;

/** ⭐ ক্লাসের তালিকার ছাঁকনি আর সাজানো ([[ClassController::index()]]) — আসছে/গেছে/বাতিল (আগে থেকে "আসছে"), দিন, সেবা, শিক্ষক */
final class ClassListFilters
{
    public const SORTS = ['oldest' => ['starts_at', 'asc'], 'newest' => ['starts_at', 'desc']];

    public static function set(string $tz): FilterSet
    {
        $bn = app()->getLocale() === 'bn';
        $now = fn () => now()->utc()->toDateTimeString();

        return Columns::set([
            (new ChoiceFacet('when', __('beauty::list.filter.when'), [
                'coming' => ['label' => __('beauty::list.when.coming'), 'tone' => 'green',
                    'apply' => fn (Builder $q) => $q->where('state', ClassSession::OPEN)->where('ends_at', '>=', $now())],
                'past' => ['label' => __('beauty::list.when.past'), 'tone' => 'slate',
                    'apply' => fn (Builder $q) => $q->where('state', ClassSession::OPEN)->where('ends_at', '<', $now())],
                'cancelled' => ['label' => __('beauty::list.when.cancelled'), 'tone' => 'red', 'apply' => fn (Builder $q) => $q->where('state', ClassSession::CANCELLED)],
                'all' => ['label' => __('beauty::list.when.all'), 'apply' => fn (Builder $q) => $q],
            ], multi: false, default: 'coming'))->look('green', '●'),
            BeautyFacets::localDates('starts_at', __('beauty::list.filter.day'), $tz),
            Columns::is('service', __('beauty::list.filter.service'), 'service_id', Service::query()->orderBy('name_en')->get()
                ->mapWithKeys(fn ($s) => [(string) $s->id => (string) ($bn && $s->name_bn ? $s->name_bn : $s->name_en)])->all())?->look('violet', '◆'),
            Columns::is('pro', __('beauty::list.filter.teacher'), 'professional_id', Professional::query()->orderBy('display_name')->pluck('display_name', 'id')->all())?->look('teal', '★'),
        ]);
    }
}
