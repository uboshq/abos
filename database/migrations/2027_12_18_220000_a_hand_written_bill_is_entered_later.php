<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ হাতের বিল পরে তোলা (অ্যাপোলোর Manual Billing, মালিক ১৮ ডিসেম্বর ২০২৬; [[CounterFeatures]] `manual_bill`) —
 *   বিদ্যুৎ/নেট না থাকায় হাতে লেখা বিল পরে কাউন্টারে তোলা হয়: হাতের বিলের নম্বর আর আসল তারিখসহ।
 * ⓘ একই কোম্পানিতে একই হাতের নম্বর দুবার নয় — দুবার তুললে বিক্রি দ্বিগুণ হত।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sal_invoices', 'manual_no')) {
            Schema::table('sal_invoices', function (Blueprint $table): void {
                $table->string('manual_no', 40)->nullable()->after('to_counter_by');
                $table->unique(['company_id', 'manual_no']);
            });
        }
    }

    public function down(): void
    {
        Schema::table('sal_invoices', function (Blueprint $table): void {
            $table->dropUnique(['company_id', 'manual_no']);
            $table->dropColumn('manual_no');
        });
    }
};
