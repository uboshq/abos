<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Reports\Filters;

use App\Core\Engines\Report\ModelFilterSource;
use App\Modules\MasterData\Models\Department;
use Illuminate\Database\Eloquent\Builder;

/** রিপোর্টের "বিভাগ" ছাঁকনি — এইচআর আর কাগজপত্রের রিপোর্ট (৩০ ডিসেম্বর ২০২৬); বিভাগ কোম্পানির, শাখার নয়। */
final class DepartmentFilter extends ModelFilterSource
{
    public function label(): string
    {
        return 'core.report.filters.department_id';
    }

    protected function query(): Builder
    {
        return Department::query()->orderBy('name_en');
    }
}
