<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ২৬ — অনলাইন অর্ডারে কর্মীদের ভেতরের নোট ("ক্রেতা ফোনে বললেন সন্ধ্যার পরে দিতে", "কুরিয়ার দুবার ফেরত দিয়েছে")।
 * ⓘ অর্ডারের `note` ক্রেতার নিজের লেখা — এটা আলাদা, কেবল কর্মীরা দেখেন; ক্রেতার কোনো পাতায় যায় না ([[OrderNotes]])।
 * ⛔ কেবল যোগ হয় — বদলানো বা মোছা নয় (কে কখন কী লিখলেন, সেটাই খাতা)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_order_notes')) {
            Schema::create('commerce_order_notes', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmon_co_fk')->cascadeOnDelete();
                $table->foreignId('online_order_id')->constrained('commerce_orders', 'id', 'cmon_oo_fk')->cascadeOnDelete();
                $table->string('body', 1000);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmon_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['online_order_id', 'id'], 'cmon_oo_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_order_notes');
    }
};
