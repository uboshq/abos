<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * সেলস ইন্টেলিজেন্সের এন্ট্রি — ধাপ ৩ (পরিকল্পনা §৪–৫; মালিক "ok" নমুনা v2, ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা ছিল: SR ফোনে বলত "আজ এত গেল", কেউ লিখত না; মাস শেষে Excel মেলাতে দুই দিন।
 *
 * ── এক টেবিল, পাঁচ হিসাব ────────────────────────────────────────────
 * `kind` = primary · secondary · delivery · return · collection — পাঁচটা আলাদা হিসাব, কখনো একসাথে যোগ হয় না
 * (পরিকল্পনা §১)। এক টেবিলে কারণ মাথা, অবস্থা, অনুমোদন আর ইতিহাস হুবহু এক।
 *
 * ── পণ্য ধরে না মোট টাকায় (মালিক, ১ ডিসেম্বর) ──────────────────────────
 * `mode` = product · value। পণ্য ধরে হলে টাকার ঘরগুলো সারি থেকে নিজে হিসাব হয়; মোট টাকায় হলে সারি নেই, টাকা হাতে।
 * কোনটা চলবে তা সেটিংসের সুইচ ঠিক করে ([[EntryRules]])। ⓘ মোট টাকার এন্ট্রি পণ্যের রিপোর্টে "পণ্য ছাড়া" সারিতে যায়।
 *
 * ── টাকা আর পরিমাণ ─────────────────────────────────────────────────
 * টাকা `decimal(18,4)` (ERP-এর মাপ), পরিমাণ পিসে `decimal(18,3)` (পরিকল্পনা: তিন দশমিক); কার্টন পর্দায় পণ্যের নিজের
 * কার্টন-মাপ থেকে ([[inv_product_packs]])।
 * `net_amount` = `gross_amount` − `return_amount` − `discount_amount` — সেবা লেখে, ডাটাবেস নয়, কিন্তু পরীক্ষা পাহারা দেয়।
 *
 * ⛔ জমার পরে চুপচাপ বদল নয় — অবস্থা `draft` ছাড়া সারি বদলায় না; বদলের অনুরোধ নতুন সংস্করণ (ধাপ ৩খ)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('si_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->string('kind', 12);
            $table->string('mode', 8);
            $table->date('entry_date');
            $table->foreignId('distributor_id')->constrained('si_distributors')->restrictOnDelete();
            $table->foreignId('sr_member_id')->nullable()->constrained('si_team_members')->restrictOnDelete();
            $table->foreignId('route_id')->nullable()->constrained('si_routes')->nullOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained('si_outlets')->nullOnDelete();
            // sr · distributor · office · abos — কোথা থেকে এল (পরিকল্পনা §৪.১)
            $table->string('source', 12);
            // কোম্পানির ইনভয়েস নম্বর (প্রাইমারি), দোকানের বিল নম্বর (ডেলিভারি), ব্যাংকের রেফারেন্স (আদায়)
            $table->string('reference', 64)->nullable();
            // draft · submitted · returned · rejected · approved
            $table->string('status', 12)->default('draft');
            $table->decimal('gross_amount', 18, 4)->default(0);
            $table->decimal('return_amount', 18, 4)->default(0);
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->decimal('net_amount', 18, 4)->default(0);
            $table->unsignedInteger('outlet_count')->nullable();
            $table->string('note', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'kind', 'entry_date']);
            $table->index(['company_id', 'distributor_id', 'kind', 'entry_date']);
            $table->index(['company_id', 'sr_member_id', 'entry_date']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('si_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained('si_entries')->cascadeOnDelete();
            $table->uuid('public_id')->unique();
            $table->foreignId('product_id')->constrained('inv_products')->restrictOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained('si_outlets')->nullOnDelete();
            $table->decimal('rate', 18, 4);
            // পিসে: গেল (বা তোলা/পাঠানো), ফেরত, ফ্রি (স্কিম — টাকায় গোনা নয়)
            $table->decimal('qty', 18, 3);
            $table->decimal('qty_returned', 18, 3)->default(0);
            $table->decimal('qty_free', 18, 3)->default(0);
            // (qty − qty_returned) × rate
            $table->decimal('amount', 18, 4);
            $table->unsignedSmallInteger('line_no');

            $table->index(['entry_id', 'line_no']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('si_entry_lines');
        Schema::dropIfExists('si_entries');
    }
};
