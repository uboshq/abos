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
        }
        // ⓘ আগের সারিতে ক্রম — তার লাইন থেকে (বহনযোগ্য, সারি ধরে)। ⛔ পাহারার বাইরে আর কেবল ফাঁকা সারি, টুকরো করে (মাইগ্রেশনের
        //   নিরাপত্তা, ২০ ডিসেম্বর ২০২৬): ঘর বসার পর থামা চেষ্টা আবার চালালে ভরাটা আর বাদ পড়ে না
        DB::table('bw_bill_lines')->whereNull('line_no')->whereNotNull('sales_invoice_line_id')->orderBy('id')
            ->select(['id', 'sales_invoice_line_id'])
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('bw_bill_lines')->where('id', $row->id)
                        ->update(['line_no' => DB::table('sal_invoice_lines')->where('id', $row->sales_invoice_line_id)->value('line_no')]);
                }
            });
        // ⛔ প্রতিটা ধাপ আলাদা পাহারায় — MySQL-এ DDL ফেরে না, মাঝপথে থামা চেষ্টা আবার চালালে বাকিটুকুই হবে
        if (Schema::hasForeignKey('bw_bill_lines', 'bwbl_line_fk')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->dropForeign('bwbl_line_fk');
            });
        }
        if (Schema::hasIndex('bw_bill_lines', 'bwbl_line_unique')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->dropUnique('bwbl_line_unique');
            });
        }
        if (! $this->nullable('bw_bill_lines', 'sales_invoice_line_id')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->unsignedBigInteger('sales_invoice_line_id')->nullable()->change();
            });
        }
        if (! Schema::hasForeignKey('bw_bill_lines', 'bwbl_line_ref_fk')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->foreign('sales_invoice_line_id', 'bwbl_line_ref_fk')->references('id')->on('sal_invoice_lines')->nullOnDelete();
            });
        }
        if (! Schema::hasIndex('bw_bill_lines', 'bwbl_invoice_line_no_uq')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->unique(['sales_invoice_id', 'line_no'], 'bwbl_invoice_line_no_uq');
            });
        }
    }

    public function down(): void
    {
        /*
         * ⛔ ২৪ ডিসেম্বর ২০২৬ (TheBellMigrationGoesBackCleanly, 1553): bwbl_invoice_line_no_uq-এর প্রথম ঘর sales_invoice_id —
         *   বিলের FK সেটাকেই নিজের index হিসেবে ধরে, তাই সোজা মোছা যেত না। আগে বিলের ঘরে নিজের index, তারপর unique মোছা;
         *   প্রতিটা ধাপ নিজের পাহারায়।
         */
        if (Schema::hasIndex('bw_bill_lines', 'bwbl_invoice_line_no_uq')) {
            if (! Schema::hasIndex('bw_bill_lines', 'bwbl_invoice_idx')) {
                Schema::table('bw_bill_lines', function (Blueprint $t): void {
                    $t->index('sales_invoice_id', 'bwbl_invoice_idx');
                });
            }
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->dropUnique('bwbl_invoice_line_no_uq');
            });
        }
        if (Schema::hasForeignKey('bw_bill_lines', 'bwbl_line_ref_fk')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->dropForeign('bwbl_line_ref_fk');
            });
        }
        if (Schema::hasColumn('bw_bill_lines', 'line_no')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->dropColumn('line_no');
            });
        }
    }

    /** ⓘ ->change() ধাপের পাহারা: কলামটা এখনো null নিতে না পারলে তবেই বদলাও */
    private function nullable(string $table, string $column): bool
    {
        foreach (Schema::getColumns($table) as $c) {
            if ($c['name'] === $column) {
                return (bool) $c['nullable'];
            }
        }

        return false;
    }
};
