<?php

declare(strict_types=1);

namespace App\Core\ListFilter;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ সব তালিকায় সাজানো — বারের "সাজান" ঘর আর কলামের মাথায় চাপ, একই চাবি (মালিক, ২ জানুয়ারি ২০২৭: *"শর্টগুলা কিভাবে করে …
 *   প্রত্যেকটা তালিকাতে"*)।
 *
 * ⓘ যে তালিকা নিজে সাজানো দেয়নি, তার জন্য [[Standard::on()]] নিজের তারিখ আর টাকার কলাম থেকেই দেয় ([[offer()]])। চাবিগুলো `std_` দিয়ে শুরু,
 *   তাই পাতার নিজের "newest"-এর সাথে কখনো মেলে না।
 * ⓘ কলামের মাথার লিংক কেবল বারে যে সাজানো আছে তা-ই খোলে ([[link()]]) — বারে নেই এমন সাজানো মাথায় দেখালে চাপ দিয়ে কিছু হতো না।
 * ⛔ কলামের নাম কেবল কোড থেকে; ঠিকানার লেখা কলাম হয় না।
 */
final class HeaderSort
{
    private const OFFERED = 'list_sort.offered';

    private const SHOWN = 'list_sort.shown';

    /** কলামের চাবি => [বড়/নতুন আগের চাবিগুলো, ছোট/পুরনো আগের চাবিগুলো] — বারে যেটা আছে সেটাই */
    private const MONEY = [['std_high', 'amount_high', 'largest', 'amount'], ['std_low', 'amount_low']];

    private const DATE = [['std_newest', 'newest', 'recent', 'latest'], ['std_oldest', 'oldest']];

    private const MONEY_COLUMNS = ['amount', 'total', 'net', 'net_total', 'grand_total', 'balance'];

    private const DATE_COLUMNS = ['date', 'trx_date'];

    /**
     * তালিকার নিজের তারিখ আর টাকার কলাম থেকে সাজানো — বাছা থাকলে কোয়েরিতে বসে।
     *
     * @param  Builder<covariant Model>  $query
     */
    public static function offer(Builder $query, ?string $dates, ?string $money): void
    {
        $model = $query->getModel();
        $date = $dates ?? ($model->usesTimestamps() ? $model->getCreatedAtColumn() : null);
        $map = [];

        if ($date !== null) {
            $map += ['std_newest' => [$date, 'desc'], 'std_oldest' => [$date, 'asc']];
        }
        if ($money !== null) {
            $map += ['std_high' => [$money, 'desc'], 'std_low' => [$money, 'asc']];
        }

        request()->attributes->set(self::OFFERED, $map);
        $picked = request()->query('sort');

        if (is_string($picked) && isset($map[$picked])) {
            [$column, $direction] = $map[$picked];
            $query->reorder($model->qualifyColumn($column), $direction)->orderBy($model->getQualifiedKeyName(), $direction);
        }
    }

    /**
     * বারের "সাজান" ঘরে যা আঁকা হবে — পাতা নিজে দিলে সেটাই, নাহলে [[offer()]]-এর।
     *
     * @param  array<int|string, string>  $own
     * @return array<int|string, string>
     */
    public static function forBar(array $own): array
    {
        if ($own === []) {
            $words = ['std_newest' => 'newest', 'std_oldest' => 'oldest', 'std_high' => 'amount_high', 'std_low' => 'amount_low'];
            foreach (array_keys(request()->attributes->get(self::OFFERED, [])) as $key) {
                $own[$key] = (string) __('core.list_sort.'.$words[$key]);
            }
            if ($own !== []) {
                $own = ['' => (string) __('core.list_sort.usual')] + $own;
            }
        }

        request()->attributes->set(self::SHOWN, array_map(strval(...), array_keys($own)));

        return $own;
    }

    /**
     * কলামের মাথার লিংক — এই কলামে সাজানো না গেলে `null`।
     *
     * ⓘ প্রথম চাপে বড়/নতুন আগে, আবার চাপলে উল্টো। নাম আর কোড প্রথমে অ → হ।
     *
     * @param  list<string>  $keys  টেবিলের সব কলামের চাবি — টাকার কলাম দুইটা হলে কোনটার সাজানো বোঝা যায় না, তখন লিংক নেই
     * @return array{url: string, now: ?string}|null `now` — `descending`, `ascending`, বা এখন এই কলামে সাজানো নয়
     */
    public static function link(string $column, array $keys): ?array
    {
        $shown = request()->attributes->get(self::SHOWN, []);
        if ($shown === []) {
            return null;
        }

        $offered = request()->attributes->get(self::OFFERED, []);
        $std = in_array('std_newest', $shown, true) || in_array('std_high', $shown, true);

        if ($std) {
            $pair = match ($column) {
                $offered['std_newest'][0] ?? '' => ['std_newest', 'std_oldest'],
                $offered['std_high'][0] ?? '' => ['std_high', 'std_low'],
                'date' => ($offered['std_newest'][0] ?? null) === 'trx_date' ? ['std_newest', 'std_oldest'] : null,
                default => null,
            };
            $first = 'descending';
        } elseif (in_array($column, self::MONEY_COLUMNS, true) && count(array_intersect($keys, self::MONEY_COLUMNS)) === 1) {
            $pair = self::pair(self::MONEY, $shown);
            $first = 'descending';
        } elseif (in_array($column, self::DATE_COLUMNS, true)) {
            $pair = self::pair(self::DATE, $shown);
            $first = 'descending';
        } else {
            $pair = match (true) {
                $column === 'name' => self::pair([['name_az', 'name'], ['name_za']], $shown),
                in_array($column, ['code', 'document_no', 'customer', 'supplier'], true) => self::pair([[$column], []], $shown),
                default => null,
            };
            $first = 'ascending';
        }

        if ($pair === null) {
            return null;
        }

        $chosen = request()->query('sort');
        // ⓘ কিছু বাছা না থাকলে পাতার প্রথম সাজানোটাই চলছে
        $chosen = is_string($chosen) && $chosen !== '' ? $chosen : $shown[0];
        $at = array_search($chosen, $pair, true);
        $second = $first === 'descending' ? 'ascending' : 'descending';
        $next = $at === 0 && $pair[1] !== null ? $pair[1] : $pair[0];

        return [
            'url' => request()->fullUrlWithQuery(['sort' => $next, 'page' => null]),
            'now' => $at === false ? null : ($at === 0 ? $first : $second),
        ];
    }

    /**
     * @param  array{0: list<string>, 1: list<string>}  $names
     * @param  list<string>  $shown
     * @return array{0: string, 1: ?string}|null
     */
    private static function pair(array $names, array $shown): ?array
    {
        $first = array_values(array_intersect($names[0], $shown))[0] ?? null;

        return $first === null ? null : [$first, array_values(array_intersect($names[1], $shown))[0] ?? null];
    }
}
