<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫০ — দূর থেকে সাপোর্টের সেশন (সফটওয়্যারের কাজ): কোন উপায়ে, কতক্ষণ, কী হলো।
 *   ⛔ দূরের আইডি বা পাসওয়ার্ড কখনো রাখা হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_remote_sessions')) {
            return;
        }
        Schema::create('svc_remote_sessions', function (Blueprint $t) {
            $t->id();
            $t->publicId();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('job_card_id')->constrained('svc_job_cards')->cascadeOnDelete();
            $t->string('via', 20);
            $t->timestamp('started_at');
            $t->unsignedSmallInteger('minutes');
            $t->string('outcome', 20);
            $t->string('note', 300)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['job_card_id', 'started_at'], 'svc_remote_job');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_remote_sessions');
    }
};
