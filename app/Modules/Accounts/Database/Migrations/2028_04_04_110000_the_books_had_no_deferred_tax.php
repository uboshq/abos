<?php

declare(strict_types=1);

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Database\Migrations\Migration;

/**
 * IAS 12: the deferred tax accounts (1300, 2230, 3350, 5510) for companies already running.
 *
 * Installing the chart only adds what is missing, so running it again changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Company::query()->orderBy('id')->get() as $company) {
            CompanyContext::forCompany($company->id, fn () => app(StandardChart::class)->install());
        }
    }

    public function down(): void
    {
        // The accounts stay: removing one that has entries would break the books, and an unused one does no harm.
    }
};
