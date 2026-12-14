<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্ল্যাটফর্ম ধাপ C/D (মালিক ১৫–১৬ ডিসেম্বর ২০২৬ "ওকে তো বললাম"):
 * ফিচার চালু-বন্ধ (কোম্পানি ধরে), দুইজনের সই (বড় কাজ অপেক্ষায়), legal hold, নিজস্ব ডোমেইন (DNS TXT যাচাই), SLA চুক্তি।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_features', function (Blueprint $table) {
            $table->id();
            $table->string('key', 48)->unique();
            $table->string('name', 191);
            $table->string('description', 500)->nullable();
            $table->boolean('default_on')->default(false);
            $table->timestamps();
        });

        Schema::create('platform_company_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platform_feature_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_on');
            $table->timestamps();
            $table->unique(['platform_feature_id', 'company_id'], 'pcf_feature_company_unique');
        });

        Schema::create('platform_pending_actions', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 24);                      // close · super_admin · export
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->json('payload');
            $table->string('reason', 500);
            $table->foreignId('asked_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10)->default('waiting')->index(); // waiting · done · refused
            $table->string('decision_note', 500)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('company_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('host', 191)->unique();
            $table->string('token', 64);
            $table->string('status', 10)->default('pending'); // pending · verified · failed
            $table->timestamp('verified_at')->nullable();
            $table->string('last_check', 191)->nullable();
            $table->timestamps();
        });

        Schema::create('platform_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('sla', 12)->default('standard');   // standard · priority · enterprise
            $table->unsignedSmallInteger('response_hours')->default(24);
            $table->decimal('uptime_percent', 5, 2)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('legal_hold_at')->nullable();
            $table->string('legal_hold_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn(['legal_hold_at', 'legal_hold_reason']));
        Schema::dropIfExists('platform_contracts');
        Schema::dropIfExists('company_domains');
        Schema::dropIfExists('platform_pending_actions');
        Schema::dropIfExists('platform_company_features');
        Schema::dropIfExists('platform_features');
    }
};
