<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ গ্যাপ ১৪ — উপহারের তালিকা (gift registry): শেয়ার করা পছন্দের তালিকার লিংক থেকে কেউ কিনলে "কতটা দেওয়া হয়েছে" জমে,
 * যাতে পরের জন একই জিনিস দুবার না কেনেন ([[GiftRegistry]])। কে কিনলেন তা তালিকায় কখনো দেখায় না — কেবল সংখ্যা।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_registry_gifts')) {
            Schema::create('commerce_registry_gifts', function (Blueprint $table) {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmrg_co_fk')->cascadeOnDelete();
                $table->foreignId('wishlist_share_id')->constrained('commerce_wishlist_shares', 'id', 'cmrg_ws_fk')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('inv_products', 'id', 'cmrg_pr_fk')->cascadeOnDelete();
                $table->foreignId('online_order_id')->constrained('commerce_orders', 'id', 'cmrg_or_fk')->cascadeOnDelete();
                $table->decimal('qty', 18, 4);
                $table->timestamps();

                $table->unique(['online_order_id', 'product_id'], 'cmrg_or_pr_uq');
                $table->index(['wishlist_share_id', 'product_id'], 'cmrg_ws_pr_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_registry_gifts');
    }
};
