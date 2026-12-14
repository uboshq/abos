<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⭐ গ্যাজেট কাউন্টারের দুইটা নতুন টেবিল বাকি সব ব্যবসার টেবিলের নিয়মে (স্থাপত্যের পাহারা, Mac run, ১২ ডিসেম্বর ২০২৬)।
 *
 * ── ⓘ inv_serial_identifiers.public_id ──────────────────────────────
 * প্রতিটা ব্যবসার সারির একটা বাইরের চাবি থাকে ([[PublicIdTest]]): API, Excel আর লিংক id দেখায় না। IMEI-র সারিগুলোও তা-ই
 *   পায়। আগে বসা সারিগুলো এখানেই চাবি পায়, যাতে কোনো সারি চাবি ছাড়া না থাকে।
 *
 * ── ⓘ inv_used_grades.name_bn ফাঁকা হতে পারে ─────────────────────────
 * সব মাস্টারের যাচাইয়ে বাংলা নাম ঐচ্ছিক; ঘরটাও তা-ই বলবে ([[TheFormSaidOptionalTheColumnSaidRequiredTest]])।
 *   বাংলা নাম না থাকলে গ্রেড ইংরেজি নাম দেখায় ([[UsedGrade::name()]])।
 *
 * ⓘ আলাদা মাইগ্রেশন, আগেরটা বদলে নয়: আগেরটা কোথাও চলে থাকলে আবার চলবে না, এটা চলবে।
 */
return new class extends Migration
{
    public function up(): void
    {
        // ⓘ রিলিজের 12_11 মাইগ্রেশন ঘরটা আগেই বসায় (লাইভে চলে গেছে) — তখন কেবল ফাঁকা চাবি ভরা (১৪ ডিসেম্বর ২০২৬)
        if (! Schema::hasColumn('inv_serial_identifiers', 'public_id')) {
            Schema::table('inv_serial_identifiers', function (Blueprint $t): void {
                $t->publicId();
            });
        }

        DB::table('inv_serial_identifiers')->whereNull('public_id')->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('inv_serial_identifiers')->where('id', $row->id)
                        ->update(['public_id' => (string) Str::uuid()]);
                }
            });

        Schema::table('inv_used_grades', function (Blueprint $t): void {
            $t->string('name_bn', 80)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('inv_used_grades', function (Blueprint $t): void {
            $t->string('name_bn', 80)->nullable(false)->change();
        });

        Schema::table('inv_serial_identifiers', function (Blueprint $t): void {
            $t->dropUnique(['public_id']);
            $t->dropColumn('public_id');
        });
    }
};
