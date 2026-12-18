<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫৬ — ই-বর্জ্যের খাতা: "ফেলে দেওয়া" পুরোনো যন্ত্রাংশ এক চালানে অনুমোদিত রিসাইক্লারকে
 *   (কে নিল, কবে, ওজন, সনদ নং)। প্রতিটা সারি একবারই এক চালানে যায়।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_ewaste_lots')) {
            Schema::create('svc_ewaste_lots', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained()->cascadeOnDelete();
                $t->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $t->string('recycler', 120);
                $t->string('certificate_no', 60)->nullable();
                $t->decimal('weight_kg', 10, 3);
                $t->date('handed_on');
                $t->string('note', 200)->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
        }
        if (! Schema::hasColumn('svc_job_quote_lines', 'ewaste_lot_id')) {
            Schema::table('svc_job_quote_lines', function (Blueprint $t) {
                $t->foreignId('ewaste_lot_id')->nullable()->constrained('svc_ewaste_lots')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('svc_job_quote_lines', 'ewaste_lot_id')) {
            Schema::table('svc_job_quote_lines', function (Blueprint $t) {
                $t->dropConstrainedForeignId('ewaste_lot_id');
            });
        }
        Schema::dropIfExists('svc_ewaste_lots');
    }
};
