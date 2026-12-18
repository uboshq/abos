<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫২ — টেকনিশিয়ানের দিনের লক্ষ্য (কয়টা কাজ মেরামত করে প্রস্তুত); বোর্ডে আজকের অর্জন পাশে।
 *   ⓘ খালি = লক্ষ্য নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_technicians', 'daily_target')) {
            Schema::table('svc_technicians', function (Blueprint $t) {
                $t->unsignedSmallInteger('daily_target')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_technicians', 'daily_target')) {
            Schema::table('svc_technicians', fn (Blueprint $t) => $t->dropColumn('daily_target'));
        }
    }
};
