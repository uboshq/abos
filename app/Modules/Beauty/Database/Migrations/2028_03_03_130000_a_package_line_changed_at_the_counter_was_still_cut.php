<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ বিউটি — বিল নিশ্চিতের সময় প্যাকেজ/ওয়ালেট কাটা হত বিলের লাইন না দেখেই; কাউন্টারে লাইনটা মুছে বা দাম বসিয়ে নিশ্চিত করলেও কাটত,
 *   আর কাটা বা টিপের ভাউচার আটকালে কেবল লগে যেত — কেউ দেখত না (Tab2-এর review, CO 19 ডিসেম্বর 2026)।
 *
 * - bw_bill_lines.appointment_line_id — বিলের কোন লাইন কোন বুকিং-লাইনের (প্যাকেজের লাইন মেলাতে); কর্মী ছাড়া লাইনও সারি পায়,
 *   তাই professional_id ঐচ্ছিক (কমিশন, রসিদ আর রিপোর্ট আগেই খালি কর্মী সামলায়)
 * - bw_appointment_lines.settle_failed_reason — কাটা হয়নি কেন; বিলের পাতা আর আজকের পাতায় দেখায়, "আবার চালাও"
 * - bw_tips.post_failed_reason — টিপের ভাউচার বসেনি কেন; posted_on — ভাউচারের তারিখ (কমিশন, পুল, আমার দিন, দিনের শেষ এটা ধরে)
 */
return new class extends Migration
{
    public function up(): void
    {
        // ⛔ প্রতিটা ধাপ আলাদা পাহারায় — মাঝপথে থামা চেষ্টা আবার চালালে বাকিটুকুই হবে
        if (Schema::hasForeignKey('bw_bill_lines', 'bwbl_professional_fk')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->dropForeign('bwbl_professional_fk');
            });
        }
        if (! $this->nullable('bw_bill_lines', 'professional_id')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->unsignedBigInteger('professional_id')->nullable()->change();
            });
        }
        if (! Schema::hasForeignKey('bw_bill_lines', 'bwbl_pro_ref_fk')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->foreign('professional_id', 'bwbl_pro_ref_fk')->references('id')->on('bw_professionals')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('bw_bill_lines', 'appointment_line_id')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->foreignId('appointment_line_id')->nullable()->constrained('bw_appointment_lines', 'id', 'bwbl_appt_line_fk')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('bw_appointment_lines', 'settle_failed_reason')) {
            Schema::table('bw_appointment_lines', function (Blueprint $t): void {
                $t->string('settle_failed_reason', 255)->nullable();
            });
        }
        if (! Schema::hasColumn('bw_tips', 'post_failed_reason')) {
            Schema::table('bw_tips', function (Blueprint $t): void {
                $t->string('post_failed_reason', 255)->nullable();
            });
        }
        if (! Schema::hasColumn('bw_tips', 'posted_on')) {
            Schema::table('bw_tips', function (Blueprint $t): void {
                $t->date('posted_on')->nullable();
            });
        }
        // ⓘ আগে বসা টিপ — তারিখ তার ভাউচার থেকে (বহনযোগ্য correlated subquery, MySQL আর SQLite দুটোতেই)।
        // ⛔ পাহারার বাইরে, কেবল ফাঁকা সারি (মাইগ্রেশনের নিরাপত্তা, ২০ ডিসেম্বর ২০২৬) — ঘর বসার পর থামলে আবার চালানোয় ভরা হয়
        DB::table('bw_tips')->whereNotNull('voucher_id')->whereNull('posted_on')->update([
            'posted_on' => DB::raw('(select v.trx_date from vouchers v where v.id = bw_tips.voucher_id)'),
        ]);
        if (! Schema::hasIndex('bw_tips', 'bwt_posted_on_idx')) {
            Schema::table('bw_tips', function (Blueprint $t): void {
                $t->index(['branch_id', 'posted_on'], 'bwt_posted_on_idx');
            });
        }
        // ⓘ নামা-ওঠার পরে down()-এর রেখে যাওয়া branch_id-এর সূচি — এখন bwt_posted_on_idx-ই FK-এর পেছনে, তাই বাড়তিটা তোলা
        if (Schema::hasIndex('bw_tips', 'bwt_posted_on_idx') && Schema::hasIndex('bw_tips', 'bwt_branch_idx')) {
            Schema::table('bw_tips', function (Blueprint $t): void {
                $t->dropIndex('bwt_branch_idx');
            });
        }
    }

    public function down(): void
    {
        /*
         * ⛔ MySQL `bwt_posted_on_idx` (branch_id, posted_on)-কেই `bwt_branch_fk`-এর পেছনের সূচি বানিয়ে নেয় — তাই আগে branch_id-এর
         *   নিজের সূচি, তারপর পুরনোটা তোলা (1553, TheBellMigrationGoesBackCleanlyTest, ২২ ডিসেম্বর ২০২৬); প্রতিটা ধাপ নিজের পাহারায়।
         */
        if (Schema::hasIndex('bw_tips', 'bwt_posted_on_idx') && ! Schema::hasIndex('bw_tips', 'bwt_branch_idx')) {
            Schema::table('bw_tips', function (Blueprint $t): void {
                $t->index(['branch_id'], 'bwt_branch_idx');
            });
        }
        if (Schema::hasIndex('bw_tips', 'bwt_posted_on_idx')) {
            Schema::table('bw_tips', function (Blueprint $t): void {
                $t->dropIndex('bwt_posted_on_idx');
            });
        }
        if (Schema::hasColumn('bw_tips', 'posted_on')) {
            Schema::table('bw_tips', function (Blueprint $t): void {
                $t->dropColumn(['posted_on', 'post_failed_reason']);
            });
        }
        if (Schema::hasColumn('bw_appointment_lines', 'settle_failed_reason')) {
            Schema::table('bw_appointment_lines', function (Blueprint $t): void {
                $t->dropColumn('settle_failed_reason');
            });
        }
        if (Schema::hasColumn('bw_bill_lines', 'appointment_line_id')) {
            Schema::table('bw_bill_lines', function (Blueprint $t): void {
                $t->dropForeign('bwbl_appt_line_fk');
                $t->dropColumn('appointment_line_id');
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
