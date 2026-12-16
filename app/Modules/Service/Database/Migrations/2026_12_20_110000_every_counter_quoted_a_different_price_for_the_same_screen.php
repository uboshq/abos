<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ S5 — সেবার দামের তালিকা (পরিকল্পনার অংশ ১০): মডেল ধরে কাজের দাম, যেমন "iPhone 13 — ডিসপ্লে বদল", সাথে যন্ত্রাংশ, সময়,
 *   মেরামতের ওয়ারেন্টি আর কাজের ধাপ (SOP)। ⓘ ব্র্যান্ড/মডেল খালি = সব মডেলে চলে (সাধারণ কাজ, যেমন সফটওয়্যার)।
 * ⭐ জব কার্ডে মেরামতের ওয়ারেন্টির শেষ দিন — হাতে দেওয়ার দিনে বসে (অংশ ১৩)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('svc_price_items')) {
            Schema::create('svc_price_items', function (Blueprint $t): void {
                $t->id();
                $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $t->string('device_type', 20)->nullable();
                $t->string('brand', 60)->nullable();
                $t->string('model', 120)->nullable();
                $t->string('name', 160);
                $t->string('fault', 160)->nullable();
                $t->decimal('labour_price', 18, 4)->default(0);
                $t->foreignId('part_product_id')->nullable()->constrained('inv_products')->nullOnDelete();
                $t->unsignedSmallInteger('minutes')->nullable();
                $t->unsignedSmallInteger('warranty_days')->nullable();
                $t->text('steps')->nullable();
                $t->boolean('is_active')->default(true);
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->uuid('public_id')->unique();
                $t->timestamps();
                $t->index(['company_id', 'brand', 'model']);
            });
        }

        Schema::table('svc_job_cards', function (Blueprint $t): void {
            if (! Schema::hasColumn('svc_job_cards', 'repair_warranty_to')) {
                $t->date('repair_warranty_to')->nullable()->after('abandoned_at');
            }
            // ⭐ ওয়ারেন্টির কাজের যন্ত্রাংশ মজুদ থেকে ওয়ারেন্টি খরচে লেখা হলো কবে (একবারই)
            if (! Schema::hasColumn('svc_job_cards', 'parts_issued_at')) {
                $t->timestamp('parts_issued_at')->nullable()->after('repair_warranty_to');
            }
        });
        Schema::table('svc_job_quote_lines', function (Blueprint $t): void {
            if (! Schema::hasColumn('svc_job_quote_lines', 'price_item_id')) {
                $t->foreignId('price_item_id')->nullable()->after('product_id')->constrained('svc_price_items')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('svc_job_quote_lines', function (Blueprint $t): void {
            if (Schema::hasColumn('svc_job_quote_lines', 'price_item_id')) {
                $t->dropConstrainedForeignId('price_item_id');
            }
        });
        Schema::table('svc_job_cards', function (Blueprint $t): void {
            if (Schema::hasColumn('svc_job_cards', 'repair_warranty_to')) {
                $t->dropColumn(['repair_warranty_to', 'parts_issued_at']);
            }
        });
        Schema::dropIfExists('svc_price_items');
    }
};
