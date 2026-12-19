<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — দোকান চালানো (মালিকের চূড়ান্ত পরিকল্পনা §13-90, §13-91; CO ১৯ ডিসেম্বর ২০২৬):
 *   - bw_shop_checklists: খোলা / বন্ধ / পরিচ্ছন্নতার চেকলিস্ট (কোম্পানির ছাঁচ, প্রশ্নের তালিকা);
 *   - bw_shop_checks: শাখার এক দিনের এক চেকলিস্ট — কে, কখন, কোনটা হলো, কোনটা হলো না (দিনে একবারই);
 *   - bw_incidents: ঘটনা — দুর্ঘটনা, অভিযোগ, ক্ষতি; কী করা হলো, কে বন্ধ করলেন।
 * ⛔ প্রতিটা ধাপ আলাদা পাহারায় (MySQL-এ DDL ফেরে না)।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bw_shop_checklists')) {
            Schema::create('bw_shop_checklists', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwshc_company_fk')->cascadeOnDelete();
                $t->string('kind', 10); // open | close | hygiene
                $t->string('name', 120);
                $t->json('items'); // ["…", "…"]
                $t->boolean('active')->default(true);
                $t->timestamps();
                $t->index(['company_id', 'kind', 'active'], 'bwshc_kind_ix');
            });
        }
        if (! Schema::hasTable('bw_shop_checks')) {
            Schema::create('bw_shop_checks', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwshk_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwshk_branch_fk')->restrictOnDelete();
                $t->foreignId('checklist_id')->constrained('bw_shop_checklists', 'id', 'bwshk_checklist_fk')->restrictOnDelete();
                $t->date('day');
                $t->json('answers'); // [{item, done, note}]
                $t->unsignedSmallInteger('done_count')->default(0);
                $t->unsignedSmallInteger('item_count')->default(0);
                $t->foreignId('done_by')->nullable()->constrained('users', 'id', 'bwshk_user_fk')->nullOnDelete();
                $t->timestamps();
                $t->unique(['branch_id', 'checklist_id', 'day'], 'bwshk_once_uq');
                $t->index(['company_id', 'day'], 'bwshk_day_ix');
            });
        }
        if (! Schema::hasTable('bw_incidents')) {
            Schema::create('bw_incidents', function (Blueprint $t) {
                $t->id();
                $t->publicId();
                $t->foreignId('company_id')->constrained('companies', 'id', 'bwinc_company_fk')->cascadeOnDelete();
                $t->foreignId('branch_id')->constrained('branches', 'id', 'bwinc_branch_fk')->restrictOnDelete();
                $t->string('kind', 12); // accident | complaint | damage | other
                $t->string('severity', 8); // low | medium | high
                $t->dateTime('occurred_at'); // UTC
                $t->foreignId('customer_id')->nullable()->constrained('customers', 'id', 'bwinc_customer_fk')->nullOnDelete();
                $t->foreignId('professional_id')->nullable()->constrained('bw_professionals', 'id', 'bwinc_professional_fk')->nullOnDelete();
                $t->string('summary', 500);
                $t->string('action_taken', 500)->nullable();
                $t->string('state', 8)->default('open'); // open | closed
                $t->foreignId('reported_by')->nullable()->constrained('users', 'id', 'bwinc_reported_by_fk')->nullOnDelete();
                $t->foreignId('closed_by')->nullable()->constrained('users', 'id', 'bwinc_closed_by_fk')->nullOnDelete();
                $t->timestamp('closed_at')->nullable();
                $t->timestamps();
                $t->index(['company_id', 'branch_id', 'state'], 'bwinc_state_ix');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bw_incidents');
        Schema::dropIfExists('bw_shop_checks');
        Schema::dropIfExists('bw_shop_checklists');
    }
};
