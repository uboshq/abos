<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি একাডেমি (Tab2-এর review, CO ১৯ ডিসেম্বর ২০২৬): আদায়ের ভ্যাট কোন খাতে বসেছিল, সারিতেই (vat_account_id) —
 *   ফেরতের ভ্যাট সেই খাত থেকেই কমে, কোর্সের হার পরে বদলালেও।
 * ⓘ ফর্মের চাবি ভর্তি ধরে unique (আগে গোটা কোম্পানিতে) — অন্য ভর্তির চাবি পাঠালে আগের আদায়ের সূত্র ফেরে না, ভাঙেও না।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bw_enrolment_payments', function (Blueprint $t) {
            if (! Schema::hasColumn('bw_enrolment_payments', 'vat_account_id')) {
                $t->foreignId('vat_account_id')->nullable()->constrained('accounts', 'id', 'bwacp_vat_account_fk')->restrictOnDelete();
            }
        });
        // ⛔ প্রতিটা ধাপ আলাদা পাহারায় — MySQL-এ DDL ফেরে না, আগের চেষ্টা মাঝপথে থেমে থাকতে পারে (ডেমোতে 1061, ১৯ ডিসেম্বর)
        if (! Schema::hasIndex('bw_enrolment_payments', 'bwacp_enrol_key_uq')) {
            Schema::table('bw_enrolment_payments', function (Blueprint $t) {
                $t->unique(['enrolment_id', 'idempotency_key'], 'bwacp_enrol_key_uq');
            });
        }
        if (Schema::hasIndex('bw_enrolment_payments', 'bwacp_key_uq')) {
            // ⓘ পুরনো unique-টাই company_id-র FK-কে সূচি দিত — আগে নিজের সূচি, নইলে MySQL 1553-এ ফেলে দেওয়া যায় না
            if (! Schema::hasIndex('bw_enrolment_payments', 'bwacp_company_ix')) {
                Schema::table('bw_enrolment_payments', function (Blueprint $t) {
                    $t->index('company_id', 'bwacp_company_ix');
                });
            }
            Schema::table('bw_enrolment_payments', function (Blueprint $t) {
                $t->dropUnique('bwacp_key_uq');
            });
        }
    }

    public function down(): void
    {
        // ⛔ প্রতিটা ধাপ আলাদা পাহারায়; ভর্তির unique-টাই enrolment_id-র FK-কে সূচি দেয় — আগে নিজের সূচি, নইলে MySQL 1553
        //   (nL2, ২৩ ডিসেম্বর ২০২৬: TheBellMigrationGoesBackCleanlyTest-এ পুরো স্কিমা নামাতে এখানে থামত)
        if (! Schema::hasIndex('bw_enrolment_payments', 'bwacp_key_uq')) {
            Schema::table('bw_enrolment_payments', function (Blueprint $t) {
                $t->unique(['company_id', 'idempotency_key'], 'bwacp_key_uq');
            });
        }
        if (Schema::hasIndex('bw_enrolment_payments', 'bwacp_enrol_key_uq')) {
            if (! Schema::hasIndex('bw_enrolment_payments', 'bwacp_enrol_ix')) {
                Schema::table('bw_enrolment_payments', function (Blueprint $t) {
                    $t->index('enrolment_id', 'bwacp_enrol_ix');
                });
            }
            Schema::table('bw_enrolment_payments', function (Blueprint $t) {
                $t->dropUnique('bwacp_enrol_key_uq');
            });
        }
        Schema::table('bw_enrolment_payments', function (Blueprint $t) {
            if (Schema::hasColumn('bw_enrolment_payments', 'vat_account_id')) {
                $t->dropForeign('bwacp_vat_account_fk');
                $t->dropColumn('vat_account_id');
            }
        });
    }
};
