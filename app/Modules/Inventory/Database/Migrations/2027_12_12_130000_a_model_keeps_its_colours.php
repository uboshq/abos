<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ একটা মডেল, তার রংগুলো — 12 Dec 2026, মালিকের "ওকে" দেওয়া ক্রয় কাউন্টার (নমুনা পর্দা 2): সারি মডেলপ্রতি একটা, নিচে রঙের ফিতা।
 *
 * ⓘ প্রতিটা রং নিজেই একটা পণ্য (Odoo-র product.product, Shopify-র variant): নিজের কোড, নিজের EAN-13 (বাক্সের বারকোড = পণ্য + রং),
 *   নিজের স্টক, কেনা ও বিক্রয় দাম। ⭐ তাই স্টক, খরচের স্তর আর টাকার হিসাব একটুও বদলায় না — বিলে রং-প্রতি একটা সাধারণ লাইন।
 * ⓘ এখানে কেবল জোড়াটা: কোন মডেলের রং (`variant_of_id`), রঙের নাম (`variant_label`), আর ফিতায় দেখানোর রং (`variant_swatch`)।
 *
 * ⛔ একই মডেলে একই নামের রং দুইবার নয় — দুই "নীল" মানে দুইটা স্টক, আর কেউ জানত না কোনটায় মাল উঠল।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_products', function (Blueprint $table) {
            $table->foreignId('variant_of_id')->nullable()->after('barcode')->constrained('inv_products')->restrictOnDelete();
            $table->string('variant_label', 40)->nullable()->after('variant_of_id');
            $table->string('variant_swatch', 64)->nullable()->after('variant_label');

            $table->unique(['variant_of_id', 'variant_label'], 'inv_products_variant_once');
        });
    }

    public function down(): void
    {
        Schema::table('inv_products', function (Blueprint $table) {
            // ⛔ আগে FK: MySQL variant_of_id-এর নিজের সূচি ফেলে দিয়ে FK-কে (variant_of_id, label) সূচিতে বসায় — FK থাকতে সেই
            //   সূচি মোছা যায় না ("1553 needed in a foreign key constraint"; Mac cand, ১৩ ডিসেম্বর ২০২৬)
            $table->dropForeign(['variant_of_id']);
            $table->dropUnique('inv_products_variant_once');
            $table->dropColumn(['variant_of_id', 'variant_label', 'variant_swatch']);
        });
    }
};
