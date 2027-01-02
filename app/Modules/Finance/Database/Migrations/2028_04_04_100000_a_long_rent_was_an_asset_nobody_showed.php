<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IFRS 16 leases: a rental contract the company chooses to show as a right-of-use asset and a lease liability.
 *
 * The rent keeps its own books (fin_rental_*). These tables hold the lease and its month by month figures; a month carries
 * the voucher that booked it, so one month is booked once. Nothing is written for a company that has not turned it on.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fin_leases')) {
            Schema::create('fin_leases', function (Blueprint $t): void {
                $t->id();
                $t->uuid('public_id')->unique();
                $t->foreignId('company_id')->constrained('companies', 'id', 'finls_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'finls_branch_fk')->nullOnDelete();
                $t->foreignId('rental_contract_id')->constrained('fin_rental_contracts', 'id', 'finls_contract_fk')->restrictOnDelete();
                $t->date('starts_on');
                $t->date('ends_on');
                $t->decimal('annual_rate', 7, 4);
                $t->string('pays_at', 5)->default('start');
                $t->decimal('first_liability', 18, 4);
                $t->decimal('asset_cost', 18, 4);
                $t->string('status', 12)->default('active');
                $t->unsignedBigInteger('voucher_id')->nullable();
                $t->date('ended_on')->nullable();
                $t->unsignedBigInteger('end_voucher_id')->nullable();
                $t->string('note', 500)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'finls_user_fk')->nullOnDelete();
                $t->timestamps();
                $t->index(['company_id', 'status'], 'finls_status_ix');
            });
        }

        if (! Schema::hasTable('fin_lease_months')) {
            Schema::create('fin_lease_months', function (Blueprint $t): void {
                $t->id();
                $t->uuid('public_id')->unique();
                $t->foreignId('company_id')->constrained('companies', 'id', 'finlm_company_fk')->cascadeOnDelete();
                $t->foreignId('lease_id')->constrained('fin_leases', 'id', 'finlm_lease_fk')->cascadeOnDelete();
                $t->date('for_month');
                $t->decimal('opening', 18, 4);
                $t->decimal('rent', 18, 4);
                $t->decimal('interest', 18, 4);
                $t->decimal('closing', 18, 4);
                $t->decimal('depreciation', 18, 4);
                $t->unsignedBigInteger('voucher_id')->nullable();
                $t->timestamps();
                $t->unique(['lease_id', 'for_month'], 'finlm_lease_month_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fin_lease_months');
        Schema::dropIfExists('fin_leases');
    }
};
