<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ Google Sheet থেকে সরাসরি — মালিক, ৭ ডিসেম্বর ২০২৬: "অনেকেই সফটওয়্যারে করতে পারবে না, বুঝবে না, তখন তারা গুগল শিটে দিয়ে দিবে …
 *   গুগল শিট থেকে তুমি ডাটা কানেক্ট করে নিতে পারে যাতে … এই ব্যবস্থাও রাখবা।"
 *
 * - `sheet_url`        সংযোগের Google Sheet-এর লিংক ("লিংক থাকলে যে কেউ দেখতে পারবে") — কেবল docs.google.com
 * - `sheet_synced_at`  শেষ কবে টানা হলো
 * - `sheet_status`     শেষ টানার ফল: ঢুকেছে, অপেক্ষায়, থেমেছে (কারণসহ), পরে বদলেছে, ভুল
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->string('sheet_url', 500)->nullable()->after('file_columns');
            $table->timestamp('sheet_synced_at')->nullable()->after('sheet_url');
            $table->json('sheet_status')->nullable()->after('sheet_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->dropColumn(['sheet_url', 'sheet_synced_at', 'sheet_status']);
        });
    }
};
