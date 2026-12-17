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
        // ⓘ বাঁধনটা আগের ফাইলেরও হতে পারে — সেটা ঐ ফাইলের down() খোলে
    }
};
