<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ দোকানের নিজের EAN-13-এর গোনার খাতা ([[OwnBarcode]]) — 12 Dec 2026, রিটেইল পরিকল্পনা অংশ ৬।
 *
 * ⓘ প্রতি কোম্পানি × শুরুর অঙ্কে একটা সারি: শেষ যে ক্রমিকটা দেওয়া হয়েছে। নম্বর দেওয়ার সময় সারিটা
 * lockForUpdate-এ ধরা হয়, তাই দুই জন একসাথে চাপলেও একই নম্বর দুই পণ্যে বসে না।
 *
 * ⚠️ কেন NumberSeries নয়: ওটা কাগজের নম্বর — শাখা, অর্থবছর আর "ইস্যু হওয়া নম্বর"-এর খাতা ধরে চলে।
 * বারকোড পণ্যের গায়ে সারা জীবন থাকে, বছর বা শাখা বদলালে বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_own_barcode_counters', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('prefix', 3);
            $table->unsignedBigInteger('last_seq')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'prefix'], 'inv_own_barcode_counters_company_prefix_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_own_barcode_counters');
    }
};
