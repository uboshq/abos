<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ লগইনের পরে নিজের শাখায় শুরু, চাইলে "সব শাখা দিয়ে শুরু" টিক (মালিক, ২২ ডিসেম্বর ২০২৬; SAP/D365/NetSuite/Odoo-র নিয়ম)।
 * ⓘ ডিফল্ট বন্ধ — সবাই নিজের শাখায় শুরু করেন; মালিক বা CEO নিজে টিক দিলে "সব শাখা"।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'start_all_branches')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('start_all_branches')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'start_all_branches')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('start_all_branches');
            });
        }
    }
};
