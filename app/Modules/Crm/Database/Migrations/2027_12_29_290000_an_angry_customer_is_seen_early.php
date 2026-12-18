<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৬ — রাগ বাড়লে সতর্কতা ([[AngerWatch]])।
 *
 *  - crm_desk_settings: ক'দিনে কয়বার লিখলে "বারবার" (anger_repeat_count, anger_repeat_days), আর কোম্পানির শব্দ-তালিকা (anger_words)।
 *  - crm_ticket_escalations.reason: কোন নিয়মে, কোন শব্দে বা কয়বারে — সিঁড়ির একই খাতা, নতুন ধাপ anger_reopened, anger_repeat, anger_word।
 * ⓘ সব কলাম ঐচ্ছিক বা ডিফল্টসহ, ->after() নেই; আগে থাকলে ছোঁয়া হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crm_desk_settings')) {
            Schema::table('crm_desk_settings', function (Blueprint $table) {
                if (! Schema::hasColumn('crm_desk_settings', 'anger_repeat_count')) {
                    $table->unsignedSmallInteger('anger_repeat_count')->default(0); // ⓘ ০ = নিয়ম ঘুমায়, কোম্পানি চালু করে
                }
                if (! Schema::hasColumn('crm_desk_settings', 'anger_repeat_days')) {
                    $table->unsignedSmallInteger('anger_repeat_days')->default(2);
                }
                if (! Schema::hasColumn('crm_desk_settings', 'anger_words')) {
                    $table->text('anger_words')->nullable();
                }
            });
        }
        if (Schema::hasTable('crm_ticket_escalations') && ! Schema::hasColumn('crm_ticket_escalations', 'reason')) {
            Schema::table('crm_ticket_escalations', function (Blueprint $table) {
                $table->string('reason', 190)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('crm_ticket_escalations', 'reason')) {
            Schema::table('crm_ticket_escalations', fn (Blueprint $table) => $table->dropColumn('reason'));
        }
        foreach (['anger_repeat_count', 'anger_repeat_days', 'anger_words'] as $column) {
            if (Schema::hasColumn('crm_desk_settings', $column)) {
                Schema::table('crm_desk_settings', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
