<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৮ — রিকল/প্রচারের SMS-এর খাতা ([[Recall]]): কোন ব্র্যান্ড-মডেল-সিরিয়াল, কী বার্তা, কতজনকে গেল,
 *   কতজন "বার্তা নয়" বলায় বাদ। কেবল যোগ হয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_recalls')) {
            return;
        }
        Schema::create('svc_recalls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->string('brand', 60);
            $t->string('model', 80)->nullable();
            $t->string('serial_from', 60)->nullable();
            $t->string('serial_to', 60)->nullable();
            $t->string('message', 320);
            $t->unsignedInteger('sent')->default(0);
            $t->unsignedInteger('opted_out')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['company_id', 'created_at'], 'svc_recall_when');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_recalls');
    }
};
