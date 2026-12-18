<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪১ (১৯ ডিসেম্বর ২০২৬) — কোন যন্ত্রাংশ কোন মডেলে লাগে (RepairShopr/RepairDesk "part compatibility"):
 *   কোটেশনে যন্ত্রাংশের কোড লিখতে গেলে এই যন্ত্রের ব্র্যান্ড/মডেলে লাগা যন্ত্রাংশ আগে আসে ([[PartFit]])।
 *   ⓘ `model` ফাঁকা = সেই ব্র্যান্ডের সব মডেলে। ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_part_fits)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('svc_part_fits')) {
            return;
        }
        Schema::create('svc_part_fits', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('product_id')->index();
            $table->string('brand', 60);
            $table->string('model', 80)->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'brand', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('svc_part_fits');
    }
};
