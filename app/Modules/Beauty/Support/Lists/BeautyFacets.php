<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\DateRangeFacet;
use App\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * ⭐ বিউটির তালিকাগুলোর সাধারণ ছাঁকনি (মালিকের আদেশ, 19 ডিসেম্বর 2026: "আমাদের নিয়মে ফিল্টারের বারটাও দেও নাই কোনো জায়গায়")।
 * ⓘ প্রতিটা তালিকার নিজের ছাঁকনি-শ্রেণি ([[ServiceListFilters]] ইত্যাদি) এখান থেকে টুকরো নেয় — চালু/বন্ধ, শাখা, তারিখ।
 *
 * ⛔ কলামের নাম কেবল কোড থেকে; ঠিকানার লেখা কলাম হয় না।
 */
final class BeautyFacets
{
    /** চালু/বন্ধ — একটাই বাছা যায় */
    public static function active(string $column = 'active'): ChoiceFacet
    {
        return (new ChoiceFacet('state', __('beauty::list.filter.state'), [
            'on' => ['label' => __('beauty::list.state.on'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->where($column, true)],
            'off' => ['label' => __('beauty::list.state.off'), 'tone' => 'slate', 'apply' => fn (Builder $q) => $q->where($column, false)],
        ], multi: false))->look('green', '●');
    }

    /** শাখা — কোম্পানির শাখাগুলো (BelongsToCompany ছাঁকে) */
    public static function branch(string $column): ?ChoiceFacet
    {
        $options = Branch::query()->orderBy('id')->get()->mapWithKeys(fn (Branch $b) => [(string) $b->id => (string) $b->name()])->all();

        return Columns::is('branch', __('beauty::list.filter.branch'), $column, $options)?->look('teal', '◈');
    }

    /** এক কলামের বাছাই — নাম অনুবাদ থেকে */
    public static function choice(string $key, string $column, array $values, string $langPrefix, string $icon = '●'): ?ChoiceFacet
    {
        $options = [];
        foreach ($values as $v) {
            $options[(string) $v] = (string) __($langPrefix.$v);
        }

        return Columns::is($key, __('beauty::list.filter.'.$key), $column, $options)?->look('violet', $icon);
    }

    /**
     * ⛔ বিউটির সময়-কলাম UTC দেয়াল-ঘড়ি — শাখার দিনের শুরু/শেষ UTC-তে বদলে ছাঁকে; নইলে রাতের বুকিং পাশের দিনে পড়ত (6 ঘণ্টার ভুল)।
     */
    public static function localDates(string $column, string $label, string $tz): DateRangeFacet
    {
        $utc = fn (string $day, bool $end) => CarbonImmutable::parse($day.($end ? ' 23:59:59' : ' 00:00:00'), $tz)->utc()->format('Y-m-d H:i:s');

        return (new DateRangeFacet('date', $label, function (Builder $q, ?string $start, ?string $end) use ($column, $utc): void {
            $q->when($start !== null, fn (Builder $w) => $w->where($column, '>=', $utc((string) $start, false)))
                ->when($end !== null, fn (Builder $w) => $w->where($column, '<=', $utc((string) $end, true)));
        }, fromKey: 'day_from', toKey: 'day_to'))->look('sky', '📅')->onTheBar();
    }
}
