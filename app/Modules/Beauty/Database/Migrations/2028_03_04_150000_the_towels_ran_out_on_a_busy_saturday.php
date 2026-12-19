<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — তোয়ালে আর লন্ড্রি (মালিকের চূড়ান্ত পরিকল্পনা §13-70; CO ১৯ ডিসেম্বর ২০২৬):
 *   - bw_linen_items: কোম্পানির জিনিস (তোয়ালে, গাউন, চাদর…) আর শাখায় কম-পক্ষে কতটা পরিষ্কার থাকা চাই;
 *   - bw_linen_stocks: শাখার প্রতিটা জিনিস — পরিষ্কার, ময়লা, লন্ড্রিতে (এক সারি, চলাচলেই বদলায়);
 *   - bw_linen_moves: প্রতিটা চলাচল — ব্যবহার, লন্ড্রিতে পাঠানো, ফেরত, নতুন যোগ, বাতিল — দিন শাখার ঘড়িতে।
 * ⛔ প্রতিটা ধাপ আলাদা পাহারায় (MySQL-এ DDL ফেরে না); FK-র নাম bwlni_/bwlns_/bwlnm_ — অনন্য।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_linen_items')) {
            Schema::create('bw_linen_items', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwlni_company_fk')->cascadeOnDelete();
                $t->string('name', 80);
                $t->unsignedInteger('min_clean')->default(0);
                $t->boolean('active')->default(true);
                $t->timestamps();
                $t->index(['company_id', 'active'], 'bwlni_active_ix');
            });
        }
        if (! Schema::hasTable('bw_linen_stocks')) {
            Schema::create('bw_linen_stocks', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwlns_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwlns_branch_fk')->restrictOnDelete();
                $t->foreignId('item_id')->constrained('bw_linen_items', 'id', 'bwlns_item_fk')->restrictOnDelete();
                $t->unsignedInteger('clean')->default(0);
                $t->unsignedInteger('dirty')->default(0);
                $t->unsignedInteger('at_laundry')->default(0);
                $t->timestamps();
                $t->unique(['branch_id', 'item_id'], 'bwlns_once_uq');
            });
        }
        if (! Schema::hasTable('bw_linen_moves')) {
            Schema::create('bw_linen_moves', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwlnm_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwlnm_branch_fk')->restrictOnDelete();
                $t->foreignId('item_id')->constrained('bw_linen_items', 'id', 'bwlnm_item_fk')->restrictOnDelete();
                $t->string('kind', 10); // use | send | back | add | discard
                $t->unsignedInteger('qty');
                $t->date('day');
                $t->string('note', 200)->nullable();
                $t->foreignId('done_by')->nullable()->constrained('users', 'id', 'bwlnm_user_fk')->nullOnDelete();
                $t->timestamps();
                $t->index(['company_id', 'branch_id', 'day'], 'bwlnm_day_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_linen_moves');
        Schema::dropIfExists('bw_linen_stocks');
        Schema::dropIfExists('bw_linen_items');
    }
};
