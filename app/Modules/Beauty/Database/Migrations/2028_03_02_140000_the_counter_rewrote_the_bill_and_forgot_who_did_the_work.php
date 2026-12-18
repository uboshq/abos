<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — কাউন্টার রাখা বিল খুলে শেষ করলে বিলের লাইনগুলো নতুন করে লেখে (SalesInvoiceService::replaceLines → lines()->delete());
 *   bw_bill_lines-এর FK cascadeOnDelete থাকায় "কে করলেন"-এর সব সারি সঙ্গে মুছে যেত — কমিশন, রিপোর্ট আর রসিদ কর্মী হারাত (Tab4 ধরল, CO ১৯ ডিসেম্বর)।
 * ⓘ এখন: লাইনের id ঐচ্ছিক আর মুছলে খালি (nullOnDelete, নতুন FK bwbl_line_ref_fk); সারি চেনে বিল + লাইনের ক্রম (line_no,
 *   অনন্য bwbl_invoice_line_no_uq)। খালি হওয়া সারি আবার বাঁধে [[\App\Modules\Beauty\Models\BillLine::rebind()]]।
 * ⓘ Sales-এ হাত নেই (লাইভের কোড)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bw_bill_lines', 'line_no')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->unsignedInteger('line_no')->nullable();
            });
            // ⓘ আগের সারিতে ক্রম — তার লাইন থেকে (বহনযোগ্য, সারি ধরে)
            foreach (DB::table('bw_bill_lines')->whereNotNull('sales_invoice_line_id')->get(['id', 'sales_invoice_line_id']) as $row) {
                DB::table('bw_bill_lines')->where('id', $row->id)
                    ->update(['line_no' => DB::table('sal_invoice_lines')->where('id', $row->sales_invoice_line_id)->value('line_no')]);
            }
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->dropForeign('bwbl_line_fk');
                $t->dropUnique('bwbl_line_unique');
            });
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->unsignedBigInteger('sales_invoice_line_id')->nullable()->change();
                $t->foreign('sales_invoice_line_id', 'bwbl_line_ref_fk')->references('id')->on('sal_invoice_lines')->nullOnDelete();
                $t->unique(['sales_invoice_id', 'line_no'], 'bwbl_invoice_line_no_uq');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bw_bill_lines', 'line_no')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->dropUnique('bwbl_invoice_line_no_uq');
                $t->dropForeign('bwbl_line_ref_fk');
                $t->dropColumn('line_no');
            });
        }
    }
};
