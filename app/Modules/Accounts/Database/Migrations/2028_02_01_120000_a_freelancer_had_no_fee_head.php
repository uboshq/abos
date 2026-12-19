<?php

declare(strict_types=1);

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Database\Migrations\Migration;

/**
 * ⭐ বিউটি (১৯ ডিসেম্বর ২০২৬) — ২১৫৯ ফ্রিল্যান্সারের প্রাপ্য আর ৫২২৯ ফ্রিল্যান্স পেশাজীবীর ফি সব কোম্পানির ছকে
 *   ([[StandardChart::FREELANCE_PAYABLE]], [[StandardChart::FREELANCE_FEES]]); ২১৫৮-এর একই পথ — install() কেবল অনুপস্থিত খাত বসায়।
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
