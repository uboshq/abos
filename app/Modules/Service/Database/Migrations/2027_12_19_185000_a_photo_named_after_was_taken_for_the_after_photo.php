<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৮ (abos-64) — ভিজিটের ছবি ফাইলের নামে চেনা যেত (কাজের যেকোনো কাগজ "visit…-after-" নামে রাখলেই শর্ত পেরোত);
 *   এখন ভিজিট নিজেই নিজের ছবির কাগজ-নম্বর রাখে: {"before": [id…], "after": [id…]}।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_field_visits', 'photo_ids')) {
            return;
        }
        Schema::table('svc_field_visits', function (Blueprint $table) {
            $table->json('photo_ids')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'photo_ids')) {
            return;
        }
        Schema::table('svc_field_visits', function (Blueprint $table) {
            $table->dropColumn('photo_ids');
        });
    }
};
