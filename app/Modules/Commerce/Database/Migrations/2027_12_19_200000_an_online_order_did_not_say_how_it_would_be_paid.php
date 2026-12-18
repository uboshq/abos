<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⓘ অনলাইন অর্ডারে টাকা কীভাবে আসবে — আগাম (prepaid) না হাতে পেয়ে (cod)। বাকির সীমার নিয়ম আর হাতে দেওয়ার
 *    দেয়াল এটা দেখে ([[OnlineOrders::place()]], [[OnlineOrders::move()]])। ⓘ পুরনো সারি cod — আগের মতোই সীমা দেখা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_orders', 'pay_mode')) {
            Schema::table('commerce_orders', function (Blueprint $table): void {
                $table->string('pay_mode', 8)->default('cod')->after('payment_state');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table): void {
            $table->dropColumn('pay_mode');
        });
    }
};
