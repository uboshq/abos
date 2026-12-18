<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৬২ — জমার সময় দাগ-ফাটল কোথায়: জায়গা (পর্দা, পেছন, ফ্রেম, ক্যামেরা, পোর্ট, বোতাম) × চিহ্ন
 *   (দাগ, টোল, ফাটা, নেই)। হাতে দেওয়ার সময় "আগে থেকেই ছিল" প্রমাণ — স্লিপে ছাপা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'condition_zones')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->json('condition_zones')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'condition_zones')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->dropColumn('condition_zones'));
        }
    }
};
