<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫৪ — শিফট শেষের হস্তান্তর নোট: কী বাকি থাকল, কার জন্য; লেখকের খোলা কাজগুলো সঙ্গে জোড়া;
 *   যিনি পেলেন তিনি "পড়েছি" দেন।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_shift_notes')) {
            Schema::create('svc_shift_notes', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $t->text('note');
                $t->json('job_ids')->nullable();
                $t->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('read_at')->nullable();
                $t->foreignId('read_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();

                $t->index(['company_id', 'branch_id', 'created_at'], 'svc_shift_note_day');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_shift_notes');
    }
};
