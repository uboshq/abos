<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ ডিস্ট্রিবিউটরের নিজের ABOS থেকে কোম্পানির সেলস ইন্টেলিজেন্সে — নমুনা v5 পর্দা ২৩–২৫ (পরিকল্পনা §১০; ৫ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগে: যে ডিস্ট্রিবিউটর ABOS-এ কেনা-বেচা লেখেন, তাঁর SR আবার ফোনে সেই একই বিক্রি লিখতেন কোম্পানির জন্য — দুবার লেখা, দুবার ভুল।
 *
 * - `pur_si_links`         — একটা সরবরাহকারী (কোম্পানি) = একটা সংযোগ: ঠিকানা, চাবি (এনক্রিপ্ট করা), কী যায়, কখন।
 * - `pur_si_link_products` — আমার পণ্য ↔ কোম্পানির কোড (কোড এক হলে নিজে, নইলে হাতে)।
 * - `pur_si_sends`         — প্রতিটা পাঠানোর খাতা: কী গেল, কোম্পানি কী বলল; একই চাবি দুবার নয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pur_si_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('remote_url', 190);
            // ⛔ চাবির লেখা এনক্রিপ্ট করা (Laravel `encrypted` cast) — ডাটাবেস ফাঁস হলেও পড়া যায় না; পর্দায় কেবল শেষ ৪
            $table->text('token');
            $table->string('token_last_four', 4);
            // কোম্পানি আমাকে যে নামে চেনে — পরীক্ষার উত্তর থেকে
            $table->string('remote_distributor_code', 32)->nullable();
            $table->string('remote_distributor_name', 190)->nullable();
            $table->timestamp('tested_at')->nullable();
            $table->boolean('sends_primary')->default(true);
            $table->boolean('sends_secondary')->default(true);
            $table->boolean('sends_collection')->default(true);
            $table->string('send_at', 5)->default('22:00');
            $table->boolean('is_active')->default(true);
            $table->date('last_sent_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'supplier_id']);
        });

        Schema::create('pur_si_link_products', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('link_id')->constrained('pur_si_links')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('inv_products')->cascadeOnDelete();
            $table->string('remote_code', 64);
            $table->string('remote_name', 190)->nullable();
            // same_code · by_hand
            $table->string('how', 12)->default('same_code');
            $table->timestamps();

            $table->unique(['link_id', 'product_id']);
        });

        Schema::create('pur_si_sends', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('link_id')->constrained('pur_si_links')->cascadeOnDelete();
            $table->date('for_date');
            // primary · secondary · collection
            $table->string('kind', 12);
            // যে কাগজ থেকে — bill · payment (পুরনো ক্রয়ের পরিশোধ) · voucher (হিসাবের পরিশোধ ভাউচার); IMS-এ null (দিনের সব বিল)
            $table->string('source_type', 12)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_label', 190)->nullable();
            $table->string('idempotency_key', 64);
            $table->unsignedInteger('lines')->default(0);
            $table->decimal('qty', 18, 3)->default(0);
            $table->decimal('amount', 18, 2)->nullable();
            // sent · refused · failed
            $table->string('status', 8);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('message', 500)->nullable();
            $table->string('remote_id', 64)->nullable();
            $table->json('payload');
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['company_id', 'idempotency_key']);
            $table->index(['company_id', 'link_id', 'for_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pur_si_sends');
        Schema::dropIfExists('pur_si_link_products');
        Schema::dropIfExists('pur_si_links');
    }
};
