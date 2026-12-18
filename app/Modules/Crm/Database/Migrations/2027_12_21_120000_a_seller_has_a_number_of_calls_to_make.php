<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৩ — কাজের লক্ষ্য (HubSpot Goals, SF Sales Performance): মাসে কত কল, মিটিং, ভিজিট, মেইল, নতুন আর জেতা সুযোগ।
 *
 * ⓘ টাকার লক্ষ্য বিক্রয়ের নিজের (sal_targets); এটা কাজের সংখ্যা। user_id ফাঁকা = সবার জন্য একই লক্ষ্য, কারও নিজের থাকলে সেটা আগে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_activity_goals')) {
            Schema::create('crm_activity_goals', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
                $table->date('month');
                $table->string('metric', 24);
                $table->unsignedInteger('target');
                $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'user_id', 'month', 'metric'], 'crm_goal_one');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_activity_goals');
    }
};
