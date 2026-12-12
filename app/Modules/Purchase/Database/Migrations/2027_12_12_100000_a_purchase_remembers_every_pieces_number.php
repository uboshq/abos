<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ক্রয়ের সারি প্রতিটা পিসের নম্বর মনে রাখে ([[PurchaseSerials]]) — রিটেইল পরিকল্পনা অংশ ৬, কাজ ২ (12 Dec 2026)।
 *
 * ⓘ খসড়ায় নম্বরগুলো এখানেই থাকে (খাতায় নয়) — সইয়ের অপেক্ষায় থামা সরাসরি ক্রয়ও পরে পাকা হলে ঠিক ওই নম্বরগুলোই খাতায় তোলে।
 * `serials` = `{kind: imei|serial, pieces: [{no, no2}]}`; নম্বর-না-রাখা পণ্যে খালি।
 */
return new class extends Migration
{
    private const TABLES = ['pur_bill_lines', 'pur_receipt_lines', 'pur_return_lines'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->json('serials')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('serials');
            });
        }
    }
};
