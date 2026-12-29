<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ পুরনো কেনার কাগজ জানে NID-র ছবি কোনটা — একই বিক্রেতার পরের কেনায় সেই ছবিই চলে (পুরনো-পণ্য-বিক্রেতা-পরিকল্পনা, ধাপ ২)।
 * ⓘ পুরনো কাগজে খালি থাকে: তখন কোন ছবিটা NID-র, লেখা হতো না — তাঁদের একবার নতুন ছবি লাগবে।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sal_trade_ins', function (Blueprint $t): void {
            $t->foreignId('nid_photo_id')->nullable()->after('seller_nid')->constrained('attachments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sal_trade_ins', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('nid_photo_id');
        });
    }
};
