<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি B1 — সেবা-তালিকা, ব্র্যান্ড, শাখার সময়, চেয়ার/রুম/যন্ত্র, পেশাদার কর্মী আর দক্ষতা (নকশার অংশ ১.১)।
 * ⓘ প্রতিটা টেবিলে company_id + public_id; কোনো ->after() নেই; FK নাম Laravel-এর ডিফল্ট (টেবিলের নামসহ, তাই অনন্য)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_brands')) {
            Schema::create('bw_brands', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->string('name_en', 120);
                $t->string('name_bn', 120)->nullable();
                $t->unsignedBigInteger('logo_attachment_id')->nullable();
                $t->string('accent', 20)->nullable();
                $t->string('booking_slug', 80)->unique();
                $t->boolean('active')->default(true);
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['company_id', 'active']);
            });
        }

        if (! Schema::hasTable('bw_branch_profiles')) {
            Schema::create('bw_branch_profiles', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('branch_id')->unique()->constrained('branches')->cascadeOnDelete();
                $t->foreignId('brand_id')->nullable()->constrained('bw_brands')->nullOnDelete();
                $t->string('timezone', 64)->default('Asia/Dhaka');
                $t->string('currency', 3)->default('BDT');
                $t->json('opens')->nullable();
                $t->unsignedInteger('booking_lead_min')->default(60);
                $t->unsignedInteger('booking_horizon_days')->default(60);
                $t->unsignedInteger('cancel_window_min')->default(240);
                $t->boolean('female_only')->default(false);
                $t->uuid('public_id')->unique();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_branch_closures')) {
            Schema::create('bw_branch_closures', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $t->date('date');
                $t->string('reason', 160)->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['branch_id', 'date']);
            });
        }

        if (! Schema::hasTable('bw_service_categories')) {
            Schema::create('bw_service_categories', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->string('name_en', 120);
                $t->string('name_bn', 120)->nullable();
                $t->unsignedInteger('sort')->default(0);
                $t->uuid('public_id')->unique();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_services')) {
            Schema::create('bw_services', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('category_id')->nullable()->constrained('bw_service_categories')->nullOnDelete();
                $t->string('code', 40);
                $t->string('name_en', 160);
                $t->string('name_bn', 160)->nullable();
                $t->text('description')->nullable();
                $t->unsignedInteger('duration_min');
                $t->unsignedInteger('prep_min')->default(0);
                $t->unsignedInteger('cleanup_min')->default(0);
                $t->json('processing')->nullable();
                $t->decimal('price', 18, 4)->default(0);
                $t->unsignedBigInteger('vat_rate_id')->nullable();
                $t->unsignedBigInteger('product_id')->nullable();
                $t->boolean('online_bookable')->default(true);
                $t->boolean('clinical')->default(false);
                $t->unsignedBigInteger('consent_form_id')->nullable();
                $t->string('gender', 10)->default('any');
                $t->boolean('active')->default(true);
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['company_id', 'code']);
                $t->index(['company_id', 'active']);
            });
        }

        if (! Schema::hasTable('bw_service_prices')) {
            Schema::create('bw_service_prices', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('service_id')->constrained('bw_services')->cascadeOnDelete();
                $t->foreignId('brand_id')->nullable()->constrained('bw_brands')->cascadeOnDelete();
                $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $t->string('tier', 20)->nullable();
                $t->decimal('price', 18, 4);
                $t->date('valid_from')->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['service_id', 'brand_id', 'branch_id']);
            });
        }

        if (! Schema::hasTable('bw_service_variants')) {
            Schema::create('bw_service_variants', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('service_id')->constrained('bw_services')->cascadeOnDelete();
                $t->string('name', 120);
                $t->integer('extra_min')->default(0);
                $t->decimal('extra_price', 18, 4)->default(0);
                $t->uuid('public_id')->unique();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_service_recipes')) {
            Schema::create('bw_service_recipes', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('service_id')->constrained('bw_services')->cascadeOnDelete();
                $t->unsignedBigInteger('product_id');
                $t->decimal('qty', 18, 4);
                $t->string('unit', 20)->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_resource_types')) {
            Schema::create('bw_resource_types', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->string('name', 120);
                $t->string('kind', 20);
                $t->uuid('public_id')->unique();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_resources')) {
            Schema::create('bw_resources', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $t->foreignId('type_id')->constrained('bw_resource_types')->cascadeOnDelete();
                $t->string('name', 120);
                $t->unsignedInteger('capacity')->default(1);
                $t->boolean('active')->default(true);
                $t->dateTime('out_of_service_until')->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['branch_id', 'type_id']);
            });
        }

        if (! Schema::hasTable('bw_service_needs')) {
            Schema::create('bw_service_needs', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('service_id')->constrained('bw_services')->cascadeOnDelete();
                $t->foreignId('resource_type_id')->constrained('bw_resource_types')->cascadeOnDelete();
                $t->unsignedInteger('qty')->default(1);
                $t->uuid('public_id')->unique();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_professionals')) {
            Schema::create('bw_professionals', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->unsignedBigInteger('employee_id')->nullable();
                $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $t->string('display_name', 120);
                $t->text('bio')->nullable();
                $t->unsignedBigInteger('photo_attachment_id')->nullable();
                $t->foreignId('home_branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $t->string('gender', 10)->nullable();
                $t->string('tier', 20)->default('senior');
                $t->string('engagement', 20)->default('staff');
                $t->boolean('online_visible')->default(true);
                $t->boolean('active')->default(true);
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['company_id', 'active']);
            });
        }

        if (! Schema::hasTable('bw_skills')) {
            Schema::create('bw_skills', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->string('name', 120);
                $t->uuid('public_id')->unique();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_professional_skills')) {
            Schema::create('bw_professional_skills', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('professional_id')->constrained('bw_professionals')->cascadeOnDelete();
                $t->foreignId('skill_id')->constrained('bw_skills')->cascadeOnDelete();
                $t->unsignedTinyInteger('level')->default(1);
                $t->date('certified_until')->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['professional_id', 'skill_id']);
            });
        }

        if (! Schema::hasTable('bw_service_skills')) {
            Schema::create('bw_service_skills', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('service_id')->constrained('bw_services')->cascadeOnDelete();
                $t->foreignId('skill_id')->constrained('bw_skills')->cascadeOnDelete();
                $t->unsignedTinyInteger('min_level')->default(1);
                $t->uuid('public_id')->unique();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('bw_professional_branches')) {
            Schema::create('bw_professional_branches', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('professional_id')->constrained('bw_professionals')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $t->date('from')->nullable();
                $t->date('to')->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['branch_id', 'from']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_professional_branches');
        Schema::dropIfExists('bw_service_skills');
        Schema::dropIfExists('bw_professional_skills');
        Schema::dropIfExists('bw_skills');
        Schema::dropIfExists('bw_professionals');
        Schema::dropIfExists('bw_service_needs');
        Schema::dropIfExists('bw_resources');
        Schema::dropIfExists('bw_resource_types');
        Schema::dropIfExists('bw_service_recipes');
        Schema::dropIfExists('bw_service_variants');
        Schema::dropIfExists('bw_service_prices');
        Schema::dropIfExists('bw_services');
        Schema::dropIfExists('bw_service_categories');
        Schema::dropIfExists('bw_branch_closures');
        Schema::dropIfExists('bw_branch_profiles');
        Schema::dropIfExists('bw_brands');
    }
};
