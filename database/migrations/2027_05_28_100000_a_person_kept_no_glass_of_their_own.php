<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ লিকুইড গ্লাসের নিজের বাছাই — পটভূমির ছবি, স্বচ্ছতা, চকচকে, ঝাপসা, বাঁকানো আলো (মালিক, ২ ডিসেম্বর ২০২৬; NEXUS-এর চূড়ান্ত
 * নমুনার "বাছাই জমা থাকে ব্যবহারকারী ধরে, সার্ভারে — অন্য কম্পিউটার বা ফোনেও একই রূপ")। ⓘ খালি মানে শুরুর মান ([[GlassPrefs]])।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'look_prefs')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->json('look_prefs')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'look_prefs')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('look_prefs');
            });
        }
    }
};
