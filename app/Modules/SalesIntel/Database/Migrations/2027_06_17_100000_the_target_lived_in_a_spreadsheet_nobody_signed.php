<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ লক্ষ্য, বাজেট আর ইনসেনটিভ (নমুনা v3 পর্দা ১০–১১, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * - `si_target_plans`     — বছরের পরিকল্পনার একটা সংস্করণ। GM/CEO অনুমোদন দিলে তালা; বদলাতে নতুন সংস্করণ, আগেরটা থেকে যায়
 *                            (`supersedes_id`)। ⛔ একই বছরে একই সংস্করণ-নম্বর দুবার নয়।
 * - `si_target_lines`     — মাসের লক্ষ্য: লিফটিং ডিস্ট্রিবিউটর ধরে, সেকেন্ডারি SR ধরে।
 * - `si_budget_lines`     — বাজেট: এলাকা × পণ্য × মাস (পণ্য খালি = এলাকার সব পণ্য)।
 * - `si_incentive_rules`  — তিন ধরন: পরিমাণ ধরে (প্রতি N পিস), কার্টন ধরে (কার্টনের পিস নিয়মেই লেখা), লক্ষ্যের % (ধাপে)।
 *                            কে পাবেন — SR, AM, ডিস্ট্রিবিউটরের যেকোনো দল (JSON)।
 * - `si_incentive_payouts`— হিসাবের ফল, হিসাবের দিনের নিয়মের হুবহু ছবিসহ (`rule_snapshot`) — পরে নিয়ম বদলালেও পুরনো হিসাব বদলায় না।
 *
 * ⓘ টাকা আর পরিমাণ decimal(18,4) — পুরো ERP-এর মাপ (Money::SCALE)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('si_target_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->unsignedSmallInteger('year');
            $table->unsignedSmallInteger('version');
            // draft · submitted · approved · returned · rejected
            $table->string('status', 12)->default('draft');
            $table->foreignId('supersedes_id')->nullable()->constrained('si_target_plans')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'year', 'version']);
            $table->index(['company_id', 'year', 'status']);
        });

        Schema::create('si_target_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->foreignId('plan_id')->constrained('si_target_plans')->cascadeOnDelete();
            $table->unsignedTinyInteger('month');
            // lifting (ডিস্ট্রিবিউটর ধরে) · secondary (SR ধরে)
            $table->string('kind', 10);
            $table->foreignId('distributor_id')->nullable()->constrained('si_distributors')->restrictOnDelete();
            $table->foreignId('sr_member_id')->nullable()->constrained('si_team_members')->restrictOnDelete();
            $table->decimal('amount', 18, 4);
            $table->timestamps();

            $table->index(['plan_id', 'month', 'kind']);
        });

        Schema::create('si_budget_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->foreignId('plan_id')->constrained('si_target_plans')->cascadeOnDelete();
            $table->unsignedTinyInteger('month');
            $table->foreignId('geo_unit_id')->constrained('si_geo_units')->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('inv_products')->restrictOnDelete();
            $table->decimal('qty', 18, 4)->nullable();
            $table->decimal('amount', 18, 4);
            $table->timestamps();

            $table->index(['plan_id', 'month']);
        });

        Schema::create('si_incentive_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->string('name');
            // per_pieces · per_carton · target_steps
            $table->string('type', 14);
            // lifting · secondary
            $table->string('base', 10);
            // ⓘ ["sr","am","distributor"]-এর যেকোনো দল
            $table->json('payees');
            // ⓘ খালি = সব পণ্য
            $table->foreignId('product_id')->nullable()->constrained('inv_products')->restrictOnDelete();
            $table->decimal('group_size', 18, 4)->nullable();
            $table->decimal('rate', 18, 4)->nullable();
            // ⓘ [[ধাপের %, টাকা], …]
            $table->json('steps')->nullable();
            // ⓘ খালি = সীমা নেই (শূন্য মানে "কিছুই না" — দুটো আলাদা কথা)
            $table->decimal('cap', 18, 4)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'is_active', 'starts_on']);
        });

        Schema::create('si_incentive_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->foreignId('rule_id')->constrained('si_incentive_rules')->restrictOnDelete();
            $table->json('rule_snapshot');
            $table->date('period_from');
            $table->date('period_to');
            // sr · am · distributor
            $table->string('payee_type', 12);
            $table->unsignedBigInteger('payee_id');
            $table->decimal('base_qty', 18, 4)->nullable();
            $table->decimal('base_amount', 18, 4)->nullable();
            $table->decimal('achieved_percent', 18, 4)->nullable();
            $table->unsignedInteger('groups')->nullable();
            $table->decimal('earned', 18, 4);
            $table->decimal('paid', 18, 4);
            $table->boolean('capped')->default(false);
            $table->timestamp('calculated_at');
            $table->foreignId('calculated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['rule_id', 'period_from', 'period_to', 'payee_type', 'payee_id'], 'si_payout_one_per_payee');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('si_incentive_payouts');
        Schema::dropIfExists('si_incentive_rules');
        Schema::dropIfExists('si_budget_lines');
        Schema::dropIfExists('si_target_lines');
        Schema::dropIfExists('si_target_plans');
    }
};
