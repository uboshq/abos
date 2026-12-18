<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৯৮ — টেকনিশিয়ানের দক্ষতার সনদের মেয়াদ (json: দক্ষতা => শেষ দিন; [[Technician::skilledIn()]])।
 *   ⓘ মেয়াদ গেলে সেই দক্ষতা গোনা হয় না — নিজে কাজ দেওয়ায় আর বাছাইয়ের ✓-এ; খালি = মেয়াদ নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_technicians', 'skill_valid_until')) {
            return;
        }
        Schema::table('svc_technicians', function (Blueprint $table) {
            $table->json('skill_valid_until')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_technicians', 'skill_valid_until')) {
            return;
        }
        Schema::table('svc_technicians', function (Blueprint $table) {
            $table->dropColumn('skill_valid_until');
        });
    }
};
