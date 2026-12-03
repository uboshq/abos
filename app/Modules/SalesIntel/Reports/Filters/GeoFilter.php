<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Reports\Filters;

use App\Core\Engines\Report\ModelFilterSource;
use App\Modules\SalesIntel\Models\GeoUnit;
use Illuminate\Database\Eloquent\Builder;

/**
 * সেলস ইন্টেলিজেন্সের রিপোর্টের ছাঁকনি: এলাকার গাছের যেকোনো ঘর — টেরিটরি, এলাকা, অঞ্চল বা বিভাগ; রিপোর্ট নিচের সব টেরিটরি ধরে ([[\App\Core\Contracts\ReportFilterSource]])।
 * ⓘ সারাংশ রিপোর্টের অঙ্কে চাপলে এন্ট্রির তালিকা এই ছাঁকনিতে খোলে — ঘরের অঙ্ক আর তালিকার মোট এক ([[SalesIntelReports::entries()]])।
 * ⓘ দেয়াল মডেলের নিজের (কোম্পানি)।
 */
final class GeoFilter extends ModelFilterSource
{
    public function label(): string
    {
        return 'sales_intel::report.filter_geo';
    }

    protected function query(): Builder
    {
        return GeoUnit::query()->orderBy('code');
    }
}
