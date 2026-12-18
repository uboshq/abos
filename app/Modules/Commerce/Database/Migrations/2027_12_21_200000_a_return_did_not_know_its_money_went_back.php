<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D5ক (21 Dec 2026, CO): ফেরতের অনুরোধ তার টাকা ফেরতকে চেনে — একবারই ([[OnlineReturns::refund()]])।
 * ⓘ ফেরতের সারি অনলাইন টাকার ফেরতের পথেই ([[OnlinePayments::refund()]], সইসহ); এখানে কেবল জোড়া।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('commerce_returns', 'online_refund_id')) {
            Schema::table('commerce_returns', function (Blueprint $table) {
                $table->foreignId('online_refund_id')->nullable()->after('sales_return_id')->constrained('commerce_refunds', 'id', 'cmrt_rf_fk')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_returns', function (Blueprint $table) {
            $table->dropForeign('cmrt_rf_fk');
            $table->dropColumn('online_refund_id');
        });
    }
};
