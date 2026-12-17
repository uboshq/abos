<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৮ — দোকানের যন্ত্রপাতি (সোল্ডারিং স্টেশন, স্ক্রিন সেপারেটর…) টেকনিশিয়ানকে দেওয়া আর ফেরত
 *   (ServiceTitan / Zoho FSM-এর "tools & equipment"): কার কাছে কী, কবে থেকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_tools')) {
            Schema::create('svc_tools', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('code', 30);
                $t->string('name', 120);
                $t->string('note', 200)->nullable();
                $t->boolean('is_active')->default(true);
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();

                $t->unique(['company_id', 'code'], 'svc_tool_code');
            });
        }
        if (! Schema::hasTable('svc_tool_loans')) {
            Schema::create('svc_tool_loans', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('tool_id')->constrained('svc_tools')->cascadeOnDelete();
                $t->foreignId('technician_id')->constrained('svc_technicians');
                $t->timestamp('out_at');
                $t->foreignId('out_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('back_at')->nullable();
                $t->foreignId('back_by')->nullable()->constrained('users')->nullOnDelete();
                $t->string('back_note', 200)->nullable();
                $t->boolean('damaged')->default(false);
                $t->timestamps();

                $t->index(['tool_id', 'back_at'], 'svc_tool_loan_open');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_tool_loans');
        Schema::dropIfExists('svc_tools');
    }
};
