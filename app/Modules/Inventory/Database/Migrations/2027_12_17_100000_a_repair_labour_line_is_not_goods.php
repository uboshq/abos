<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সেবা পণ্য — মজুদ নেই (CO-র সিদ্ধান্ত ক, ১৬ ডিসেম্বর ২০২৬; Odoo "Service" / SAP item category DIEN)।
 *
 * ⓘ মেরামতের মজুরি, ডায়াগনসিস ফি, ইনস্টলেশন — বিলে লাইন হয়, আয় আর ভ্যাট যায়, কিন্তু গুদামে কিছু নেই।
 * ⛔ ডিফল্ট false — আজকের একটা পণ্যও বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('inv_products', 'is_service')) {
            Schema::table('inv_products', function (Blueprint $t): void {
                $t->boolean('is_service')->default(false)->after('track_serial');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('inv_products', 'is_service')) {
            Schema::table('inv_products', function (Blueprint $t): void {
                $t->dropColumn('is_service');
            });
        }
    }
};
