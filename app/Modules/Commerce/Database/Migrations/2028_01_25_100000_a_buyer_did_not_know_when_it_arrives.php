<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ৩৫ — অর্ডারের সময়ে ক্রেতাকে বলা আনুমানিক পৌঁছানোর দিন ([[DeliveryPromise]])।
 * ⓘ খালি = কিছু বলা হয়নি (পিকআপ, দিন না লেখা জোন, হাবের অর্ডার, আর পুরনো অর্ডার); ⛔ পুরনো অর্ডারে মান বসানো হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_orders', 'expected_on')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->date('expected_on')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('commerce_orders', 'expected_on')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->dropColumn('expected_on');
            });
        }
    }
};
