<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি B2 — অপেক্ষার তালিকা (abos-64): বাতিল হওয়া ঘরের খবর অপেক্ষার মানুষ পেতেন না — রিসেপশন মনে রাখলে তবেই ফোন।
 * ⓘ bw_waitlist-এ পছন্দের কর্মী, অবস্থা, কোন বুকিং হলো; bw_waitlist_offers = কোন খালি ঘরের খবর কাকে গেল — একই ঘরে একজনকে একবারই (unique)।
 * ⓘ ->after() নেই (লাইভে মাঝপথে থামার শিক্ষা); FK নাম bwwl_/bwwo_ দিয়ে।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bw_waitlist', function (Blueprint $t): void {
            if (! Schema::hasColumn('bw_waitlist', 'professional_id')) {
                $t->foreignId('professional_id')->nullable()->constrained('bw_professionals', 'id', 'bwwl_professional_fk')->nullOnDelete();
            }
            if (! Schema::hasColumn('bw_waitlist', 'state')) {
                $t->string('state', 12)->default('waiting');
            }
            if (! Schema::hasColumn('bw_waitlist', 'appointment_id')) {
                $t->foreignId('appointment_id')->nullable()->constrained('bw_appointments', 'id', 'bwwl_appointment_fk')->nullOnDelete();
            }
            if (! Schema::hasColumn('bw_waitlist', 'note')) {
                $t->string('note', 200)->nullable();
            }
            if (! Schema::hasColumn('bw_waitlist', 'created_by')) {
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwwl_created_by_fk')->nullOnDelete();
            }
        });

        if (! Schema::hasTable('bw_waitlist_offers')) {
            Schema::create('bw_waitlist_offers', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwwo_company_fk')->cascadeOnDelete();
                $t->foreignId('waitlist_id')->constrained('bw_waitlist', 'id', 'bwwo_waitlist_fk')->cascadeOnDelete();
                $t->foreignId('freed_appointment_id')->constrained('bw_appointments', 'id', 'bwwo_freed_fk')->cascadeOnDelete();
                $t->dateTime('slot_from');
                $t->dateTime('slot_to');
                $t->foreignId('professional_id')->nullable()->constrained('bw_professionals', 'id', 'bwwo_professional_fk')->nullOnDelete();
                $t->unsignedBigInteger('sms_outbox_id')->nullable();
                $t->publicId();
                $t->timestamps();
                $t->unique(['waitlist_id', 'freed_appointment_id'], 'bwwo_once');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_waitlist_offers');
        Schema::table('bw_waitlist', function (Blueprint $t): void {
            foreach (['professional_id' => 'bwwl_professional_fk', 'appointment_id' => 'bwwl_appointment_fk', 'created_by' => 'bwwl_created_by_fk'] as $col => $fk) {
                if (Schema::hasColumn('bw_waitlist', $col)) {
                    $t->dropForeign($fk);
                    $t->dropColumn($col);
                }
            }
            foreach (['state', 'note'] as $col) {
                if (Schema::hasColumn('bw_waitlist', $col)) {
                    $t->dropColumn($col);
                }
            }
        });
    }
};
