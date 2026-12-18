<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৩৪ — মডেলের সার্ভিস বুলেটিন (Salesforce FSM / RepairShopr-এর "knowledge / service bulletin"):
 *   "এই মডেলে চার্জিং আইসি আগে দেখুন" — ব্র্যান্ড আর মডেলের অংশ মিললে কাজের পাতায় টেকনিশিয়ানের চোখে পড়ে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_bulletins')) {
            Schema::create('svc_bulletins', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('brand', 60)->nullable();
                $t->string('model_match', 80);
                $t->string('title', 150);
                $t->text('body');
                $t->boolean('is_active')->default(true);
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();

                $t->index(['company_id', 'is_active'], 'svc_bulletin_active');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_bulletins');
    }
};
