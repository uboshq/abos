<?php

declare(strict_types=1);

namespace App\Modules\Production\Reports\Filters;

use App\Core\Engines\Report\ModelFilterSource;
use App\Modules\Production\Models\WorkCenter;
use Illuminate\Database\Eloquent\Builder;

/**
 * রিপোর্টের ছাঁকনি "কাজের জায়গা" — কাজের জায়গার সময়ের খাতার ([[\App\Modules\Production\Reports\ProductionReports::workCenterLog()]])।
 *
 * ⓘ আগে ছাঁকনিটার উৎস ছিল না, তাই ফোন বলত "এই ছাঁকনি কেবল ওয়েবে" ([[\Tests\Feature\Api\TheReportFiltersOnlyTheWebCouldAskTest]],
 *   int-24-এর লাল, ২৪ ডিসেম্বর ২০২৬)। এখন ওয়েবের বাছাই-ঘর আর ফোন এক তালিকা থেকে; বন্ধ জায়গাও থাকে, কারণ পুরনো খাতায় তার সময় আছে।
 * ⓘ দেয়াল মডেলের নিজের: কোম্পানি।
 */
final class WorkCenterFilter extends ModelFilterSource
{
    public function label(): string
    {
        return 'production::report.filter_work_center';
    }

    protected function query(): Builder
    {
        return WorkCenter::query()->orderBy('code');
    }
}
