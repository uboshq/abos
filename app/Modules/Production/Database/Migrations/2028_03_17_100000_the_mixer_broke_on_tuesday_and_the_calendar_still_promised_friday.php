<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ মেশিনের রক্ষণাবেক্ষণ আর OEE (প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬; SAP PM maintenance plan + breakdown notification,
 *   D365 Asset management, Odoo Maintenance)।
 *
 * - prd_maintenance_plans — কাজের জায়গার নিয়মিত সার্ভিস: প্রতি N দিনে, বা N ঘণ্টা চলার পরে (মেঝের লেখা সময় ধরে); কত মিনিট লাগে,
 *   শেষ কবে হলো।
 * - prd_downtimes — বন্ধের সময়: বিকল (breakdown) বা সার্ভিস (maintenance); শুরু, শেষ (বিকল খোলা থাকতে পারে), কারণ।
 *   ধারণক্ষমতার ক্যালেন্ডার সেই দিনের মিনিট থেকে এটা কাটে; OEE-র "সময়" এখান থেকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prd_maintenance_plans')) {
            Schema::create('prd_maintenance_plans', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'prdmp_co_fk')->cascadeOnDelete();
                $table->foreignId('work_center_id')->constrained('prd_work_centers', 'id', 'prdmp_wc_fk')->restrictOnDelete();
                $table->string('name', 120);
                $table->unsignedSmallInteger('every_days')->nullable();
                $table->decimal('every_run_hours', 10, 2)->nullable();
                $table->unsignedInteger('duration_minutes')->default(60);
                $table->date('last_done_on')->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('note', 300)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'prdmp_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->index('work_center_id', 'prdmp_wc_idx');
            });
        }

        if (! Schema::hasTable('prd_downtimes')) {
            Schema::create('prd_downtimes', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'prddt_co_fk')->cascadeOnDelete();
                $table->foreignId('work_center_id')->constrained('prd_work_centers', 'id', 'prddt_wc_fk')->restrictOnDelete();
                // breakdown · maintenance
                $table->string('kind', 12);
                $table->foreignId('plan_id')->nullable()->constrained('prd_maintenance_plans', 'id', 'prddt_plan_fk')->nullOnDelete();
                $table->dateTime('starts_at');
                $table->dateTime('ends_at')->nullable();
                $table->string('reason', 300)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'prddt_by_fk')->nullOnDelete();
                $table->foreignId('ended_by')->nullable()->constrained('users', 'id', 'prddt_end_fk')->nullOnDelete();
                $table->timestamps();
                $table->index(['work_center_id', 'starts_at'], 'prddt_wc_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prd_downtimes');
        Schema::dropIfExists('prd_maintenance_plans');
    }
};
