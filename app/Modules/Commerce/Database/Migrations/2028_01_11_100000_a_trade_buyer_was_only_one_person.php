<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ B2B প্রতিষ্ঠানের কয়েকজন ক্রেতা (Shopify Plus B2B "company contacts"-এর মতো):
 * প্রতিষ্ঠান = শাখার একজন B2B গ্রাহক (খাতা, বাকি, সীমা — সব তারই); তার লোকেরা নিজের ফোনে লগইন করেন।
 * প্রতিজনের অর্ডার-সীমা; সীমার বেশি অর্ডার প্রতিষ্ঠানের অনুমোদনকারীর হ্যাঁ-র অপেক্ষায় ([[TradeMembers]])।
 * ⓘ বাকির সীমা আর দাম যেমন ছিল — বিক্রয়ের নিজের নিয়মে; এখানে শুধু "কে চাইলেন, কে হ্যাঁ বললেন"।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commerce_trade_members')) {
            Schema::create('commerce_trade_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmtm_co_fk')->cascadeOnDelete();
                /* ⓘ গ্রাহকের শাখা — একই শাখায় এক ফোন একজনেরই (লগইনে ফোনেই চেনা) */
                $table->foreignId('branch_id')->constrained('branches', 'id', 'cmtm_br_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmtm_cu_fk')->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('phone', 20);
                /* buyer = অর্ডার দেন; approver = অর্ডার দেন আর সীমার বেশিগুলোয় হ্যাঁ/না বলেন */
                $table->string('role', 12)->default('buyer');
                /* ⓘ এক অর্ডারে কত পর্যন্ত নিজে; খালি = সীমা নেই, 0 = সব অর্ডারই অনুমোদনে */
                $table->decimal('order_limit', 18, 2)->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cmtm_us_fk')->nullOnDelete();
                $table->timestamps();

                $table->unique(['branch_id', 'phone'], 'cmtm_phone_uq');
            });
        }

        if (! Schema::hasTable('commerce_trade_requests')) {
            Schema::create('commerce_trade_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies', 'id', 'cmtr_co_fk')->cascadeOnDelete();
                $table->foreignId('storefront_id')->constrained('commerce_storefronts', 'id', 'cmtr_sf_fk')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers', 'id', 'cmtr_cu_fk')->cascadeOnDelete();
                $table->foreignId('member_id')->constrained('commerce_trade_members', 'id', 'cmtr_mb_fk')->cascadeOnDelete();
                /* ⓘ অর্ডারের ঘর আর লাইন, যেমন চাওয়া হয়েছিল — হ্যাঁ হলে ঠিক এগুলোই বিক্রয়ের পথে বসে */
                $table->json('payload');
                $table->json('lines');
                $table->decimal('total', 18, 2);
                $table->string('status', 12)->default('waiting');
                $table->foreignId('decided_by')->nullable()->constrained('commerce_trade_members', 'id', 'cmtr_dm_fk')->nullOnDelete();
                $table->string('decided_note', 300)->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->foreignId('online_order_id')->nullable()->constrained('commerce_orders', 'id', 'cmtr_or_fk')->nullOnDelete();
                $table->timestamps();

                $table->index(['customer_id', 'status'], 'cmtr_cu_st_ix');
            });
        }

        if (! Schema::hasColumn('commerce_orders', 'trade_member_id')) {
            Schema::table('commerce_orders', function (Blueprint $table) {
                /* ⓘ প্রতিষ্ঠানের কোন লোক অর্ডার দিলেন (খালি = প্রতিষ্ঠান নিজে বা সাধারণ ক্রেতা) */
                $table->foreignId('trade_member_id')->nullable()->constrained('commerce_trade_members', 'id', 'cmor_tm_fk')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('commerce_orders', function (Blueprint $table) {
            $table->dropForeign('cmor_tm_fk');
            $table->dropColumn('trade_member_id');
        });
        Schema::dropIfExists('commerce_trade_requests');
        Schema::dropIfExists('commerce_trade_members');
    }
};
