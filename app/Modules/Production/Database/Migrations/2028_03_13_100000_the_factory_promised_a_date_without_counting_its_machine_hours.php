<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * ⭐ ধারণক্ষমতার ক্যালেন্ডার (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ৩ — ২৩ ডিসেম্বর ২০২৬)।
 *
 * কাজের জায়গার দিনের ঘণ্টা = শিফট × শিফটের ঘণ্টা × একসাথে চলা মেশিন/লাইন × দক্ষতা % (SAP PP-এর work center capacity,
 *   D365-এর resource calendar, Odoo-র working hours + time efficiency-র একই চার ঘর)। সাপ্তাহিক ছুটি জায়গার নিজের ঘরে
 *   (ISO বার, ১ = সোম … ৭ = রবি; বাংলাদেশে শুক্র = ৫), আর আলাদা বন্ধের দিন (সরকারি ছুটি, পুরো কারখানা বা এক মেশিন) নিজের তালিকায়।
 *
 * ⛔ প্রতিটা ধাপ নিজের পাহারায় — লাইভে অর্ধেক চলা migration আবার চালালে বাকিটা বসে।
 */
return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'shifts' => fn (Blueprint $t) => $t->unsignedTinyInteger('shifts')->default(1),
            'shift_hours' => fn (Blueprint $t) => $t->decimal('shift_hours', 5, 2)->default(8),
            'units' => fn (Blueprint $t) => $t->unsignedSmallInteger('units')->default(1),
            'efficiency' => fn (Blueprint $t) => $t->decimal('efficiency', 5, 2)->default(100),
            'off_days' => fn (Blueprint $t) => $t->string('off_days', 20)->default('5'),
        ];

        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn('prd_work_centers', $name)) {
                Schema::table('prd_work_centers', fn (Blueprint $t) => $add($t));
            }
        }

        if (! Schema::hasTable('prd_work_center_closures')) {
            Schema::create('prd_work_center_closures', function (Blueprint $table): void {
                $table->id();
                $table->publicId();
                $table->foreignId('company_id')->constrained('companies', 'id', 'prdwcc_co_fk')->cascadeOnDelete();
                // ⓘ null = পুরো কারখানা বন্ধ (সরকারি ছুটি); দেওয়া থাকলে কেবল সেই মেশিন/লাইন (মেরামত, বিদ্যুৎ নেই …)
                $table->foreignId('work_center_id')->nullable()->constrained('prd_work_centers', 'id', 'prdwcc_wc_fk')->cascadeOnDelete();
                $table->date('closed_on');
                $table->string('note', 200)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'prdwcc_by_fk')->nullOnDelete();
                $table->timestamps();
                $table->index(['company_id', 'closed_on'], 'prdwcc_day_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prd_work_center_closures');

        foreach (['shifts', 'shift_hours', 'units', 'efficiency', 'off_days'] as $name) {
            if (Schema::hasColumn('prd_work_centers', $name)) {
                Schema::table('prd_work_centers', fn (Blueprint $t) => $t->dropColumn($name));
            }
        }
    }
};
