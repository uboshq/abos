<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ BOM-এর কার্যকর তারিখ আর বদলের প্রস্তাব (ECO — engineering change order; প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬)।
 *
 * - prd_boms.effective_from / effective_to — কোন দিন থেকে কোন দিন পর্যন্ত এই সংস্করণে আদেশ চলে (SAP-এর valid-from + change
 *   number, D365-এর BOM version from/to date, Odoo PLM-এর ECO)। null = খোলা সীমা।
 * - prd_bom_changes — প্রতিটা নতুন সংস্করণের কাগজ: নম্বর (ECO), কোন সংস্করণ থেকে কোনটায়, কেন, কবে থেকে, অবস্থা, কে চাইলেন/কে সই।
 *   অনুমোদনের ছক চালু থাকলে সই পড়ার আগে নতুন সংস্করণ চালু হয় না; বন্ধ থাকলে সাথে সাথে।
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['effective_from', 'effective_to'] as $column) {
            if (! Schema::hasColumn('prd_boms', $column)) {
                Schema::table('prd_boms', fn (Blueprint $t) => $t->date($column)->nullable());
            }
        }

        if (! Schema::hasTable('prd_bom_changes')) {
            Schema::create('prd_bom_changes', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'prdeco_co_fk')->cascadeOnDelete();
                $table->string('document_no', 40);
                // ⓘ নতুন সংস্করণ (খসড়া থেকে চালু হয়) আর যেটা থেকে এল
                $table->foreignId('bom_id')->constrained('prd_boms', 'id', 'prdeco_bom_fk')->restrictOnDelete();
                $table->foreignId('from_bom_id')->nullable()->constrained('prd_boms', 'id', 'prdeco_from_fk')->nullOnDelete();
                $table->date('effective_from')->nullable();
                $table->string('reason', 500)->nullable();
                // draft · waiting · applied · rejected · cancelled
                $table->string('status', 12)->default('draft');
                $table->foreignId('requested_by')->nullable()->constrained('users', 'id', 'prdeco_req_fk')->nullOnDelete();
                $table->foreignId('decided_by')->nullable()->constrained('users', 'id', 'prdeco_dec_fk')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();
                $table->unique(['company_id', 'document_no'], 'prdeco_no_uq');
                $table->index('bom_id', 'prdeco_bom_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prd_bom_changes');

        foreach (['effective_from', 'effective_to'] as $column) {
            if (Schema::hasColumn('prd_boms', $column)) {
                Schema::table('prd_boms', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
