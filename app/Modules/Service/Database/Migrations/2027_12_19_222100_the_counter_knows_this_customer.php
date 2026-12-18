<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১২৪ — গ্রাহকের সতর্কতা (VIP, বাকি রাখেন, ঝামেলাপূর্ণ, ফোন করে নেবেন), ফোন নম্বর ধরে
 *   (RepairShopr-এর "customer alert", Shopmonkey-এর "customer notes/flags")। প্রতি জবে মাথায় দেখায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_customer_flags')) {
            Schema::create('svc_customer_flags', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->string('phone', 20);
                $t->string('kind', 20);
                $t->string('note', 300)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();

                $t->unique(['company_id', 'phone', 'kind'], 'svc_customer_flag_kind');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_customer_flags');
    }
};
