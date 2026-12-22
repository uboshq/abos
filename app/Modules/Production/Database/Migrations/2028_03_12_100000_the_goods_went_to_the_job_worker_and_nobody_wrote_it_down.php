<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বাইরে কাজ করানো (উৎপাদন ধাপ ৫, ২২ ডিসেম্বর ২০২৬).
 *
 * ⓘ আদেশের কাঁচামাল (চলতি কাজে আছে) বাইরের কারিগরের কাছে গেল: কবে, কোন কারিগর, কী নিয়ে। ফেরার দিন তাঁর
 * মজুরির বিল চলতি কাজে বসে (Dr ১১২২ / Cr ২১১৮ প্রদেয় ভেন্ডর ও সেবা)। ⛔ আগে এর কোনো কাগজ ছিল না: মাল
 * কারিগরের ঘরে পড়ে থাকলেও আদেশ বন্ধ হয়ে যেত, আর মজুরি খরচ মালের দামে উঠত না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('prd_job_works')) {
            Schema::create('prd_job_works', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('order_id')->constrained('prd_orders', 'id', 'prdjw_ord_fk')->cascadeOnDelete();
                $table->foreignId('work_center_id')->constrained('prd_work_centers', 'id', 'prdjw_wc_fk')->restrictOnDelete();
                // sent | returned
                $table->string('status', 12)->default('sent');
                $table->date('sent_on');
                $table->string('sent_note', 300)->nullable();
                $table->date('returned_on')->nullable();
                $table->decimal('charge', 18, 4)->default(0);
                $table->string('bill_no', 60)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'prdjw_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->index('order_id', 'prdjw_ord_idx');
            });
        }

        // ⓘ ছাড়ার মুহূর্ত — "আদেশের সময়" রিপোর্ট (ছাড়া → বন্ধ); আগে কেবল পরিকল্পনার তারিখ ছিল
        if (Schema::hasTable('prd_orders') && ! Schema::hasColumn('prd_orders', 'released_at')) {
            Schema::table('prd_orders', function (Blueprint $table): void {
                $table->timestamp('released_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('prd_orders') && Schema::hasColumn('prd_orders', 'released_at')) {
            Schema::table('prd_orders', function (Blueprint $table): void {
                $table->dropColumn('released_at');
            });
        }

        Schema::dropIfExists('prd_job_works');
    }
};
