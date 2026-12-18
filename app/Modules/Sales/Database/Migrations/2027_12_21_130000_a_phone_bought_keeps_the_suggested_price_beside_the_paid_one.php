<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ পুরনো কেনায় প্রস্তাবিত দাম (দর − অবস্থার কাটা) শেষ দামের পাশে জমা (নমুনা-v2 s4; CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কাটার সারিগুলোও — কোন নিয়মে কত ([[BuyBackCuts]])। ⛔ `->after()` নেই: লাইভে কোন ঘর আছে তা ধরে নেওয়া হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sal_trade_ins', function (Blueprint $t): void {
            $t->decimal('suggested_price', 18, 4)->nullable();
            $t->json('price_cuts')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sal_trade_ins', function (Blueprint $t): void {
            $t->dropColumn(['suggested_price', 'price_cuts']);
        });
    }
};
