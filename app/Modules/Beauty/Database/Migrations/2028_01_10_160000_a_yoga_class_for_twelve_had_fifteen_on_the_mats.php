<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ক্লাস বুকিং (পরিকল্পনা §13 সারি ১০) — যোগব্যায়াম/ওয়েলনেস ক্লাস, আসন সীমিত।
 * ⓘ ক্লাসের কর্মী আর রুম ধরে একটা "ঘর-বুকিং" (bw_class_sessions.appointment_id); প্রতিটা আসন অতিথির নিজের বুকিং
 *   (bw_appointments.class_session_id) — তাই বিল, মনে করানো, প্যাকেজ/ক্লাস-ক্রেডিট আর সদস্যের সুবিধা আগের পথেই চলে।
 * ⛔ প্রতিটা ধাপ আলাদা guard-এ; ->after() নেই; FK/সূচির নাম bwcls_ দিয়ে অনন্য।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_class_sessions')) {
            Schema::create('bw_class_sessions', function (Blueprint $t): void {
                $t->id();
                $t->unsignedBigInteger('company_id');
                $t->unsignedBigInteger('branch_id');
                $t->unsignedBigInteger('service_id');
                $t->unsignedBigInteger('professional_id')->nullable();
                $t->unsignedBigInteger('appointment_id');
                $t->dateTime('starts_at');
                $t->dateTime('ends_at');
                $t->unsignedInteger('seats');
                $t->decimal('price', 18, 4)->default(0);
                $t->string('state', 12)->default('open');
                $t->unsignedBigInteger('created_by')->nullable();
                $t->uuid('public_id');
                $t->timestamps();
                $t->foreign('company_id', 'bwcls_company_fk')->references('id')->on('companies')->cascadeOnDelete();
                $t->foreign('branch_id', 'bwcls_branch_fk')->references('id')->on('branches')->cascadeOnDelete();
                $t->foreign('service_id', 'bwcls_service_fk')->references('id')->on('bw_services')->restrictOnDelete();
                $t->foreign('professional_id', 'bwcls_pro_fk')->references('id')->on('bw_professionals')->nullOnDelete();
                $t->foreign('appointment_id', 'bwcls_host_fk')->references('id')->on('bw_appointments')->cascadeOnDelete();
                $t->foreign('created_by', 'bwcls_user_fk')->references('id')->on('users')->nullOnDelete();
                $t->unique('public_id', 'bwcls_public_uq');
                $t->unique('appointment_id', 'bwcls_host_uq');
                $t->index(['branch_id', 'starts_at'], 'bwcls_branch_at_ix');
            });
        }

        if (! Schema::hasColumn('bw_appointments', 'class_session_id')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->unsignedBigInteger('class_session_id')->nullable();
            });
        }
        if (! Schema::hasIndex('bw_appointments', 'bwap_class_ix')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->index('class_session_id', 'bwap_class_ix');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('bw_appointments', 'bwap_class_ix')) {
            Schema::table('bw_appointments', fn (Blueprint $t) => $t->dropIndex('bwap_class_ix'));
        }
        if (Schema::hasColumn('bw_appointments', 'class_session_id')) {
            Schema::table('bw_appointments', fn (Blueprint $t) => $t->dropColumn('class_session_id'));
        }
        Schema::dropIfExists('bw_class_sessions');
    }
};
