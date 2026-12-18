<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৮ — বাড়ির ভিজিটের চেকলিস্ট (ServiceM8-এর forms)। ⓘ আগে/পরের ছবি কাজের কাগজে থাকে ([[FieldService::photos()]]);
 *   এখানে কেবল চেকলিস্টের উত্তর — কোন কথা, কী ফল (ভিজিট শেষের সময়ের তালিকা ধরে রাখা, পরে সেটিং বদলালেও)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_field_visits', 'checks')) {
            return;
        }
        Schema::table('svc_field_visits', function (Blueprint $table) {
            $table->json('checks')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_field_visits', 'checks')) {
            return;
        }
        Schema::table('svc_field_visits', function (Blueprint $table) {
            $table->dropColumn('checks');
        });
    }
};
