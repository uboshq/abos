<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্রতিটা শাখা নিজের রঙে — উপরের বারের শাখার গোল খোপ (মালিক, ৬ ডিসেম্বর ২০২৬ রাত: "এক একটা শাখা এক এক রকমের কালার
 * হয়ে বসবে, এবং কালারটাও সিলেক্ট করে দিবা"; নমুনা "ABOS-রূপ-উপরের-বার-নমুনা-২")।
 *
 * ⓘ online: একটা খালি-রাখা-যায় ঘর; খালি মানে সোনালি ([[Branch::colour()]])। পুরোনো কোনো শাখার মান বদলায় না।
 * ফেরত: ঘরটা মোছে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('branches', 'colour')) {
            Schema::table('branches', fn (Blueprint $table) => $table->string('colour', 7)->nullable()->after('type'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('branches', 'colour')) {
            Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('colour'));
        }
    }
};
