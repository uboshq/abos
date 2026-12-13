<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্ল্যাটফর্ম ব্যবস্থাপনা — মালিক, ১৩ ডিসেম্বর ২০২৬ ("এখন জরুরি দরকার হচ্ছে প্ল্যাটফর্ম অ্যাডমিনটাকে বসানো"; পরিকল্পনা OK:
 * মালিকের-ফাইল/প্ল্যাটফর্ম-অ্যাডমিন-পরিকল্পনা-১৩-ডিসেম্বর)।
 *
 * ⓘ চারটা জিনিস:
 *   users.platform_role   — প্ল্যাটফর্মের কর্মী (মালিক · সাপোর্ট · বিল · শুধু-দেখা); কোনো কোম্পানির রোল নয় ([[PlatformRole]])
 *   companies.platform_*  — কোম্পানির জীবনচক্র, প্ল্যান, ট্রায়াল, সীমা, কোথা থেকে এল
 *   platform_plans        — প্ল্যান সারি, কোডে কোনো নাম বা দাম নয়; মালিকের চার দাম শুরুতে বসানো
 *   platform_requests     — গ্রাহকের অনুরোধ আর নিজে নিবন্ধন
 *   platform_events       — প্ল্যাটফর্মে কে কী করল, আগে-পরে সহ
 * ⛔ `is_active` আগের মতোই "কোম্পানিতে ঢোকা যায় কি না"-র একমাত্র সুইচ; জীবনচক্র সেটাকে বসায় ([[PlatformLifecycle]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'platform_role')) {
                $table->string('platform_role', 16)->nullable()->index();
            }
        });

        Schema::create('platform_plans', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->string('code', 32)->unique();
            $table->string('name_bn', 80)->nullable();
            $table->string('name_en', 80);
            $table->string('for_bn', 160)->nullable();
            $table->decimal('monthly_price', 14, 2);
            $table->unsignedInteger('max_users');
            $table->unsignedInteger('max_branches');
            $table->unsignedInteger('storage_mb');
            $table->unsignedSmallInteger('trial_days')->default(14);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('companies', function (Blueprint $table) {
            // requested · trial · active · suspended · closed · vendor (প্ল্যাটফর্মের নিজের কোম্পানি)
            $table->string('platform_status', 16)->default('active')->index();
            $table->foreignId('platform_plan_id')->nullable()->constrained('platform_plans')->nullOnDelete();
            $table->date('trial_ends_at')->nullable();
            $table->date('paid_until')->nullable();
            $table->string('platform_origin', 16)->nullable();      // platform · request · signup
            $table->string('business_type', 32)->nullable();
            $table->string('brand', 16)->nullable();                // abos · managio — খালি = ইনস্টলের
            $table->unsignedInteger('max_users')->nullable();       // খালি = প্ল্যানের
            $table->unsignedInteger('max_branches')->nullable();
            $table->unsignedInteger('storage_mb')->nullable();
            $table->string('status_reason', 500)->nullable();
            $table->timestamp('status_changed_at')->nullable();
        });

        Schema::create('platform_requests', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->string('source', 16);                           // request · signup
            $table->string('status', 16)->default('pending')->index(); // pending · approved · rejected
            $table->string('business_name', 160);
            $table->string('business_type', 32);
            $table->foreignId('platform_plan_id')->nullable()->constrained('platform_plans')->nullOnDelete();
            $table->string('contact_name', 120);
            $table->string('mobile', 25);
            $table->string('email', 191)->nullable();
            $table->string('district', 60)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('ip', 45)->nullable();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('platform_events', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('action', 40);
            $table->string('field', 191)->nullable();
            $table->string('before', 191)->nullable();
            $table->string('after', 191)->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        /*
         * ⭐ মালিকের দাম, ১৩ ডিসেম্বর ২০২৬: শুরু ৳১,৫০০ · ছোট ব্যবসা ৳১০,০০০ · মাঝারি ৳২০,০০০ · বড় ৳৩০,০০০ (মাসিক)।
         * ⓘ ব্যবহারকারী/শাখা/জায়গার সংখ্যা নমুনার — প্ল্যান পাতায় বদলানো যায়।
         */
        $now = now();
        DB::table('platform_plans')->insert([
            ['code' => 'start', 'name_bn' => 'শুরু', 'name_en' => 'Start', 'for_bn' => 'ছোট দোকান', 'monthly_price' => '1500.00',
                'max_users' => 3, 'max_branches' => 1, 'storage_mb' => 2048, 'trial_days' => 14, 'is_active' => true, 'sort' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'small', 'name_bn' => 'ছোট ব্যবসা', 'name_en' => 'Small Business', 'for_bn' => 'ছোট ব্যবসা', 'monthly_price' => '10000.00',
                'max_users' => 10, 'max_branches' => 2, 'storage_mb' => 5120, 'trial_days' => 14, 'is_active' => true, 'sort' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'medium', 'name_bn' => 'মাঝারি ব্যবসা', 'name_en' => 'Medium Business', 'for_bn' => 'মাঝারি ব্যবসা', 'monthly_price' => '20000.00',
                'max_users' => 20, 'max_branches' => 5, 'storage_mb' => 10240, 'trial_days' => 14, 'is_active' => true, 'sort' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'large', 'name_bn' => 'বড় ব্যবসা', 'name_en' => 'Large Business', 'for_bn' => 'বড় ব্যবসা', 'monthly_price' => '30000.00',
                'max_users' => 40, 'max_branches' => 10, 'storage_mb' => 25600, 'trial_days' => 14, 'is_active' => true, 'sort' => 4, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_events');
        Schema::dropIfExists('platform_requests');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('platform_plan_id');
            $table->dropColumn(['platform_status', 'trial_ends_at', 'paid_until', 'platform_origin', 'business_type', 'brand',
                'max_users', 'max_branches', 'storage_mb', 'status_reason', 'status_changed_at']);
        });

        Schema::dropIfExists('platform_plans');

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'platform_role')) {
                $table->dropIndex(['platform_role']);
                $table->dropColumn('platform_role');
            }
        });
    }
};
