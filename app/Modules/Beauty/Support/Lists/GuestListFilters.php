<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use Illuminate\Database\Eloquent\Builder;
use App\Core\Support\CompanyContext;
use Illuminate\Support\Facades\DB;

/** ⭐ বিউটির গ্রাহক-তালিকার ছাঁকনি আর সাজানো ([[CustomerController::index()]]) — নিজের শাখা, কতবার এলেন, কবে যোগ হলেন, চালু/বন্ধ */
final class GuestListFilters
{
    public const SORTS = ['newest' => ['customers.id', 'desc'], 'oldest' => ['customers.id', 'asc'], 'name_az' => ['customers.name_en', 'asc'], 'name_za' => ['customers.name_en', 'desc']];

    public static function set(): FilterSet
    {
        $visits = fn () => DB::table('bw_appointments')->where('bw_appointments.company_id', CompanyContext::id())->whereColumn('bw_appointments.customer_id', 'customers.id')->where('bw_appointments.state', BookingFlow::COMPLETED);

        return Columns::set([
            BeautyFacets::branch('customers.home_branch_id'),
            (new ChoiceFacet('visits', __('beauty::list.filter.visits'), [
                'never' => ['label' => __('beauty::list.visits.never'), 'tone' => 'amber', 'apply' => fn (Builder $q) => $q->whereNotExists($visits())],
                'came' => ['label' => __('beauty::list.visits.came'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->whereExists($visits())],
                'regular' => ['label' => __('beauty::list.visits.regular'), 'tone' => 'teal', 'apply' => fn (Builder $q) => $q->where($visits()->selectRaw('COUNT(*)'), '>=', 5)],
            ], multi: false))->look('violet', '★'),
            Columns::between(__('beauty::list.filter.joined'), 'customers.created_at'),
            BeautyFacets::active('customers.is_active'),
        ]);
    }
}
