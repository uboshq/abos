<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⭐ দোকানের ঠিকানা, দোকানে তোলা পণ্য আর দোকানের গুদাম — বাইরের কী (public_id) ছিল না (sv23-এর PublicIdTest লাল)।
 * ⓘ ক্রমিক id বাইরে গেলে সারির সংখ্যা ফাঁস হয়, পাশের সারি অনুমান করা যায়।
 * ⓘ পুরনো সারিগুলোও পায় — কোম্পানির ছাঁকনি ছাড়া, সরাসরি টেবিলে (মাইগ্রেশনে কোনো কোম্পানি বাছা থাকে না)।
 * ⛔ কেবল hasColumn পাহারায় — আধা চলা হলে আবার চালানো যায়।
 */
return new class extends Migration
{
    private const TABLES = ['commerce_storefront_domains', 'commerce_storefront_products', 'commerce_storefront_warehouses'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasTable($name)) {
                continue;
            }

            if (! Schema::hasColumn($name, 'public_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->publicId();
                });
            }

            DB::table($name)->whereNull('public_id')->orderBy('id')->chunkById(500, function ($rows) use ($name): void {
                foreach ($rows as $row) {
                    DB::table($name)->where('id', $row->id)->update(['public_id' => (string) Str::uuid()]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasColumn($name, 'public_id')) {
                Schema::table($name, function (Blueprint $table) use ($name) {
                    $table->dropUnique($name.'_public_id_unique');
                    $table->dropColumn('public_id');
                });
            }
        }
    }
};
