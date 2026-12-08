<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Imports;

use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;

/** ডিস্ট্রিবিউটর — পর্দা ২১; নিয়ম ফর্মের ([[DistributorController]]): টেরিটরি স্তরের চালু ঘর, বকেয়া আর সীমা শূন্য বা বেশি */
final class DistributorImporter extends MasterImporter
{
    public static function label(): string
    {
        return 'sales_intel::import.kind.distributors';
    }

    public static function columns(): array
    {
        return [
            'code' => ['label' => 'sales_intel::field.code', 'required' => true],
            'name' => ['label' => 'sales_intel::field.name', 'required' => true],
            'territory' => ['label' => 'sales_intel::import.col.territory', 'required' => true],
            'owner_name' => ['label' => 'sales_intel::import.col.owner_name', 'required' => false],
            'phone' => ['label' => 'sales_intel::field.phone', 'required' => false],
            'address' => ['label' => 'sales_intel::field.address', 'required' => false],
            'opening_due' => ['label' => 'sales_intel::import.col.opening_due', 'required' => false],
            'credit_limit' => ['label' => 'sales_intel::import.col.credit_limit', 'required' => false],
        ];
    }

    protected static function model(): string
    {
        return Distributor::class;
    }

    protected function checkRow(array $row): array
    {
        $errors = array_values(array_filter([
            self::tooLong($row, 'name', 255), self::tooLong($row, 'owner_name', 255), self::tooLong($row, 'phone', 20), self::tooLong($row, 'address', 1000),
        ]));

        if (self::territory($row) === null) {
            $errors[] = __('sales_intel::import.no_territory', ['code' => self::cell($row, 'territory')]);
        }
        foreach (['opening_due', 'credit_limit'] as $col) {
            if (self::cell($row, $col) !== '' && self::amount(self::cell($row, $col)) === null) {
                $errors[] = __('core.import.not_a_number', ['column' => $col]);
            }
        }

        return $errors;
    }

    protected function values(array $row): array
    {
        return self::filled([
            'name' => self::cell($row, 'name'),
            'territory_id' => self::territory($row)?->id,
            'owner_name' => self::cell($row, 'owner_name'),
            'phone' => self::cell($row, 'phone'),
            'address' => self::cell($row, 'address'),
            'opening_due' => self::amount(self::cell($row, 'opening_due')),
            'credit_limit' => self::amount(self::cell($row, 'credit_limit')),
        ]);
    }

    /** @param  array<string, string>  $row */
    private static function territory(array $row): ?GeoUnit
    {
        $code = self::cell($row, 'territory');

        return $code === '' ? null : GeoUnit::query()->where('code', $code)->where('level', 'territory')->where('is_active', true)->first();
    }
}
