<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি B3 — আগাম জিনিস (নকশা ১.৩, §6 Prepaid): প্যাকেজ, সদস্যপদ, ওয়ালেট, পরিবারের অনুমতি, আর এক ব্যবহারের খাতা।
 *
 * ⓘ সব আগাম কোম্পানির এক দায় — শাখা কেবল "কোথায় বেচা" ঘর; গ্রাহক কোম্পানি-জোড়া এক প্রোফাইল।
 * ⛔ bw_prepaid_uses শুধু নতুন সারি (মডেল বদল/মোছা ফেরায়); unique(company, idempotency_key) = একই চাপ একবার,
 *   unique(reversal_of) = একটা ব্যবহার একবারই ফেরে — ডাটাবেসও দেয়াল।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_package_plans')) {
            Schema::create('bw_package_plans', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->string('name_en', 120);
                $t->string('name_bn', 120)->nullable();
                $t->decimal('price', 18, 4);
                $t->unsignedSmallInteger('validity_days')->nullable();
                $t->json('lines');
                $t->json('branches')->nullable();
                $t->boolean('transferable')->default(false);
                $t->boolean('is_active')->default(true);
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['company_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('bw_packages')) {
            Schema::create('bw_packages', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('plan_id')->constrained('bw_package_plans')->restrictOnDelete();
                $t->unsignedBigInteger('customer_id');
                $t->foreignId('sold_branch_id')->constrained('branches')->restrictOnDelete();
                $t->decimal('price', 18, 4);
                $t->decimal('released', 18, 4)->default(0);
                $t->unsignedSmallInteger('units_total');
                $t->unsignedSmallInteger('units_left');
                $t->json('lines');
                $t->json('branches')->nullable();
                $t->date('starts_on');
                $t->date('expires_on')->nullable();
                $t->string('state', 12)->default('active');
                $t->unsignedBigInteger('sales_invoice_id')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['customer_id', 'state']);
                $t->index(['company_id', 'state', 'expires_on']);
            });
        }

        if (! Schema::hasTable('bw_membership_plans')) {
            Schema::create('bw_membership_plans', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->string('name_en', 120);
                $t->string('name_bn', 120)->nullable();
                $t->string('period', 10);
                $t->decimal('price', 18, 4);
                $t->json('benefits')->nullable();
                $t->boolean('priority_booking')->default(false);
                $t->unsignedSmallInteger('freeze_max_days')->default(0);
                $t->boolean('is_active')->default(true);
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['company_id', 'is_active']);
            });
        }

        if (! Schema::hasTable('bw_memberships')) {
            Schema::create('bw_memberships', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->foreignId('plan_id')->constrained('bw_membership_plans')->restrictOnDelete();
                $t->unsignedBigInteger('customer_id');
                $t->foreignId('sold_branch_id')->constrained('branches')->restrictOnDelete();
                $t->decimal('price', 18, 4);
                $t->decimal('released', 18, 4)->default(0);
                $t->date('starts_on');
                $t->date('ends_on');
                $t->string('state', 12)->default('active');
                $t->boolean('auto_renew')->default(false);
                $t->unsignedBigInteger('sales_invoice_id')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['customer_id', 'state']);
                $t->index(['company_id', 'state', 'ends_on']);
            });
        }

        if (! Schema::hasTable('bw_wallets')) {
            Schema::create('bw_wallets', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->unsignedBigInteger('customer_id');
                $t->foreignId('sold_branch_id')->constrained('branches')->restrictOnDelete();
                $t->decimal('loaded', 18, 4)->default(0);
                $t->decimal('released', 18, 4)->default(0);
                $t->string('state', 12)->default('active');
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['company_id', 'customer_id']);
            });
        }

        if (! Schema::hasTable('bw_family_members')) {
            Schema::create('bw_family_members', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->unsignedBigInteger('head_customer_id');
                $t->unsignedBigInteger('member_customer_id');
                $t->string('relation', 20)->nullable();
                $t->boolean('may_use')->default(true);
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['company_id', 'head_customer_id', 'member_customer_id'], 'bwfm_pair_uq');
                $t->index(['member_customer_id']);
            });
        }

        if (! Schema::hasTable('bw_prepaid_uses')) {
            Schema::create('bw_prepaid_uses', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->string('holding_kind', 12);
                $t->unsignedBigInteger('holding_id');
                $t->string('reason', 12);
                $t->unsignedBigInteger('customer_id');
                $t->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
                $t->foreignId('revenue_branch_id')->constrained('branches')->restrictOnDelete();
                $t->unsignedBigInteger('service_id')->nullable();
                $t->smallInteger('units')->default(0);
                $t->decimal('value', 18, 4);
                $t->string('source_type', 40)->nullable();
                $t->unsignedBigInteger('source_id')->nullable();
                $t->unsignedBigInteger('reversal_of')->nullable()->unique();
                $t->string('idempotency_key', 80);
                $t->unsignedBigInteger('voucher_id')->nullable();
                $t->foreignId('used_by')->nullable()->constrained('users')->nullOnDelete();
                $t->string('note', 255)->nullable();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['company_id', 'idempotency_key'], 'bwpu_key_uq');
                $t->index(['holding_kind', 'holding_id']);
                $t->index(['customer_id']);
                $t->index(['company_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        foreach (['bw_prepaid_uses', 'bw_family_members', 'bw_wallets', 'bw_memberships', 'bw_membership_plans', 'bw_packages', 'bw_package_plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
