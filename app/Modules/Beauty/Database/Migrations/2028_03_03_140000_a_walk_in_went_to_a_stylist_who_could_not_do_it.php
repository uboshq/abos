<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — ওয়াক-ইনের পালা (পরিকল্পনা §13 সারি 25, CO 19 ডিসেম্বর 2026): পালা দক্ষতা দেখত না, সামনের বুকিং দেখত না, আর গ্রাহক নিজে
 *   কর্মী চাইলেও সেটা পালায় গুনত।
 *
 * - bw_queue_tickets.service_ids — টোকেনের সেবাগুলো (বিউটির সেবা-তালিকার id); থাকলে কেবল দক্ষ কর্মী পালায় আসেন
 * - bw_queue_tickets.requested — গ্রাহক নিজে কর্মী চাইলেন; এই কাজ পালায় গোনা হয় না (নেইল সেলুনের "request" নিয়ম)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bw_queue_tickets', 'service_ids')) {
            Schema::table('bw_queue_tickets', function (Blueprint $t): void {
                $t->json('service_ids')->nullable();
            });
        }
        if (! Schema::hasColumn('bw_queue_tickets', 'requested')) {
            Schema::table('bw_queue_tickets', function (Blueprint $t): void {
                $t->boolean('requested')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_queue_tickets', 'service_ids')) {
            Schema::table('bw_queue_tickets', function (Blueprint $t): void {
                $t->dropColumn(['service_ids', 'requested']);
            });
        }
    }
};
