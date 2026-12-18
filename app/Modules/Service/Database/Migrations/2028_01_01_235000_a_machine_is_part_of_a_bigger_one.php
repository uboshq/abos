<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ৩৩০ — যন্ত্রের ভেতরের যন্ত্র (Salesforce FSM-এর "asset hierarchy", Zoho FSM-এর "parent asset"): এসির আউটডোর-ইনডোর,
 *   জেনারেটরের ATS, সার্ভারের UPS — বড় যন্ত্রের নিচে ছোটগুলো; এক ধাপ, যাতে ঘুরে-ফিরে নিজের নিচে না আসে।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('svc_equipment', 'parent_id')) {
            Schema::table('svc_equipment', function (Blueprint $t) {
                $t->foreignId('parent_id')->nullable()->constrained('svc_equipment', 'id', 'svceqparent_equipment_fk')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_equipment', function (Blueprint $t) {
            $t->dropForeign('svceqparent_equipment_fk');
            $t->dropColumn('parent_id');
        });
    }
};
