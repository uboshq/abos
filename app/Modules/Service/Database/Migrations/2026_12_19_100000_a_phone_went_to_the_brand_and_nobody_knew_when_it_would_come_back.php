<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ সার্ভিস ম্যানেজমেন্ট S4 — ব্র্যান্ডে পাঠানো (RMA) আর ওয়ারেন্টির দাবি (পরিকল্পনার অংশ ৭)।
 *
 * ⓘ দাবির ভিত মজুদের `inv_rma_cases` ([[RmaService]]) — পিসের অবস্থা, গুদাম, বদল সব সেখানে। এখানে কেবল যা সেখানে নেই:
 *   কুরিয়ার, ট্র্যাকিং নম্বর, কবে ফেরার কথা, আর ব্র্যান্ডের কাছে দাবির টাকা ও তার নিষ্পত্তি।
 * ⛔ দাবির টাকা এখানে কেবল লেখা — খাতায় পাওনা বসানো (Accounts) মালিকের OK নিয়ে পরে; আজ টাকা নড়ে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t) {
            /*
             * ⛔ নতুন ডাটাবেসে `inv_rma_cases` এই ফাইলের পরে খোলে (২০২৭_১২_১২ মজুদের ফাইল) — তাই বাঁধন এখানে কেবল টেবিল থাকলে;
             *   না থাকলে বাঁধনটা দেয় 2027_12_18_120000 ([[Mac রান rt18a, ১৮ ডিসেম্বর ২০২৬: নতুন ডাটাবেসে 1824]])।
             */
            $t->unsignedBigInteger('rma_case_id')->nullable()->index();
            $t->string('courier', 80)->nullable();
            $t->string('tracking_no', 80)->nullable();
            $t->date('expected_back_on')->nullable();
            $t->decimal('claim_amount', 18, 4)->nullable();
            $t->string('claim_state', 12)->nullable();
            $t->date('claim_settled_on')->nullable();
            $t->string('claim_note', 300)->nullable();
        });

        if (Schema::hasTable('inv_rma_cases')) {
            Schema::table('svc_job_cards', function (Blueprint $t) {
                $t->foreign('rma_case_id')->references('id')->on('inv_rma_cases')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('svc_job_cards', function (Blueprint $t) {
            if (collect(Schema::getForeignKeys('svc_job_cards'))->contains(fn ($k) => $k['columns'] === ['rma_case_id'])) {
                $t->dropForeign(['rma_case_id']);
            }
            $t->dropColumn('rma_case_id');
            $t->dropColumn(['courier', 'tracking_no', 'expected_back_on', 'claim_amount', 'claim_state', 'claim_settled_on', 'claim_note']);
        });
    }
};
