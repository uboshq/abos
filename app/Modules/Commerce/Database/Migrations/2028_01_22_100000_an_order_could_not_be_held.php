<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ২৯ — অর্ডার কারণসহ আটকে রাখা ("ক্রেতার ঠিকানা মিলছে না", "মাল ভাঙা এসেছে")।
 * ⓘ আটকানো থাকলে তৈরি, হাতে দেওয়া আর কুরিয়ার বুক হয় না; ছাড়লে আবার চলে ([[OrderHolds]])।
 * ⓘ কে কখন আটকালেন বা ছাড়লেন — অর্ডারের নিজের অডিটে (IsAudited)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_orders', 'held_at')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->timestamp('held_at')->nullable();
                $table->string('hold_reason', 255)->nullable();
                $table->foreignId('held_by')->nullable()->constrained('users', 'id', 'cmo_held_by_fk')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_orders', 'held_at')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->dropForeign('cmo_held_by_fk');
                $table->dropColumn(['held_at', 'hold_reason', 'held_by']);
            });
        }
    }
};
