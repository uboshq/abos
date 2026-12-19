<?php

declare(strict_types=1);

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Database\Migrations\Migration;

/**
 * ⭐ ফ্র্যাঞ্চাইজের রয়্যালটির আন্তঃকোম্পানি চালান (১৯ ডিসেম্বর ২০২৬) — ৪৩৯০ রয়্যালটি আয়, ২১৬২ মার্কেটিং ফান্ড, ৫২৩০ রয়্যালটি খরচ,
 *   ৫২৩১ মার্কেটিং চাঁদা সব কোম্পানির ছকে ([[StandardChart::FRANCHISE_ROYALTY_INCOME]]); install() কেবল অনুপস্থিত খাত বসায়।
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
