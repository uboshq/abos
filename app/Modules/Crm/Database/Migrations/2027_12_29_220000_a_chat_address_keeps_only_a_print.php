<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ওয়েবসাইট-চ্যাটের কথোপকথনের ঠিকানায় দর্শকের কাঁচা চাবি ছিল (`web:<উইজেট>:<চাবি>`) — এখন কেবল তার sha256
 *   ([[LiveChat::addressOf()]], Service Mgt-এর রিভিউ, CO ২১ ডিসেম্বর ২০২৬)। আগের সারিগুলোর চাবিও এখানে ছাপে বদলায়;
 *   দর্শকের ব্রাউজারে চাবি একই থাকে, তাই তাঁর চলমান কথা ছেঁড়ে না।
 * ⓘ আবার চালালেও ক্ষতি নেই — ৬৪ অঙ্কের hex আগেই ছাপ, ছোঁয়া হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('crm_conversations')) {
            return;
        }
        DB::table('crm_conversations')->where('channel', 'chat')->where('address', 'like', 'web:%')->orderBy('id')
            ->select(['id', 'address'])
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    if (preg_match('/^web:(\d+):([A-Za-z0-9]+)$/', (string) $row->address, $m) !== 1 || preg_match('/^[0-9a-f]{64}$/', $m[2]) === 1) {
                        continue;
                    }
                    DB::table('crm_conversations')->where('id', $row->id)->update(['address' => 'web:'.$m[1].':'.hash('sha256', $m[2])]);
                }
            });
    }

    public function down(): void
    {
        /* ⓘ ছাপ থেকে চাবি ফেরে না — ইচ্ছাকৃত */
    }
};
