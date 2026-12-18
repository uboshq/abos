<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM ধাপ C1 (১৬ ডিসেম্বর ২০২৬): গ্রাহকের স্তর, চিহ্ন আর বার্তা পাওয়ার সম্মতি।
 *
 * ⓘ NEXUS-এর গড়ন থেকে নেওয়া (V845, V609), ABOS-এর ধরনে নতুন করে লেখা।
 *
 * ⛔ প্রতিটা সারি এক শাখার এক গ্রাহক-ID ধরে। মালিকের নিয়ম (১২ ডিসেম্বর): একই মানুষ প্রতিটা শাখায় আলাদা গ্রাহক,
 * আলাদা হিসাব। তাই স্তরের বিক্রি সেই ID-র বিল থেকেই মাপা হয়, আর সম্মতি `branch_id` ধরে রাখা হয়।
 * এক শাখায় "না" বললে সেটা অন্য শাখার গ্রাহকের ওপর চাপানো হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
         * স্তরের সিঁড়ি। rank 1 = সবার ওপরে। যে সবচেয়ে ভালো ধাপের শর্ত পূরণ করে, গ্রাহক সেখানে বসে।
         * শর্ত: `months` মাসে অন্তত `min_sales` টাকার কেনা, অন্তত `min_bills`টা বিলে।
         */
        if (! Schema::hasTable('crm_customer_tiers')) {
            Schema::create('crm_customer_tiers', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmt_co_fk')->cascadeOnDelete();
                $table->string('code', 20);
                $table->string('name_en', 80);
                $table->string('name_bn', 80)->nullable();
                $table->unsignedSmallInteger('months');
                $table->decimal('min_sales', 18, 4)->default(0);
                $table->unsignedInteger('min_bills')->default(0);
                /* ⓘ পর্দার রং: good, base, warn, bad */
                $table->string('tone', 8)->default('base');
                $table->unsignedSmallInteger('rank');
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'crmt_cby_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['company_id', 'code'], 'crmt_code_uq');
                $table->index(['company_id', 'is_active', 'rank'], 'crmt_rank_ix');
            });
        }

        /* এক গ্রাহকের (এক শাখার এক ID-র) এখনকার স্তর; প্রথমবার স্তর বসলে সারিটা লেখা হয়। */
        if (! Schema::hasTable('crm_customer_standings')) {
            Schema::create('crm_customer_standings', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crms_co_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'crms_cust_fk')->cascadeOnDelete();
                $table->foreignId('tier_id')->nullable()->constrained('crm_customer_tiers', 'id', 'crms_tier_fk')->nullOnDelete();
                /* ⓘ হাতে বসানো স্তর রাতের হিসাব বদলায় না, যতক্ষণ না কেউ ছেড়ে দেয় */
                $table->boolean('tier_pinned')->default(false);
                $table->date('tier_since')->nullable();
                $table->decimal('sales', 18, 4)->nullable();
                $table->unsignedInteger('bills')->nullable();
                $table->date('measured_on')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'customer_id'], 'crms_cust_uq');
                $table->index(['company_id', 'tier_id'], 'crms_tier_ix');
            });
        }

        /* ⛔ স্তরের প্রতিটা বদল, রাতের হিসাবে বা মানুষের হাতে। কখনো বদলায় না, মোছে না: গ্রাহকের কার্ডের ইতিহাস। */
        if (! Schema::hasTable('crm_customer_standing_moves')) {
            Schema::create('crm_customer_standing_moves', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmm_co_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'crmm_cust_fk')->cascadeOnDelete();
                $table->foreignId('from_tier_id')->nullable()->constrained('crm_customer_tiers', 'id', 'crmm_from_fk')->nullOnDelete();
                $table->foreignId('to_tier_id')->nullable()->constrained('crm_customer_tiers', 'id', 'crmm_to_fk')->nullOnDelete();
                $table->boolean('by_rule');
                $table->boolean('pinned')->default(false);
                $table->decimal('sales', 18, 4)->nullable();
                $table->unsignedInteger('bills')->nullable();
                $table->string('note', 300)->nullable();
                $table->timestamp('moved_at');
                $table->foreignId('moved_by')->nullable()->constrained('users', 'id', 'crmm_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'customer_id', 'moved_at'], 'crmm_cust_ix');
            });
        }

        /* কোম্পানির নিজের চিহ্নের তালিকা: "VIP", "দেরিতে দেন", "পাইকার" — যা এই ব্যবসা নিজে ডাকে। */
        if (! Schema::hasTable('crm_marks')) {
            Schema::create('crm_marks', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmk_co_fk')->cascadeOnDelete();
                $table->string('code', 20);
                $table->string('name_en', 60);
                $table->string('name_bn', 60)->nullable();
                $table->string('tone', 8)->default('base');
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['company_id', 'code'], 'crmk_code_uq');
            });
        }

        if (! Schema::hasTable('crm_customer_marks')) {
            Schema::create('crm_customer_marks', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmcm_co_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'crmcm_cust_fk')->cascadeOnDelete();
                $table->foreignId('mark_id')->constrained('crm_marks', 'id', 'crmcm_mark_fk')->cascadeOnDelete();
                $table->foreignId('marked_by')->nullable()->constrained('users', 'id', 'crmcm_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['customer_id', 'mark_id'], 'crmcm_uq');
                $table->index(['company_id', 'mark_id'], 'crmcm_mark_ix');
            });
        }

        /*
         * ⛔ একজনের একটা পথে (SMS, WhatsApp, মেইল, ফোন, বা সব) দেওয়া কথা। কখনো বদলায় না, মোছে না:
         * মত বদলালে নতুন সারি, আর সবচেয়ে নতুন সারিটাই মানা হয়। "না" শুধু প্রচারের বার্তা থামায়।
         * বিল, আদায়ের রসিদ, ডেলিভারি আর বাকির কথা যেতেই থাকে।
         * ⓘ গ্রাহক না থাকলেও একটা নম্বর "না" বলতে পারে, তাই `customer_id` ঐচ্ছিক, ফোন বা মেইল থাকবেই।
         */
        if (! Schema::hasTable('crm_contact_consents')) {
            Schema::create('crm_contact_consents', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'crmc_co_fk')->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained('branches', 'id', 'crmc_br_fk')->restrictOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'crmc_cust_fk')->nullOnDelete();
                /* ⓘ শুধু অঙ্ক, দেশের কোডসহ বা ছাড়া, যেমন গ্রাহকের কার্ডে মেলানো হয় */
                $table->string('phone', 20)->nullable();
                $table->string('email', 200)->nullable();
                $table->string('channel', 10);
                $table->string('state', 8);
                $table->string('source', 12);
                $table->string('proof', 1000)->nullable();
                $table->string('reason', 500)->nullable();
                $table->timestamp('said_at');
                $table->foreignId('recorded_by')->nullable()->constrained('users', 'id', 'crmc_by_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'branch_id', 'phone', 'said_at'], 'crmc_phone_ix');
                $table->index(['company_id', 'customer_id', 'said_at'], 'crmc_cust_ix');
                $table->index(['company_id', 'branch_id', 'email', 'said_at'], 'crmc_mail_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_contact_consents');
        Schema::dropIfExists('crm_customer_marks');
        Schema::dropIfExists('crm_marks');
        Schema::dropIfExists('crm_customer_standing_moves');
        Schema::dropIfExists('crm_customer_standings');
        Schema::dropIfExists('crm_customer_tiers');
    }
};
