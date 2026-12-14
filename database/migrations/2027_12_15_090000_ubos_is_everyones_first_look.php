<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * ⭐ Managio-তে UBOS (চাবি `navy`) সবার শুরুর রূপ — কেবল Managio-র ঘরে — মালিক, ১৫ ডিসেম্বর ২০২৬: "ইউবস রূপটা বাই ডিফল্ট সবার জন্য ডিফল্ট থাকবে, পরে যদি কেউ
 *   চেঞ্জ করতে চায় তাহলে অন্যান্য রূপে যাবে"। আগের মতোই (২০২৭_০৪_২০): সবার পছন্দ আগে ফাইলে রাখা, তারপর সবাই navy, কলামের ডিফল্টও navy;
 *   ফেরত নিলে আগের পছন্দ ফিরে আসে।
 */
return new class extends Migration
{
    private const BACKUP = 'ui-before-ubos-default-15dec.json';

    public function up(): void
    {
        // ⛔ কেবল Managio — ABOS আর Adi-র কারো রূপ বদলায় না (মালিক, ১৫ ডিসেম্বর ২০২৬)
        if (config('abos.login_brand') !== 'managio') {
            return;
        }

        $before = DB::table('users')->orderBy('id')->pluck('ui', 'id')->all();

        if (! Storage::disk('local')->exists(self::BACKUP)) {
            Storage::disk('local')->put(self::BACKUP, (string) json_encode($before, JSON_PRETTY_PRINT));
        }

        DB::table('users')->update(['ui' => 'navy']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('ui', 64)->default('navy')->change();
        });
    }

    public function down(): void
    {
        if (config('abos.login_brand') !== 'managio') {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('ui', 64)->default('rose')->change();
        });

        $saved = Storage::disk('local')->exists(self::BACKUP)
            ? (array) json_decode((string) Storage::disk('local')->get(self::BACKUP), true)
            : [];

        foreach ($saved as $id => $ui) {
            DB::table('users')->where('id', (int) $id)->update(['ui' => $ui]);
        }
    }
};
