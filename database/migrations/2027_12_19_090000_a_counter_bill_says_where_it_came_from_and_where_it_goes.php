<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ কাউন্টার বিলের বাড়তি কথা (মালিকের ok করা পরিকল্পনা, ১৮ ডিসেম্বর ২০২৬; অ্যাপোলোর কাউন্টার):
 *   বিল কোথা থেকে (দোকানে · ফোনে · অনলাইনে · হোয়াটসঅ্যাপে) আর বাকির শোধের তারিখ।
 * ⓘ কিছু না থাকলে সারিই হয় না ([[PosController::keepExtra()]])।
 * ⭐ আবার কেনার SMS এখন প্রতিটা ওষুধে আলাদা দিনে — তাই এক বিলে কয়েকটা সারি, সাথে কোন পণ্য।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sal_invoice_extras')) {
            Schema::create('sal_invoice_extras', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies');
                $table->foreignId('invoice_id')->unique()->constrained('sal_invoices')->cascadeOnDelete();
                $table->string('source', 12)->default('walkin')->index();
                $table->date('credit_due_on')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('sal_refill_reminders', 'product_id')) {
            Schema::table('sal_refill_reminders', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id')->nullable()->after('customer_id');
                // ⓘ আগে নতুন সূচি, তারপর অনন্যটা বাদ — বিদেশি চাবির নিচে সবসময় একটা সূচি থাকে (MySQL)
                $table->index('invoice_id', 'sal_refill_reminders_invoice_idx');
            });
        }

        if (Schema::hasIndex('sal_refill_reminders', 'sal_refill_reminders_invoice_id_unique')) {
            Schema::table('sal_refill_reminders', function (Blueprint $table): void {
                $table->dropUnique(['invoice_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::table('sal_refill_reminders', function (Blueprint $table): void {
            $table->unique('invoice_id');
        });

        Schema::table('sal_refill_reminders', function (Blueprint $table): void {
            $table->dropIndex('sal_refill_reminders_invoice_idx');
            $table->dropColumn('product_id');
        });

        Schema::dropIfExists('sal_invoice_extras');
    }
};
