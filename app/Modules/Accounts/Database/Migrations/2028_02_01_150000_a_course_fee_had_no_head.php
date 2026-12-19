<?php

declare(strict_types=1);

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Database\Migrations\Migration;

/**
 * ⭐ বিউটি একাডেমি (১৯ ডিসেম্বর ২০২৬) — ২১৬১ আগাম পাওয়া কোর্স ফি আর ৪৩৮০ প্রশিক্ষণ ও কোর্স ফি সব কোম্পানির ছকে
 *   ([[StandardChart::COURSE_FEES_ADVANCE]], [[StandardChart::COURSE_FEES]]); ২১৫৮-এর একই পথ — install() কেবল অনুপস্থিত খাত বসায়।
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
