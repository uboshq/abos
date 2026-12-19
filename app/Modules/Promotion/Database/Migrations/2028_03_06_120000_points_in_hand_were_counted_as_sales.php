<?php

declare(strict_types=1);

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Database\Migrations\Migration;

/**
 * ⭐ রিওয়ার্ড পয়েন্ট P2 (CO/মালিক, ২০ ডিসেম্বর ২০২৬) — ২১৬৩ পয়েন্টের দায় সব কোম্পানির ছকে
 *   ([[StandardChart::LOYALTY_POINTS_LIABILITY]])। আগের খাতগুলোর একই পথ: [[StandardChart::install()]] কেবল অনুপস্থিত খাত বসায়।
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
