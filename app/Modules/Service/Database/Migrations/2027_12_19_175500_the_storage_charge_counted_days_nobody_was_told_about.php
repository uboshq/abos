<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৫৫/৫৩ (abos-64-এর রিভিউ, ১৯ ডিসেম্বর ২০২৬)
 *   — রাখার খরচ গোনা শুরু হয় গ্রাহককে জানানোর দিন থেকে, জানানোর দিনের দরে ([[StorageFee::forJob()]]);
 *     ⛔ আগে সেটিং চালুর দিনেই পুরনো পড়ে থাকা যন্ত্রে পুরো খরচ বসত, অথচ গ্রাহক কিছু জানতেন না।
 *   — ৫২-র আগের আটকে থাকা কাজে "কবে থেকে" ছিল না, তাই SLA-র ঘড়ি থামত না: শেষ বদলের দিন বসানো (হিসাবের কাগজ নয়, কাজের খাতা)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'storage_noticed_at')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->timestamp('storage_noticed_at')->nullable();
                $table->decimal('storage_rate', 14, 4)->nullable();
            });
        }
        if (! Schema::hasColumn('svc_job_cards', 'storage_free_days')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->unsignedSmallInteger('storage_free_days')->nullable();
            });
        }
        if (Schema::hasColumn('svc_job_cards', 'hold_since')) {
            DB::table('svc_job_cards')->whereNotNull('hold_reason')->whereNull('hold_since')->update(['hold_since' => DB::raw('updated_at')]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'storage_noticed_at')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn(['storage_noticed_at', 'storage_rate', 'storage_free_days']);
        });
    }
};
