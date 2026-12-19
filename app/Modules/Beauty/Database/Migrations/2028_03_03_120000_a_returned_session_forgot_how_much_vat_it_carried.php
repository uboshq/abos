<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — আগাম ব্যবহারের সারিতে নিট আর ভ্যাট (abos-64-এর review, CO ১৯ ডিসেম্বর ২০২৬): ওয়ালেট থেকে সেবায় ভ্যাট সেই দিনের হারে বসে;
 *   উল্টানোর সময় ঠিক সেই অঙ্কই উল্টাবে, মাঝে হার বদলালেও। পুরোনো সারিতে খালি (null) — ইঞ্জিন তখন আগের মতো ভাগ ধরে।
 * ⓘ শেষে যোগ (->after() নয়), হাতে-গোনা কলাম, তাই আলাদা সূচি লাগে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_prepaid_uses')) {
            return;
        }
        Schema::table('bw_prepaid_uses', function (Blueprint $t): void {
            if (! Schema::hasColumn('bw_prepaid_uses', 'net')) {
                $t->decimal('net', 18, 4)->nullable();
            }
            if (! Schema::hasColumn('bw_prepaid_uses', 'vat')) {
                $t->decimal('vat', 18, 4)->nullable();
            }
            if (! Schema::hasColumn('bw_prepaid_uses', 'vat_account_id')) {
                $t->unsignedBigInteger('vat_account_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('bw_prepaid_uses') && Schema::hasColumn('bw_prepaid_uses', 'net')) {
            Schema::table('bw_prepaid_uses', function (Blueprint $t): void {
                $t->dropColumn(['net', 'vat', 'vat_account_id']);
            });
        }
    }
};
