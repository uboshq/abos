<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — দলের বুকিং (বিয়ে/অনুষ্ঠান; abos-64, CO ১৯ ডিসেম্বর): কনে আর ছয় বান্ধবী এক বুকিংয়ে — কে কোন সেবা কার কাছে, আর বিল
 *   একসাথে না অতিথি ধরে ভাগ। আগে প্রতিজনের আলাদা বুকিং বানাতে হতো, জমা আর বিল এলোমেলো হতো।
 * ⓘ লাইনে অতিথির নাম আর কোন বিলে গেল (ভাগ করা বিলে প্রতিটা লাইন নিজের বিল জানে); বুকিংয়ে দলের নাম আর একসাথে/পরপর।
 * ⓘ ->after() নেই; FK নাম bwal_ দিয়ে।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bw_appointment_lines', function (Blueprint $t): void {
            if (! Schema::hasColumn('bw_appointment_lines', 'guest_name')) {
                $t->string('guest_name', 80)->nullable();
            }
            if (! Schema::hasColumn('bw_appointment_lines', 'sales_invoice_id')) {
                $t->foreignId('sales_invoice_id')->nullable()->constrained('sal_invoices', 'id', 'bwal_sales_invoice_fk')->nullOnDelete();
            }
        });
        Schema::table('bw_appointments', function (Blueprint $t): void {
            if (! Schema::hasColumn('bw_appointments', 'group_name')) {
                $t->string('group_name', 120)->nullable();
            }
            if (! Schema::hasColumn('bw_appointments', 'group_mode')) {
                $t->string('group_mode', 12)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('bw_appointment_lines', function (Blueprint $t): void {
            if (Schema::hasColumn('bw_appointment_lines', 'sales_invoice_id')) {
                $t->dropForeign('bwal_sales_invoice_fk');
                $t->dropColumn('sales_invoice_id');
            }
            if (Schema::hasColumn('bw_appointment_lines', 'guest_name')) {
                $t->dropColumn('guest_name');
            }
        });
        Schema::table('bw_appointments', function (Blueprint $t): void {
            foreach (['group_name', 'group_mode'] as $col) {
                if (Schema::hasColumn('bw_appointments', $col)) {
                    $t->dropColumn($col);
                }
            }
        });
    }
};
