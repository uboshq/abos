<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ গিফট কার্ডের গোপন কোড (PIN) — কার্ডের নম্বর জানলেই অন্য কেউ ভাঙাতে না পারে (মালিক, ১৯ ডিসেম্বর ২০২৬)।
 * ⓘ কেবল হ্যাশ থাকে। আগের কার্ডে ঘরটা ফাঁকা — ওগুলো আগের মতোই কেবল নম্বরে চলে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pos_gift_cards', 'pin_hash')) {
            Schema::table('pos_gift_cards', function (Blueprint $table): void {
                $table->string('pin_hash', 255)->nullable()->after('code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pos_gift_cards', 'pin_hash')) {
            Schema::table('pos_gift_cards', function (Blueprint $table): void {
                $table->dropColumn('pin_hash');
            });
        }
    }
};
