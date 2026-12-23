<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Support;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\DateRangeFacet;
use App\Core\Support\PhoneInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * ⭐ রেস্টুরেন্টের তালিকার ভাগের অংশ — গোনা ছাঁকনির ঘর, তারিখের পরিসর, সাজানো (ABOS-এর এক ছাঁচ: [[FilterSet]], [[Panel::of()]]);
 * CO, ১৯ ডিসেম্বর ২০২৬: রেস্টুরেন্টের পর্দা বিউটির মতো নিয়মে।
 */
final class RestaurantLists
{
    /**
     * এক ঘরের মান ধরে ছাঁকা, গোনাসহ — `$labels` = [মান => লেখা]; `$apply` দিলে মানের নিজের শর্ত
     *
     * @param  array<string|int, string>  $labels
     * @param  (\Closure(Builder, string): mixed)|null  $apply
     */
    public static function choice(string $key, string $label, array $labels, string $column, string $tone = 'blue', string $icon = '●', ?\Closure $apply = null, ?string $default = null): ChoiceFacet
    {
        $options = [];
        foreach ($labels as $value => $text) {
            $v = (string) $value;
            $options[$v] = ['label' => (string) $text, 'apply' => $apply ? fn (Builder $q) => $apply($q, $v) : fn (Builder $q) => $q->where($column, $v)];
        }

        return (new ChoiceFacet($key, $label, $options, default: $default))->look($tone, $icon);
    }

    /** তারিখের পরিসর — `from`/`to`; শেষ দিনটা পুরোটা ধরে (তারিখ আর সময়, দুই ঘরেই খাটে) */
    public static function dates(string $column, string $label): DateRangeFacet
    {
        return (new DateRangeFacet('date', $label, function (Builder $q, ?string $from, ?string $to) use ($column): void {
            if ($from !== null) {
                $q->where($column, '>=', $from);
            }
            if ($to !== null) {
                $q->where($column, '<', CarbonImmutable::parse($to)->addDay()->toDateString());
            }
        }, fromKey: 'from', toKey: 'to'))->look('sky', '📅')->onTheBar();
    }

    /** হ্যাঁ/না — চালু, পাওয়া যায় ইত্যাদি */
    public static function yesNo(string $key, string $label, string $column): ChoiceFacet
    {
        return self::choice($key, $label, ['1' => __('restaurant::lists.yes'), '0' => __('restaurant::lists.no')], $column, 'green', '✓',
            fn (Builder $q, string $v) => $q->where($column, $v === '1'));
    }

    /**
     * সাজানো — প্রথমটা ডিফল্ট; অজানা মান নীরবে ডিফল্টে ফেরে
     *
     * @param  array<string, callable(Builder): mixed>  $sorts
     */
    public static function sort(Builder $query, Request $request, array $sorts): string
    {
        $chosen = PhoneInput::text($request, 'sort', '');
        if (! array_key_exists($chosen, $sorts)) {
            $chosen = (string) array_key_first($sorts);
        }
        $sorts[$chosen]($query);

        return $chosen;
    }

    /** @param  list<string>  $keys  @return array<string, string>  সাজানোর ঘরের নাম, `restaurant::lists.sort.*` থেকে */
    public static function sorts(array $keys): array
    {
        return collect($keys)->mapWithKeys(fn (string $k) => [$k => __('restaurant::lists.sort.'.$k)])->all();
    }
}
