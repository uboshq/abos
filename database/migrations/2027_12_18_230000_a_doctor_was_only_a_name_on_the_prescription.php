<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ফার্মেসির ডাক্তারের তালিকা (মালিক, ১৮ ডিসেম্বর ২০২৬) — নাম, পদবি/ডিগ্রি, বিশেষজ্ঞতা, BMDC নম্বর, চেম্বার।
 *
 * ⓘ BMDC নম্বর কোম্পানিতে একবারই (ফাঁকা থাকতে পারে — MySQL-এ null একাধিক চলে)।
 * ⓘ ওষুধের বিলের Rx-এ doctor_id — নাম লেখা থাকে আগের মতো, তালিকার ডাক্তার বাছলে id-ও (FK নয়: ডাক্তার মুছলেও বিলের লেখা থাকে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sal_doctors')) {
            Schema::create('sal_doctors', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies');
                $table->string('name', 160);
                $table->string('designation', 160)->nullable();
                $table->string('specialty', 120)->nullable();
                $table->string('bmdc_no', 30)->nullable();
                $table->string('chamber', 200)->nullable();
                $table->string('phone', 30)->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->unique(['company_id', 'bmdc_no'], 'sal_doctors_bmdc_unique');
                $table->index(['company_id', 'is_active', 'name'], 'sal_doctors_list_idx');
            });
        }

        if (! Schema::hasColumn('sal_invoice_rx', 'doctor_id')) {
            Schema::table('sal_invoice_rx', function (Blueprint $table): void {
                $table->unsignedBigInteger('doctor_id')->nullable()->after('invoice_id')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::table('sal_invoice_rx', function (Blueprint $table): void {
            $table->dropIndex(['doctor_id']);
            $table->dropColumn('doctor_id');
        });
        Schema::dropIfExists('sal_doctors');
    }
};
