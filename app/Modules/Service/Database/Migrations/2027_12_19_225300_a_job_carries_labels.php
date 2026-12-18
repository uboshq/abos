<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ⭐ ফাঁক ১৫৩ — কাজের লেবেল (VIP, কর্পোরেট …) — দোকানের নিজের তালিকা থেকে; তালিকায় ছাঁকা যায় */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_job_cards', 'labels')) {
            Schema::table('svc_job_cards', function (Blueprint $table): void {
                $table->json('labels')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_cards', 'labels')) {
            Schema::table('svc_job_cards', fn (Blueprint $table) => $table->dropColumn('labels'));
        }
    }
};
