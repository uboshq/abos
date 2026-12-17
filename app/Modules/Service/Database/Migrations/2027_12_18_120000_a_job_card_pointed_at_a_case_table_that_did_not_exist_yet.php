<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ জব কার্ডের `rma_case_id` → `inv_rma_cases` বাঁধন — নতুন ডাটাবেসে মজুদের RMA টেবিল সার্ভিসের ফাইলের পরে খোলে, তাই বাঁধনটা এখানে
 *   (Mac রান rt18a, ১৮ ডিসেম্বর ২০২৬: 1824 "Failed to open the referenced table")। ⓘ পুরনো ডাটাবেসে বাঁধন আগেই আছে — তখন কিছু করে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inv_rma_cases') || ! Schema::hasColumn('svc_job_cards', 'rma_case_id')) {
            return;
        }

        $has = collect(Schema::getForeignKeys('svc_job_cards'))->contains(fn ($k) => $k['columns'] === ['rma_case_id']);

        if (! $has) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->foreign('rma_case_id')->references('id')->on('inv_rma_cases')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // ⓘ বাঁধন খোলা না হলে পরের (পুরনো) Inventory down() inv_rma_cases মুছতে পারে না — ফেরানো আটকে যায়।
        // আগের ফাইলের down() নিজে আবার দেখে নেয় বাঁধন আছে কিনা, তাই এখানে খোলা নিরাপদ।
        if (! Schema::hasTable('svc_job_cards')) {
            return;
        }

        if (collect(Schema::getForeignKeys('svc_job_cards'))->contains(fn ($k) => $k['columns'] === ['rma_case_id'])) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->dropForeign(['rma_case_id']);
            });
        }
    }
};
