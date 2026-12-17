<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৪ — দামের তালিকার প্রতি কাজে টেকনিশিয়ানের নির্দিষ্ট কমিশন (RepairDesk commissions)।
 *   ⓘ খালি থাকলে আগের মতো প্রণোদনার % (ফাঁক ৩৩, [[ServiceReports::technicians()]])। কেবল হিসাব — টাকার ভাউচার নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_price_items', 'commission')) {
            return;
        }
        Schema::table('svc_price_items', function (Blueprint $table) {
            $table->decimal('commission', 18, 4)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_price_items', 'commission')) {
            return;
        }
        Schema::table('svc_price_items', function (Blueprint $table) {
            $table->dropColumn('commission');
        });
    }
};
