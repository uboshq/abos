<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ একটা ফোনের দুইটা IMEI, আর পুরনো কেনা যন্ত্রের গ্রেড ও QC — মালিক, ১১ ডিসেম্বর ২০২৬ ("ওকে ঠিক আছে কাজ শুরু করো",
 *   গ্যাজেট কাউন্টারের নমুনা: বিক্রি · বদল · পুরনো কেনা এক কাউন্টারে)।
 *
 * ── ⓘ নম্বরগুলো আলাদা টেবিলে, পিসের দ্বিতীয় ঘরে নয় ─────────────────────
 * ⛔ `serial_no_2` নামে একটা ঘর বসালে ইউনিক শর্তটা কেবল নিজের ঘরে খাটত: এক ফোনের IMEI-১ আর আরেক ফোনের IMEI-২ একই
 *   হলে কেউ ধরত না, আর চোরাই ফোনের নকল নম্বর ঠিক এভাবেই ঢোকে। ⭐ এক টেবিলে সব নম্বর, শর্ত (কোম্পানি, নম্বর) — ধরন বাদ
 *   দিয়ে; NEXUS-এর একই সিদ্ধান্ত (Nexus CO, ১১ ডিসেম্বর ২০২৬), যাতে দুই ERP-র খাতা এক নিয়মে চলে।
 * ⓘ পিসের `serial_no` থাকে, আগের মতো — প্রথম নম্বরটা, তালিকা আর কাগজের জন্য; তার সারিটাও এই টেবিলে থাকে (মডেল নিজে বসায়)।
 *
 * ── ⓘ গ্রেড কোম্পানির সারি, enum নয় ────────────────────────────────────
 * দোকান ভেদে A/B/C/D বা "ভালো/মাঝারি" — নাম আর সংখ্যা দোকানের সিদ্ধান্ত। শুরুর চারটা প্রতিটা কোম্পানিতে বসানো হয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_used_grades', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 10);
            $t->string('name_bn', 80)->nullable();
            $t->string('name_en', 80);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->char('public_id', 36)->nullable();
            $t->timestamps();

            $t->unique(['company_id', 'code'], 'inv_grade_once');
            $t->unique('public_id', 'inv_grade_public');
        });

        Schema::table('inv_serial_numbers', function (Blueprint $t): void {
            /* ⓘ নতুন না পুরনো — পুরনো পিস QC পাসের আগে বেচা যায় না ([[SerialNumber::IN_QC]]) */
            $t->string('item_condition', 10)->default('new')->after('status');
            $t->foreignId('grade_id')->nullable()->after('item_condition')
                ->constrained('inv_used_grades')->nullOnDelete();
            $t->timestamp('qc_passed_at')->nullable()->after('grade_id');
            $t->foreignId('qc_passed_by')->nullable()->after('qc_passed_at')
                ->constrained('users')->nullOnDelete();
        });

        Schema::create('inv_serial_identifiers', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('serial_number_id')->constrained('inv_serial_numbers')->cascadeOnDelete();

            /* ⓘ SERIAL | IMEI1 | IMEI2 | MAC — কেবল দেখানোর জন্য; ইউনিক শর্তে নেই, ইচ্ছাকৃতভাবে */
            $t->string('kind', 10);

            /* ⓘ বড় হরফে, ফাঁকা বাদে — খোঁজা আর মেলানো একই চেহারায় */
            $t->string('value', 80);
            $t->publicId();
            $t->timestamps();

            $t->unique(['company_id', 'value'], 'inv_ident_once');
            $t->index('serial_number_id', 'inv_ident_piece');
        });

        /*
         * ⓘ আগের প্রতিটা পিসের নম্বর নতুন টেবিলে — মুছে ফেলা পিসেরও, কারণ পিসের নিজের ইউনিক শর্তও ওদের ধরে রাখে।
         * ⚠️ পিসের ঘরের কলেশন বড়-ছোট হরফ এক ধরে, তাই UPPER করে দুইটা সারি মিলে যাওয়ার ভয় নেই।
         */
        $now = now();

        DB::table('inv_serial_identifiers')->insertUsing(
            ['company_id', 'serial_number_id', 'kind', 'value', 'created_at', 'updated_at'],
            DB::table('inv_serial_numbers')->select([
                'company_id', 'id', DB::raw("'SERIAL'"), DB::raw('UPPER(TRIM(serial_no))'),
                DB::raw('NULL'), DB::raw('NULL'),
            ]),
        );
        // ⓘ সময়টা অ্যাপের ঘড়ি থেকে, ডাটাবেজের ঘড়ি থেকে নয় — দুই ঘড়ির অঞ্চল আলাদা হতে পারে
        DB::table('inv_serial_identifiers')->whereNull('created_at')->update(['created_at' => $now, 'updated_at' => $now]);

        /* ⓘ শুরুর চারটা গ্রেড — প্রতিটা কোম্পানিতে; পরে দোকান নিজে বদলায় */
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            DB::table('inv_used_grades')->insert(array_map(fn (array $g) => $g + [
                'company_id' => $companyId, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ], self::defaults()));
        }
    }

    /**
     * ⓘ শুরুর গ্রেড — [[UsedGrade::DEFAULTS]]-এর একই চারটা। ⚠️ এখানে হাতে লেখা, মডেল থেকে টানা নয়: মাইগ্রেশন তার দিনের
     *   ছবি — মডেল পরে বদলালে পুরনো মাইগ্রেশন যেন না বদলায়।
     *
     * @return list<array{code: string, name_bn: string, name_en: string, sort: int}>
     */
    private static function defaults(): array
    {
        return [
            ['code' => 'A', 'name_bn' => 'প্রায় নতুন', 'name_en' => 'Like new', 'sort' => 1],
            ['code' => 'B', 'name_bn' => 'ভালো', 'name_en' => 'Good', 'sort' => 2],
            ['code' => 'C', 'name_bn' => 'চলনসই', 'name_en' => 'Fair', 'sort' => 3],
            ['code' => 'D', 'name_bn' => 'যন্ত্রাংশের জন্য', 'name_en' => 'For parts', 'sort' => 4],
        ];
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_serial_identifiers');

        Schema::table('inv_serial_numbers', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('qc_passed_by');
            $t->dropColumn('qc_passed_at');
            $t->dropConstrainedForeignId('grade_id');
            $t->dropColumn('item_condition');
        });

        Schema::dropIfExists('inv_used_grades');
    }
};
