<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ পেমেন্ট পদ্ধতি ব্যাংকের বাংলা QR রাখতে পারত না (মালিক, ১২ ডিসেম্বর ২০২৬: "সবভাবেই যাতে করা যায়"; বাংলা QR ধাপ ক/খ)।
 *
 * ⓘ ইসলামী বা ইস্টার্ন ব্যাংক দোকানকে একটা ছাপানো (স্থির) বাংলা QR দেয়। ওই লেখাটাই এখানে বসে — প্রতিটা "বাংলা QR" পদ্ধতির
 *   নিজের, কারণ টাকা যে ব্যাংকে যায় সেই পদ্ধতির খাতও সেই ব্যাংকের। কাউন্টার এটা থেকে বিলপ্রতি টাকাসহ QR বানায়
 *   ([[BanglaQr::forBill()]])।
 * ⓘ text, string নয় — EMVCo QR ৫১২ অক্ষর পর্যন্ত হতে পারে।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mdm_payment_methods', function (Blueprint $table): void {
            $table->text('bangla_qr')->nullable()->after('fee_percent');
        });
    }

    public function down(): void
    {
        Schema::table('mdm_payment_methods', function (Blueprint $table): void {
            $table->dropColumn('bangla_qr');
        });
    }
};
