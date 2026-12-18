<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১০২ — দোকানে যন্ত্রটা কোন তাকে বা বিনে (RepairDesk bin location)। ⓘ ট্যাগে ছাপা, তালিকায় খোঁজা যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'bin')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->string('bin', 30)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'bin')) {
            return;
        }
        Schema::table('svc_job_cards', function (Blueprint $table) {
            $table->dropColumn('bin');
        });
    }
};
