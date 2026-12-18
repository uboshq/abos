<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ পিসের নম্বরের ধরন — IMEI না সিরিয়াল (মালিক, ১৭ ডিসেম্বর ২০২৬: "যেটা সিলেক্ট থাকবে এটা চাবে শুধু")।
 * ⓘ আগে "নম্বর রাখা" মানেই কেনার পর্দা IMEI-১/২ চাইত — ল্যাপটপ, চার্জারেও।
 * ⓘ পুরনোরা 'imei'; তবে যে পণ্যের পিসে কেবল সিরিয়াল, কোনো IMEI নেই — সেটা 'serial' (নইলে পুরনো ল্যাপটপ হঠাৎ IMEI চাইত)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('inv_products', 'serial_kind')) {
            Schema::table('inv_products', function (Blueprint $table): void {
                $table->string('serial_kind', 8)->default('imei')->after('track_serial');
            });
        }

        DB::table('inv_products as p')->where('p.track_serial', true)
            ->whereExists(fn ($q) => $q->from('inv_serial_numbers as s')->whereColumn('s.product_id', 'p.id'))
            ->whereNotExists(fn ($q) => $q->from('inv_serial_numbers as s')
                ->join('inv_serial_identifiers as i', 'i.serial_number_id', '=', 's.id')
                ->whereColumn('s.product_id', 'p.id')->whereIn('i.kind', ['IMEI1', 'IMEI2']))
            ->update(['serial_kind' => 'serial']);
    }

    public function down(): void
    {
        Schema::table('inv_products', function (Blueprint $table): void {
            $table->dropColumn('serial_kind');
        });
    }
};
