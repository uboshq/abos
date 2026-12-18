<?php

declare(strict_types=1);

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Database\Migrations\Migration;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৯ (২০ ডিসেম্বর ২০২৬) — ২১৫৭ আগে কেনা সার্ভিস প্যাকেজের দায় সব কোম্পানির ছকে
 *   ([[StandardChart::SERVICE_PACKAGES]])। ৪৯-এর একই পথ: [[StandardChart::install()]] কেবল অনুপস্থিত খাত বসায়।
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
        // ⓘ খাত মোছা হয় না — দাখিলা থাকলে মুছলে খাতা ভাঙত
    }
};
