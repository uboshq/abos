<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্রোডাকশন স্যুট, ধাপ ৪ (২২ ডিসেম্বর ২০২৬) — কাজের জায়গা ও ধাপ, শ্রম-মেশিনের খরচ, আদর্শ বনাম আসল।
 *
 * ⓘ SAP PP-র work center + routing, আর standard costing: কাজের জায়গার ঘণ্টার হার (শ্রম আর মেশিন আলাদা), BOM-এ ধাপ
 *   (কোন জায়গায় কত মিনিট), আদেশে আসল সময় — খরচ চলতি কাজে (১১২২) আর শোষিত শ্রম ও উপরিখরচের ঘরে (৫১৫৬)। আদেশ ছাড়ার
 *   মুহূর্তে আদর্শ খরচ আটকে রাখা (`standard`), বন্ধে পার্থক্য তিন ঘরে: দাম (৫১৫৫), পরিমাণ (৫১৫৭), শ্রম-মেশিন (৫১৫৮)।
 * ⓘ প্রতিটা ধাপ নিজের hasTable/hasColumn পাহারায়; FK-র নাম prdwc_/prdstp_/prdtm_ — এই ডাটাবেসে আর কোথাও নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prd_work_centers')) {
            Schema::create('prd_work_centers', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'prdwc_co_fk')->cascadeOnDelete();
                $table->string('code', 30);
                $table->string('name_en', 120);
                $table->string('name_bn', 120)->nullable();
                // machine | line | manual — হাতের কাজের জায়গায় মেশিনের হার শূন্য
                $table->string('kind', 12)->default('machine');
                $table->decimal('labour_rate', 18, 4)->default(0);
                $table->decimal('machine_rate', 18, 4)->default(0);
                $table->boolean('is_active')->default(true);
                $table->string('note', 300)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'prdwc_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();
                $table->unique(['company_id', 'code'], 'prdwc_code_uq');
            });
        }

        if (! Schema::hasTable('prd_bom_steps')) {
            Schema::create('prd_bom_steps', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('bom_id')->constrained('prd_boms', 'id', 'prdstp_bom_fk')->cascadeOnDelete();
                $table->foreignId('work_center_id')->constrained('prd_work_centers', 'id', 'prdstp_wc_fk')->restrictOnDelete();
                $table->string('name', 120);
                // এক BOM-এর ফলনে (yield_qty) কত মিনিট; প্রস্তুতির মিনিট আদেশপ্রতি একবার
                $table->decimal('minutes', 12, 2)->default(0);
                $table->decimal('setup_minutes', 12, 2)->default(0);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('prd_order_times')) {
            Schema::create('prd_order_times', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('order_id')->constrained('prd_orders', 'id', 'prdtm_ord_fk')->cascadeOnDelete();
                $table->foreignId('work_center_id')->constrained('prd_work_centers', 'id', 'prdtm_wc_fk')->restrictOnDelete();
                $table->string('step', 120)->nullable();
                $table->decimal('minutes', 12, 2);
                $table->decimal('labour_cost', 18, 4)->default(0);
                $table->decimal('machine_cost', 18, 4)->default(0);
                $table->date('logged_on');
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'prdtm_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->index('order_id', 'prdtm_ord_idx');
            });
        }

        $columns = [
            'conversion_cost' => fn (Blueprint $t) => $t->decimal('conversion_cost', 18, 4)->default(0),
            'standard' => fn (Blueprint $t) => $t->json('standard')->nullable(),
            'variance_price' => fn (Blueprint $t) => $t->decimal('variance_price', 18, 4)->default(0),
            'variance_qty' => fn (Blueprint $t) => $t->decimal('variance_qty', 18, 4)->default(0),
            'variance_conversion' => fn (Blueprint $t) => $t->decimal('variance_conversion', 18, 4)->default(0),
        ];

        foreach ($columns as $name => $add) {
            if (Schema::hasTable('prd_orders') && ! Schema::hasColumn('prd_orders', $name)) {
                Schema::table('prd_orders', function (Blueprint $table) use ($add): void {
                    $add($table);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['variance_conversion', 'variance_qty', 'variance_price', 'standard', 'conversion_cost'] as $name) {
            if (Schema::hasTable('prd_orders') && Schema::hasColumn('prd_orders', $name)) {
                Schema::table('prd_orders', function (Blueprint $table) use ($name): void {
                    $table->dropColumn($name);
                });
            }
        }

        Schema::dropIfExists('prd_order_times');
        Schema::dropIfExists('prd_bom_steps');
        Schema::dropIfExists('prd_work_centers');
    }
};
