<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি B4 — গ্রাহক ধরে রাখা ([[\App\Core\Engines\Retention\RetentionEngine]]):
 * - bw_retention_sends — প্রতিটা তাগিদ চাবিতে একবারই (পাঠানো বা কেন বাদ), কোন SMS-সারি;
 * - bw_reviews — ভিজিটের পরে ১–৫ তারা আর মন্তব্য; লিংকের টোকেনের কেবল sha256;
 * - bw_services.rebook_days — "কত দিন পরে আবার আসবেন"; bw_customer_profiles.anniversary_on — বিবাহবার্ষিকী।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_retention_sends')) {
            Schema::create('bw_retention_sends', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwrs_company_fk')->cascadeOnDelete();
                $t->string('kind', 12);
                $t->string('nudge_key', 120);
                $t->unsignedBigInteger('customer_id');
                $t->string('outcome', 12);
                $t->unsignedBigInteger('sms_outbox_id')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwrs_user_fk')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['company_id', 'nudge_key'], 'bwrs_key_uq');
                $t->index(['company_id', 'kind', 'created_at'], 'bwrs_kind_idx');
                $t->index('customer_id', 'bwrs_customer_idx');
            });
        }

        if (! Schema::hasTable('bw_reviews')) {
            Schema::create('bw_reviews', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwrv_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwrv_branch_fk')->restrictOnDelete();
                $t->unsignedBigInteger('customer_id');
                $t->unsignedBigInteger('appointment_id');
                $t->char('token_hash', 64);
                $t->unsignedTinyInteger('rating')->nullable();
                $t->string('comment', 1000)->nullable();
                $t->timestamp('asked_at');
                $t->timestamp('answered_at')->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['company_id', 'appointment_id'], 'bwrv_appt_uq');
                $t->unique('token_hash', 'bwrv_token_uq');
                $t->index(['company_id', 'branch_id', 'answered_at'], 'bwrv_answered_idx');
                $t->index('customer_id', 'bwrv_customer_idx');
            });
        }

        if (Schema::hasTable('bw_services') && ! Schema::hasColumn('bw_services', 'rebook_days')) {
            Schema::table('bw_services', function (Blueprint $t): void {
                $t->unsignedSmallInteger('rebook_days')->nullable();
            });
        }

        if (Schema::hasTable('bw_customer_profiles') && ! Schema::hasColumn('bw_customer_profiles', 'anniversary_on')) {
            Schema::table('bw_customer_profiles', function (Blueprint $t): void {
                $t->date('anniversary_on')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_customer_profiles', 'anniversary_on')) {
            Schema::table('bw_customer_profiles', fn (Blueprint $t) => $t->dropColumn('anniversary_on'));
        }
        if (Schema::hasColumn('bw_services', 'rebook_days')) {
            Schema::table('bw_services', fn (Blueprint $t) => $t->dropColumn('rebook_days'));
        }
        Schema::dropIfExists('bw_reviews');
        Schema::dropIfExists('bw_retention_sends');
    }
};
