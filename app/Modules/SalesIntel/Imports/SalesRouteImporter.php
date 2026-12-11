<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Imports;

use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\SalesRoute;
use App\Modules\SalesIntel\Models\TeamMember;

/** রুট — পর্দা ২১; নিয়ম ফর্মের ([[SalesRouteController]]): চালু ডিস্ট্রিবিউটর, SR হলে চালু SR, বার ১–৭ */
final class SalesRouteImporter extends MasterImporter
{
    public static function label(): string
    {
        return 'sales_intel::import.kind.routes';
    }

    public static function columns(): array
    {
        return [
            'code' => ['label' => 'sales_intel::field.code', 'required' => true],
            'name' => ['label' => 'sales_intel::field.name', 'required' => true],
            'distributor' => ['label' => 'sales_intel::field.distributor', 'required' => true],
            'sr' => ['label' => 'sales_intel::import.col.sr', 'required' => false],
            'weekday' => ['label' => 'sales_intel::import.col.weekday', 'required' => false],
        ];
    }

    protected static function model(): string
    {
        return SalesRoute::class;
    }

    protected function checkRow(array $row): array
    {
        $long = self::tooLong($row, 'name', 255);
        $errors = $long === null ? [] : [$long];

        if (self::byCode(Distributor::class, self::cell($row, 'distributor')) === null) {
            $errors[] = __('sales_intel::import.no_distributor', ['code' => self::cell($row, 'distributor')]);
        }
        if (self::cell($row, 'sr') !== '' && self::sr($row) === null) {
            $errors[] = __('sales_intel::import.no_sr', ['code' => self::cell($row, 'sr')]);
        }
        $day = self::cell($row, 'weekday');
        if ($day !== '' && (! ctype_digit($day) || (int) $day < 1 || (int) $day > 7)) {
            $errors[] = __('sales_intel::import.bad_weekday');
        }

        return $errors;
    }

    protected function values(array $row): array
    {
        return self::filled([
            'name' => self::cell($row, 'name'),
            'distributor_id' => self::byCode(Distributor::class, self::cell($row, 'distributor'))?->getKey(),
            'sr_member_id' => self::sr($row)?->id,
            'weekday' => self::cell($row, 'weekday') === '' ? null : (int) self::cell($row, 'weekday'),
        ]);
    }

    /** @param  array<string, string>  $row */
    private static function sr(array $row): ?TeamMember
    {
        $code = self::cell($row, 'sr');

        return $code === '' ? null : TeamMember::query()->where('code', $code)->where('position', 'sr')->where('is_active', true)->first();
    }
}
