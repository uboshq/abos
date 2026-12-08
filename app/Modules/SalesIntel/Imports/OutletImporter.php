<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Imports;

use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Models\SalesRoute;

/**
 * দোকান — পর্দা ২১ (নমুনার উদাহরণ); নিয়ম ফর্মের ([[OutletController]]):
 * ⛔ রুট দিলে সেটা এই দোকানের ডিস্ট্রিবিউটরেরই রুট — নমুনার "রুট ক রহমানের, কিন্তু ডিস্ট্রিবিউটর ঘরে D-0301"।
 */
final class OutletImporter extends MasterImporter
{
    public static function label(): string
    {
        return 'sales_intel::import.kind.outlets';
    }

    public static function columns(): array
    {
        return [
            'code' => ['label' => 'sales_intel::field.code', 'required' => true],
            'name' => ['label' => 'sales_intel::field.name', 'required' => true],
            'distributor' => ['label' => 'sales_intel::field.distributor', 'required' => true],
            'route' => ['label' => 'sales_intel::field.route', 'required' => false],
            'route_sequence' => ['label' => 'sales_intel::field.route_sequence', 'required' => false],
            'keeper_name' => ['label' => 'sales_intel::field.keeper_name', 'required' => false],
            'phone' => ['label' => 'sales_intel::field.phone', 'required' => false],
            'kind' => ['label' => 'sales_intel::field.kind', 'required' => false],
            'address' => ['label' => 'sales_intel::field.address', 'required' => false],
        ];
    }

    protected static function model(): string
    {
        return Outlet::class;
    }

    protected function checkRow(array $row): array
    {
        $errors = array_values(array_filter([
            self::tooLong($row, 'name', 255), self::tooLong($row, 'keeper_name', 255), self::tooLong($row, 'phone', 20), self::tooLong($row, 'address', 1000),
        ]));

        $distributor = self::byCode(Distributor::class, self::cell($row, 'distributor'));
        if ($distributor === null) {
            $errors[] = __('sales_intel::import.no_distributor', ['code' => self::cell($row, 'distributor')]);
        }

        if (self::cell($row, 'route') !== '') {
            $route = self::byCode(SalesRoute::class, self::cell($row, 'route'));
            if ($route === null) {
                $errors[] = __('sales_intel::import.no_route', ['code' => self::cell($row, 'route')]);
            } elseif ($distributor !== null && (int) $route->getAttribute('distributor_id') !== (int) $distributor->getKey()) {
                $errors[] = __('sales_intel::import.route_of_another', ['route' => self::cell($row, 'route'), 'distributor' => self::cell($row, 'distributor')]);
            }
        }

        $seq = self::cell($row, 'route_sequence');
        if ($seq !== '' && (! ctype_digit($seq) || (int) $seq < 1 || (int) $seq > 999)) {
            $errors[] = __('sales_intel::import.bad_sequence');
        }
        if (self::cell($row, 'kind') !== '' && ! in_array(self::cell($row, 'kind'), Outlet::KINDS, true)) {
            $errors[] = __('sales_intel::import.bad_kind', ['kinds' => implode(', ', Outlet::KINDS)]);
        }

        return $errors;
    }

    protected function values(array $row): array
    {
        $values = self::filled([
            'name' => self::cell($row, 'name'),
            'distributor_id' => self::byCode(Distributor::class, self::cell($row, 'distributor'))?->getKey(),
            'route_id' => self::byCode(SalesRoute::class, self::cell($row, 'route'))?->getKey(),
            'route_sequence' => self::cell($row, 'route_sequence') === '' ? null : (int) self::cell($row, 'route_sequence'),
            'keeper_name' => self::cell($row, 'keeper_name'),
            'phone' => self::cell($row, 'phone'),
            'kind' => self::cell($row, 'kind'),
            'address' => self::cell($row, 'address'),
        ]);

        // ⓘ নতুন দোকানে ধরন না দিলে ফর্মের একই ডিফল্ট
        return $values + (Outlet::query()->where('code', self::cell($row, 'code'))->exists() ? [] : ['kind' => 'grocery']);
    }
}
