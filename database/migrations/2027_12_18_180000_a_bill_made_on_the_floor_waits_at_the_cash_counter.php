<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কাউন্টারে পাঠান (অ্যাপোলোর "To Counter", মালিক ১৮ ডিসেম্বর ২০২৬) — একজন বিল বানিয়ে ক্যাশ কাউন্টারে পাঠান, ক্যাশিয়ার টাকা নেন।
 *
 * ⓘ বিলটা রাখা বিলই (parked_at, খসড়া) — কেবল কে আর কখন পাঠালেন। ক্যাশিয়ার তুললেও এই দুই ঘর থাকে: বিলটা কে বানিয়েছিলেন, পরে জানা যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sal_invoices', 'to_counter_at')) {
            Schema::table('sal_invoices', function (Blueprint $table): void {
                $table->timestamp('to_counter_at')->nullable()->after('parked_at');
                $table->foreignId('to_counter_by')->nullable()->after('to_counter_at')->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('sal_invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('to_counter_by');
            $table->dropColumn('to_counter_at');
        });
    }
};
