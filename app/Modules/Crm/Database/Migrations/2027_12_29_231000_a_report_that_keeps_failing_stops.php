<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৩, রিভিউ (abos-64) — নিজে-আসা রিপোর্ট পরপর ব্যর্থ হলে গোনা থাকে, তিনবারে থামে ([[ReportSubscriptions]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('crm_report_subscriptions') && ! Schema::hasColumn('crm_report_subscriptions', 'failures')) {
            Schema::table('crm_report_subscriptions', function (Blueprint $table): void {
                $table->unsignedTinyInteger('failures')->default(0)->after('stopped_because');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('crm_report_subscriptions', 'failures')) {
            Schema::table('crm_report_subscriptions', fn (Blueprint $table) => $table->dropColumn('failures'));
        }
    }
};
