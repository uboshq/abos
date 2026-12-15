<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ রেডিমেড ক্যাটালগ দোকানের ধরন ধরে দলে ভাগ (মালিক, ১৬ ডিসেম্বর ২০২৬: "মোবাইল দোকানের জন্য মোবাইলের ক্যাটালগ নামবে,
 *   গ্যাজেটের জন্য গ্যাজেট ক্যাটালগ নামবে")। দলগুলো সারিতে, কোডে নয় — প্ল্যাটফর্ম অ্যাডমিন নতুন দল বানাতে পারেন।
 * ⭐ শ্রেণির নিচে উপ-শ্রেণি (parent_id) — যেমন "চার্জার" › "ফাস্ট চার্জার"।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('platform_catalog_groups')) {
            Schema::create('platform_catalog_groups', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->string('key', 32)->unique();
                $table->string('name_en', 80);
                $table->string('name_bn', 80)->nullable();
                $table->unsignedSmallInteger('sort')->default(0);
                $table->timestamps();
            });
        }

        Schema::table('platform_catalog_categories', function (Blueprint $table) {
            if (! Schema::hasColumn('platform_catalog_categories', 'group_id')) {
                $table->foreignId('group_id')->nullable()->after('id')->constrained('platform_catalog_groups')->nullOnDelete();
            }
            if (! Schema::hasColumn('platform_catalog_categories', 'parent_id')) {
                $table->foreignId('parent_id')->nullable()->after('group_id')->constrained('platform_catalog_categories')->nullOnDelete();
            }
        });

        // ⓘ শুরুর দুই দল আর পুরনো শ্রেণির ঠিকানা — ফোন-ট্যাব মোবাইলে, বাকি সব গ্যাজেটে
        $now = now();
        foreach ([['mobile', 'Mobile shop', 'মোবাইলের দোকান', 1], ['gadget', 'Gadget shop', 'গ্যাজেটের দোকান', 2]] as [$key, $en, $bn, $sort]) {
            if (! DB::table('platform_catalog_groups')->where('key', $key)->exists()) {
                DB::table('platform_catalog_groups')->insert(['public_id' => (string) \Illuminate\Support\Str::uuid7(), 'key' => $key, 'name_en' => $en, 'name_bn' => $bn, 'sort' => $sort, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        $mobile = DB::table('platform_catalog_groups')->where('key', 'mobile')->value('id');
        $gadget = DB::table('platform_catalog_groups')->where('key', 'gadget')->value('id');
        DB::table('platform_catalog_categories')->whereNull('group_id')->whereIn('name_en', ['Smartphone', 'Feature Phone', 'Tablet'])->update(['group_id' => $mobile]);
        DB::table('platform_catalog_categories')->whereNull('group_id')->update(['group_id' => $gadget]);
    }

    public function down(): void
    {
        Schema::table('platform_catalog_categories', function (Blueprint $table) {
            if (Schema::hasColumn('platform_catalog_categories', 'parent_id')) {
                $table->dropConstrainedForeignId('parent_id');
            }
            if (Schema::hasColumn('platform_catalog_categories', 'group_id')) {
                $table->dropConstrainedForeignId('group_id');
            }
        });
        Schema::dropIfExists('platform_catalog_groups');
    }
};
