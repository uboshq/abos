<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — সদস্যপদের নবায়ন (CO, ১৯ ডিসেম্বর ২০২৬): মেয়াদের কয়েক দিন আগে পে-লিংকসহ SMS, টাকা এলে পরের মেয়াদ, না এলে মেয়াদ শেষে
 *   থামা আর grace-এর পরে বন্ধ। এক মেয়াদের (একটা সদস্যপদের সারি) নবায়ন একবারই — `bwmr_once_uq`।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_membership_renewals')) {
            Schema::create('bw_membership_renewals', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwmr_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwmr_branch_fk')->restrictOnDelete();
                $t->unsignedBigInteger('membership_id');
                $t->unsignedBigInteger('customer_id');
                $t->unsignedBigInteger('plan_id');
                $t->date('period_ends_on');
                $t->string('state', 12)->default('asked');
                $t->unsignedBigInteger('web_order_id')->nullable();
                $t->unsignedBigInteger('pay_link_id')->nullable();
                $t->unsignedBigInteger('sms_outbox_id')->nullable();
                $t->unsignedBigInteger('renewed_membership_id')->nullable();
                $t->timestamp('renewed_at')->nullable();
                $t->timestamp('lapsed_at')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwmr_user_fk')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['company_id', 'membership_id'], 'bwmr_once_uq');
                $t->index(['company_id', 'state', 'period_ends_on'], 'bwmr_state_idx');
                $t->index('web_order_id', 'bwmr_order_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_membership_renewals');
    }
};
