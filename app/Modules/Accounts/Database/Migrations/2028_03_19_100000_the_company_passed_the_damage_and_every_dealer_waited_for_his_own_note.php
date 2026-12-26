<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ ড্যামেজ পাসের তালিকা — মালিক, ২৫ ডিসেম্বর ২০২৬ (পরামর্শ ক + খ)।
 *
 * ⓘ ডিপোর ব্যবসা: কোম্পানি মাসের ড্যামেজ একসাথে পাস করে পাঠায় — অনেক ডিলার আর সাব-ডিলারের। ⛔ আগে প্রতিটা পার্টির জন্য
 * আলাদা করে ক্রেডিট নোট লিখতে হত। এখন একটা তালিকা (DMP-…) — মাস, কোম্পানির পাস নম্বর, সারি ধরে পার্টি আর টাকা; সই একবার;
 * পোস্টে প্রতিটা সারির নিজের ক্রেডিট নোট (CN-…), পার্টির নিজের খাতায় (Dr ১১৫১ ড্যামেজ দাবি / Cr পার্টির পাওনা)।
 * ⓘ সাধারণ ক্রেডিট নোট যেমন ছিল তেমনই — এটা আলাদা কাজ, কোম্পানির সুইচে (`accounts.damage_pass`, ডিফল্ট বন্ধ)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_damage_passes', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('document_no', 64);
            // ⓘ কোন মাসের ড্যামেজ — Y-m
            $table->string('claim_month', 7);
            // ⓘ কোম্পানির পাসের কাগজ — নম্বর আর তারিখ
            $table->string('pass_ref', 64)->nullable();
            $table->date('pass_date')->nullable();
            $table->date('trx_date');
            $table->unsignedInteger('line_count')->default(0);
            $table->decimal('total', 18, 4)->default(0);
            $table->string('narration', 500)->nullable();
            $table->string('status', 16)->default('draft');
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'document_no'], 'acc_damage_pass_no_unique');
            $table->index(['company_id', 'status', 'claim_month'], 'acc_damage_pass_state');
        });

        Schema::create('acc_damage_pass_lines', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('damage_pass_id')->constrained('acc_damage_passes')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->unsignedBigInteger('customer_id');
            // ⓘ কোন পণ্যের ড্যামেজ — ইচ্ছা হলে; মাল নড়ে না (নষ্ট মাল বাজারেই নষ্ট), কেবল টাকা
            $table->unsignedBigInteger('product_id')->nullable();
            $table->decimal('qty', 18, 4)->nullable();
            $table->decimal('amount', 18, 4);
            $table->string('remark', 255)->nullable();
            // ⓘ পোস্টে তৈরি হওয়া পার্টির ক্রেডিট নোট
            $table->unsignedBigInteger('note_id')->nullable();
            $table->string('note_no', 64)->nullable();
            $table->timestamps();

            $table->index(['damage_pass_id', 'line_no'], 'acc_damage_pass_line_order');
            $table->index(['company_id', 'customer_id'], 'acc_damage_pass_line_party');
            $table->index('note_id', 'acc_damage_pass_line_note');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_damage_pass_lines');
        Schema::dropIfExists('acc_damage_passes');
    }
};
