<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কোম্পানির জেলা — প্ল্যাটফর্মের "কোম্পানি খোলা" আর "সম্পাদনা" পাতায় জেলার ঘর ছিল, কোম্পানির সারিতে ঘরটা ছিল না:
 *   জেলা ভরে জমা দিলে 500 (Unknown column 'district'; mgo ডেমোর ফর্ম-হাঁটা, ২৩ ডিসেম্বর ২০২৬)।
 * ⓘ ->after() নেই — লাইভে কোন ঘর আছে তার ওপর ভর নয়; প্রতিটা ধাপ নিজের পাহারায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('companies', 'district')) {
            Schema::table('companies', fn (Blueprint $t) => $t->string('district', 60)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('companies', 'district')) {
            Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('district'));
        }
    }
};
