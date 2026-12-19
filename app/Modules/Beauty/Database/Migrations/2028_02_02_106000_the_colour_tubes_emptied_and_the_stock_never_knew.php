<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — ব্যাকবারের মাল খরচ (abos-64; CO, ১৯ ডিসেম্বর): রং, ডেভেলপার, শ্যাম্পু সেবায় খরচ হতো, মজুদ জানত না —
 *   মাস শেষে গুদামে কম, খাতায় বেশি, আর সেবার খরচ শূন্য দেখাত।
 * ⓘ bw_backbar_uses = বুকিং-লাইনের কোন মাল কতটা বেরোল (প্রতি লাইন-মালে একবারই, bwbu_once); মজুদ কম হলে "short" — কাউন্টার থামে না।
 * ⓘ bw_service_recipes.role = colour/developer — রঙের ফর্মুলায় আসল গ্রাম থাকলে এই সারিগুলো রেসিপির বদলে সেটা ধরে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bw_service_recipes', 'role')) {
            Schema::table('bw_service_recipes', function (Blueprint $t): void {
                $t->string('role', 12)->nullable();
            });
        }
        if (! Schema::hasTable('bw_backbar_uses')) {
            Schema::create('bw_backbar_uses', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwbu_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwbu_branch_fk')->cascadeOnDelete();
                $t->foreignId('appointment_id')->constrained('bw_appointments', 'id', 'bwbu_appointment_fk')->cascadeOnDelete();
                $t->foreignId('appointment_line_id')->constrained('bw_appointment_lines', 'id', 'bwbu_line_fk')->cascadeOnDelete();
                $t->unsignedBigInteger('product_id');
                $t->unsignedBigInteger('warehouse_id')->nullable();
                $t->decimal('qty', 18, 4);
                $t->decimal('unit_cost', 18, 4)->default(0);
                $t->string('source', 10);
                $t->string('state', 10);
                $t->unsignedBigInteger('stock_movement_id')->nullable();
                $t->unsignedBigInteger('reversal_movement_id')->nullable();
                $t->string('note', 200)->nullable();
                $t->publicId();
                $t->timestamps();
                $t->unique(['appointment_line_id', 'product_id'], 'bwbu_once');
                $t->index(['branch_id', 'state', 'created_at'], 'bwbu_state_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_backbar_uses');
        if (Schema::hasColumn('bw_service_recipes', 'role')) {
            Schema::table('bw_service_recipes', function (Blueprint $t): void {
                $t->dropColumn('role');
            });
        }
    }
};
