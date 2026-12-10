<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ "কিছু বাদ দিয়ে হ্যাঁ" — নমুনা v6-এর পর্দা ২৪ ("ডিপো এর থেকে কম দিতে পারে, বেশি নয়"; ১০ ডিসেম্বর ২০২৬)।
 *
 * এতদিন ডিপোর মালিক কেবল সবটায় "হ্যাঁ" বা "না" বলতে পারতেন। এখন যা চাওয়া হয়েছে তার কিছু বাদ দিয়ে হ্যাঁ দেন;
 * চাবির `scopes` তখন কমে যায়। কোম্পানি কী চেয়েছিল, সেটা `asked_scopes`-এ থেকে যায় — চাওয়া আর পাওয়া পাশাপাশি দেখানোর জন্য।
 * ⓘ ফাঁকা = ডিপো কিছু বাদ দেননি (বা চাবিতে সম্মতিই লাগে না)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->json('asked_scopes')->nullable()->after('per_day');
        });
    }

    public function down(): void
    {
        Schema::table('si_api_keys', function (Blueprint $table) {
            $table->dropColumn('asked_scopes');
        });
    }
};
