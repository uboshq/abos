<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ জব কার্ড — সার্ভিস ম্যানেজমেন্ট S2 (পরিকল্পনার অংশ ১ আর ২)।
 *
 * ⓘ যন্ত্র জমা নেওয়ার কাগজটা এতদিন খাতায় বা কাগজের স্লিপে থাকত: কে দিল, কোন যন্ত্র, সাথে কী, কী অবস্থায়, কী সমস্যা।
 * ⓘ গ্রাহকের নাম আর ফোন লেখা থাকে (RmaCase-এর মতো) — বিল হওয়ার সময় (S4) গ্রাহকের খাতার সাথে জোড়া লাগে (`customer_id`)।
 * ⛔ টাকার ঘর নেই — অগ্রিম আর বিল কাউন্টার আর বিক্রয় দিয়ে যায় (S4); এখানে কেবল আনুমানিক খরচ, যা গ্রাহককে বলা হলো।
 * ⓘ পাসকোড এনক্রিপ্ট করা থাকে (Laravel `encrypted` cast) — দেখতে আলাদা অনুমতি, আর প্রতিবার দেখা অডিটে লেখা হয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('svc_job_cards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $t->string('document_no', 40);
            $t->dateTime('received_at');
            $t->date('promised_on')->nullable();
            $t->string('intake_kind', 20);
            $t->string('status', 30);
            $t->boolean('express')->default(false);

            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('customer_name', 200);
            $t->string('customer_phone', 30);

            $t->string('device_type', 20);
            $t->string('brand', 80)->nullable();
            $t->string('model', 120)->nullable();
            $t->string('imei1', 20)->nullable();
            $t->string('imei2', 20)->nullable();
            $t->string('serial_no', 80)->nullable();
            $t->string('color', 40)->nullable();

            // ⓘ ওয়ারেন্টি — জমার সময়ের ছবি: পরে বিক্রির কাগজ বদলালেও এই কার্ড কী দেখে নেওয়া হয়েছিল তা থাকে
            $t->foreignId('serial_number_id')->nullable()->constrained('inv_serial_numbers')->nullOnDelete();
            $t->date('sold_on')->nullable();
            $t->string('warranty_kind', 10)->nullable();
            $t->date('warranty_to')->nullable();
            $t->boolean('under_warranty')->default(false);
            $t->boolean('warranty_void')->default(false);

            $t->json('accessories')->nullable();
            $t->json('conditions')->nullable();
            $t->json('pre_checks')->nullable();
            $t->text('condition_note')->nullable();
            $t->text('problem');

            $t->text('passcode')->nullable();
            $t->string('passcode_kind', 10)->nullable();

            $t->decimal('estimate_amount', 18, 4)->nullable();
            $t->boolean('terms_accepted')->default(false);

            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->char('public_id', 36)->nullable();
            $t->timestamps();
            $t->softDeletes();

            $t->unique(['company_id', 'document_no'], 'svc_job_no');
            $t->index(['company_id', 'status'], 'svc_job_state');
            $t->index(['company_id', 'imei1'], 'svc_job_imei');
            $t->index(['company_id', 'customer_phone'], 'svc_job_phone');
            $t->unique('public_id', 'svc_job_public');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_job_cards');
    }
};
