<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Reports\Filters;

use App\Core\Engines\Report\ModelFilterSource;
use App\Modules\SalesIntel\Models\TeamMember;
use Illuminate\Database\Eloquent\Builder;

/**
 * সেলস ইন্টেলিজেন্সের রিপোর্টের ছাঁকনি: SR — কেবল SR পদের মানুষ (এন্ট্রির `sr_member_id`) ([[\App\Core\Contracts\ReportFilterSource]])।
 * ⓘ সারাংশ রিপোর্টের অঙ্কে চাপলে এন্ট্রির তালিকা এই ছাঁকনিতে খোলে — ঘরের অঙ্ক আর তালিকার মোট এক ([[SalesIntelReports::entries()]])।
 * ⓘ দেয়াল মডেলের নিজের (কোম্পানি)।
 */
final class SrFilter extends ModelFilterSource
{
    public function label(): string
    {
        return 'sales_intel::report.filter_sr';
    }

    protected function query(): Builder
    {
        return TeamMember::query()->where('position', 'sr')->orderBy('code');
    }
}
