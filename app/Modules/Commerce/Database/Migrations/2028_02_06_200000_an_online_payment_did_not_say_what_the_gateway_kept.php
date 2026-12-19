<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৬৮ — অনলাইন টাকার সারিতে গেটওয়ের ফি: গেটওয়ে নিজে বললে সেটা, নইলে পদ্ধতির ফি% থেকে ([[GatewayFees]])।
 * ⓘ খাতায় ফি ওঠে settlement মিলানোর সময় ([[CardSettlements]]) — এখানে কেবল কত হওয়ার কথা আর কোথা থেকে জানা। ⛔ ->after() নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_online_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('commerce_online_payments', 'gateway_fee')) {
                $table->decimal('gateway_fee', 18, 4)->nullable();
            }
            if (! Schema::hasColumn('commerce_online_payments', 'gateway_fee_from')) {
                $table->string('gateway_fee_from', 10)->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['gateway_fee', 'gateway_fee_from'] as $column) {
            if (Schema::hasColumn('commerce_online_payments', $column)) {
                Schema::table('commerce_online_payments', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
