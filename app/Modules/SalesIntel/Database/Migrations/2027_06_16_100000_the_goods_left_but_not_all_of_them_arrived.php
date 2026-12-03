<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ডেলিভারি, ফেরত আর আদায়ের ঘর — নমুনা v3-এর পর্দা ৭–৯ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা ছিল না:
 * - ডেলিভারিতে "পৌঁছানো" লেখার জায়গা ছিল না, তাই কম পৌঁছানো ধরা পড়ত না (পাঠানো 120, পৌঁছানো 118 → 2 পিস কোথায়?)।
 * - ফেরতে কারণ ছিল না — মেয়াদ, ভাঙা আর না-বিক্রি একসাথে মিশে যেত।
 * - আদায়ে কীভাবে (নগদ/ব্যাংক/বিকাশ/চেক), কোন ব্যাংক, আর ব্যাংকে মিলেছে কি না — কিছুই ছিল না; SR-এর লেখা সরাসরি "জমা" হত।
 *
 * ── যা বসছে ─────────────────────────────────────────────────────────
 * সারি: `qty_reached` (ডেলিভারিতে পৌঁছানো, পিসে), `reason` (ফেরতের কারণ)।
 * মাথা: `method`, `bank_name`, আর মেলানোর অবস্থা `match_status` = claimed · matched · unmatched, কে কখন মেলালেন।
 * ⓘ আদায় গোনা হয় কেবল `matched` হলে (পরিকল্পনা §৪.৪) — অনুমোদিত হলেও না মিললে "দাবি"।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('si_entry_lines', function (Blueprint $table) {
            $table->decimal('qty_reached', 18, 3)->nullable()->after('qty');
            // expired · damaged · unsold · other
            $table->string('reason', 12)->nullable()->after('qty_free');
        });

        Schema::table('si_entries', function (Blueprint $table) {
            // cash · bank · mfs · cheque
            $table->string('method', 8)->nullable()->after('reference');
            $table->string('bank_name', 120)->nullable()->after('method');
            $table->string('match_status', 10)->nullable()->after('bank_name');
            $table->foreignId('matched_by')->nullable()->after('match_status')->constrained('users')->nullOnDelete();
            $table->timestamp('matched_at')->nullable()->after('matched_by');

            $table->index(['company_id', 'kind', 'match_status']);
        });
    }

    public function down(): void
    {
        Schema::table('si_entries', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'kind', 'match_status']);
            $table->dropConstrainedForeignId('matched_by');
            $table->dropColumn(['method', 'bank_name', 'match_status', 'matched_at']);
        });
        Schema::table('si_entry_lines', function (Blueprint $table) {
            $table->dropColumn(['qty_reached', 'reason']);
        });
    }
};
