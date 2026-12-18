<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১২০ — ঝুঁকির মেরামত (বোর্ডের কাজ, পানিতে ভেজা, পর্দা খোলা, ডেটা যাওয়া, আগে খোলা): কোটেশনের সাথে টিক,
 *   গ্রাহকের "হ্যাঁ"-তে সই বাধ্যতামূলক — দায়মুক্তির লেখা কোটেশনের কাগজে আর সম্মতির পর্দায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'risk_kinds')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->json('risk_kinds')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'risk_kinds')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->dropColumn('risk_kinds'));
        }
    }
};
