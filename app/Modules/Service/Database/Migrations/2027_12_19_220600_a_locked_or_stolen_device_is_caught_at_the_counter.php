<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১১২ — জমায় অ্যাক্টিভেশন-লকের (iCloud/Google FRP) অবস্থা, আর কোম্পানির চুরি/আটকানো IMEI-সিরিয়ালের তালিকা
 *   ([[BlockedDevice]]): তালিকায় মিললে কাউন্টার যন্ত্র নেয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'activation_lock')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->string('activation_lock', 10)->nullable();
            });
        }
        if (! Schema::hasTable('svc_blocked_devices')) {
            Schema::create('svc_blocked_devices', function (Blueprint $t) {
                $t->id();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('code', 60);
                $t->string('reason', 20);
                $t->string('reported_by', 120)->nullable();
                $t->string('note', 500)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();

                $t->unique(['company_id', 'code'], 'svc_blocked_code');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_blocked_devices');
        if (Schema::hasColumn('svc_job_cards', 'activation_lock')) {
            Schema::table('svc_job_cards', fn (Blueprint $t) => $t->dropColumn('activation_lock'));
        }
    }
};
