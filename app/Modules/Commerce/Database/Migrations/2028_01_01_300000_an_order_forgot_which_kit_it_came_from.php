<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ abos-64-র পড়া (1 Jan 2028) — কিট ভেঙে লাইন হলে অর্ডার ভুলে যেত কোন কিট থেকে।
 *    এখন অর্ডারে কিটের নাম, সংখ্যা আর উপাদান (সেই মুহূর্তের) — কিট পরে বদলালে বা মুছলেও ([[Bundles::expand()]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_orders', 'kits')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                $table->json('kits')->nullable()->after('tags');
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->dropColumn('kits');
        });
    }
};
