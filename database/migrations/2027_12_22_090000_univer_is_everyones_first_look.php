<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * ⭐ Univer (চাবি `blue`) সবার রূপ — ABOS, Adi, Managio সবখানে (মালিক, ২০ ডিসেম্বর ২০২৬: "সবাইকে বাই ডিফল্ট ইউনিভারের চেহারা …
 *   যার যা আছে সব কিছুই চেঞ্জ হয়ে ইউনিভারে চলে আসবে … কেউ যদি চেঞ্জ করতে চায় তাহলে এটা ইউবসে যাবে")।
 *   আগের মতোই (2027_12_15_090000): সবার পছন্দ আগে ফাইলে রাখা, তারপর সবাই blue, কলামের ডিফল্টও blue; ফেরত নিলে আগের পছন্দ ফেরে।
 */
return new class extends Migration
{
    private const BACKUP = 'ui-before-univer-default-20dec.json';

    public function up(): void
    {
        if (! Schema::hasColumn('users', 'ui')) {
            return;
        }

        if (! Storage::disk('local')->exists(self::BACKUP)) {
            Storage::disk('local')->put(self::BACKUP, (string) json_encode(DB::table('users')->orderBy('id')->pluck('ui', 'id')->all(), JSON_PRETTY_PRINT));
        }

        DB::table('users')->update(['ui' => 'blue']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('ui', 64)->default('blue')->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'ui')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('ui', 64)->default(config('abos.login_brand') === 'managio' ? 'navy' : 'rose')->change();
        });

        $saved = Storage::disk('local')->exists(self::BACKUP)
            ? (array) json_decode((string) Storage::disk('local')->get(self::BACKUP), true)
            : [];

        foreach ($saved as $id => $ui) {
            DB::table('users')->where('id', (int) $id)->update(['ui' => $ui]);
        }
    }
};
