<?php

declare(strict_types=1);

namespace App\Modules\Hr\Reports\Filters;

use App\Core\Engines\Report\ModelFilterSource;
use App\Models\User;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\BranchReach;
use Illuminate\Database\Eloquent\Builder;

/**
 * রিপোর্টের "কর্মী" ছাঁকনি — হাজিরা, বেতনশিট, ছুটির জের, ভবিষ্য তহবিল (৩০ ডিসেম্বর ২০২৬)।
 * ⛔ দেয়াল HR-এর পর্দার একই ([[BranchReach::employees()]]) — নাগালের বাইরের শাখার কর্মীর নাম বাছাইয়েও নয়।
 */
final class EmployeeFilter extends ModelFilterSource
{
    public function label(): string
    {
        return 'core.report.filters.employee_id';
    }

    protected function query(): Builder
    {
        $user = auth()->user();

        return app(BranchReach::class)->employees(Employee::query(), $user instanceof User ? $user : null)->orderBy('code');
    }
}
