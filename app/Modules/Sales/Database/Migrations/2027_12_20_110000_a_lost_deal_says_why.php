<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * হারানো সুযোগ কেন হারাল — লিডের lost_reason-এর মতোই (CRM দ্বিতীয় ফাঁক ১, ২০ ডিসেম্বর ২০২৬)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sal_opportunities', 'lost_reason')) {
            return;
        }

        Schema::table('sal_opportunities', function (Blueprint $table) {
            $table->string('lost_reason', 500)->nullable()->after('remarks');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('sal_opportunities', 'lost_reason')) {
            Schema::table('sal_opportunities', function (Blueprint $table) {
                $table->dropColumn('lost_reason');
            });
        }
    }
};
