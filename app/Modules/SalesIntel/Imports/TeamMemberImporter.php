<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Imports;

use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TeamMember;

/**
 * বিক্রয় দল — পর্দা ২১; নিয়ম ফর্মের ([[TeamMemberController]]): পদ জানা, "কার অধীনে" তাঁর চেয়ে উঁচু পদের ([[TeamMember::mayReportTo()]])।
 * ⓘ "কার অধীনে" একই ফাইলের আগের সারিও হতে পারে — তাই উপরের পদগুলো আগে লিখলে একবারেই পুরো দল আসে।
 * ⓘ ব্যবহারকারীর সাথে জোড়া (লগইন) আমদানিতে নয় — সেটা পর্দায়, একজন একজন করে, কারণ সেটা কারও প্রবেশাধিকার।
 */
final class TeamMemberImporter extends MasterImporter
{
    public static function label(): string
    {
        return 'sales_intel::import.kind.team';
    }

    public static function columns(): array
    {
        return [
            'code' => ['label' => 'sales_intel::field.code', 'required' => true],
            'name' => ['label' => 'sales_intel::field.name', 'required' => true],
            'position' => ['label' => 'sales_intel::import.col.position', 'required' => true],
            'reports_to' => ['label' => 'sales_intel::import.col.reports_to', 'required' => false],
            'area' => ['label' => 'sales_intel::import.col.area', 'required' => false],
            'phone' => ['label' => 'sales_intel::field.phone', 'required' => false],
        ];
    }

    protected static function model(): string
    {
        return TeamMember::class;
    }

    protected function checkRow(array $row): array
    {
        $errors = array_values(array_filter([self::tooLong($row, 'name', 255), self::tooLong($row, 'phone', 20)]));
        $position = self::cell($row, 'position');

        if (! isset(TeamMember::RANKS[$position])) {
            return [...$errors, __('sales_intel::import.bad_position', ['positions' => implode(', ', array_keys(TeamMember::RANKS))])];
        }

        $bossCode = self::cell($row, 'reports_to');
        $boss = null;
        if ($bossCode !== '') {
            $boss = self::byCode(TeamMember::class, $bossCode)
                ?? (isset($this->seen[$bossCode]) ? new TeamMember(['position' => self::cell($this->seen[$bossCode], 'position')]) : null);
            if ($boss === null) {
                return [...$errors, __('sales_intel::import.no_boss', ['code' => $bossCode])];
            }
        }
        if (! TeamMember::mayReportTo($position, $boss instanceof TeamMember ? $boss : null)) {
            $errors[] = __('sales_intel::team.boss_must_be_higher');
        }
        // ⛔ পর্দার একই দেয়াল — নিজের বা নিজের নিচের কারও অধীনে নয় (চক্র হলে দলের গাছ ভাঙে)
        $me = TeamMember::query()->where('code', self::cell($row, 'code'))->first();
        if ($me !== null && $boss instanceof TeamMember && $boss->exists) {
            for ($up = $boss, $hops = 0; $up !== null && $hops < 20; $up = $up->reports_to_id ? TeamMember::query()->find($up->reports_to_id) : null, $hops++) {
                if ((int) $up->id === (int) $me->id) {
                    $errors[] = __('sales_intel::team.not_under_own_report');
                    break;
                }
            }
        }
        if (self::cell($row, 'area') !== '' && self::area($row) === null) {
            $errors[] = __('sales_intel::import.no_area', ['code' => self::cell($row, 'area')]);
        }

        return $errors;
    }

    protected function values(array $row): array
    {
        return self::filled([
            'name' => self::cell($row, 'name'),
            'position' => self::cell($row, 'position'),
            'reports_to_id' => self::byCode(TeamMember::class, self::cell($row, 'reports_to'))?->getKey(),
            'geo_unit_id' => self::area($row)?->id,
            'phone' => self::cell($row, 'phone'),
        ]);
    }

    /** @param  array<string, string>  $row */
    private static function area(array $row): ?GeoUnit
    {
        $code = self::cell($row, 'area');

        return $code === '' ? null : GeoUnit::query()->where('code', $code)->first();
    }
}
