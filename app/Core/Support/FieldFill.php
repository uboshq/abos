<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

/**
 * ⭐ ঘর কতটা ভরা — রেকর্ডের পূর্ণতা (CRM চতুর্থ ফাঁক ২৫; HubSpot data quality, Dynamics data completeness)। ইঞ্জিন একটাই:
 *   লিড (বিক্রয়, [[LeadFacts::quality()]]), গ্রাহক আর কন্টাক্ট (CRM, [[DataQuality]]) সবাই এটা দিয়েই মাপে।
 *
 * ⓘ ভরা = NULL নয় আর ফাঁকা লেখা নয়। গোনা একটা কোয়েরিতে (SUM CASE), তালিকা সবচেয়ে কম-ভরা আগে — দেখার দেয়াল ডাকার
 *   কোয়েরিরই, এখানে কিছু খোলে না।
 * ⛔ ঘরের নাম কেবল ডাকার কোডের বাঁধা তালিকা থেকে — মানুষের লেখা কখনো কোয়েরিতে যায় না (নামের ছাঁকনি তবু রাখা)।
 */
final class FieldFill
{
    /**
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query  দেয়াল-সহ কোয়েরি
     * @param  list<string>  $fields  মাপার ঘর
     * @param  list<string>  $show  তালিকায় দেখানোর ঘর (id ছাড়া)
     * @return array{total: int, average: ?int, fill: array<string, ?int>, rows: LengthAwarePaginator}
     */
    public static function of(Builder $query, array $fields, array $show, int $perPage = 25, string $pageName = 'page'): array
    {
        $table = $query->getModel()->getTable();
        foreach ([...$fields, ...$show] as $f) {
            if (preg_match('/^[a-z_][a-z0-9_]*$/', $f) !== 1) {
                throw new InvalidArgumentException('Bad field name.');
            }
        }
        $filled = fn (string $f): string => "(CASE WHEN {$table}.{$f} IS NOT NULL AND TRIM({$table}.{$f}) <> '' THEN 1 ELSE 0 END)";

        $sums = (clone $query)->toBase()->selectRaw('COUNT(*) as n'.implode('', array_map(fn ($f) => ", SUM({$filled($f)}) as f_{$f}", $fields)))->first();
        $total = (int) ($sums->n ?? 0);
        $fill = [];
        $cells = 0;
        foreach ($fields as $f) {
            $count = (int) ($sums->{'f_'.$f} ?? 0);
            $cells += $count;
            $fill[$f] = $total === 0 ? null : intdiv(100 * $count + intdiv($total, 2), $total);
        }
        $all = $total * count($fields);
        $average = $all === 0 ? null : intdiv(100 * $cells + intdiv($all, 2), $all);

        $score = implode(' + ', array_map($filled, $fields));
        $page = (clone $query)->select(array_map(fn ($c) => $table.'.'.$c, array_values(array_unique(['id', ...$show, ...$fields]))))
            ->selectRaw("({$score}) as filled_count")
            ->orderBy('filled_count')->orderBy($table.'.id')
            ->paginate($perPage, ['*'], $pageName);
        $page->setCollection($page->getCollection()->map(function ($row) use ($fields, $show) {
            $missing = array_values(array_filter($fields, fn ($f) => $row->{$f} === null || trim((string) $row->{$f}) === ''));
            $out = ['id' => (int) $row->id, 'missing' => $missing, 'score' => count($fields) === 0 ? 100 : intdiv(100 * (count($fields) - count($missing)) + intdiv(count($fields), 2), count($fields))];
            foreach ($show as $s) {
                $out[$s] = $row->{$s} !== null ? (string) $row->{$s} : null;
            }

            return $out;
        }));

        return ['total' => $total, 'average' => $average, 'fill' => $fill, 'rows' => $page];
    }
}
