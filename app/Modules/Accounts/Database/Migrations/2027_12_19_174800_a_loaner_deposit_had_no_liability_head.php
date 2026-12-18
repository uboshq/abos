<?php

declare(strict_types=1);

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Database\Migrations\Migration;

/**
 * ⭐ সার্ভিসের ফাঁক ৪৯ (১৯ ডিসেম্বর ২০২৬) — ২১৫৬ গ্রাহকের জামানত সব কোম্পানির ছকে ([[StandardChart::CUSTOMER_DEPOSITS]])।
 *   ⛔ না বসালে পুরনো কোম্পানিতে জামানতসহ লোনার দেওয়া "খাত ভুল" বলে আটকাত (abos-64)। একই পথ — [[StandardChart::install()]],
 *   যা কেবল অনুপস্থিত খাত বসায় (`abos:sync-chart`-এর হুবহু কাজ)।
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
        // ⓘ খাত মোছা হয় না — দাখিলা থাকলে মুছলে খাতা ভাঙত; না থাকলে খাতটা নিরীহ
    }
};
