<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — বুকিং থেকে বিল (নমুনা ট্যাব ৫, abos-64): বুকিং কোন বিলে গেল, যাতে একই বুকিং দুবার বিল না হয়
 *   ([[\App\Modules\Beauty\Services\BeautyCheckout::billBooking()]])। ⛔ FK-র নাম `bwa_`; ⛔ ->after() নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('bw_appointments', 'sales_invoice_id')) {
            return;
        }
        Schema::table('bw_appointments', function (Blueprint $t): void {
            $t->foreignId('sales_invoice_id')->nullable()->constrained('sal_invoices', 'id', 'bwa_sales_invoice_fk')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_appointments', 'sales_invoice_id')) {
            Schema::table('bw_appointments', function (Blueprint $t): void {
                $t->dropForeign('bwa_sales_invoice_fk');
                $t->dropColumn('sales_invoice_id');
            });
        }
    }
};
