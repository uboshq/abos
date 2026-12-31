<?php

declare(strict_types=1);

namespace App\Modules\Sales\Reports\Filters;

use App\Core\Engines\Report\ModelFilterSource;
use App\Core\Support\CompanyContext;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * রিপোর্টের ছাঁকনি "বিল করেছেন" — কাগজ যিনি লিখেছেন (`created_by`): কাউন্টারের ক্যাশিয়ার বা অফিসের অপারেটর ([[ShopSalesReports]])।
 *
 * ⓘ বিক্রয়কর্মী ([[SalesmanFilter]]) আলাদা: তিনি গ্রাহকের দায়িত্বে, বিলটা তাঁর হাতে লেখা না-ও হতে পারে।
 * ⛔ এই কোম্পানির সদস্যের বাইরের নম্বর [[ReportFilters::resolve()]] ফেরায়।
 */
final class BillerFilter extends ModelFilterSource
{
    public function label(): string
    {
        return 'core.report.filters.biller_id';
    }

    protected function query(): Builder
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->orderBy('name');
    }

    protected function codeOf(Model $model): string
    {
        return (string) ($model->getAttribute('email') ?? '');
    }

    protected function nameOf(Model $model): string
    {
        return (string) $model->getAttribute('name');
    }
}
