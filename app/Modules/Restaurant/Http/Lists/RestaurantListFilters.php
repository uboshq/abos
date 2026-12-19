<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Lists;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Services\RestaurantBranch;
use Illuminate\Database\Eloquent\Builder;

/**
 * The filter bar and sort keys of the two Restaurant set-up lists (CO, 19 Dec 2026: house rules for
 * "Tables and floor" and "Menu management") - [[TableController::index()]], [[MenuCardController::index()]].
 */
final class RestaurantListFilters
{
    /** Default = the floor order (area, then the hand-set order, then the table code). */
    public const TABLE_SORTS = [
        'code' => [['area', 'asc'], ['sort', 'asc'], ['code', 'asc']],
        'newest' => ['id', 'desc'],
        'oldest' => ['id', 'asc'],
    ];

    public const CARD_SORTS = [
        'code' => [['sort', 'asc'], ['code', 'asc']],
        'name_az' => ['name_en', 'asc'],
        'name_za' => ['name_en', 'desc'],
        'newest' => ['id', 'desc'],
    ];

    /** Dishes of one card - the card's own order (section, then hand-set order). */
    public const ITEM_SORTS = [
        'code' => [['section', 'asc'], ['sort', 'asc']],
        'newest' => ['id', 'desc'],
    ];

    /** @param  list<string>  $sections  the sections already used on the card */
    public static function cardItems(array $sections): FilterSet
    {
        return Columns::set([
            Columns::is('section', __('restaurant::cards.section'), 'section', array_combine($sections, $sections) ?: [])?->look('teal', '▦'),
            (new ChoiceFacet('available', __('restaurant::cards.available'), [
                'on' => ['label' => __('restaurant::cards.available'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->where('is_available', true)],
                'off' => ['label' => __('restaurant::cards.mark_sold_out'), 'tone' => 'red', 'apply' => fn (Builder $q) => $q->where('is_available', false)],
            ], multi: false))->look('green', '●'),
        ]);
    }

    /** @param  list<string>  $areas  the areas already used in the branch */
    public static function tables(array $areas): FilterSet
    {
        $shapes = [];
        foreach (DiningTable::SHAPES as $s) {
            $shapes[$s] = (string) __('restaurant::tables.shape_'.$s);
        }

        return Columns::set([
            Columns::is('area', __('restaurant::tables.area'), 'area', array_combine($areas, $areas) ?: [])?->look('teal', '◈'),
            Columns::is('shape', __('restaurant::tables.shape'), 'shape', $shapes)?->look('violet', '◆'),
            self::inUse(),
        ]);
    }

    public static function cards(): FilterSet
    {
        $channels = [];
        foreach (MenuCard::CHANNELS as $c) {
            $channels[$c] = (string) __('restaurant::cards.channel_'.$c);
        }
        $branches = RestaurantBranch::reachable()->mapWithKeys(fn ($b) => [(string) $b->id => (string) $b->name()])->all();

        return Columns::set([
            Columns::is('channel', __('restaurant::cards.channel'), 'channel', $channels)?->look('violet', '◆'),
            Columns::is('branch', __('restaurant::cards.branch'), 'branch_id', $branches)?->look('teal', '◈'),
            self::inUse(),
        ]);
    }

    private static function inUse(): ChoiceFacet
    {
        return (new ChoiceFacet('state', __('restaurant::tables.active'), [
            'on' => ['label' => __('restaurant::tables.in_use'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->where('is_active', true)],
            'off' => ['label' => __('restaurant::tables.not_in_use'), 'tone' => 'slate', 'apply' => fn (Builder $q) => $q->where('is_active', false)],
        ], multi: false))->look('green', '●');
    }
}
