<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ অনলাইনে মেরামতের অনুরোধ (১৮ ডিসেম্বর ২০২৬; ServiceTitan/Zoho FSM-এর "online booking")।
 * ⓘ গ্রাহক লগইন ছাড়া পাঠান; কাউন্টার "নেওয়া" দিলে ভরা জমার ফর্ম খোলে, জব হলে অনুরোধে বাঁধা থাকে; "না" দিলে কারণ।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_bookings')) {
            Schema::create('svc_bookings', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->string('name', 120);
                $t->string('phone', 30);
                $t->string('device_type', 30)->nullable();
                $t->string('brand', 60)->nullable();
                $t->string('model', 80)->nullable();
                $t->text('problem');
                $t->date('preferred_on')->nullable();
                $t->string('preferred_slot', 12)->nullable();
                $t->boolean('home_visit')->default(false);
                $t->string('address', 300)->nullable();
                $t->string('state', 12)->default('new');
                $t->string('decline_reason', 300)->nullable();
                $t->foreignId('job_card_id')->nullable()->constrained('svc_job_cards')->nullOnDelete();
                $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('handled_at')->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamps();
                $t->index(['company_id', 'state', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_bookings');
    }
};
