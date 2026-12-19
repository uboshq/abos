<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কাউন্টারের বিল মনে রাখে ক্রেতা কত দিলেন আর কত ফেরত পেলেন (MRG, ২১ ডিসেম্বর ২০২৬) — রসিদে, বিলে আর পরে বিল খুললেও
 *   "মোট ৳৭০০ · নগদ জমা ৳১,০০০ · ফেরত ৳৩০০" ([[InvoiceExtra::tenderLine()]])।
 * ⛔ খাতা বদলায় না: আদায় = বিলের টাকাই, ফেরত কখনো খাতায় ওঠে না — এ ঘরগুলো কেবল কাগজের কথা।
 * ⓘ খালি = ফেরত ছিল না (রাখা বিল, পরে শেষ করা বিল, ঠিক টাকার বিল) — তখন কাগজে লাইনই নেই।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sal_invoice_extras')) {
            return;
        }

        if (! Schema::hasColumn('sal_invoice_extras', 'tendered')) {
            Schema::table('sal_invoice_extras', function (Blueprint $table): void {
                $table->decimal('tendered', 18, 4)->nullable();
            });
        }

        if (! Schema::hasColumn('sal_invoice_extras', 'change_given')) {
            Schema::table('sal_invoice_extras', function (Blueprint $table): void {
                $table->decimal('change_given', 18, 4)->nullable();
            });
        }

        if (! Schema::hasColumn('sal_invoice_extras', 'tender_parts')) {
            Schema::table('sal_invoice_extras', function (Blueprint $table): void {
                $table->json('tender_parts')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['tender_parts', 'change_given', 'tendered'] as $column) {
            if (Schema::hasColumn('sal_invoice_extras', $column)) {
                Schema::table('sal_invoice_extras', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
