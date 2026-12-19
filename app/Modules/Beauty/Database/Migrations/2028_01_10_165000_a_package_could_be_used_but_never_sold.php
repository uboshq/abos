<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — আগাম জিনিস বেচা ([[\App\Core\Engines\Prepaid\PrepaidEngine::issue()]]):
 * - bw_prepaid_sales — প্রতিটা বিক্রি একবারই (চাবি), দায়ে কত, ভ্যাট কত, গ্রাহক কত দিলেন, কোন ভাউচার, কোথা থেকে (ডেস্ক/অনলাইন);
 * - পরিকল্পনায় ভ্যাটের হার (bw_package_plans/bw_membership_plans.vat_rate_id) — বিক্রির দিনের ভ্যাট সেখান থেকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_prepaid_sales')) {
            Schema::create('bw_prepaid_sales', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwps_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwps_branch_fk')->restrictOnDelete();
                $t->string('kind', 12);
                $t->unsignedBigInteger('plan_id')->nullable();
                $t->unsignedBigInteger('holding_id');
                $t->unsignedBigInteger('customer_id');
                $t->decimal('net', 18, 4);
                $t->decimal('vat', 18, 4)->default(0);
                $t->decimal('total', 18, 4);
                $t->string('source_type', 40);
                $t->unsignedBigInteger('source_id');
                $t->string('idempotency_key', 120);
                $t->unsignedBigInteger('voucher_id')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwps_user_fk')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['company_id', 'idempotency_key'], 'bwps_key_uq');
                $t->index(['company_id', 'kind', 'created_at'], 'bwps_kind_idx');
                $t->index('customer_id', 'bwps_customer_idx');
            });
        }

        foreach (['bw_package_plans', 'bw_membership_plans'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'vat_rate_id')) {
                Schema::table($table, function (Blueprint $t): void {
                    $t->unsignedBigInteger('vat_rate_id')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['bw_package_plans', 'bw_membership_plans'] as $table) {
            if (Schema::hasColumn($table, 'vat_rate_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('vat_rate_id'));
            }
        }
        Schema::dropIfExists('bw_prepaid_sales');
    }
};
