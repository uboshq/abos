<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM ধাপ C2 (১৬ ডিসেম্বর ২০২৬): লিড কতটা তৈরি, তা বলার ঘর (NEXUS crm_leads থেকে)।
 *
 * ⓘ বাজেট আছে কি, সিদ্ধান্ত নেন কি, দরকার আছে কি, কত দিনে কিনবেন (BANT), আশা করা অঙ্ক, মেইল —
 * আর এগুলো থেকে কোম্পানির নিয়মে গোনা স্কোর, আর কোন বণ্টনের নিয়ম লিডটা কাউকে দিল।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sal_leads', 'email')) {
            Schema::table('sal_leads', function (Blueprint $table) {
                $table->string('email', 200)->nullable()->after('phone');
                $table->decimal('expected_value', 18, 4)->nullable()->after('source');
                $table->boolean('has_budget')->default(false)->after('expected_value');
                $table->boolean('is_decision_maker')->default(false)->after('has_budget');
                $table->boolean('has_need')->default(false)->after('is_decision_maker');
                $table->unsignedSmallInteger('buying_within_days')->nullable()->after('has_need');
                $table->integer('score')->default(0)->after('buying_within_days');
                $table->unsignedBigInteger('assigned_by_rule_id')->nullable()->after('owner_user_id');
                $table->index(['company_id', 'score'], 'sal_leads_score_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::table('sal_leads', function (Blueprint $table) {
            $table->dropIndex('sal_leads_score_ix');
            $table->dropColumn(['email', 'expected_value', 'has_budget', 'is_decision_maker', 'has_need', 'buying_within_days', 'score', 'assigned_by_rule_id']);
        });
    }
};
