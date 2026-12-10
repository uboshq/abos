<?php

declare(strict_types=1);

use App\Modules\Pos\Catalogue\KindCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * ⭐ POS-এর প্যাক ইঞ্জিন — ব্যবসার ধরন, ধরনের ঘর, কোথায় কোনটা চলে, আর পণ্যের শ্রেণি কোন ধরনের (মালিক, ৪ ডিসেম্বর ২০২৬:
 * "সব ফজ একই টাইপের হবে … ক্যাটাগরিটা আলাদা করে ওপেন হবে"; পরিকল্পনা E:\ABOS\মালিকের-ফাইল\ABOS — POS কাউন্টার … ধাপ ১)।
 *
 * ── কেন সারি, ধ্রুবক নয় ───────────────────────────────────────────────
 * ১০৪টা ধরন আর প্রতিটার নিজের ঘর কোডে লিখলে প্রতিটা নতুন দোকানে প্রোগ্রামার লাগত, আর মিশ্র দোকানে সব ঘর সব পণ্যে ঝুলত।
 * সারি হলে: নতুন ধরন = নতুন সারি; ঘর আসে পণ্যের শ্রেণি দেখে; চালু/বন্ধ কোম্পানি › শাখা › কাউন্টার স্তরে।
 *
 * ⓘ `pos_business_kinds` আর `pos_kind_fields`-এ company_id ফাঁকা = সবার জন্য প্রথম বীজ; কোম্পানি নিজের ধরন বা ঘর যোগ করলে
 *   company_id বসে। চাবি (`key`) স্থায়ী — NEXUS-এর সাথে এক (`door`, `tin_sheet`)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_business_kinds', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('group_key', 32);
            $table->string('name_bn')->nullable();
            $table->string('name_en');
            // খাবারের ভাগ — আলাদা রেস্টুরেন্ট পর্দা (টেবিল, KOT); ইঞ্জিন একই
            $table->boolean('separate_screen')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'key']);
            $table->index('group_key');
        });

        Schema::create('pos_kind_fields', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('business_kind_id')->constrained('pos_business_kinds')->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('label_bn');
            $table->string('label_en');
            // text · number · choice · date · serial · measure
            $table->string('type', 16);
            $table->boolean('required')->default(false);
            $table->string('unit', 32)->nullable();
            $table->json('choices')->nullable();
            $table->string('alt_key', 16)->nullable();
            $table->boolean('on_receipt')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['business_kind_id', 'company_id', 'key']);
        });

        // কোথায় কোন ধরন চালু — কোম্পানির সারি (branch ও till ফাঁকা), শাখার সারি (till ফাঁকা), কাউন্টারের সারি; নিচের স্তর না বদলালে উপরেরটা
        Schema::create('pos_kind_settings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->foreignId('cash_till_id')->nullable()->constrained('cash_tills')->cascadeOnDelete();
            $table->foreignId('business_kind_id')->constrained('pos_business_kinds')->cascadeOnDelete();
            $table->boolean('enabled');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'branch_id', 'cash_till_id', 'business_kind_id'], 'pos_kind_settings_scope_unique');
        });

        // পণ্যের শ্রেণি → ব্যবসার ধরন (পণ্যটা কোন ঘর চাইবে)
        Schema::create('pos_category_kinds', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('product_category_id')->constrained('mdm_product_categories')->cascadeOnDelete();
            $table->foreignId('business_kind_id')->constrained('pos_business_kinds')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'product_category_id']);
        });

        $this->seed();
    }

    /** ⓘ প্রথম বীজ — সবার জন্য (company_id ফাঁকা); একবারই, তারপর সত্য সারিতে */
    private function seed(): void
    {
        $now = now();
        foreach (KindCatalogue::rows() as $row) {
            DB::table('pos_business_kinds')->insert([
                'public_id' => (string) Str::uuid(), 'company_id' => null, 'key' => $row['key'], 'group_key' => $row['group'],
                'name_bn' => $row['bn'], 'name_en' => $row['en'],
                'separate_screen' => (bool) (KindCatalogue::GROUPS[$row['group']]['separate_screen'] ?? false),
                'sort' => $row['sort'], 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $ids = DB::table('pos_business_kinds')->whereNull('company_id')->pluck('id', 'key');
        foreach (KindCatalogue::fields() as $kind => $fields) {
            foreach ($fields as $i => $f) {
                DB::table('pos_kind_fields')->insert([
                    'public_id' => (string) Str::uuid(), 'company_id' => null, 'business_kind_id' => $ids[$kind], 'key' => $f['key'],
                    'label_bn' => $f['bn'], 'label_en' => $f['en'], 'type' => $f['type'], 'required' => $f['required'],
                    'unit' => $f['unit'], 'choices' => $f['choices'] === null ? null : json_encode($f['choices'], JSON_UNESCAPED_UNICODE),
                    'alt_key' => $f['alt'], 'on_receipt' => $f['on_receipt'], 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_category_kinds');
        Schema::dropIfExists('pos_kind_settings');
        Schema::dropIfExists('pos_kind_fields');
        Schema::dropIfExists('pos_business_kinds');
    }
};
