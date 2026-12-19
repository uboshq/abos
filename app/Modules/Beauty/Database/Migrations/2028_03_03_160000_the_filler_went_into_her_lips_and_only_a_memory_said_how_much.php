<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — ক্লিনিক্যালের মুখের চার্ট (পরিকল্পনা §13 সারি 97, CO 19 ডিসেম্বর 2026): কোন জায়গায়, কোন মাল, কোন ব্যাচ, কতটা।
 *   ⛔ রোগ নির্ণয় বা প্রেসক্রিপশন নয় (সারি 99) — কেবল যা দেওয়া হলো তার রেকর্ড।
 *
 * - bw_face_chart_points — এক সেবার লাইনের এক জায়গা; নোট এনক্রিপ্ট করা (স্বাস্থ্যের তথ্য)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_face_chart_points')) {
            Schema::create('bw_face_chart_points', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwfcp_company_fk')->cascadeOnDelete();
                $t->foreignId('appointment_line_id')->constrained('bw_appointment_lines', 'id', 'bwfcp_line_fk')->cascadeOnDelete();
                $t->string('zone', 24);
                $t->unsignedBigInteger('product_id')->nullable();
                $t->unsignedBigInteger('batch_id')->nullable();
                $t->decimal('amount', 10, 3)->nullable();
                $t->string('unit', 8)->nullable();
                $t->text('note')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwfcp_user_fk')->nullOnDelete();
                $t->publicId();
                $t->timestamps();
                $t->index(['appointment_line_id'], 'bwfcp_line_idx');
                $t->index(['company_id', 'batch_id'], 'bwfcp_batch_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_face_chart_points');
    }
};
