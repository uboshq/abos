<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্ল্যানের সীমা — কোম্পানিও, আর সীমায় পৌঁছালে কী হয় (CO, মালিকের OK ২০ ডিসেম্বর ২০২৬; [[PlatformLimits]])।
 *
 *  - `platform_plans.max_companies` — এক গ্রাহক কয়টা কোম্পানি খুলতে পারেন (খালি = সীমা নেই); কোম্পানির নিজের ঘর `companies.max_companies`
 *    প্ল্যানেরটা ছাপিয়ে যায়, মানুষ আর শাখার মতোই।
 *  - `platform_plans.limit_mode` — block (থামা) · charge (চলে, বাড়তিটা বিলে)। ⓘ শুরুতে মাসে ৩,০০০ টাকা বা কম → block, বেশি → charge;
 *    মালিক প্ল্যানের পাতায় বদলাতে পারেন।
 *  - `companies.platform_parent_id` — কোন কোম্পানির প্যাকেজে খোলা (গ্রাহক নিজে সিস্টেম থেকে দ্বিতীয় কোম্পানি খুললে); খালি = নিজেই মূল।
 *  - `companies.limit_alerts` — ৮০% পেরোনোর জানান একবারই: কোন সীমায় জানানো হয়েছে; নিচে নামলে মোছে, আবার পেরোলে আবার জানায়।
 *
 * ⛔ প্রতিটা ধাপ নিজের পাহারায়, `->after()` নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('platform_plans')) {
            if (! Schema::hasColumn('platform_plans', 'max_companies')) {
                Schema::table('platform_plans', function (Blueprint $table): void {
                    $table->unsignedInteger('max_companies')->nullable();
                });
            }
            if (! Schema::hasColumn('platform_plans', 'limit_mode')) {
                Schema::table('platform_plans', function (Blueprint $table): void {
                    $table->string('limit_mode', 8)->default('block');
                });
                DB::table('platform_plans')->where('monthly_price', '>', 3000)->update(['limit_mode' => 'charge']);
            }
        }

        if (! Schema::hasColumn('companies', 'max_companies')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->unsignedInteger('max_companies')->nullable();
            });
        }
        if (! Schema::hasColumn('companies', 'platform_parent_id')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->unsignedBigInteger('platform_parent_id')->nullable();
            });
        }
        if (! Schema::hasIndex('companies', 'cmp_platform_parent_fk')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->foreign('platform_parent_id', 'cmp_platform_parent_fk')->references('id')->on('companies')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('companies', 'limit_alerts')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->json('limit_alerts')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('companies', 'cmp_platform_parent_fk')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->dropForeign('cmp_platform_parent_fk');
            });
        }
        foreach (['platform_parent_id', 'max_companies', 'limit_alerts'] as $column) {
            if (Schema::hasColumn('companies', $column)) {
                Schema::table('companies', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
        foreach (['max_companies', 'limit_mode'] as $column) {
            if (Schema::hasTable('platform_plans') && Schema::hasColumn('platform_plans', $column)) {
                Schema::table('platform_plans', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
