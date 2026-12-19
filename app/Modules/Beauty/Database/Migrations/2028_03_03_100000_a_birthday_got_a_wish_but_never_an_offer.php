<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — অফারের খাতা (CO, ১৯ ডিসেম্বর ২০২৬): জন্মদিন/বিবাহবার্ষিকীর অফার আর হারানো গ্রাহককে ফেরানোর অফার।
 * ⓘ প্রতিটা পাঠানো অফারের একটা সারি — কী ছাড় (শতাংশ আর/বা ব্যক্তিগত কুপন), কবে পর্যন্ত; "ফিরেছেন" পরে বুকিং থেকে পড়া হয়।
 * ⓘ চাবি তাগিদের চাবিই (`bw_retention_sends.nudge_key`) — একই অফার দুবার লেখা যায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_retention_offers')) {
            Schema::create('bw_retention_offers', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwro_company_fk')->cascadeOnDelete();
                $t->string('kind', 12);
                $t->string('occasion', 12);
                $t->string('nudge_key', 120);
                $t->unsignedBigInteger('customer_id');
                $t->unsignedTinyInteger('percent')->default(0);
                $t->unsignedBigInteger('coupon_id')->nullable();
                $t->date('valid_from');
                $t->date('valid_to');
                $t->unsignedBigInteger('sms_outbox_id')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users', 'id', 'bwro_user_fk')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->unique(['company_id', 'nudge_key'], 'bwro_key_uq');
                $t->index(['company_id', 'customer_id', 'kind', 'created_at'], 'bwro_customer_idx');
                $t->index(['company_id', 'kind', 'created_at'], 'bwro_kind_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_retention_offers');
    }
};
