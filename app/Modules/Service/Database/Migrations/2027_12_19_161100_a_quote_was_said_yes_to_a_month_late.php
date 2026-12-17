<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ২৯ (১৯ ডিসেম্বর ২০২৬) — কোটেশনের মেয়াদ: কবে পাঠানো হলো মনে রাখা।
 *   ⛔ আগে এক মাস পরেও পুরনো দামে "হ্যাঁ" নেওয়া যেত — যন্ত্রাংশের দাম ততদিনে বদলে গেছে।
 * ⓘ টেবিলের নাম মডেলের `$table` থেকে (svc_job_cards)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'quote_sent_at')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->timestamp('quote_sent_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'quote_sent_at')) {
            Schema::table('svc_job_cards', function (Blueprint $table) {
                $table->dropColumn('quote_sent_at');
            });
        }
    }
};
