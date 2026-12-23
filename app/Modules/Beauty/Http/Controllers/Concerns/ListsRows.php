<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Concerns;

use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * ⭐ হিসাব করে বানানো সারির তালিকা (কর্পোরেট, নবায়ন, অফার, রিপোর্টের ভাগ) ABOS তালিকার ছাঁচে — খোঁজা, সাজানো, পাতা আর
 *   গোটা তালিকার সর্বমোট (মালিক, CO ২০ ডিসেম্বর ২০২৬: "ফিল্টারের বারটাও দেও নাই কোনো জায়গায়")।
 *
 * ⓘ সারিগুলো আগেই DB-র SUM/COUNT থেকে আসে (সংখ্যায় সীমিত); এখানে কেবল ছাঁকা, সাজানো আর ভাগ করা।
 * ⓘ সর্বমোট bcmath-এ, ছাঁকার পরের সব সারির — [[x-ui.table]]-এর `grand` আর [[x-ui.list-totals]] একই সংখ্যা দেখায়।
 */
trait ListsRows
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $searchIn  যে ঘরগুলোয় `q` খোঁজা হয়
     * @param  array<string, array{0: string, 1: 'asc'|'desc'}>  $sorts  চাবি => [ঘর, দিক]; প্রথমটা ডিফল্ট
     * @param  list<string>  $sum  সর্বমোটের ঘর
     * @return array{rows: LengthAwarePaginator<int, array<string, mixed>>, grand: array<string, string>, sort: string, q: string}
     */
    protected function rowsPage(array $rows, Request $request, array $searchIn = [], array $sorts = [], array $sum = [], string $pageName = 'page'): array
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        if ($q !== '' && $searchIn !== []) {
            $needle = mb_strtolower($q);
            $rows = array_values(array_filter($rows, function (array $row) use ($searchIn, $needle): bool {
                foreach ($searchIn as $field) {
                    if (str_contains(mb_strtolower((string) ($row[$field] ?? '')), $needle)) {
                        return true;
                    }
                }

                return false;
            }));
        }

        $sort = PhoneInput::text($request, 'sort', '');
        if (! isset($sorts[$sort])) {
            $sort = (string) (array_key_first($sorts) ?? '');
        }
        if ($sort !== '') {
            [$field, $dir] = $sorts[$sort];
            $sign = $dir === 'desc' ? -1 : 1;
            usort($rows, function (array $a, array $b) use ($field, $sign): int {
                $x = $a[$field] ?? null;
                $y = $b[$field] ?? null;
                if ($x instanceof \DateTimeInterface) {
                    $x = $x->format('Y-m-d H:i:s');
                }
                if ($y instanceof \DateTimeInterface) {
                    $y = $y->format('Y-m-d H:i:s');
                }

                return $sign * (is_numeric($x) && is_numeric($y)
                    ? bccomp((string) $x, (string) $y, 4)
                    : strcmp(mb_strtolower((string) $x), mb_strtolower((string) $y)));
            });
        }

        $grand = [];
        foreach ($sum as $key) {
            $grand[$key] = array_reduce($rows, fn (string $carry, array $row): string => bcadd($carry, (string) ($row[$key] ?? '0'), 4), '0');
        }

        $per = PerPage::of();
        $page = max(1, (int) LengthAwarePaginator::resolveCurrentPage($pageName));
        $paginator = new LengthAwarePaginator(array_slice($rows, ($page - 1) * $per, $per), count($rows), $per, $page,
            ['path' => $request->url(), 'query' => $request->query(), 'pageName' => $pageName]);

        return ['rows' => $paginator, 'grand' => $grand, 'sort' => $sort, 'q' => $q];
    }
}
