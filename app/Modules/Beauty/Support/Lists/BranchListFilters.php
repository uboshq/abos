<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support\Lists;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\FilterSet;
use Illuminate\Database\Eloquent\Builder;
use App\Core\Support\CompanyContext;
use Illuminate\Support\Facades\DB;

/** ⭐ শাখার প্রোফাইল-তালিকার ছাঁকনি আর সাজানো ([[BranchProfileController::index()]]) — প্রোফাইল আছে/নেই, শুধু নারী, চালু/বন্ধ */
final class BranchListFilters
{
    public const SORTS = ['code' => ['code', 'asc'], 'name_az' => ['name_en', 'asc'], 'name_za' => ['name_en', 'desc'], 'newest' => ['id', 'desc']];

    public static function set(): FilterSet
    {
        $profile = fn () => DB::table('bw_branch_profiles')->where('bw_branch_profiles.company_id', CompanyContext::id())->whereColumn('bw_branch_profiles.branch_id', 'branches.id');

        return Columns::set([
            (new ChoiceFacet('profile', __('beauty::list.filter.profile'), [
                'set' => ['label' => __('beauty::list.profile.set'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->whereExists($profile())],
                'unset' => ['label' => __('beauty::master.branch.not_set'), 'tone' => 'amber', 'apply' => fn (Builder $q) => $q->whereNotExists($profile())],
                'female' => ['label' => __('beauty::master.branch.female_only'), 'apply' => fn (Builder $q) => $q->whereExists($profile()->where('female_only', true))],
            ], multi: false))->look('violet', '◆'),
            BeautyFacets::active('is_active'),
        ]);
    }
}
