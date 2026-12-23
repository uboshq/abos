<?php

namespace App\Modules\Beauty\Support;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\DateRangeFacet;
use App\Core\Support\PhoneInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * ⭐ বিউটির তালিকার সাজানো আর তারিখের পরিসর — কন্ট্রোলারগুলোর ভাগের অংশ; প্যানেল [[BeautyListFilters]]-এ।
 */
final class BeautyLists
{
    /**
     * এক ঘরের মান ধরে ছাঁকা, গোনাসহ — `$labels` = [মান => লেখা]; `$apply` দিলে মানের নিজের শর্ত
     *
     * @param  array<string|int, string>  $labels
     * @param  (\Closure(Builder, string): mixed)|null  $apply
     */
    public static function choice(string $key, string $label, array $labels, string $column, string $tone = 'blue', string $icon = '●', ?\Closure $apply = null): ChoiceFacet
    {
        $options = [];
        foreach ($labels as $value => $text) {
            $v = (string) $value;
            $options[$v] = ['label' => (string) $text, 'apply' => $apply ? fn (Builder $q) => $apply($q, $v) : fn (Builder $q) => $q->where($column, $v)];
        }

        return (new ChoiceFacet($key, $label, $options))->look($tone, $icon);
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

    /**
     * সাজানো — প্রথমটা ডিফল্ট; অজানা মান নীরবে ডিফল্টে ফেরে ([[SortsLists]]-এর একই নিয়ম)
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

    /**
     * তালিকার কাগজে-লেখা সারি (কোয়েরি নয়) — তারিখের পরিসর পড়া, উল্টো হলে সোজা করা
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function range(Request $request): array
    {
        $day = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $from = $day($request->query('from'));
        $to = $day($request->query('to'));
        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }
}
