<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * CRM দ্বিতীয় ফাঁক ২ (২০ ডিসেম্বর ২০২৬): পড়ে থাকা ডিলের সতর্কতা (HubSpot deal rotting, SF Kanban alert) —
 * ধাপে কত দিন পর সতর্ক, আর পরের কাজ ঠিক না থাকলে সতর্ক; কাকে কবে জানানো হল তার খাতা ([[DealAlerts]])।
 *
 * ⓘ ফাঁক ১-এর দুই টেবিলেও বাইরের নাম (public_id) — সব নতুন টেবিলের নিয়ম।
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['crm_stage_rules', 'crm_stage_moves'] as $name) {
            if (! Schema::hasColumn($name, 'public_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->publicId();
                });
            }
            DB::table($name)->whereNull('public_id')->orderBy('id')->eachById(
                fn ($row) => DB::table($name)->where('id', $row->id)->update(['public_id' => (string) Str::uuid7()]),
            );
        }

        if (! Schema::hasTable('crm_stage_limits')) {
            Schema::create('crm_stage_limits', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmsl_co_fk')->cascadeOnDelete();
                $table->foreignId('stage_id')->constrained('sal_opportunity_stages', 'id', 'crmsl_st_fk')->cascadeOnDelete();
                $table->unsignedSmallInteger('stale_days')->default(0);
                $table->boolean('needs_next_step')->default(false);
                $table->timestamps();

                $table->unique(['company_id', 'stage_id'], 'crmsl_uq');
            });
        }

        if (! Schema::hasTable('crm_deal_alerts')) {
            Schema::create('crm_deal_alerts', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmda_co_fk')->cascadeOnDelete();
                $table->foreignId('opportunity_id')->constrained('sal_opportunities', 'id', 'crmda_op_fk')->cascadeOnDelete();
                $table->foreignId('stage_id')->nullable()->constrained('sal_opportunity_stages', 'id', 'crmda_st_fk')->nullOnDelete();
                $table->string('reason', 16);
                $table->unsignedInteger('days')->default(0);
                $table->foreignId('told_user_id')->nullable()->constrained('users', 'id', 'crmda_us_fk')->nullOnDelete();
                $table->date('alerted_on');
                $table->timestamps();

                $table->index(['company_id', 'opportunity_id', 'reason', 'alerted_on'], 'crmda_op_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_deal_alerts');
        Schema::dropIfExists('crm_stage_limits');
    }
};
