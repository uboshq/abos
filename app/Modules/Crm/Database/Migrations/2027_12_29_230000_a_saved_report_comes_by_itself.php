<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৩ — রাখা রিপোর্ট নিজে থেকে আসে (SF report subscriptions, HubSpot scheduled reports, Dynamics report subscriptions)।
 *
 * ⓘ প্রত্যেকে নিজে নেন, নিজের জন্য — রিপোর্ট চলে তাঁর নিজের দেখার দেয়ালে, তাই অন্যের দেখার জিনিস কখনো তাঁর কাছে যায় না।
 * ⓘ খবর যায় বিজ্ঞপ্তির একই পথে ([[NotificationService]]) — ঘণ্টি, আর তাঁর বেছে রাখা মাধ্যম; আলাদা মেইলের পথ নেই।
 * ⓘ দেখা হারালে (রিপোর্ট আর ভাগ করা নেই, চাবি নেই, মানুষ বন্ধ) নিজে থেকে থামে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_report_subscriptions')) {
            Schema::create('crm_report_subscriptions', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('report_id')->constrained('crm_saved_reports', 'id', 'crmrs_rep_fk')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users', 'id', 'crmrs_us_fk')->cascadeOnDelete();
                $table->string('frequency', 10);
                $table->unsignedTinyInteger('weekday')->nullable();
                $table->unsignedTinyInteger('monthday')->nullable();
                $table->unsignedTinyInteger('hour')->default(8);
                $table->boolean('is_active')->default(true);
                $table->date('last_sent_on')->nullable();
                $table->unsignedInteger('last_count')->nullable();
                $table->decimal('last_total', 18, 2)->nullable();
                $table->string('stopped_because', 40)->nullable();
                $table->timestamps();

                $table->unique(['report_id', 'user_id'], 'crmrs_one_uq');
                $table->index(['company_id', 'is_active'], 'crmrs_due_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_report_subscriptions');
    }
};
