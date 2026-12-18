<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১২২ — টেকনিশিয়ানের গ্রেড (সাধারণ / সিনিয়র / বিশেষজ্ঞ): মূল্য-তালিকার মজুরি গ্রেডের হারে
 *   (ServiceTitan / Shopmonkey-এর "labor rate by tech level")। হার ১০০%-এর নিচে নয় — কম মানে ছাড়, তা মালিকের সই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_technicians', 'grade')) {
            Schema::table('svc_technicians', function (Blueprint $t) {
                $t->string('grade', 20)->default('standard');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_technicians', 'grade')) {
            Schema::table('svc_technicians', fn (Blueprint $t) => $t->dropColumn('grade'));
        }
    }
};
