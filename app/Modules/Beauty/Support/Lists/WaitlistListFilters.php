<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\Engines\Waitlist\WaitlistEngine;
use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use Illuminate\Database\Eloquent\Builder;

/**
 * ⭐ অপেক্ষার তালিকার ছাঁকনি আর সাজানো ([[WaitlistController::index()]]) — অবস্থা (আগে থেকে "অপেক্ষায়"), চাওয়া দিন, সেবা, কর্মী।
 */
final class WaitlistListFilters
{
    public const SORTS = ['oldest' => ['created_at', 'asc'], 'newest' => ['created_at', 'desc']];

    public static function set(string $tz): FilterSet
    {
        $bn = app()->getLocale() === 'bn';
        $state = fn (array $states) => fn (Builder $q) => $q->whereIn('state', $states);

        return Columns::set([
            (new ChoiceFacet('wstate', __('beauty::list.filter.state'), [
                'open' => ['label' => __('beauty::foh.waitlist.waiting'), 'tone' => 'amber', 'apply' => $state([WaitlistEngine::WAITING, WaitlistEngine::NOTIFIED])],
                'booked' => ['label' => __('beauty::foh.waitlist.state_is.booked'), 'tone' => 'green', 'apply' => $state([WaitlistEngine::BOOKED])],
                'cancelled' => ['label' => __('beauty::foh.waitlist.state_is.cancelled'), 'tone' => 'slate', 'apply' => $state([WaitlistEngine::CANCELLED])],
                'all' => ['label' => __('beauty::foh.waitlist.all'), 'apply' => fn (Builder $q) => $q],
            ], multi: false, default: 'open'))->look('amber', '●'),
            BeautyFacets::localDates('wanted_from', __('beauty::list.filter.wanted'), $tz),
            Columns::is('service', __('beauty::list.filter.service'), 'service_id', Service::query()->where('active', true)->orderBy('name_en')->get()
                ->mapWithKeys(fn ($s) => [(string) $s->id => (string) ($bn && $s->name_bn ? $s->name_bn : $s->name_en)])->all())?->look('violet', '◆'),
            Columns::is('pro', __('beauty::list.filter.pro'), 'professional_id', Professional::query()->where('active', true)->orderBy('display_name')
                ->pluck('display_name', 'id')->all())?->look('teal', '★'),
        ]);
    }
}
