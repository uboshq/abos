<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⭐ দোকানের ধরন আর ওষুধের ক্যাটালগ (মালিক, ১৮ ডিসেম্বর ২০২৬: "দোকান টাইপ লিখে … গ্রুপ করবা … ফার্মাসিউটিক্যালসের প্রোডাক্ট …
 *   জেনারিক নাম সহ, স্ট্রেংথ সহ … ফর্ম")।
 * - নতুন দল: সার্ভিসিং ও যন্ত্রাংশ, ইলেকট্রনিক্স, ফার্মেসি, কসমেটিক্স, মুদি, সুপার শপ, FMCG
 * - ক্যাটালগ মডেলে ওষুধের ঘর: জেনেরিক, শক্তি, ফর্ম, পাতায় কয়টা, প্রেসক্রিপশন লাগে কি না — দোকানে আনলে পণ্যের একই ঘরে যায়
 * - ব্র্যান্ডে (ওষুধে = কোম্পানি) দেশি/আমদানি আর দেশ
 * ⓘ সব ঘর ফাঁকা-যোগ্য — মোবাইল/গ্যাজেটের সারিতে কিছু বদলায় না। নতুন বাইরের চাবি নেই।
 */
return new class extends Migration
{
    private const GROUPS = [
        ['servicing', 'Servicing & parts', 'সার্ভিসিং ও যন্ত্রাংশ', 3],
        ['electronics', 'Electronics shop', 'ইলেকট্রনিক্সের দোকান', 4],
        ['pharmacy', 'Pharmacy', 'ফার্মেসি', 5],
        ['cosmetics', 'Cosmetics & skin care', 'কসমেটিক্স ও ত্বকের যত্ন', 6],
        ['grocery', 'Grocery shop', 'মুদির দোকান', 7],
        ['supershop', 'Super shop', 'সুপার শপ', 8],
        ['fmcg', 'FMCG', 'এফএমসিজি', 9],
    ];

    public function up(): void
    {
        Schema::table('platform_catalog_models', function (Blueprint $table): void {
            if (! Schema::hasColumn('platform_catalog_models', 'generic_name')) {
                $table->string('generic_name', 160)->nullable()->after('name')->index('platform_catalog_models_generic');
                $table->string('strength', 60)->nullable()->after('generic_name');
                $table->string('dosage_form', 30)->nullable()->after('strength');
                $table->unsignedSmallInteger('pack_size')->nullable()->after('dosage_form');
                $table->boolean('rx_required')->default(false)->after('pack_size');
            }
        });

        Schema::table('platform_catalog_brands', function (Blueprint $table): void {
            if (! Schema::hasColumn('platform_catalog_brands', 'origin')) {
                $table->string('origin', 8)->nullable()->after('name');      // bd · import
                $table->string('country', 40)->nullable()->after('origin');
            }
        });

        $now = now();
        foreach (self::GROUPS as [$key, $en, $bn, $sort]) {
            if (! DB::table('platform_catalog_groups')->where('key', $key)->exists()) {
                DB::table('platform_catalog_groups')->insert(['public_id' => (string) Str::uuid7(), 'key' => $key, 'name_en' => $en, 'name_bn' => $bn, 'sort' => $sort, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        DB::table('platform_catalog_groups')->whereIn('key', array_column(self::GROUPS, 0))->delete();
        Schema::table('platform_catalog_brands', function (Blueprint $table): void {
            $table->dropColumn(['origin', 'country']);
        });
        Schema::table('platform_catalog_models', function (Blueprint $table): void {
            $table->dropIndex('platform_catalog_models_generic');
            $table->dropColumn(['generic_name', 'strength', 'dosage_form', 'pack_size', 'rx_required']);
        });
    }
};
