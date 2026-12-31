<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Couriers;

/** ⓘ কুরিয়ারের পাঠানো জায়গার তালিকা → আমাদের আকার; নম্বর বা নাম ছাড়া সারি বাদ, নামে সাজানো */
final class Places
{
    /**
     * @param  array<mixed>  $rows
     * @return list<array{id: int, name: string}>
     */
    public static function list(array $rows, string $id, string $name, ?string $beside = null): array
    {
        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ! is_numeric($row[$id] ?? null) || ! is_string($row[$name] ?? null) || trim($row[$name]) === '') {
                continue;
            }

            $more = $beside !== null && is_string($row[$beside] ?? null) ? trim($row[$beside]) : '';
            $out[] = ['id' => (int) $row[$id], 'name' => mb_substr(trim($row[$name]).($more !== '' ? ' · '.$more : ''), 0, 120)];
        }

        usort($out, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }
}
