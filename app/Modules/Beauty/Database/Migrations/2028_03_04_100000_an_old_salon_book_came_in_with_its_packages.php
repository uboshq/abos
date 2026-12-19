<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ পুরনো খাতার প্যাকেজ আমদানি (পরিকল্পনা §৭-১৮) — প্রতিটা প্যাকেজ পুরনো নম্বর ধরে একবারই ([[PackageBalanceImporter]])।
 * ⓘ একই ফাইল দুবার দিলে নম্বরটা আগেই আছে — সারি ভুলের তালিকায়, খাতায় দ্বিতীয় দায় বসে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_packages')) {
            return;
        }
        if (! Schema::hasColumn('bw_packages', 'import_ref')) {
            Schema::table('bw_packages', function (Blueprint $t): void {
                $t->string('import_ref', 60)->nullable();
            });
        }
        if (! Schema::hasIndex('bw_packages', 'bw_packages_import_ref_uq')) {
            Schema::table('bw_packages', function (Blueprint $t): void {
                $t->unique(['company_id', 'import_ref'], 'bw_packages_import_ref_uq');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bw_packages') && Schema::hasColumn('bw_packages', 'import_ref')) {
            Schema::table('bw_packages', function (Blueprint $t): void {
                $t->dropUnique('bw_packages_import_ref_uq');
                $t->dropColumn('import_ref');
            });
        }
    }
};
