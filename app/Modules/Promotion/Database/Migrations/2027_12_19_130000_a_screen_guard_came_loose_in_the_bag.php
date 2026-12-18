<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কম্বোর আনুষাঙ্গিক "ফোনে লাগিয়ে দেওয়া" (মালিক, ১৭ ডিসেম্বর ২০২৬; নমুনা v2 অমিল ২৯)।
 * ⓘ টেম্পার্ড গ্লাস/কভার কম্বোর ফোনেই লাগিয়ে দেওয়া হয় — কাউন্টারের সারিতে "লাগিয়ে দেওয়া — সারি n-এর ফোনে", যাতে
 *   দোকানি ফোন দেওয়ার আগে লাগাতে ভোলেন না, আর রসিদ পড়ে বোঝা যায় কোনটা কোন ফোনে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('promotion_combo_items', 'fitted')) {
            Schema::table('promotion_combo_items', function (Blueprint $table): void {
                $table->boolean('fitted')->default(false)->after('min_qty');
            });
        }
    }

    public function down(): void
    {
        Schema::table('promotion_combo_items', function (Blueprint $table): void {
            $table->dropColumn('fitted');
        });
    }
};
