<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ দাম বদলের কাগজ (PCH) — মালিকের "ওকে" দেওয়া নমুনা `দাম-বদল-নমুনা.html`, ১২ ডিসেম্বর ২০২৬ ([[PriceChanges]])।
 *
 * ⓘ একসাথে অনেক পণ্যের বিক্রয়-দাম: কাগজ যায় অনুমোদনে, অনুমোদনের আগে কোনো দাম বদলায় না। অনুমোদন পড়লে প্রতিটা
 *   পণ্যের দাম বসে — কিন্তু কেবল যদি তার দাম কাগজ তোলার সময়ের দামই থাকে; মাঝে অন্য পথে বদলালে সেই সারি বাদ,
 *   কারণসহ লেখা।
 * ⓘ দামের ইতিহাস আগের মতোই পণ্যের অডিট-খাতায় ([[SalePriceBook::history()]]) — এই টেবিল কাগজ, দ্বিতীয় খাতা নয়।
 * ⓘ কেবল নতুন টেবিল; পুরনো কোনো সারি ছোঁয়া হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sal_price_changes')) {
            Schema::create('sal_price_changes', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'sal_price_changes_company_fk');
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->string('document_no', 40);
                $table->string('reason', 500);

                // pending · applied · partly · rejected · cancelled
                $table->string('status', 16)->default('pending');
                $table->unsignedInteger('lines_count')->default(0);
                $table->unsignedInteger('skipped_count')->default(0);
                $table->foreignId('approval_id')->nullable()->constrained('approvals', 'id', 'sal_price_changes_approval_fk')->nullOnDelete();
                $table->foreignId('requested_by')->nullable()->constrained('users', 'id', 'sal_price_changes_user_fk')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->timestamp('applied_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'document_no'], 'sal_price_changes_no_unique');
                $table->index(['company_id', 'status', 'created_at'], 'sal_price_changes_recent_idx');
            });
        }

        if (! Schema::hasTable('sal_price_change_lines')) {
            Schema::create('sal_price_change_lines', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'sal_price_change_lines_company_fk');
                $table->foreignId('price_change_id')->constrained('sal_price_changes', 'id', 'sal_price_change_lines_doc_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'sal_price_change_lines_product_fk');

                // ⓘ কাগজ তোলার মুহূর্তের কেনা দাম আর বিক্রয়-দাম — অনুমোদনকারী যা দেখে সিদ্ধান্ত নেন
                $table->decimal('cost', 18, 4)->nullable();
                $table->decimal('old_price', 18, 4);
                $table->decimal('new_price', 18, 4);

                // waiting · applied · skipped
                $table->string('status', 12)->default('waiting');
                $table->string('note', 255)->nullable();
                $table->timestamps();

                $table->unique(['price_change_id', 'product_id'], 'sal_price_change_lines_once');
                $table->index(['company_id', 'product_id'], 'sal_price_change_lines_product_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sal_price_change_lines');
        Schema::dropIfExists('sal_price_changes');
    }
};
