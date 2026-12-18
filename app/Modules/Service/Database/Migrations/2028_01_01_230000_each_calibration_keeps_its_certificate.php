<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৩২৩ — প্রতিটা ক্যালিব্রেশনের খাতা (ISO 17025-এর "calibration record"): কবে, কোন ল্যাব, সনদ নম্বর, পরেরটা কবে, কে লিখলেন।
 *   ⓘ আগে কেবল শেষ দিনটা যন্ত্রে থাকত — অডিটে আগেরগুলো দেখানো যেত না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_tool_calibrations')) {
            Schema::create('svc_tool_calibrations', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'svctoolcal_company_fk')->cascadeOnDelete();
                $t->foreignId('tool_id')->constrained('svc_tools', 'id', 'svctoolcal_tool_fk')->cascadeOnDelete();
                $t->date('calibrated_on');
                $t->string('lab', 120)->nullable();
                $t->string('cert_no', 60)->nullable();
                $t->date('next_due')->nullable();
                $t->string('note', 200)->nullable();
                $t->foreignId('user_id')->nullable()->constrained('users', 'id', 'svctoolcal_user_fk')->nullOnDelete();
                $t->timestamps();

                $t->index(['tool_id', 'calibrated_on'], 'svctoolcal_tool_on');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_tool_calibrations');
    }
};
